<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Lib\SwimmerStats;
use App\Model\Table\SwimTimeEntriesTable;
use App\Service\PracticeAccess;
use App\Service\PracticeTimeComparison;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\QueryLogTrait;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\I18n\Time;
use Cake\ORM\Entity;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Times swum at a practice: the stopwatch, entering them by hand, and what they are set beside.
 *
 * Who may do what is the point of most of this. Members time each other with the stopwatch, during
 * the practice, and can neither type a time in nor delete one; coaches, executives and administrators
 * can do all three, and typing in has no closing time. A time a coach records for somebody not yet
 * marked present marks them present; a member's does not, because taking attendance is not theirs.
 *
 * And practice times are not official: they are compared with personal bests and records, and are
 * never one.
 */
class PracticeTimesTest extends AppTestCase
{
    use IntegrationTestTrait;
    use QueryLogTrait;

    private const SEASON = 9931;
    private const POOL_25 = 9931;
    private const POOL_50 = 9932;
    /** Happening now, in a 50 m pool. */
    private const NOW = 9931;
    /** Yesterday, in a 25 m pool. */
    private const PAST = 9932;
    /** Tomorrow. */
    private const LATER = 9933;
    private const TYPE = 9931;
    private const STROKE = 9931;
    private const DEF_50 = 9931;
    private const DEF_25 = 9932;
    private const AGE_GROUP = 9931;
    private const OLDER_GROUP = 9932;
    private const SC = 9931;
    private const LC = 9932;
    private const MALE = 9931;
    private const FEMALE = 9932;
    private const MEET = 9931;
    private const RECORD_SET = 9931;

    private const COACH = '9b931000-0000-4000-8000-000000000001';
    private const MEMBER = '9b931000-0000-4000-8000-000000000002';
    private const SWIMMER = '9b931000-0000-4000-8000-000000000003';
    private const OUTSIDER = '9b931000-0000-4000-8000-000000000004';

    private const MEMBERSHIP = [
        '9b931000-0000-4000-8000-000000000002' => '9b931000-0000-4000-8000-0000000000a2',
        '9b931000-0000-4000-8000-000000000003' => '9b931000-0000-4000-8000-0000000000a3',
    ];

    /**
     * @var array<int, int> swim_events.id by gender
     */
    private array $events50 = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $tz = TableRegistry::getTableLocator()->get('SiteSettings')->timezone();
        $today = new DateTimeImmutable('now', $tz);

        // Any row at all: an empty site_settings sends every page to the setup wizard.
        $conn->insert('site_settings', ['setting_key' => 'practice_times_test', 'setting_value' => '1']);

        $conn->insert('swim_courses', ['id' => self::SC, 'distance' => 25]);
        $conn->insert('swim_courses', ['id' => self::LC, 'distance' => 50]);
        foreach ([self::MALE => 'M', self::FEMALE => 'F'] as $id => $letter) {
            $conn->insert('swim_genders', ['id' => $id, 'applies_to_individuals' => 1, 'applies_to_events' => 1]);
            $conn->insert('content_translations', [
                'model' => 'SwimGenders', 'foreign_key' => $id, 'field' => 'acronym', 'locale' => 'en', 'content' => $letter,
            ]);
        }
        $conn->insert('swim_age_groups', ['id' => self::AGE_GROUP, 'min_age' => 18, 'max_age' => 120]);
        $conn->insert('swim_event_types', ['id' => self::TYPE]);
        $conn->insert('swim_strokes', ['id' => self::STROKE, 'code' => 'FR']);
        $conn->insert('swim_event_definitions', [
            'id' => self::DEF_50, 'swim_event_type_id' => self::TYPE, 'swim_stroke_id' => self::STROKE,
            'distance' => 50, 'is_custom_distance' => 0, 'is_relay' => 0,
        ]);
        $conn->insert('swim_event_definitions', [
            'id' => self::DEF_25, 'swim_event_type_id' => self::TYPE, 'swim_stroke_id' => self::STROKE,
            'distance' => 25, 'is_custom_distance' => 0, 'is_relay' => 0, 'max_course_length' => 25,
        ]);
        $eventId = 9931;
        foreach ([self::DEF_50, self::DEF_25] as $def) {
            foreach ([self::MALE, self::FEMALE] as $gender) {
                $conn->insert('swim_events', ['id' => $eventId, 'swim_event_definition_id' => $def, 'swim_gender_id' => $gender]);
                if ($def === self::DEF_50) {
                    $this->events50[$gender] = $eventId;
                }
                $eventId++;
            }
        }

        $conn->insert('places', ['id' => self::POOL_25, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0, 'pool_length' => 25]);
        $conn->insert('places', ['id' => self::POOL_50, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0, 'pool_length' => 50]);
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => $today->modify('-60 days')->format('Y-m-d'),
            'end_date' => $today->modify('+60 days')->format('Y-m-d'),
        ]);
        $practice = fn(int $id, int $place, DateTimeImmutable $day, string $start, string $end) => $conn->insert('season_practices', [
            'id' => $id, 'season_id' => self::SEASON, 'place_id' => $place, 'date' => $day->format('Y-m-d'),
            'start_time' => $start, 'end_time' => $end, 'lanes' => '[1,2,3]',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $practice(self::NOW, self::POOL_50, $today, '00:00:00', '23:59:00');
        $practice(self::PAST, self::POOL_25, $today->modify('-1 day'), '07:00:00', '08:00:00');
        $practice(self::LATER, self::POOL_25, $today->modify('+1 day'), '07:00:00', '08:00:00');

        $people = [
            self::COACH => ['coach', self::MALE],
            self::MEMBER => ['member', self::FEMALE],
            self::SWIMMER => ['swimmer', self::MALE],
            self::OUTSIDER => ['outsider', self::MALE],
        ];
        foreach ($people as $id => [$name, $gender]) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'pt-' . $name, 'email' => 'pt-' . $name . '@example.invalid',
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
                'first_name' => ucfirst($name), 'last_name' => 'Practice', 'swim_gender_id' => $gender,
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $conn->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON, 'fee_type' => 'none']);
        foreach (self::MEMBERSHIP as $user => $membership) {
            $conn->insert('season_memberships', [
                'id' => $membership, 'user_id' => $user, 'season_id' => self::SEASON, 'is_admin_created' => 1, 'is_complete' => 1,
                'wizard_step' => 0, 'is_cancelled' => 0, 'swim_age_group_id' => self::AGE_GROUP,
                'created' => '2026-01-01 00:00:00',
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    // ── The stopwatch ─────────────────────────────────────────────────────────

    /** A member times a fellow swimmer: they can find them, save the time, and mark nobody present. */
    #[WithoutErrorHandler]
    public function testAMemberTimesAFellowSwimmer(): void
    {
        $this->as(self::MEMBER);
        $this->get('/season-practices/member-search/' . self::NOW . '?q=swimmer');
        $this->assertResponseOk('the stopwatch save form searches for the swimmer it timed');
        $this->assertResponseContains(self::SWIMMER);

        $this->as(self::MEMBER);
        $this->post('/season-practices/save-time-entry/' . self::NOW, [
            'user_id' => self::SWIMMER, 'stroke_code' => 'FR', 'distance' => 50,
            'swim_course_id' => self::SC, 'total_time' => 3125, 'variation' => 'kick', 'note' => 'from a push',
            'lane' => 2,
        ]);
        $this->assertResponseOk();

        $entry = $this->entries(self::NOW)[0];
        $this->assertSame(3125, (int)$entry['time']);
        $this->assertSame(self::SC, (int)$entry['swim_course_id'], 'short course asked for, in a 50 m pool');
        $this->assertSame('kick', $entry['sub_event_name']);
        $this->assertSame('from a push', $entry['notes']);
        $this->assertSame(0, (int)$entry['counts_for_club_records']);
        $this->assertSame([], $this->present(self::NOW), 'a member does not take attendance');
    }

    /** A coach's stopwatch time for somebody not marked present marks them present, in the lane given. */
    #[WithoutErrorHandler]
    public function testACoachsTimeMarksTheSwimmerPresent(): void
    {
        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entry/' . self::NOW, [
            'user_id' => self::SWIMMER, 'stroke_code' => 'FR', 'distance' => 50, 'total_time' => 3125, 'lane' => 2,
        ]);
        $this->assertResponseOk();
        $this->assertSame([self::MEMBERSHIP[self::SWIMMER] => 2], $this->present(self::NOW));
        $this->assertSame(self::LC, (int)$this->entries(self::NOW)[0]['swim_course_id'], 'a 50 m pool, nothing asked: long course');
    }

    /** The stopwatch closes with the practice, for coaches too: after it, a time is typed in. */
    #[WithoutErrorHandler]
    public function testTheStopwatchIsForDuringThePractice(): void
    {
        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entry/' . self::PAST, [
            'user_id' => self::SWIMMER, 'stroke_code' => 'FR', 'distance' => 50, 'total_time' => 3125,
        ]);
        $this->assertResponseCode(403);
    }

    // ── Entering times by hand ────────────────────────────────────────────────

    /**
     * After the practice, a coach types in a set: blank rows skipped, a swimmer added by hand marked
     * present, the course taken from a 25 m pool whatever was asked.
     */
    #[WithoutErrorHandler]
    public function testACoachEntersASetAfterThePractice(): void
    {
        $this->markPresent(self::PAST, self::MEMBER, 1);

        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50, 'swim_course_id' => self::LC, 'variation' => '', 'note' => '',
            'rows' => [
                3 => ['user_id' => self::MEMBER, 'time' => '34,5'],
                7 => ['user_id' => self::SWIMMER, 'time' => '1:01.07', 'lane' => 3],
                9 => ['user_id' => self::OUTSIDER, 'time' => ''],
            ],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('"saved":2');

        $times = array_column($this->entries(self::PAST), 'time', 'user_id');
        $this->assertSame(['3450', '6107'], [(string)$times[self::MEMBER], (string)$times[self::SWIMMER]]);
        $this->assertSame([self::SC], array_values(array_unique(array_map('intval', array_column($this->entries(self::PAST), 'swim_course_id')))));
        $this->assertSame(
            [self::MEMBERSHIP[self::MEMBER] => 1, self::MEMBERSHIP[self::SWIMMER] => 3],
            $this->present(self::PAST),
            'the swimmer added by hand is marked present in lane 3; the one already there keeps lane 1',
        );
    }

    /**
     * The answer was lost, so the coach presses Save again. The times are there already; one changed
     * in between is a time of its own, and so is the same time in the next set.
     */
    #[WithoutErrorHandler]
    public function testPressingSaveAgainDoesNotWriteTheTimesTwice(): void
    {
        $this->markPresent(self::PAST, self::MEMBER, 1);
        $this->markPresent(self::PAST, self::SWIMMER, 1);
        $save = function (string $key, string $second): void {
            $this->as(self::COACH);
            $this->post('/season-practices/save-time-entries/' . self::PAST, [
                'stroke_code' => 'FR', 'distance' => 50, 'save_key' => $key,
                'rows' => [
                    ['user_id' => self::MEMBER, 'time' => '34.50'],
                    ['user_id' => self::SWIMMER, 'time' => $second],
                ],
            ]);
            $this->assertResponseOk();
            $this->assertResponseContains('"saved":2');
        };

        $save('first-set', '45.00');
        $save('first-set', '45.00');
        $this->assertCount(2, $this->entries(self::PAST));

        $save('first-set', '46.00');
        $this->assertCount(3, $this->entries(self::PAST));

        $save('second-set', '46.00');
        $this->assertCount(5, $this->entries(self::PAST));
    }

    /** Another coach ticks the swimmer present in the same moment: the times are saved all the same. */
    #[WithoutErrorHandler]
    public function testTimesAreKeptWhenTheSwimmerIsMarkedPresentMeanwhile(): void
    {
        $attendance = TableRegistry::getTableLocator()->get('SeasonPracticesSeasonMemberships');
        $config = ConnectionManager::getConfig('test');
        unset($config['url'], $config['name']);
        $other = new Connection($config);
        // A lock the recorder holds on the practice would keep this waiting if it took the parent row.
        $other->execute('SET SESSION FOREIGN_KEY_CHECKS=0');
        $attendance->getEventManager()->on('Model.beforeSave', ['priority' => 99], function () use ($other): void {
            $other->insert('season_practices_season_memberships', [
                'season_practice_id' => self::PAST, 'season_membership_id' => self::MEMBERSHIP[self::SWIMMER],
                'lane' => 2,
            ]);
        });

        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50,
            'rows' => [['user_id' => self::SWIMMER, 'time' => '45.00', 'lane' => 3]],
        ]);

        $this->assertResponseOk();
        $this->assertCount(1, $this->entries(self::PAST));
        $this->assertSame([self::MEMBERSHIP[self::SWIMMER] => 2], $this->present(self::PAST));
    }

    /** One bad row saves nothing, and says which row. */
    #[WithoutErrorHandler]
    public function testOneBadRowSavesNothing(): void
    {
        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50,
            'rows' => [
                1 => ['user_id' => self::MEMBER, 'time' => '34.50'],
                2 => ['user_id' => self::SWIMMER, 'time' => '1:75.00'],
                5 => ['user_id' => self::OUTSIDER, 'time' => '40.00'],
            ],
        ]);
        $this->assertResponseCode(422);
        $body = json_decode((string)$this->_getBodyAsString(), true);
        $this->assertSame([2, 5], array_column($body['errors'], 'row'));
        $this->assertStringContainsString('Not a time', $body['errors'][0]['message']);
        $this->assertStringContainsString('Not registered for this season', $body['errors'][1]['message']);
        $this->assertSame([], $this->entries(self::PAST));
        $this->assertSame([], $this->present(self::PAST));
    }

    /** A 25 m race has no long-course version. */
    #[WithoutErrorHandler]
    public function testATwentyFiveIsNotSwumLongCourse(): void
    {
        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::NOW, [
            'stroke_code' => 'FR', 'distance' => 25, 'swim_course_id' => self::LC,
            'rows' => [['user_id' => self::MEMBER, 'time' => '15.00']],
        ]);
        $this->assertResponseCode(422);
        $this->assertResponseContains('cannot be swum long course');
    }

    /** Typing times in opens when the practice starts, and is not for members. */
    #[WithoutErrorHandler]
    public function testWhoMayEnterTimesAndWhen(): void
    {
        $post = fn(int $practice) => $this->post('/season-practices/save-time-entries/' . $practice, [
            'stroke_code' => 'FR', 'distance' => 50, 'rows' => [['user_id' => self::MEMBER, 'time' => '34.50']],
        ]);

        $this->as(self::COACH);
        $post(self::LATER);
        $this->assertResponseCode(403, 'not before the practice starts');

        $this->as(self::MEMBER);
        $post(self::NOW);
        $this->assertResponseCode(403, 'members time with the stopwatch only');

        $this->as(self::MEMBER);
        $this->get('/season-practices/present-swimmers/' . self::NOW);
        $this->assertResponseCode(403);
    }

    /** Correcting and deleting: coaches, at any time; members, never. */
    #[WithoutErrorHandler]
    public function testCorrectingAndDeleting(): void
    {
        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50, 'rows' => [['user_id' => self::MEMBER, 'time' => '34.50']],
        ]);
        $id = (int)$this->entries(self::PAST)[0]['id'];

        $this->as(self::MEMBER);
        $this->post('/season-practices/update-time-entry/' . self::PAST, ['entry_id' => $id, 'time' => '30.00']);
        $this->assertResponseCode(403);
        $this->as(self::MEMBER);
        $this->post('/season-practices/delete-time-entry/' . self::NOW, ['entry_id' => $id]);
        $this->assertResponseCode(403, 'not even during a practice, with the stopwatch open');

        $this->as(self::COACH);
        $this->post('/season-practices/update-time-entry/' . self::PAST, [
            'entry_id' => $id, 'time' => '33.9', 'variation' => 'pull', 'note' => 'paddles',
        ]);
        $this->assertResponseOk();
        $entry = $this->entries(self::PAST)[0];
        $this->assertSame([3390, 'pull', 'paddles'], [(int)$entry['time'], $entry['sub_event_name'], $entry['notes']]);

        $this->as(self::COACH);
        $this->post('/season-practices/delete-time-entry/' . self::PAST, ['entry_id' => $id]);
        $this->assertResponseOk();
        $this->assertSame([], $this->entries(self::PAST));
    }

    // ── What a practice time is set beside ────────────────────────────────────

    /**
     * Beside the personal best from a meet, for the same event and course — and never one itself,
     * nor a club record, however fast.
     */
    #[WithoutErrorHandler]
    public function testAPracticeTimeIsComparedAndNeverOfficial(): void
    {
        $this->meetResult(self::SWIMMER, 3300, self::SC);
        // The governing body's record for his age band on the day — and one for another band, and
        // one long course, neither of which is his.
        $conn = ConnectionManager::get('test');
        $conn->insert('swim_record_sets', [
            'id' => self::RECORD_SET, 'service_identifier' => 'mso', 'region_id' => 'Z',
            'region_name' => 'Testland', 'gender' => 'M',
        ]);
        $age = (int)(new DateTimeImmutable('1990-01-01'))->diff(new DateTimeImmutable('-1 day'))->y;
        foreach ([[$age, $age, 'SCM', 2500], [$age + 10, $age + 10, 'SCM', 100], [$age, $age, 'LCM', 100]] as [$min, $max, $course, $cs]) {
            $conn->insert('swim_records', [
                'record_set_id' => self::RECORD_SET, 'is_current' => 1, 'min_age' => $min, 'max_age' => $max,
                'distance' => 50, 'stroke' => 'Free', 'course' => $course, 'holder_name' => 'Fast Person',
                'time' => $cs,
            ]);
        }

        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50, 'rows' => [['user_id' => self::SWIMMER, 'time' => '31.00']],
        ]);
        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50, 'variation' => 'fins',
            'rows' => [['user_id' => self::SWIMMER, 'time' => '25.00']],
        ]);

        $this->as(self::MEMBER);
        $this->get('/season-practices/practice-times-data/' . self::PAST);
        $this->assertResponseOk();
        $data = json_decode((string)$this->_getBodyAsString(), true);
        $this->assertSame(['edit' => false, 'delete' => false], $data['can'], 'a member is offered neither');

        [$plain] = array_values(array_filter($data['entries'], fn($e) => $e['variation'] === null));
        [$fins] = array_values(array_filter($data['entries'], fn($e) => $e['variation'] === 'fins'));
        $this->assertSame(['time' => 3300, 'date' => '2026-01-10', 'difference' => -200], $plain['personal_best']);
        $this->assertSame(3300, $plain['club_record']['time']);
        $this->assertSame(
            [['region' => 'Testland', 'time' => 2500, 'holder' => 'Fast Person', 'difference' => 600]],
            $plain['records'],
            'the record for his age band, short course, in centiseconds',
        );
        $this->assertFalse($fins['comparable'], 'a time with fins is not a 50 free');
        $this->assertNull($fins['personal_best']);

        $best = SwimmerStats::loadPersonalBests(self::SWIMMER)['FR'][50][self::SC]['best_time'];
        $this->assertSame(3300, $best, 'the 31.00 and the 25.00 with fins are not personal bests');
        /** @var \App\Model\Table\SwimTimeEntriesTable $table */
        $table = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $this->assertInstanceOf(SwimTimeEntriesTable::class, $table);
        $record = $table->clubRecords('en')['absolute']['FR'][50][self::MALE][self::SC]['time'];
        $this->assertSame(3300, $record, 'nor club records');
    }

    /** A member's own profile lists their practice times, beside their best. */
    #[WithoutErrorHandler]
    public function testTheProfileListsPracticeTimes(): void
    {
        $this->meetResult(self::SWIMMER, 3300, self::SC);
        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50, 'rows' => [['user_id' => self::SWIMMER, 'time' => '34.25']],
        ]);

        $this->as(self::SWIMMER);
        $this->get('/users/profile-section/practice-times');
        $this->assertResponseOk();
        $this->assertResponseContains('34.25');
        $this->assertResponseContains('33.00');
        $this->assertResponseContains('+1.25');
    }

    /**
     * FB-0047: in French the coaching page for a swimmer died on its practice times. A Date cast to
     * text follows the locale — 26/02/2026 — and the list then tried to parse that back. A day past
     * the 12th, because 05/10 would have parsed, as the wrong month.
     */
    #[WithoutErrorHandler]
    public function testTheCoachingPageListsPracticeTimesInFrench(): void
    {
        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50, 'rows' => [['user_id' => self::SWIMMER, 'time' => '34.25']],
        ]);
        $this->assertResponseOk();
        ConnectionManager::get('test')->execute(
            'UPDATE swim_time_entries SET date = ? WHERE practice_id = ?',
            ['2026-02-26', self::PAST],
            ['date', 'integer'],
        );

        foreach (['/coaching/swimmer/' . self::SWIMMER => self::COACH, '/users/profile-section/practice-times' => self::SWIMMER] as $url => $reader) {
            $this->as($reader);
            $this->session(['App.lang' => 'fr']);
            $this->get($url);
            $this->assertResponseOk($url);
            $this->assertResponseContains('34.25');
            $this->assertResponseContains('26 févr. 2026', 'the day it was swum, in French');
        }
    }

    // ── The page ──────────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testThePageOffersEnteringTimesToCoachesOnly(): void
    {
        $this->as(self::COACH);
        $this->get('/season-practices/view/' . self::PAST);
        $this->assertResponseOk();
        $this->assertResponseContains('id="enterTimesModal"');
        $this->assertResponseNotContains('id="stopwatchModal"', 'the stopwatch closed with the practice');

        $this->as(self::MEMBER);
        $this->get('/season-practices/view/' . self::NOW);
        $this->assertResponseOk();
        $this->assertResponseContains('id="stopwatchModal"');
        $this->assertResponseNotContains('id="enterTimesModal"');
        $this->assertResponseNotContains('id="sw-lane-row"', 'a member is not offered a lane');
    }

    public function testTheWindows(): void
    {
        $tz = new DateTimeZone('America/Halifax');
        $practice = new Entity([
            'date' => new Date('2026-10-11'),
            'start_time' => new Time('19:00:00'),
            'end_time' => new Time('20:00:00'),
            'is_cancelled' => false,
        ]);
        $at = fn(string $when, bool $leader, bool $member = true) => new PracticeAccess(
            $practice,
            $tz,
            $leader,
            $member,
            new DateTimeImmutable('2026-10-11 ' . $when, $tz),
        );

        $this->assertFalse($at('18:59', true)->canEnterTimes());
        $this->assertTrue($at('19:00', true)->canEnterTimes());
        $this->assertTrue($at('23:59', true)->canEnterTimes(), 'and no closing time');
        $this->assertFalse($at('19:30', false)->canEnterTimes());

        $this->assertTrue($at('03:00', true)->canDeleteTimes());
        $this->assertFalse($at('19:30', false)->canDeleteTimes());

        $this->assertTrue($at('19:30', false)->canSearchSwimmers(), 'a member holding the stopwatch');
        $this->assertFalse($at('22:00', false)->canSearchSwimmers());

        $practice->set('is_cancelled', true);
        $this->assertFalse($at('19:30', true)->canEnterTimes());
    }

    /** Each time looked the records up again. */
    public function testTheRecordsAreReadOnceForAListOfTimes(): void
    {
        $time = fn(int $distance, string $date, int $course = self::SC): array => [
            'user_id' => self::SWIMMER, 'stroke' => 'FR', 'distance' => $distance, 'course_id' => $course,
            'gender_id' => self::MALE, 'date' => new Date($date), 'birth_date' => new Date('1990-01-01'),
            'variation' => null, 'time' => 3000,
        ];
        $times = [
            $time(50, '2026-10-01'), $time(50, '2026-10-08'), $time(25, '2026-10-08'), $time(50, '2020-10-08'),
            $time(50, '2026-10-08', self::LC),
        ];
        $conn = ConnectionManager::get('test');
        $conn->insert('swim_record_sets', [
            'id' => self::RECORD_SET, 'service_identifier' => 'mso', 'region_id' => 'Z',
            'region_name' => 'Testland', 'gender' => 'M',
        ]);
        foreach ([[35, 39, 'SCM', 2500], [30, 34, 'SCM', 2400], [35, null, 'LCM', 2600]] as [$min, $max, $course, $cs]) {
            $conn->insert('swim_records', [
                'record_set_id' => self::RECORD_SET, 'is_current' => 1, 'min_age' => $min, 'max_age' => $max,
                'distance' => 50, 'stroke' => 'Free', 'course' => $course, 'holder_name' => 'Fast Person', 'time' => $cs,
            ]);
        }
        $compared = [];

        $queries = $this->queriesDuring(function () use ($times, &$compared): void {
            $compared = (new PracticeTimeComparison())->compare($times);
        });

        $this->assertSame(
            [[2500], [2500], [], [2400], [2600]],
            array_map(fn(array $c): array => array_column($c['records'], 'time'), $compared),
        );
        $this->assertCount(1, $this->readsOf('swim_records', $queries));
    }

    /** A December practice typed in in January is of the season's year, not of the new one. */
    #[WithoutErrorHandler]
    public function testATimeIsFiledInTheAgeGroupOfThePracticesSeason(): void
    {
        $conn = ConnectionManager::get('test');
        $first = (int)(new DateTimeImmutable('now'))->format('Y') - 1;
        $conn->update('seasons', ['start_date' => $first . '-09-01'], ['id' => self::SEASON]);
        $conn->update('season_memberships', ['swim_age_group_id' => null], ['id' => self::MEMBERSHIP[self::SWIMMER]]);
        $conn->update('users', ['date_of_birth' => ($first - 24) . '-06-01'], ['id' => self::SWIMMER]);
        $conn->update('swim_age_groups', ['max_age' => 24], ['id' => self::AGE_GROUP]);
        $conn->insert('swim_age_groups', ['id' => self::OLDER_GROUP, 'min_age' => 25, 'max_age' => 120]);

        $this->as(self::COACH);
        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50, 'rows' => [['user_id' => self::SWIMMER, 'time' => '34.25']],
        ]);

        $this->assertResponseOk();
        $this->assertSame([self::AGE_GROUP], array_map('intval', array_column($this->entries(self::PAST), 'swim_age_group_id')));
    }

    /** The records beside a time are those of the same age group, the season's, whichever day it was swum. */
    public function testARecordIsForTheAgeOfTheSeason(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('swim_record_sets', [
            'id' => self::RECORD_SET, 'service_identifier' => 'mso', 'region_id' => 'Z',
            'region_name' => 'Testland', 'gender' => 'M',
        ]);
        foreach ([[30, 34, 2400], [35, 39, 2500]] as [$min, $max, $cs]) {
            $conn->insert('swim_records', [
                'record_set_id' => self::RECORD_SET, 'is_current' => 1, 'min_age' => $min, 'max_age' => $max,
                'distance' => 50, 'stroke' => 'Free', 'course' => 'SCM', 'holder_name' => 'Fast Person', 'time' => $cs,
            ]);
        }
        // 35 on 31 December 2026: 34 the day of the first swim, and 36 by the end of the second's year.
        $time = fn(string $day): array => [
            'user_id' => self::SWIMMER, 'stroke' => 'FR', 'distance' => 50, 'course_id' => self::SC,
            'gender_id' => self::MALE, 'date' => new Date($day), 'birth_date' => new Date('1991-12-20'),
            'season_start' => new Date('2026-09-01'), 'variation' => null, 'time' => 3000,
        ];

        $compared = (new PracticeTimeComparison())->compare([$time('2026-10-01'), $time('2027-03-01')]);

        $this->assertSame([[2500], [2500]], array_map(fn(array $c): array => array_column($c['records'], 'time'), $compared));
    }

    /** Anybody with an account can start a registration. It makes nobody a swimmer to be timed. */
    #[WithoutErrorHandler]
    public function testSomebodyWhoNeverFinishedRegisteringIsNotTimed(): void
    {
        ConnectionManager::get('test')->update('season_memberships', ['is_complete' => 0, 'is_paid' => 0], ['id' => self::MEMBERSHIP[self::SWIMMER]]);
        $this->as(self::COACH);

        $this->get('/season-practices/member-search/' . self::NOW . '?q=swimmer');
        $this->assertResponseOk();
        $this->assertResponseNotContains(self::SWIMMER);

        $this->post('/season-practices/save-time-entries/' . self::PAST, [
            'stroke_code' => 'FR', 'distance' => 50, 'rows' => [['user_id' => self::SWIMMER, 'time' => '34.25']],
        ]);
        $this->assertSame([], $this->entries(self::PAST));
        $this->assertSame([], $this->present(self::PAST));
    }

    /** A gender nobody named in English warned on every practice time. */
    public function testAGenderWithNoEnglishNameIsCompared(): void
    {
        ConnectionManager::get('test')->execute(
            "DELETE FROM content_translations WHERE model = 'SwimGenders' AND foreign_key = ?",
            [self::MALE],
        );
        $compared = (new PracticeTimeComparison())->compare([[
            'user_id' => self::SWIMMER, 'stroke' => 'FR', 'distance' => 50, 'course_id' => self::SC,
            'gender_id' => self::MALE, 'date' => new Date('2026-10-01'), 'birth_date' => new Date('1990-01-01'),
            'variation' => null, 'time' => 3000,
        ]]);
        $this->assertSame([], $compared[0]['records']);
    }

    /** The days a swimmer usually comes were in English on the French page. */
    #[WithoutErrorHandler]
    public function testTheCoachingPageNamesTheDaysInTheReadersLanguage(): void
    {
        $this->markPresent(self::PAST, self::SWIMMER, 3);
        ConnectionManager::get('test')->update('season_practices', ['date' => '2026-12-09'], ['id' => self::PAST]);
        $this->as(self::COACH);
        $this->session(['App.lang' => 'fr']);

        $this->get('/coaching');

        $this->assertResponseOk();
        $this->assertResponseRegExp('/bi-calendar3 me-1"><\/i>\s*mer\b/');
    }

    /** The practice and whoever asks were looked up to let them in, and again to save. */
    #[WithoutErrorHandler]
    public function testSavingATimeAsksWhoTheyAreOnce(): void
    {
        $this->as(self::MEMBER);

        $queries = $this->queriesDuring(fn() => $this->post('/season-practices/save-time-entry/' . self::NOW, [
            'stroke_code' => 'FR', 'distance' => 50, 'user_id' => self::SWIMMER, 'total_time' => 3100,
        ]));

        $this->assertResponseOk();
        $asked = preg_grep('/^SELECT .*SeasonPractices__start_time.*FROM season_practices /s', $queries);
        $this->assertCount(1, (array)$asked, implode("\n", (array)$asked));
    }

    /** Every attendance of the season was read to find a usual day and a usual lane. */
    #[WithoutErrorHandler]
    public function testTheCoachingPageCountsAttendanceInTheDatabase(): void
    {
        $this->markPresent(self::PAST, self::SWIMMER, 3);
        $this->markPresent(self::NOW, self::SWIMMER, 3);
        $this->markPresent(self::LATER, self::SWIMMER, null);
        $this->as(self::COACH);

        $queries = $this->queriesDuring(fn() => $this->get('/coaching'));

        $this->assertResponseOk();
        $stats = $this->viewVariable('swimmerStats')[self::SWIMMER];
        $this->assertSame([3, 3], [$stats['total'], $stats['typical_lane']]);
        $this->assertCount(3, $stats['typical_days']);
        foreach ($this->readsOf('season_practices_season_memberships', $queries) as $query) {
            $this->assertStringContainsString('GROUP BY', $query);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function as(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }

    private function markPresent(int $practice, string $user, ?int $lane): void
    {
        ConnectionManager::get('test')->insert('season_practices_season_memberships', [
            'season_practice_id' => $practice, 'season_membership_id' => self::MEMBERSHIP[$user], 'lane' => $lane,
        ]);
    }

    private function meetResult(string $user, int $time, int $course): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'is_published' => 0,
            'age_rule' => 'meet_start', 'swim_course_id' => $course, 'start_datetime' => '2026-01-10 09:00:00',
        ]);
        $conn->insert('swim_time_entries', [
            'meet_id' => self::MEET, 'swim_event_id' => $this->events50[self::MALE], 'swim_gender_id' => self::MALE,
            'swim_age_group_id' => self::AGE_GROUP, 'date' => '2026-01-10', 'time' => $time, 'is_valid' => 1,
            'is_personal_best' => 0, 'is_editable' => 0, 'counts_for_club_records' => 1, 'club_records_locked' => 0,
            'splits_fetched' => 0,
        ]);
        $conn->insert('swim_time_entry_swimmers', [
            'swim_time_entry_id' => (int)$conn->getDriver()->lastInsertId(), 'user_id' => $user,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function entries(int $practice): array
    {
        return ConnectionManager::get('test')->execute(
            'SELECT e.*, s.user_id FROM swim_time_entries e
             JOIN swim_time_entry_swimmers s ON s.swim_time_entry_id = e.id
             WHERE e.practice_id = ? ORDER BY e.id',
            [$practice],
        )->fetchAll('assoc');
    }

    /** @return array<string, int|null> lane by membership id */
    private function present(int $practice): array
    {
        $rows = ConnectionManager::get('test')->execute(
            'SELECT season_membership_id, lane FROM season_practices_season_memberships WHERE season_practice_id = ? ORDER BY season_membership_id',
            [$practice],
        )->fetchAll('assoc');

        return array_map(fn($l) => $l === null ? null : (int)$l, array_column($rows, 'lane', 'season_membership_id'));
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $practices = [self::NOW, self::PAST, self::LATER];
        $in = implode(',', $practices);
        $conn->execute("DELETE FROM swim_time_entries WHERE practice_id IN ($in) OR meet_id = " . self::MEET);
        $conn->execute("DELETE FROM season_practices_season_memberships WHERE season_practice_id IN ($in)");
        $conn->execute("DELETE FROM season_practices WHERE id IN ($in)");
        $conn->execute('DELETE FROM meets WHERE id = ' . self::MEET);
        $conn->execute('DELETE FROM swim_records WHERE record_set_id = ' . self::RECORD_SET);
        $conn->execute('DELETE FROM swim_record_sets WHERE id = ' . self::RECORD_SET);
        $conn->execute("DELETE FROM season_memberships WHERE id LIKE '9b931000-%'");
        $conn->execute('DELETE FROM club_coaches WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id IN (' . self::POOL_25 . ',' . self::POOL_50 . ')');
        $conn->execute("DELETE FROM users WHERE id LIKE '9b931000-%'");
        $conn->execute('DELETE FROM swim_events WHERE swim_event_definition_id IN (' . self::DEF_50 . ',' . self::DEF_25 . ')');
        $conn->execute('DELETE FROM swim_event_definitions WHERE id IN (' . self::DEF_50 . ',' . self::DEF_25 . ')');
        $conn->execute('DELETE FROM swim_strokes WHERE id = ' . self::STROKE);
        $conn->execute('DELETE FROM swim_event_types WHERE id = ' . self::TYPE);
        $conn->execute('DELETE FROM swim_age_groups WHERE id IN (' . self::AGE_GROUP . ', ' . self::OLDER_GROUP . ')');
        $conn->execute("DELETE FROM content_translations WHERE model = 'SwimGenders' AND foreign_key IN (" . self::MALE . ',' . self::FEMALE . ')');
        $conn->execute('DELETE FROM swim_genders WHERE id IN (' . self::MALE . ',' . self::FEMALE . ')');
        $conn->execute('DELETE FROM swim_courses WHERE id IN (' . self::SC . ',' . self::LC . ')');
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'practice_times_test'");
    }
}
