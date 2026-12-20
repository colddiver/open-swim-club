<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\MeetRuleEngineService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;

/**
 * The registration rules of a meet, as the wizard's rule builder stores them: a rule's events are
 * swim events (swim_events.id), while a swimmer enters session events (BUG-97).
 *
 * Session 1 has the 25, the 50 and the relay; session 2 has the 25 again and the 100.
 */
class MeetRuleEngineServiceTest extends AppTestCase
{
    private const MEET = 98801;
    private const FIRST = 98801;
    private const SECOND = 98802;

    /**
     * Swim events, and where each is swum.
     */
    private const SWIM_25 = 98811;
    private const SWIM_50 = 98812;
    private const SWIM_100 = 98813;
    private const SWIM_RELAY = 98814;
    private const S1_25 = 98821;
    private const S1_50 = 98822;
    private const S1_RELAY = 98823;
    private const S2_25 = 98824;
    private const S2_100 = 98825;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('meets', ['id' => self::MEET, 'swim_course_id' => 1, 'start_datetime' => '2027-02-13 07:30:00']);
        $c->insert('meet_sessions', ['id' => self::FIRST, 'meet_id' => self::MEET, 'date' => '2027-02-13']);
        $c->insert('meet_sessions', ['id' => self::SECOND, 'meet_id' => self::MEET, 'date' => '2027-02-14']);
        // Distances no other test has: a definition is unique by its stroke and distance.
        foreach ([self::SWIM_25 => 26, self::SWIM_50 => 51, self::SWIM_100 => 101, self::SWIM_RELAY => 201] as $id => $distance) {
            $c->insert('swim_event_definitions', [
                'id' => $id, 'swim_event_type_id' => 1, 'swim_stroke_id' => 4, 'distance' => $distance,
                'is_custom_distance' => 0, 'is_relay' => (int)($id === self::SWIM_RELAY),
            ]);
            $c->insert('swim_events', ['id' => $id, 'swim_event_definition_id' => $id, 'swim_gender_id' => 2]);
        }
        $program = [
            self::S1_25 => [self::FIRST, self::SWIM_25], self::S1_50 => [self::FIRST, self::SWIM_50],
            self::S1_RELAY => [self::FIRST, self::SWIM_RELAY],
            self::S2_25 => [self::SECOND, self::SWIM_25], self::S2_100 => [self::SECOND, self::SWIM_100],
        ];
        foreach ($program as $id => [$session, $event]) {
            $c->insert('meet_session_events', [
                'id' => $id, 'meet_session_id' => $session, 'swim_event_id' => $event, 'event_number' => $id - 98820,
                'is_open' => 1, 'display_order' => 1,
            ]);
        }
        foreach ([self::FIRST, self::SECOND] as $id) {
            $c->insert('meet_event_combos', ['id' => $id, 'meet_session_id' => $id]);
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testALimitInOneSessionCountsThatSessionOnly(): void
    {
        $this->rule('max_events', ['session_id' => self::FIRST, 'max_allowed' => 2]);

        $this->assertAllowed([self::S1_25, self::S1_50, self::S2_25, self::S2_100]);
        $this->assertRefused([self::S1_25, self::S1_50, self::S1_RELAY], 'you entered 3');
    }

    public function testALimitForTheMeetCountsEverySession(): void
    {
        $this->rule('max_events', ['max_allowed' => 3]);

        $this->assertAllowed([self::S1_25, self::S1_50, self::S2_100]);
        $this->assertRefused([self::S1_25, self::S1_50, self::S2_25, self::S2_100], 'you entered 4');
    }

    public function testALimitOnNamedEventsCountsThose(): void
    {
        $this->rule('max_events', ['max_allowed' => 1], [self::SWIM_50, self::SWIM_100]);

        $this->assertAllowed([self::S1_25, self::S1_50, self::S2_25]);
        $this->assertRefused([self::S1_50, self::S2_100], 'you entered 2');
    }

    public function testALimitOnRelaysOrIndividualEvents(): void
    {
        $this->rule('max_events', ['max_allowed' => 1, 'event_category' => 'individual', 'session_id' => self::FIRST]);

        $this->assertAllowed([self::S1_25, self::S1_RELAY, self::S2_25]);
        $this->assertRefused([self::S1_25, self::S1_50], 'you entered 2');
    }

    public function testAMinimumOfRelaysIsAskedOfNobody(): void
    {
        $this->rule('min_events', ['min_required' => 1, 'event_category' => 'relay']);

        $this->assertAllowed([self::S1_25]);
    }

    /** Relays are entered for the swimmer, so it is the one making up the teams who is told. */
    public function testTheTeamsThatPutASwimmerPastALimit(): void
    {
        $this->rule('max_events', ['max_allowed' => 1]);
        $this->rule('max_events', ['id' => self::SECOND, 'max_allowed' => 1, 'event_category' => 'relay']);
        $c = ConnectionManager::get('test');
        $ids = ['9ce98800-0000-4000-8000-000000000001', '9ce98800-0000-4000-8000-000000000002'];
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            $c->insert('meet_relay_teams', ['id' => self::FIRST, 'meet_session_event_id' => self::S1_RELAY]);
            foreach ($ids as $i => $id) {
                $c->insert('meet_swimmers', ['id' => $id, 'meet_id' => self::MEET, 'first_name' => 'Kit', 'last_name' => 'Relay']);
                $c->insert('meet_relay_team_members', ['meet_relay_team_id' => self::FIRST, 'meet_swimmer_id' => $id, 'position' => $i + 1]);
            }
            $c->insert('meet_swimmer_registrations', ['id' => $ids[0], 'meet_swimmer_id' => $ids[0], 'registration_status' => 'confirmed', 'payment_status' => 'paid']);
            $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => $ids[0], 'meet_session_event_id' => self::S1_25]);

            $over = (new MeetRuleEngineService())->relaysOverTheLimit(self::MEET);

            $this->assertSame([$ids[0]], array_keys($over), 'one relay and an event of their own; the other has the relay alone');
            $this->assertCount(1, $over[$ids[0]], 'the limit on all events, not the one on relays');
        } finally {
            $c->deleteQuery('meet_relay_team_members')->where(['meet_relay_team_id' => self::FIRST])->execute();
            $c->deleteQuery('meet_relay_teams')->where(['id' => self::FIRST])->execute();
            $c->deleteQuery('meet_registration_events')->where(['meet_swimmer_registration_id' => $ids[0]])->execute();
            $c->deleteQuery('meet_swimmer_registrations')->where(['id' => $ids[0]])->execute();
            $c->deleteQuery('meet_swimmers')->where(['id IN' => $ids])->execute();
            $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    public function testAMinimumOfNamedEvents(): void
    {
        $this->rule('min_events', ['min_required' => 1], [self::SWIM_50, self::SWIM_100]);

        $this->assertAllowed([self::S2_100]);
        $this->assertRefused([self::S1_25], 'you entered 0');
    }

    public function testAMinimumInOneSession(): void
    {
        $this->rule('min_events', ['min_required' => 2, 'session_id' => self::FIRST]);

        $this->assertAllowed([self::S1_25, self::S1_50]);
        $this->assertRefused([self::S1_25, self::S2_25], 'you entered 1');
    }

    public function testEventsThatExcludeEachOther(): void
    {
        $this->rule('exclusive', ['logic' => 'XOR'], [self::SWIM_25, self::SWIM_100]);

        $this->assertAllowed([self::S1_25, self::S1_50]);
        $this->assertRefused([self::S1_25, self::S2_100], 'mutually exclusive');
        // The registration page lets a swimmer enter one event in both sessions: it does not exclude itself.
        $this->assertAllowed([self::S1_25, self::S2_25]);
    }

    public function testEventsThatExcludeEachOtherInOneSession(): void
    {
        $this->rule('exclusive', ['logic' => 'XOR', 'session_id' => self::FIRST], [self::SWIM_25, self::SWIM_50]);

        $this->assertRefused([self::S1_25, self::S1_50], 'mutually exclusive');
        $this->assertAllowed([self::S1_50, self::S2_25]);
    }

    public function testALimitOnCombos(): void
    {
        $this->rule('max_combos', ['max_allowed' => 1]);
        $this->assertAllowed([], [self::FIRST]);
        $this->assertRefused([], 'you selected 2', [self::FIRST, self::SECOND]);
    }

    public function testALimitOnCombosInOneSession(): void
    {
        $this->rule('max_combos', ['max_allowed' => 1, 'session_id' => self::FIRST]);
        $this->assertAllowed([], [self::FIRST, self::SECOND]);
    }

    /** A session rule whose session was not recorded cannot be counted, and the page ignores it too. */
    public function testASessionRuleWithoutItsSessionRefusesNobody(): void
    {
        $this->rule('min_events', ['min_required' => 1, 'scope' => 'session']);

        $this->assertAllowed([self::S1_25]);
    }

    /** Entries made before a rule was there, or while it was not applied. */
    public function testTheRulesThatEntriesAlreadyMadeBreak(): void
    {
        $this->rule('max_events', ['max_allowed' => 1, 'session_id' => self::FIRST]);
        $tooMany = $this->registration(1, 'confirmed', [self::S1_25, self::S1_50]);
        $this->registration(2, 'confirmed', [self::S1_25, self::S2_25]);
        $this->registration(3, 'cancelled', [self::S1_25, self::S1_50]);
        $this->registration(4, 'pending', []);

        $this->assertSame([$tooMany => ['The rule']], (new MeetRuleEngineService())->brokenRules(self::MEET));
    }

    /** Somebody who has chosen nothing yet has not broken a minimum. */
    public function testAnUnfinishedEntryBreaksNoMinimum(): void
    {
        $this->rule('min_events', ['min_required' => 2]);
        $tooFew = $this->registration(1, 'pending', [self::S1_25]);
        $this->registration(2, 'pending', []);

        $this->assertSame([$tooFew => ['The rule']], (new MeetRuleEngineService())->brokenRules(self::MEET));
    }

    /**
     * @param list<int> $events
     */
    private function registration(int $n, string $status, array $events): string
    {
        $c = ConnectionManager::get('test');
        $swimmer = sprintf('9c988000-0000-4000-8000-%012d', $n);
        $id = sprintf('9c988000-0000-4000-8001-%012d', $n);
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('meet_swimmers', [
            'id' => $swimmer, 'meet_id' => self::MEET, 'first_name' => 'Rule', 'last_name' => 'Swimmer ' . $n,
            'email' => 'rule@example.test', 'date_of_birth' => '1990-05-05', 'swim_gender_id' => 2,
        ]);
        $c->insert('meet_swimmer_registrations', ['id' => $id, 'meet_swimmer_id' => $swimmer, 'registration_status' => $status]);
        foreach ($events as $event) {
            $c->insert('meet_registration_events', ['meet_swimmer_registration_id' => $id, 'meet_session_event_id' => $event]);
        }

        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');

        return $id;
    }

    /**
     * @param list<int> $events
     * @param list<int> $combos
     */
    private function assertAllowed(array $events, array $combos = []): void
    {
        $this->assertSame([], (new MeetRuleEngineService())->validate(self::MEET, 0, $events, $combos));
    }

    /**
     * @param list<int> $events
     * @param list<int> $combos
     */
    private function assertRefused(array $events, string $why, array $combos = []): void
    {
        $errors = (new MeetRuleEngineService())->validate(self::MEET, 0, $events, $combos);
        $this->assertCount(1, $errors);
        $this->assertStringContainsString($why, $errors[0]);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<int> $swimEvents
     */
    private function rule(string $type, array $fields, array $swimEvents = []): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meet_rule_groups', $fields + [
            'id' => self::MEET, 'meet_id' => self::MEET, 'rule_type' => $type, 'logic' => 'OR',
            'scope' => isset($fields['session_id']) ? 'session' : 'meet', 'description' => 'The rule',
        ]);
        foreach ($swimEvents as $id) {
            $c->insert('meet_rule_items', ['meet_rule_group_id' => self::MEET, 'item_type' => 'session_event', 'item_id' => $id]);
        }
        if ($type === 'max_combos') {
            $c->insert('meet_rule_items', ['meet_rule_group_id' => self::MEET, 'item_type' => 'combo', 'item_id' => null]);
        }
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->deleteQuery('meet_registration_events')
            ->where(['meet_swimmer_registration_id LIKE' => '9c988000-%'])->execute();
        $c->deleteQuery('meet_swimmer_registrations')->where(['id LIKE' => '9c988000-%'])->execute();
        $c->deleteQuery('meet_swimmers')->where(['id LIKE' => '9c988000-%'])->execute();
        $c->delete('meet_rule_items', ['meet_rule_group_id' => self::MEET]);
        $c->delete('meet_rule_groups', ['meet_id' => self::MEET]);
        $tables = ['meet_event_combos', 'meet_session_events', 'meet_sessions', 'meets', 'swim_events', 'swim_event_definitions'];
        foreach ($tables as $table) {
            $c->deleteQuery($table)->where(['id >=' => self::MEET, 'id <=' => self::S2_100])->execute();
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
