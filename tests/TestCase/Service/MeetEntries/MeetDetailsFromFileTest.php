<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\MeetEntries;

use App\Lib\Hytek\MeetEventsFile;
use App\Model\Entity\Meet;
use App\Service\MeetEntries\MeetDetailsFromFile;
use App\Service\MeetSignUp;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Lib\Hytek\MeetEventsFileTest;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

/**
 * What the host's file says about the meet: filled in for a new meet, compared with one that
 * exists, and changed only where somebody chose.
 */
class MeetDetailsFromFileTest extends AppTestCase
{
    private const MEET = 97401;
    private const PLACE = 97401;

    /**
     * @var array<string, list<int>>
     */
    private array $added = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $this->ensure('swim_courses', [['id' => 1, 'distance' => 25], ['id' => 2, 'distance' => 50]]);
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1, 'swim_course_id' => 2,
            'start_datetime' => '2026-11-14 08:00:00', 'end_datetime' => '2026-11-15 17:00:00',
            'registration_deadline' => '2026-10-24 23:59:00',
            'is_published' => 0, 'age_rule' => 'age_on_start_date',
        ]);
        $c->insert('content_translations', ['model' => 'Meets', 'foreign_key' => self::MEET, 'field' => 'name', 'locale' => 'en', 'content' => 'Riverbend Fall Open']);
        $c->insert('places', ['id' => self::PLACE, 'place_type_id' => 1]);
        $c->insert('content_translations', ['model' => 'Places', 'foreign_key' => self::PLACE, 'field' => 'name', 'locale' => 'en', 'content' => 'Riverbend Aquatic Centre']);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function tearDown(): void
    {
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->added as $table => $ids) {
            $c->deleteQuery($table)->where(['id IN' => $ids])->execute();
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    public function testANewMeetTakesEverythingTheFileSays(): void
    {
        $p = (new MeetDetailsFromFile())->proposal(MeetEventsFile::read(MeetEventsFileTest::EV3, 'events.ev3'));

        $this->assertSame('Riverbend Fall Open', $p['name']);
        $this->assertSame(['2026-11-14', '2026-11-15', '2026-10-31'], [$p['start']->format('Y-m-d'), $p['end']->format('Y-m-d'), $p['deadline']->format('Y-m-d')]);
        $this->assertSame('09:00', $p['startTime'], 'the first event of day 1');
        $this->assertSame([1, 'age_on_dec31'], [$p['courseId'], $p['ageRule']]);
        $this->assertSame(self::PLACE, $p['placeId'], 'the pool is one of the club’s places');
        $this->assertSame([50.0, null], [$p['swimmerFee'], $p['eventFee']]);
        $this->assertSame([3, 2], [$p['events'], $p['sessions']]);

        $fields = MeetDetailsFromFile::wizardFields($p, ['en', 'fr']);
        $this->assertSame('Riverbend Fall Open', $fields['_translations[fr][name]']);
        $this->assertSame('2026-11-14T09:00', $fields['start_datetime']);
        $this->assertSame('2026-10-31T23:59', $fields['registration_deadline']);
        $this->assertSame(['1', '1', '50.00'], [$fields['is_externally_hosted'], $fields['has_club_registration'], $fields['base_swimmer_fee']]);

        $rules = MeetDetailsFromFile::wizardRules($p);
        $this->assertSame([['all', 6], ['individual', 5], ['relay', 1]], array_map(fn($r) => [$r['event_category'], $r['max_allowed']], $rules));
        $this->assertSame(['max_events', 'meet'], [$rules[0]['rule_type'], $rules[0]['scope']]);
    }

    public function testTheRelayFeeIsKeptApartFromWhatASwimmerPays(): void
    {
        $file = MeetEventsFile::read(MeetEventsFileTest::EV3, 'events.ev3');
        $file['events'][2]['fee'] = 20.0;
        $details = new MeetDetailsFromFile();
        $meet = TableRegistry::getTableLocator()->get('Meets')->get(self::MEET);
        assert($meet instanceof Meet);

        $this->assertSame(['relay_fee'], $details->apply($meet, $details->proposal($file), ['relay_fee'], ['en']));

        $fee = TableRegistry::getTableLocator()->get('MeetFees')->find()->where(['meet_id' => self::MEET])->firstOrFail();
        $this->assertSame(['per_relay', 20.0], [$fee->get('fee_type'), (float)$fee->get('amount')]);
        $this->assertSame(0.0, (new MeetSignUp())->entryFee(self::MEET, 3, 0));
    }

    public function testAMeetThatExistsIsComparedFieldByField(): void
    {
        $details = new MeetDetailsFromFile();
        $p = $details->proposal(MeetEventsFile::read(MeetEventsFileTest::EV3, 'events.ev3'));

        $differences = $details->differences($this->meet(), $p);

        $this->assertSame(
            ['deadline', 'course', 'age_rule', 'place', 'swimmer_fee', 'max_all', 'max_individual', 'max_relay'],
            array_column($differences, 'field'),
            'the name and dates agree; the course, deadline and the rest do not',
        );
        $course = $differences[1];
        $this->assertSame('—', $differences[3]['current'], 'no place yet');
        $this->assertNotSame($course['current'], $course['proposed']);
    }

    public function testOnlyWhatWasChosenChanges(): void
    {
        $details = new MeetDetailsFromFile();
        $p = $details->proposal(MeetEventsFile::read(MeetEventsFileTest::EV3, 'events.ev3'));

        $changed = $details->apply($this->meet(), $p, ['course', 'age_rule', 'max_individual', 'swimmer_fee'], ['en']);

        $this->assertSame(['course', 'age_rule', 'swimmer_fee', 'max_individual'], $changed);
        $meet = $this->meet();
        $this->assertSame([1, 'age_on_dec31'], [$meet->swim_course_id, $meet->age_rule]);
        $this->assertSame('2026-10-24', $meet->registration_deadline?->format('Y-m-d'), 'the deadline was not chosen');
        $this->assertSame(
            ['deadline', 'place', 'max_all', 'max_relay'],
            array_column($details->differences($meet, $p), 'field'),
            'what was applied agrees now; the rest is still offered',
        );
        $rule = TableRegistry::getTableLocator()->get('MeetRuleGroups')->find()->where(['meet_id' => self::MEET])->firstOrFail();
        $this->assertSame(['max_events', 'meet', 'individual', 5], [$rule->get('rule_type'), $rule->get('scope'), $rule->get('event_category'), $rule->get('max_allowed')]);

        // Applying again corrects the same rule and fee rather than adding more.
        $details->apply($meet, $p, ['max_individual', 'swimmer_fee'], ['en']);
        $this->assertSame(1, TableRegistry::getTableLocator()->get('MeetRuleGroups')->find()->where(['meet_id' => self::MEET])->count());
        $this->assertSame(1, TableRegistry::getTableLocator()->get('MeetFees')->find()->where(['meet_id' => self::MEET])->count());
    }

    public function testANameIsChangedInEveryLanguage(): void
    {
        $details = new MeetDetailsFromFile();
        $p = $details->proposal(MeetEventsFile::read(MeetEventsFileTest::EV3, 'events.ev3'));
        $p['name'] = 'Riverbend Fall Open 2026';

        $details->apply($this->meet(), $p, ['name'], ['en', 'fr']);

        $names = ConnectionManager::get('test')->selectQuery(['locale', 'content'], 'content_translations')
            ->where(['model' => 'Meets', 'foreign_key' => self::MEET, 'field' => 'name'])
            ->orderBy(['locale' => 'ASC'])->execute()->fetchAll('num');
        $this->assertSame([['en', 'Riverbend Fall Open 2026'], ['fr', 'Riverbend Fall Open 2026']], $names);
    }

    private function meet(): Meet
    {
        $meet = TableRegistry::getTableLocator()->get('Meets')->get(self::MEET);
        assert($meet instanceof Meet);

        return $meet;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function ensure(string $table, array $rows): void
    {
        $c = ConnectionManager::get('test');
        foreach ($rows as $row) {
            if (!$c->selectQuery('id', $table)->where(['id' => $row['id']])->execute()->fetch()) {
                $c->insert($table, $row);
                $this->added[$table][] = (int)$row['id'];
            }
        }
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->deleteQuery('meet_rule_groups')->where(['meet_id' => self::MEET])->execute();
        $c->deleteQuery('meet_fees')->where(['meet_id' => self::MEET])->execute();
        $c->deleteQuery('meets')->where(['id' => self::MEET])->execute();
        $c->deleteQuery('places')->where(['id' => self::PLACE])->execute();
        $c->deleteQuery('content_translations')->where(['model IN' => ['Meets', 'Places'], 'foreign_key IN' => [self::MEET, self::PLACE]])->execute();
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
