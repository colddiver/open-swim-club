<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Task;

use App\Service\Ai\AiClient;
use App\Service\Ai\AiSettings;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\CampaignEventExtraction;
use App\Test\TestCase\AppTestCase;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;

/**
 * Reading what a group email announces (Docs/ai-assistance.md, sections 5.3 and 11.2).
 *
 * The campaigns are written for the reference club. The model's answers are recorded; what is
 * tested is what code does with them: each value held to the words it came from, the dates to the
 * send day and their weekdays, the times to each other, and the two languages to each other.
 */
class CampaignEventExtractionTest extends AppTestCase
{
    /** The day the holiday gathering's reminder goes out: a Saturday. */
    private const SENT = '2026-12-12';

    private const HOLIDAY_EN = <<<'HTML'
        <p>Hi swimmers! Just a friendly reminder that our annual holiday gathering is <strong>tomorrow</strong>!</p>
        <p>📅 Sunday, December 13 · 📍 Riverside Park Lodge · 🕑 2:00 to 5:00 pm</p>
        <p>Light refreshments will be provided. Bring a $15–$20 gift if you'd like to take part in the gift exchange.</p>
        <p>Hello {{member.first_name}}, register for winter by January 5.</p>
        HTML;

    private const HOLIDAY_FR = <<<'HTML'
        <p>Bonjour à tous! Petit rappel : notre fête des fêtes annuelle a lieu <strong>demain</strong>!</p>
        <p>📅 dimanche 13 décembre · 📍 Pavillon du parc Riverside · 🕑 14 h à 17 h</p>
        <p>Une collation légère sera servie. Apportez un cadeau de 15 à 20 $ pour l'échange de cadeaux.</p>
        HTML;

    protected function setUp(): void
    {
        parent::setUp();
        FixtureProvider::reset();
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll(['task' => CampaignEventExtraction::TASK]);
    }

    protected function tearDown(): void
    {
        FixtureProvider::reset();
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll(['task' => CampaignEventExtraction::TASK]);
        parent::tearDown();
    }

    public function testTheHolidayGatheringIsReadFromBothLanguages(): void
    {
        FixtureProvider::queue(CampaignEventExtraction::TASK, (string)json_encode(['activities' => [
            $this->holiday(),
        ]]));

        $read = $this->task()->read($this->email(), new Date(self::SENT), [
            'event_types' => ['Social'], 'meets' => [], 'season' => 'Fall 2026', 'practice_groups' => ['Juniors'],
        ]);

        $this->assertCount(1, $read['activities']);
        $a = $read['activities'][0];
        $this->assertSame('club_event', $a['kind']);
        $this->assertSame(['en' => 'Holiday gathering', 'fr' => 'Fête des fêtes'], $a['names']);
        $this->assertSame('2026-12-13', $a['date']);
        $this->assertSame('14:00', $a['start']);
        $this->assertSame('17:00', $a['end']);
        $this->assertSame(['en' => 'Riverside Park Lodge', 'fr' => 'Pavillon du parc Riverside'], $a['places']);
        $this->assertSame(['Sunday, December 13', 'dimanche 13 décembre'], $a['quotes']['date']);
        $this->assertNull($a['cost'], 'a gift to bring is not a price to attend');
        $this->assertSame('Social', $a['event_type']);
        $this->assertSame([], $a['disagreements']);
        $this->assertSame([], $a['dropped']);
        $this->assertNotNull($read['runId']);
    }

    public function testWhatIsSentIsTheTextTheSendDayAndTheClubsNamesOnly(): void
    {
        FixtureProvider::queue(CampaignEventExtraction::TASK, (string)json_encode(['activities' => []]));

        $this->task()->read($this->email(), new Date(self::SENT), ['event_types' => ['Social']]);

        $request = FixtureProvider::$received[0];
        $sent = json_decode($request->prompt, true);
        $this->assertSame('2026-12-12 (Saturday)', $sent['sent_on']);
        $this->assertStringContainsString('{{member.first_name}}', $sent['email']['en']['body'], 'tokens go as names, never expanded');
        $this->assertStringNotContainsString('<strong>', $sent['email']['en']['body'], 'the text, not the HTML');
        $this->assertSame(['Social'], $sent['club']['event_types']);
        $this->assertSame(['en', 'fr'], array_keys($sent['email']));
        $this->assertSame('extraction', $request->category);
        $this->assertFalse($request->memberData);
        $this->assertSame(
            ['en', 'fr'],
            $request->schema['properties']['activities']['items']['properties']['versions']['required'],
            'one version per language the email is written in',
        );
    }

    public function testAnEmailInOneLanguageIsReadInThatLanguageOnly(): void
    {
        FixtureProvider::queue(CampaignEventExtraction::TASK, (string)json_encode(['activities' => []]));

        $this->task()->read(['en' => ['subject' => 'Party', 'body' => self::HOLIDAY_EN], 'fr' => ['subject' => '', 'body' => '<p><br></p>']], new Date(self::SENT), []);

        $this->assertSame(['en'], array_keys(json_decode(FixtureProvider::$received[0]->prompt, true)['email']));
    }

    public function testAnEmptyEmailIsNotSent(): void
    {
        $read = $this->task()->read(['en' => ['subject' => '', 'body' => '<p><br></p>']], new Date(self::SENT), []);

        $this->assertSame([], $read['activities']);
        $this->assertSame([], FixtureProvider::$received);
    }

    public function testAValueWhoseWordsAreNotInTheEmailIsDropped(): void
    {
        $holiday = $this->holiday();
        $holiday['versions']['en']['place_quote'] = 'Riverbend Community Hall';
        $holiday['versions']['en']['start_quote'] = '2:30';

        $a = $this->check([$holiday])[0];

        $this->assertSame(['fr' => 'Pavillon du parc Riverside'], $a['places']);
        $this->assertSame('14:00', $a['start'], 'the French still gives the start');
        $this->assertSame([], $a['disagreements']);
    }

    public function testADateOnTheWrongWeekdayIsDropped(): void
    {
        $holiday = $this->holiday();
        // The email says Sunday, December 13; read as the 14th, a Monday, it no longer holds.
        $holiday['versions']['en']['date'] = '2026-12-14';
        $holiday['versions']['fr']['date'] = '2026-12-14';

        $a = $this->check([$holiday])[0];

        $this->assertNull($a['date']);
        $this->assertContains('date', $a['dropped']);
    }

    public function testADateOutsideTheWindowIsDropped(): void
    {
        $recap = $this->holiday();
        $recap['versions'] = ['en' => $this->version('Fall picnic', '2026-11-01', 'Sunday, November 1', null, null)];

        $a = $this->check([$recap], ['en' => 'Thanks for coming to the picnic on Sunday, November 1!'])[0];

        $this->assertNull($a['date'], 'a date long past is a recap');
        $this->assertSame(['en' => 'Fall picnic'], $a['names'], 'the activity stays, without its date');
    }

    public function testAnEndBeforeItsStartIsDropped(): void
    {
        $holiday = $this->holiday();
        $holiday['versions']['en']['end'] = '05:00';
        $holiday['versions']['en']['end_quote'] = '5:00 pm';
        $holiday['versions']['fr']['end'] = '05:00';
        $holiday['versions']['fr']['end_quote'] = '17 h';

        $a = $this->check([$holiday])[0];

        $this->assertNull($a['end']);
        $this->assertContains('end', $a['dropped']);
    }

    public function testLanguagesThatDisagreeOnTheTimeAreReported(): void
    {
        $holiday = $this->holiday();
        $email = $this->email();
        $email['fr']['body'] = str_replace('14 h à 17 h', '15 h à 17 h', $email['fr']['body']);
        $holiday['versions']['fr']['start'] = '15:00';
        $holiday['versions']['fr']['start_quote'] = '15 h';

        $a = CampaignEventExtraction::check([$holiday], CampaignEventExtraction::texts($email), new Date(self::SENT));

        $this->assertSame('14:00', $a[0]['start'], 'the first language is kept');
        $this->assertSame(['start' => ['en' => '14:00', 'fr' => '15:00']], $a[0]['disagreements']);
    }

    public function testACostNeedsAPriceWrittenInTheEmail(): void
    {
        $holiday = $this->holiday();
        $holiday['cost'] = 15;
        $holiday['cost_quote'] = 'a gift';
        $this->assertNull($this->check([$holiday])[0]['cost'], 'no figure in the words');

        $holiday['cost_quote'] = '$15–$20 gift';
        $this->assertSame(15.0, $this->check([$holiday])[0]['cost']);
    }

    public function testAClosureSpansAtMostTwoMonths(): void
    {
        $closure = [
            'kind' => 'practice_change', 'event_type' => null, 'cost' => null, 'cost_quote' => null,
            'practice_group' => null, 'change' => 'cancel',
            'versions' => ['en' => array_replace($this->version('Pool closed', '2026-12-22', 'December 22', null, null), [
                'end_date' => '2027-01-02', 'end_date_quote' => 'January 2',
            ])],
        ];
        $text = ['en' => 'The pool is closed December 22 to January 2.'];

        $a = $this->check([$closure], $text)[0];
        $this->assertSame('2027-01-02', $a['end_date']);
        $this->assertSame('cancel', $a['change']);

        $closure['versions']['en']['end_date'] = '2027-06-02';
        $this->assertNull($this->check([$closure], $text)[0]['end_date']);
    }

    public function testWhatIsNotAnActivityOrHasNothingToActOnIsLeftOut(): void
    {
        $deadline = $this->holiday();
        $deadline['kind'] = 'deadline';
        $empty = $this->holiday();
        $empty['versions'] = ['en' => $this->version('', null, null, null, null)];

        $this->assertSame([], $this->check([$deadline, $empty, 'nonsense']));
    }

    /**
     * @return array<string, mixed>
     */
    private function holiday(): array
    {
        return [
            'kind' => 'club_event',
            'event_type' => 'Social',
            'cost' => null,
            'cost_quote' => null,
            'practice_group' => null,
            'change' => null,
            'versions' => [
                'en' => array_replace(
                    $this->version('Holiday gathering', '2026-12-13', 'Sunday, December 13', ['14:00', '2:00'], ['17:00', '5:00 pm']),
                    ['place' => 'Riverside Park Lodge', 'place_quote' => 'Riverside Park Lodge'],
                ),
                'fr' => array_replace(
                    $this->version('Fête des fêtes', '2026-12-13', 'dimanche 13 décembre', ['14:00', '14 h'], ['17:00', '17 h']),
                    ['place' => 'Pavillon du parc Riverside', 'place_quote' => 'Pavillon du parc Riverside'],
                ),
            ],
        ];
    }

    /**
     * @param array{0: string, 1: string}|null $start
     * @param array{0: string, 1: string}|null $end
     * @return array<string, mixed>
     */
    private function version(string $name, ?string $date, ?string $dateQuote, ?array $start, ?array $end): array
    {
        return [
            'name' => $name, 'description' => $name !== '' ? 'Light refreshments.' : '',
            'date' => $date, 'date_quote' => $dateQuote,
            'end_date' => null, 'end_date_quote' => null,
            'start' => $start[0] ?? null, 'start_quote' => $start[1] ?? null,
            'end' => $end[0] ?? null, 'end_quote' => $end[1] ?? null,
            'place' => null, 'place_quote' => null,
        ];
    }

    /**
     * @return array<string, array{subject: string, body: string}>
     */
    private function email(): array
    {
        return [
            'en' => ['subject' => 'Holiday gathering tomorrow!', 'body' => self::HOLIDAY_EN],
            'fr' => ['subject' => 'La fête des fêtes, c\'est demain!', 'body' => self::HOLIDAY_FR],
        ];
    }

    /**
     * @param array<mixed> $activities
     * @param array<string, string>|null $texts
     * @return list<array<string, mixed>>
     */
    private function check(array $activities, ?array $texts = null): array
    {
        return CampaignEventExtraction::check(
            $activities,
            $texts ?? CampaignEventExtraction::texts($this->email()),
            new Date(self::SENT),
        );
    }

    private function task(): CampaignEventExtraction
    {
        return new CampaignEventExtraction(new AiClient(new AiSettings([
            'ai_connection_1_type' => 'fixture',
            'ai_connection_1_model' => 'fixture-model',
            AiSettings::categoryKey('extraction') => json_encode(['connection' => 1]),
        ])));
    }
}
