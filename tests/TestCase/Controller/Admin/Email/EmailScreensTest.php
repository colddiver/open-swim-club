<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Email;

use App\Service\Ai\Task\CampaignEventExtraction;
use App\Service\Email\CampaignCheck;
use App\Service\Email\EmailTokens;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Service\Email\EmailFixtureTrait;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestEmailTransport;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The screens that send and follow the club's emails: a campaign, its test, the log and the triggers.
 */
class EmailScreensTest extends AppTestCase
{
    use EmailFixtureTrait;
    use EmailTrait;
    use IntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEmail();
        $this->as(self::SUPER);
    }

    protected function tearDown(): void
    {
        $this->unseedEmail();
        parent::tearDown();
    }

    /** Half past eleven at night in Halifax is already the next day in UTC, where the log keeps it. */
    #[WithoutErrorHandler]
    public function testTheLogIsFilteredByTheClubsDays(): void
    {
        $this->log('Late on the tenth', '2026-11-11 03:30:00');
        $this->log('Late on the ninth', '2026-11-10 03:30:00');

        $this->get('/admin/email/logs?date_from=2026-11-10&date_to=2026-11-10');

        $this->assertResponseOk();
        $this->assertResponseContains('Late on the tenth');
        $this->assertResponseNotContains('Late on the ninth');

        $this->get('/admin/email/logs?date_from=nonsense&date_to[]=2026');
        $this->assertResponseOk();
        $this->assertResponseContains('Late on the ninth');
    }

    #[WithoutErrorHandler]
    public function testATriggerRefusesWhatIsNotAnAddress(): void
    {
        $this->trigger(99501, 'season_registration.completed', ['subject'], ['en' => 'Hi']);
        $form = [
            'event_key' => 'season_registration.completed', 'name' => 'T', 'template_mode' => 'existing',
            'email_template_id' => 99501, 'recipient_roles' => ['subject'], 'is_active' => 1, 'conditions' => '',
        ];

        $this->post('/admin/email/triggers/edit/99501', $form + ['recipient_emails_raw' => 'good@example.test, treasurer']);
        $this->assertResponseOk();
        $this->assertResponseContains('Not an email address: treasurer');
        $this->assertNull($this->value('SELECT recipient_emails FROM email_triggers WHERE id = 99501'));

        $this->post('/admin/email/triggers/edit/99501', $form + ['recipient_emails_raw' => 'good@example.test']);
        $this->assertResponseCode(302);
        $this->assertSame(
            '["good@example.test"]',
            $this->value('SELECT recipient_emails FROM email_triggers WHERE id = 99501'),
        );
    }

    /** The newsletter says in each language what happened in the club's month, with a way out of it. */
    #[WithoutErrorHandler]
    public function testANewsletterIsWholeInEachLanguage(): void
    {
        $c = ConnectionManager::get('test');
        // 11:30 at night on the last day of the month.
        $this->article(99501, '2026-12-01 03:30:00', ['en' => 'Good news <b>', 'fr' => 'Bonne nouvelle']);
        $this->article(99502, '2026-11-01 02:30:00', ['en' => 'Last month', 'fr' => 'Le mois passé']);
        $c->insert('season_practices', [
            'id' => 99501, 'season_id' => self::NOW, 'date' => '2026-11-12', 'start_time' => '18:00:00',
            'end_time' => '19:00:00', 'is_cancelled' => 1,
        ]);
        $body = '{{period.start_date}} {{period.news}} {{period.practice_changes}}';
        $this->template(99501, ['en' => $body, 'fr' => $body], 'News', 'newsletter');

        $this->post('/admin/email/campaigns/add', [
            'email_template_id' => 99501, 'recipient_groups' => ['club_executives', 'coaches'],
            'recipient_filter' => ['season_id' => self::NOW],
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'body_content_en' => $body, 'body_content_fr' => $body,
        ]);

        $this->assertRedirectContains('/admin/email/logs');
        $this->assertMailCount(1);
        $this->assertMailContainsHtml('November 1, 2026');
        $this->assertMailContainsHtml('1 novembre 2026');
        $this->assertMailContainsHtml('Good news &lt;b&gt;</a>');
        $this->assertMailContainsHtml('Bonne nouvelle</a>');
        $this->assertMailContainsHtml('Nov 12 (cancelled)');
        $this->assertMailContainsHtml('12 nov. (annulé');
        $html = TestEmailTransport::getMessages()[0]->getBodyHtml();
        $this->assertStringNotContainsString('Last month', $html);
        $this->assertStringContainsString('/email-preferences"', $html);
        $this->assertSame(
            ['List-Unsubscribe'],
            array_keys(array_filter(
                TestEmailTransport::getMessages()[0]->getHeaders(),
                fn($value, $name) => $name === 'List-Unsubscribe' && str_contains((string)$value, '/email-preferences>'),
                ARRAY_FILTER_USE_BOTH,
            )),
        );
    }

    #[WithoutErrorHandler]
    public function testWhoAskedOutIsCountedOnTheSendScreenAndNotWrittenTo(): void
    {
        ConnectionManager::get('test')->insert('email_opt_outs', ['email' => 'sc-coach@example.test']);
        $to = ['recipient_groups' => ['club_executives', 'coaches'], 'recipient_filter' => ['season_id' => self::NOW]];

        $this->post('/admin/email/campaigns/recipient-count', $to);
        $this->assertResponseOk();
        $this->assertSame(['count' => 1, 'optedOut' => 1], json_decode((string)$this->_response->getBody(), true));

        $this->template(99501, ['en' => 'Hi'], 'News', 'group');
        $this->post('/admin/email/campaigns/add', $to + ['email_template_id' => 99501, 'body_content_en' => 'Hi']);
        $bcc = TestEmailTransport::getMessages()[0]->getBcc();
        $this->assertArrayHasKey('sc-exec@example.test', $bcc);
        $this->assertArrayNotHasKey('sc-coach@example.test', $bcc);
    }

    /** A season's list holds all that its emails announced, however much was announced since. */
    public function testWhatAnEarlierSeasonAnnouncedIsStillListed(): void
    {
        $c = ConnectionManager::get('test');
        $this->log('Old', '2026-01-01 12:00:00');
        $log = (int)$this->value("SELECT id FROM email_logs WHERE subject = 'Old'");
        foreach (range(0, 210) as $i) {
            $date = $i === 0 ? '2024-05-05' : '2026-11-11';
            $c->insert('ai_suggestions', [
                'id' => 99501 + $i, 'task' => CampaignEventExtraction::TASK, 'subject_source' => CampaignCheck::SUBJECT,
                'subject_id' => $log, 'kind' => CampaignCheck::TO_CREATE[0], 'status' => 'proposed',
                'payload' => json_encode([
                    'kind' => CampaignCheck::TO_CREATE[0], 'names' => ['en' => 'Picnic'], 'places' => ['en' => ''], 'quotes' => [],
                    'disagreements' => [],
                    'date' => $date,
                ]),
                'created' => $i === 0 ? '2024-04-01 00:00:00' : '2026-11-01 00:00:00',
            ]);
        }

        $found = (new CampaignCheck())->outstanding(new Date('2024-01-01'), new Date('2024-12-31'));

        $this->assertCount(1, $found);
    }

    private function log(string $subject, string $sentAt): void
    {
        ConnectionManager::get('test')->insert('email_logs', [
            'subject' => $subject, 'body_html_sent' => '', 'sent_at' => $sentAt, 'status' => 'sent', 'sent_to_count' => 1,
        ]);
    }

    /**
     * @param array<string, string> $titles By language.
     */
    private function article(int $id, string $created, array $titles): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('club_news_articles', ['id' => $id, 'season_id' => self::NOW, 'created' => $created]);
        foreach ($titles as $locale => $title) {
            $c->insert('content_translations', [
                'locale' => $locale, 'model' => 'ClubNewsArticles', 'foreign_key' => $id,
                'field' => 'title', 'content' => $title,
            ]);
        }
    }

    /** The composer refuses a group email with a token for one person, so no template may come with one. */
    public function testTheGroupTemplatesOfTheSiteCanBeSent(): void
    {
        $group = array_filter(
            require CONFIG . 'Seeds/data/email_templates_seed.php',
            fn(array $row): bool => in_array($row['category'], ['group', 'newsletter'], true),
        );
        $this->assertCount(2, $group);
        foreach ($group as $row) {
            $this->assertSame([], EmailTokens::recipientTokensIn(
                $row['body_html'],
                $row['en_subject'],
                $row['fr_subject'],
                $row['en_default_body'],
                $row['fr_default_body'],
            ), $row['slug']);
        }
    }

    /** An email to one person may have the token. */
    #[WithoutErrorHandler]
    #[TestWith(['newsletter', ['flash/success', 'flash/warning']])]
    #[TestWith(['system', ['flash/success']])]
    public function testSavingAGroupTemplateSaysWhichTokenItCannotSend(string $category, array $said): void
    {
        $this->template(99590, ['en' => '<p>Hello</p>'], 'Hello', $category);

        $this->enableRetainFlashMessages();
        $this->post('/admin/email/templates/edit/99590', [
            '_translations' => ['en' => ['subject' => 'News', 'default_body' => '<p>Hi {{user.first_name}}</p>']],
        ]);

        $this->assertRedirectContains('/admin/email/templates/edit/99590');
        $flash = $this->_requestSession->read('Flash.flash');
        $this->assertSame($said, array_column($flash, 'element'));
        if ($category === 'newsletter') {
            $this->assertStringContainsString('{{user.first_name}}', $flash[1]['message']);
        }
    }
}
