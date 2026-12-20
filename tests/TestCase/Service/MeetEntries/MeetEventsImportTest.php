<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\MeetEntries;

use App\Lib\Hytek\MeetEventsFile;
use App\Model\Entity\Meet;
use App\Service\MeetEntries\MeetEventsImport;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Lib\Hytek\MeetEventsFileTest;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * The host's events become this meet's events: under the host's numbers, in the host's sessions,
 * and without taking away anything members have entered.
 */
class MeetEventsImportTest extends AppTestCase
{
    private const MEET = 97801;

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
        $this->ensure('swim_genders', [
            ['id' => 1, 'applies_to_individuals' => 1, 'applies_to_events' => 1],
            ['id' => 2, 'applies_to_individuals' => 1, 'applies_to_events' => 1],
            ['id' => 3, 'applies_to_individuals' => 0, 'applies_to_events' => 1],
        ]);
        $this->ensure('swim_strokes', [
            ['id' => 1, 'code' => 'FR'], ['id' => 2, 'code' => 'BK'], ['id' => 3, 'code' => 'BR'],
            ['id' => 4, 'code' => 'FL'], ['id' => 5, 'code' => 'IM'], ['id' => 6, 'code' => 'MR'],
        ]);
        $this->ensure('swim_courses', [['id' => 1, 'distance' => 25], ['id' => 2, 'distance' => 50]]);
        $this->ensure('swim_event_types', [['id' => 1]]);
        $this->ensure('swim_relay_sizes', [['id' => 1, 'team_size' => 4]]);
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1,
            'start_datetime' => '2026-11-14 08:00:00', 'end_datetime' => '2026-11-15 17:00:00',
            'is_published' => 0, 'age_rule' => 'age_on_start_date',
        ]);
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

    public function testTheEventsArriveInTheirSessionsUnderTheHostsNumbers(): void
    {
        $result = $this->import();

        $this->assertSame(3, $result['added']);
        $this->assertSame(2, $result['sessionsCreated']);
        $events = $this->events();
        $this->assertSame([1, 2, 3], array_keys($events));
        $this->assertSame([25, 29], [$events[2]['age_min'], $events[2]['age_max']]);
        $this->assertNull($events[1]['age_min'], 'an open event has no limits');
        $this->assertNotSame($events[1]['meet_session_id'], $events[3]['meet_session_id'], 'the relay is in session 2');

        $session2 = TableRegistry::getTableLocator()->get('MeetSessions')->get($events[3]['meet_session_id']);
        $this->assertSame('2026-11-15', $session2->get('date')->format('Y-m-d'), 'day 2 of the meet');
        $this->assertSame('13:30', $session2->get('start_time')->format('H:i'));

        $meet = TableRegistry::getTableLocator()->get('Meets')->get(self::MEET);
        $this->assertSame('age_on_start_date', $meet->get('age_rule'), 'the meet’s own details are a person’s choice (MeetDetailsFromFile)');
    }

    /**
     * The sessions it makes are in the file's course. They were not: the session entity did not
     * accept `swim_course_id`, so every one was saved in the column's default, short course.
     */
    public function testTheSessionsItMakesAreInTheFilesCourse(): void
    {
        $longCourse = str_replace(['AM;S;', 'PM;S;'], ['AM;L;', 'PM;L;'], MeetEventsFileTest::EV3);
        $this->assertNotSame(MeetEventsFileTest::EV3, $longCourse, 'the fixture should have changed course');
        (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read($longCourse, 'x.ev3'));

        $courses = TableRegistry::getTableLocator()->get('MeetSessions')->find()
            ->where(['MeetSessions.meet_id' => self::MEET])
            ->all()
            ->extract('swim_course_id')
            ->toList();
        $long = (int)TableRegistry::getTableLocator()->get('SwimCourses')->find()
            ->where(['distance' => 50])->firstOrFail()->get('id');
        $this->assertSame([$long, $long], $courses);
    }

    public function testReadingItAgainChangesNothing(): void
    {
        $this->import();
        $again = $this->import();

        $this->assertSame([0, 0, 3, 0], [$again['added'], $again['updated'], $again['unchanged'], $again['sessionsCreated']]);
    }

    public function testAnEventMembersEnteredIsNotTurnedIntoAnotherOne(): void
    {
        $this->import();
        $events = $this->events();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => 'x-9c78', 'meet_session_event_id' => $events[1]['id'], 'seed_time' => 16000]);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');

        // The host renumbers: event 1 is now a 400 free.
        $changed = str_replace('1;1;F;1;I;X;0;109;200;A;', '1;1;F;1;I;X;0;109;400;A;', MeetEventsFileTest::EV3);
        $result = (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read($changed, 'x.ev3'));

        $this->assertSame(['1'], $result['conflicts']);
        $this->assertSame($events[1]['swim_event_id'], $this->events()[1]['swim_event_id']);
    }

    public function testAnEventTheFileDoesNotHaveIsLeftAndReported(): void
    {
        $this->import();
        $withoutTwo = preg_replace('/^2;2;.*\R/m', '', MeetEventsFileTest::EV3);
        $result = (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read((string)$withoutTwo, 'x.ev3'));

        $this->assertSame(['2'], $result['notInFile']);
        $this->assertArrayHasKey(2, $this->events());
    }

    public function testEachAgeGroupBecomesItsOwnEvent(): void
    {
        $file = MeetEventsFile::read(MeetEventsFileTest::EV3_AGE_GROUPS, 'x.ev3');
        $result = (new MeetEventsImport($this->meet()))->apply($file);

        $this->assertSame(5, $result['added'], '1A, 1B and 1C are three events, not one overwritten twice');
        $c = ConnectionManager::get('test');
        $rows = $c->selectQuery(['mse.event_number', 'mse.event_letter', 'mse.age_min', 'mse.age_max'])
            ->from(['mse' => 'meet_session_events'])
            ->innerJoin(['ms' => 'meet_sessions'], ['ms.id = mse.meet_session_id'])
            ->where(['ms.meet_id' => self::MEET])
            ->orderBy(['mse.event_number' => 'ASC', 'mse.event_letter' => 'ASC'])
            ->execute()->fetchAll('assoc');
        $this->assertSame(
            ['1A:0-8', '1B:0-8', '1C:9-10', '2:11-', '101U:280-'],
            array_map(fn($r) => $r['event_number'] . $r['event_letter'] . ':' . (int)$r['age_min'] . '-' . $r['age_max'], $rows),
        );

        $again = (new MeetEventsImport($this->meet()))->apply($file);
        $this->assertSame([0, 0, 5], [$again['added'], $again['updated'], $again['unchanged']], 'reading it again finds each group by its letter');
    }

    /** A gap nobody was told of: the event was counted nowhere. */
    public function testAnEventThatCannotBeSavedIsSaid(): void
    {
        $file = MeetEventsFile::read(MeetEventsFileTest::EV3, 'x.ev3');
        $file['events'][0]['letter'] = 'ab';

        $result = (new MeetEventsImport($this->meet()))->apply($file);

        $this->assertSame([2, ['1ab']], [$result['added'], $result['skipped']]);
    }

    /** No session could be made: a message, not a crash. */
    public function testEventsWithNoSessionToGoInAreSaid(): void
    {
        $file = MeetEventsFile::read(MeetEventsFileTest::EV3, 'x.ev3');
        foreach ($file['events'] as &$event) {
            $event['time'] = '25:99';
        }
        unset($event);

        $result = (new MeetEventsImport($this->meet()))->apply($file);

        $this->assertSame([0, ['1', '2', '3']], [$result['added'], $result['skipped']]);
    }

    public function testAnImportThatFailsLeavesNothing(): void
    {
        $file = MeetEventsFile::read(MeetEventsFileTest::EV3, 'x.ev3');
        $file['events'][2]['distance'] = 99_999_999_999;

        try {
            (new MeetEventsImport($this->meet()))->apply($file);
            $this->fail('no such distance');
        } catch (Throwable) {
            $this->assertSame([], $this->events());
            $this->assertSame(0, TableRegistry::getTableLocator()->get('MeetSessions')->find()->where(['meet_id' => self::MEET])->count());
        }
    }

    /** Yards are no pool this site has, so the sessions are set to another one: somebody has to be told. */
    public function testAFileInYardsIsSaid(): void
    {
        $yards = str_replace(['AM;S;', 'PM;S;'], ['AM;Y;', 'PM;Y;'], MeetEventsFileTest::EV3);
        $file = MeetEventsFile::read($yards, 'x.ev3');

        $summary = MeetEventsImport::summary($file, (new MeetEventsImport($this->meet()))->apply($file));

        $this->assertStringContainsString('pool length', implode(' ', $summary['warnings']));
    }

    /** A file a day, each with a session 1: the second day's events went into the first day's session. */
    public function testASecondDaysFileMakesItsOwnSessions(): void
    {
        $this->import();
        $dayTwo = strtok(MeetEventsFileTest::EV3, "\r\n") . "\r\n"
            . "4;4;F;1;I;X;0;109;100;A;0;;;N;0;;;;;;;1;1;2;09:00AM;S;6;5;2;0*>\r\n";
        $result = (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read($dayTwo, 'two.ev3'));

        $this->assertSame([1, 1, []], [$result['added'], $result['sessionsCreated'], $result['notInFile']]);
        $sessions = TableRegistry::getTableLocator()->get('MeetSessions');
        $session = $sessions->get($this->events()[4]['meet_session_id']);
        $this->assertSame('2026-11-15 09:00', $session->get('date')->format('Y-m-d') . ' ' . $session->get('start_time')->format('H:i'));
        $this->assertSame(3, $sessions->find()->where(['MeetSessions.meet_id' => self::MEET])->count());
    }

    /** Set up by hand at 8:30, the file's 9:00 session is the same one; the next day's is not. */
    public function testASessionSetUpByHandIsTheFilesWhenItIsNearItsTime(): void
    {
        ConnectionManager::get('test')->insert('meet_sessions', ['meet_id' => self::MEET, 'date' => '2026-11-14', 'start_time' => '08:30:00', 'swim_course_id' => 1]);

        $result = $this->import();

        $this->assertSame(1, $result['sessionsCreated']);
        $this->assertSame([], $result['limitsToSet'], 'the meet’s limit is already as tight as the session’s');
    }

    /** The host moved the session: its events say which one it is. */
    public function testASessionTheHostMovedIsStillTheSame(): void
    {
        $this->import();
        $moved = str_replace('01:30PM', '07:00PM', MeetEventsFileTest::EV3);
        $result = (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read($moved, 'x.ev3'));

        $this->assertSame([0, 3], [$result['sessionsCreated'], $result['unchanged']]);
    }

    public function testTheHostsLimitInASessionIsItsRule(): void
    {
        $four = str_replace(';S;6;5;2;', ';S;4;3;2;', MeetEventsFileTest::EV3);
        (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read($four, 'x.ev3'));

        $rules = TableRegistry::getTableLocator()->get('MeetRuleGroups')->find()
            ->where(['meet_id' => self::MEET])->orderBy(['id' => 'ASC'])->all()->toList();
        $first = (int)$this->events()[1]['meet_session_id'];
        $this->assertSame(
            [['session', $first, 'all', 4], ['session', $first, 'individual', 3]],
            array_map(fn($r) => [$r->get('scope'), $r->get('session_id'), $r->get('event_category'), $r->get('max_allowed')], array_slice($rules, 0, 2)),
        );
        $this->assertCount(4, $rules, 'two sessions; the relay limit says no more than the meet’s own');

        (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read($four, 'x.ev3'));
        $this->assertSame(4, TableRegistry::getTableLocator()->get('MeetRuleGroups')->find()->where(['meet_id' => self::MEET])->count());
    }

    /** A limit is the club's to set on a session it made itself: it is said, not added. */
    public function testALimitMissingFromASessionAlreadyThereIsSaid(): void
    {
        ConnectionManager::get('test')->insert('meet_sessions', ['meet_id' => self::MEET, 'date' => '2026-11-14', 'start_time' => '09:00:00', 'swim_course_id' => 1]);
        $file = MeetEventsFile::read(str_replace(';S;6;5;2;', ';S;4;3;2;', MeetEventsFileTest::EV3), 'x.ev3');
        $result = (new MeetEventsImport($this->meet()))->apply($file);

        $this->assertSame([1], $result['limitsToSet']);
        $this->assertStringContainsString('in one session', implode(' ', MeetEventsImport::summary($file, $result)['warnings']));
    }

    public function testEventsAreInTheOrderTheyAreSwum(): void
    {
        $turned = (string)preg_replace(
            ['/^(1;1;F.*);1;1;1;09:00AM/m', '/^(2;2;F.*);1;2;1;09:00AM/m'],
            ['$1;1;2;1;09:00AM', '$1;1;1;1;09:00AM'],
            MeetEventsFileTest::EV3,
        );
        (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read($turned, 'x.ev3'));

        $numbers = TableRegistry::getTableLocator()->get('MeetSessionEvents')->find()
            ->where(['meet_session_id' => $this->events()[1]['meet_session_id']])
            ->orderBy(['display_order' => 'ASC'])->all()->extract('event_number')->toList();
        $this->assertSame([2, 1], $numbers);
    }

    /** Heats and a final under one number are one event to enter. */
    public function testHeatsAndAFinalAreOneEvent(): void
    {
        $both = MeetEventsFileTest::EV3 . "1;1;P;2;I;X;0;109;200;A;0;;;N;0;;;;;;;2;2;2;01:30PM;S;6;5;2;0*>\r\n";

        $this->assertSame(3, (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read($both, 'x.ev3'))['added']);
    }

    /** What the meet has no field for is said: it was read past in silence. */
    public function testWhatTheHostAsksIsSaid(): void
    {
        $file = MeetEventsFile::read(MeetEventsFileTest::EV3 . "4;4;F;1;I;X;0;109;0;F;6;;;N;0;;;;;;;2;2;2;01:30PM;S;6;5;2;0*>\r\n", 'x.ev3');
        $file['meet'] = ['teamFee' => 24.0, 'facilityFee' => 23.0, 'refusesNoTime' => true, 'timesSince' => new Date('2025-11-14')] + $file['meet'];
        $file['events'][0]['fee'] = 5.0;
        $file['events'][0]['qualifying'] = true;
        $file['events'][2]['fee'] = 20.0;

        $said = implode("\n", MeetEventsImport::summary($file, (new MeetEventsImport($this->meet()))->apply($file))['warnings']);

        foreach (['diving, so this meet does not have them: 4.', '24.00 per team,', '23.00 per team for the facility', '20.00 per relay', 'not the same for every individual event', 'no time', 'Nov 14, 2025', 'qualifying times for these events, and this site does not check them: 1.'] as $part) {
            $this->assertStringContainsString($part, $said);
        }
        $plain = MeetEventsFile::read(MeetEventsFileTest::EV3, 'x.ev3');
        $again = (new MeetEventsImport($this->meet()))->apply($plain);
        $this->assertSame([], MeetEventsImport::summary($plain, $again)['warnings'], 'a plain file asks nothing');
    }

    /** @return array<string, mixed> */
    private function import(): array
    {
        return (new MeetEventsImport($this->meet()))->apply(MeetEventsFile::read(MeetEventsFileTest::EV3, 'x.ev3'));
    }

    private function meet(): Meet
    {
        $meet = TableRegistry::getTableLocator()->get('Meets')->get(self::MEET);
        assert($meet instanceof Meet);

        return $meet;
    }

    /** @return array<int, array<string, mixed>> */
    private function events(): array
    {
        $c = ConnectionManager::get('test');
        $rows = $c->selectQuery(['mse.id', 'mse.event_number', 'mse.meet_session_id', 'mse.swim_event_id', 'mse.age_min', 'mse.age_max'])
            ->from(['mse' => 'meet_session_events'])
            ->innerJoin(['ms' => 'meet_sessions'], ['ms.id = mse.meet_session_id'])
            ->where(['ms.meet_id' => self::MEET])
            ->orderBy(['mse.event_number' => 'ASC'])
            ->execute()->fetchAll('assoc');
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['event_number']] = $row;
        }

        return $out;
    }

    /** @param list<array<string, mixed>> $rows */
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
        $sessionIds = array_column($c->selectQuery('id', 'meet_sessions')->where(['meet_id' => self::MEET])->execute()->fetchAll('num'), 0);
        if ($sessionIds) {
            $eventIds = array_column($c->selectQuery('id', 'meet_session_events')->where(['meet_session_id IN' => $sessionIds])->execute()->fetchAll('num'), 0);
            if ($eventIds) {
                $c->deleteQuery('meet_registration_events')->where(['meet_session_event_id IN' => $eventIds])->execute();
            }
            $c->deleteQuery('meet_session_events')->where(['meet_session_id IN' => $sessionIds])->execute();
            $c->deleteQuery('meet_sessions')->where(['id IN' => $sessionIds])->execute();
        }
        $c->deleteQuery('meet_rule_groups')->where(['meet_id' => self::MEET])->execute();
        $c->deleteQuery('meets')->where(['id' => self::MEET])->execute();
        // Swim events and definitions the import made are left for the next test to find: they are
        // what any meet would share, and the suite's own lookups.
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
