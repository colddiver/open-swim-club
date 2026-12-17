<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Swim;

use App\Service\Swim\Dto\ParsedMeet;
use App\Service\Swim\TimeEntryImporter;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * Times from a results service land once, at the meet they were swum at, under the event they are.
 */
class TimeEntryImporterTest extends AppTestCase
{
    use SwimImportFixtureTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSwimImport();
    }

    protected function tearDown(): void
    {
        I18n::setLocale('en');
        $this->wipeSwimImport();
        parent::tearDown();
    }

    /** Pressed twice, or from the back button: the times are there once. */
    public function testASessionIsApprovedOnce(): void
    {
        $session = $this->staged(self::WREN, $this->parsedMeet('7', 'Harbour Classic', '2025-03-08', $this->swim()));
        $importer = new TimeEntryImporter();

        $first = $importer->approveSession($session, self::ROBIN);
        $second = $importer->approveSession($session, self::ROBIN);

        $this->assertSame(1, $first['created'] ?? null);
        $this->assertNull($second, 'nothing is left to approve');
        $this->assertCount(1, $this->timesOf(self::WREN));
    }

    public function testARejectedSessionCannotBeApproved(): void
    {
        $session = $this->staged(self::WREN, $this->parsedMeet('7', 'Harbour Classic', '2025-03-08', $this->swim()));
        TableRegistry::getTableLocator()->get('UserImportSessions')->updateAll(['status' => 'rejected'], ['id' => $session]);

        $this->assertNull((new TimeEntryImporter())->approveSession($session, self::ROBIN));
        $this->assertSame([], $this->timesOf(self::WREN));
    }

    /** The same swim staged twice, by two presses of Fetch Times, and both sessions approved. */
    public function testATimeAlreadyOnFileIsNotApprovedAgain(): void
    {
        $meet = $this->parsedMeet('7', 'Harbour Classic', '2025-03-08', $this->swim());
        $one = $this->staged(self::WREN, $meet);
        $two = $this->staged(self::WREN, $meet);
        $importer = new TimeEntryImporter();

        $importer->approveSession($one, self::ROBIN);
        $again = $importer->approveSession($two, self::ROBIN);

        $this->assertSame(['created' => 0, 'skipped' => 1], $again);
        $this->assertCount(1, $this->timesOf(self::WREN));
    }

    /** Two swimmers fetched the same meet before it existed; approving the second must not make another. */
    public function testTwoSessionsMakeOneMeet(): void
    {
        $meet = $this->parsedMeet('7', 'Harbour Classic', '2025-03-08', $this->swim());
        $wren = $this->staged(self::WREN, $meet);
        $robin = $this->staged(self::ROBIN, $meet);
        $importer = new TimeEntryImporter();

        $importer->approveSession($wren, self::ROBIN);
        $importer->approveSession($robin, self::ROBIN);

        $this->assertSame($this->timesOf(self::WREN)[0]['meet_id'], $this->timesOf(self::ROBIN)[0]['meet_id']);
    }

    /** Something fails half-way: nothing of it stays, and it can be approved again. */
    public function testAnApprovalThatFailsLeavesNothing(): void
    {
        $session = $this->staged(
            self::WREN,
            $this->parsedMeet('7', 'Harbour Classic', '2025-03-08', $this->swim()),
            $this->parsedMeet('8', 'Lakeside Open', '2025-04-12', $this->swim(31000)),
        );
        $c = ConnectionManager::get('test');
        $c->updateQuery('staged_meets')->set(['matched_meet_id' => 4_000_000, 'status' => 'matched'])
            ->where(['import_session_id' => $session, 'external_meet_id' => '8'])->execute();
        try {
            (new TimeEntryImporter())->approveSession($session, self::ROBIN);
            $this->fail('the second meet is not there');
        } catch (Throwable) {
            $this->assertSame([], $this->timesOf(self::WREN));
        }
        $this->assertSame('pending_review', TableRegistry::getTableLocator()->get('UserImportSessions')->get($session)->get('status'));
    }

    /** One shared word of four letters was enough: a year, or "masters". */
    public function testAMeetThatSharesAWordIsNotTheSameMeet(): void
    {
        $this->meetRow(self::MEET, '2025-03-08 09:00:00', 'Riverbend Masters 2025', 'Maîtres de Riverbend 2025', 1);

        $result = $this->fetchAsMember($this->parsedMeet('7', 'Lakeside Masters 2025', '2025-03-08', $this->swim()));

        $this->assertSame([0, 1], [$result['direct_meets'], $result['staged_meets']]);
        $this->assertSame([], $this->timesOf(self::WREN));
    }

    public function testTheSameNameTheNextWeekIsNotTheSameMeet(): void
    {
        $this->meetRow(self::MEET, '2025-03-09 09:00:00', 'Lakeside Sprint Series', 'Série de sprints Lakeside');

        $result = $this->fetchAsMember($this->parsedMeet('7', 'Lakeside Sprint Series', '2025-03-08', $this->swim()));

        $this->assertSame(1, $result['staged_meets'], 'the first of the series is not the second');
    }

    /** A 50 m result in a 25 m meet would be a club record nobody swam. */
    public function testALongCourseSwimIsNotPutInAShortCourseMeet(): void
    {
        $this->meetRow(self::MEET, '2025-03-08 09:00:00', 'Lakeside Open', 'Omnium Lakeside', 1);

        $result = $this->fetchAsMember(
            $this->parsedMeet('7', 'Lakeside Open', '2025-03-08', $this->swim(course: 'LC')),
        );

        $this->assertSame(1, $result['staged_meets']);
    }

    public function testTheSameMeetIsFoundUnderItsNameInEitherLanguage(): void
    {
        $this->meetRow(self::MEET, '2025-03-08 09:00:00', 'Lakeside Open', 'Omnium Lakeside');
        I18n::setLocale('fr');

        $result = $this->fetchAsMember($this->parsedMeet('7', 'Lakeside Open', '2025-03-08', $this->swim()));

        $this->assertSame([1, 1, 0], [$result['direct_meets'], $result['direct_created'], $result['staged_meets']]);
        $this->assertSame(self::MEET, $this->timesOf(self::WREN)[0]['meet_id']);
    }

    /** A service that gives a day gives no hour; the meet took the minute somebody pressed the button. */
    public function testAMeetMadeFromADayStartsAtMidnight(): void
    {
        $meet = $this->parsedMeet('7', 'Harbour Classic', '2025-03-08 16:42:07', $this->swim());
        (new TimeEntryImporter())->importDirect(self::WREN, 'fake', [$meet]);

        $made = TableRegistry::getTableLocator()->get('Meets')->get($this->timesOf(self::WREN)[0]['meet_id']);
        $this->assertSame('2025-03-08 00:00:00', $made->get('start_datetime')->format('Y-m-d H:i:s'));
    }

    public function testARelayIsNotAnIndividualSwim(): void
    {
        $result = (new TimeEntryImporter())->importDirect(self::WREN, 'fake', [
            $this->parsedMeet('7', 'Harbour Classic', '2025-03-08', $this->swim(stroke: 'Free Relay')),
        ]);

        $this->assertSame(['created' => 0, 'skipped' => 1], $result);
        $session = $this->staged(
            self::WREN,
            $this->parsedMeet('8', 'Lakeside Open', '2025-04-12', $this->swim(stroke: 'Medley Relay')),
        );
        $this->assertSame(['created' => 0, 'skipped' => 1], (new TimeEntryImporter())->approveSession($session, self::ROBIN));
    }

    public function testAPoolSwimIsNotAnOpenWaterOne(): void
    {
        (new TimeEntryImporter())->importDirect(self::WREN, 'fake', [
            $this->parsedMeet('7', 'Harbour Classic', '2025-03-08', $this->swim()),
        ]);

        $this->assertSame(self::POOL_FREE, $this->timesOf(self::WREN)[0]['swim_event_id']);
    }

    /** A status the parser does not know leaves no time and no code, and was kept as a valid swim. */
    public function testASwimWithNoTimeIsNotValid(): void
    {
        $importer = new TimeEntryImporter();
        $importer->importDirect(self::WREN, 'fake', [
            $this->parsedMeet('7', 'Harbour Classic', '2025-03-08', $this->swim(null)),
        ]);
        $importer->approveSession(
            $this->staged(self::ROBIN, $this->parsedMeet('8', 'Lakeside Open', '2025-04-12', $this->swim(null))),
            self::ROBIN,
        );

        foreach ([self::WREN, self::ROBIN] as $who) {
            $this->assertSame([false, 'NT'], [$this->timesOf($who)[0]['is_valid'], $this->timesOf($who)[0]['invalid_reason_code']]);
        }
    }

    /** Taking a wrong identity off takes what it brought, and nothing else at that meet. */
    public function testOnlyWhatAnIdentityBroughtGoesWithIt(): void
    {
        $this->meetRow(self::MEET, '2025-03-08 09:00:00', 'Lakeside Open', 'Omnium Lakeside');
        $entries = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $byHand = $entries->saveOrFail($entries->newEntity([
            'meet_id' => self::MEET, 'swim_event_id' => self::POOL_FREE, 'swim_gender_id' => 2,
            'swim_age_group_id' => self::AGE_GROUP, 'date' => '2025-03-08', 'time' => 29000, 'is_valid' => true,
        ]));
        ConnectionManager::get('test')->insert('swim_time_entry_swimmers', [
            'swim_time_entry_id' => $byHand->get('id'), 'user_id' => self::WREN,
        ]);
        $importer = new TimeEntryImporter();
        $importer->importDirect(self::WREN, 'fake', [
            $this->parsedMeet('7', 'Lakeside Open', '2025-03-08', $this->swim(30000)),
        ], 'wrong');
        $importer->importDirect(self::WREN, 'fake', [
            $this->parsedMeet('7', 'Lakeside Open', '2025-03-08', $this->swim(31000)),
        ], 'right');
        $this->assertCount(3, $this->timesOf(self::WREN));

        $this->assertSame(1, $entries->deleteBroughtBy(self::WREN, 'fake', 'wrong'));

        $this->assertSame([29000, 31000], array_column($this->timesOf(self::WREN), 'time'));
    }

    /** What an approved session wrote is known for the identity it was fetched through. */
    public function testAnApprovedTimeKeepsWhereItCameFrom(): void
    {
        (new TimeEntryImporter())->approveSession(
            $this->staged(self::WREN, $this->parsedMeet('7', 'Harbour Classic', '2025-03-08', $this->swim())),
            self::ROBIN,
        );

        $time = $this->timesOf(self::WREN)[0];
        $this->assertSame(['fake', '111'], [$time['source_service'], $time['source_external_id']]);
    }

    /** One member's splits being asked for said every teammate's at that meet had been. */
    public function testAMeetTheServiceDoesNotKnowIsSettledForThatSwimmerOnly(): void
    {
        $this->meetRow(self::MEET, '2025-03-08 09:00:00', 'Lakeside Open', 'Omnium Lakeside');
        $entries = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        foreach ([self::WREN, self::ROBIN] as $who) {
            $entry = $entries->saveOrFail($entries->newEntity([
                'meet_id' => self::MEET, 'swim_event_id' => self::POOL_FREE, 'swim_gender_id' => 2,
                'swim_age_group_id' => self::AGE_GROUP, 'date' => '2025-03-08', 'time' => 29000,
                'is_valid' => true, 'splits_fetched' => false,
            ]));
            ConnectionManager::get('test')->insert('swim_time_entry_swimmers', [
                'swim_time_entry_id' => $entry->get('id'), 'user_id' => $who,
            ]);
        }

        (new TimeEntryImporter())->enrichSplits(new FakeSwimService('fake'), 'fake', self::WREN, '111');

        $this->assertTrue($this->timesOf(self::WREN)[0]['splits_fetched']);
        $this->assertFalse($this->timesOf(self::ROBIN)[0]['splits_fetched']);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchAsMember(ParsedMeet $meet): array
    {
        return (new TimeEntryImporter())->importAndStageUnmatched(self::WREN, 'fake', '111', [$meet]);
    }

    private function staged(string $userId, ParsedMeet ...$meets): int
    {
        return (new TimeEntryImporter())->stageForUser($userId, 'fake', '111', $meets)['session_id'];
    }
}
