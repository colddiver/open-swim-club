<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use App\Model\Entity\MeetRuleGroup;
use App\Model\Entity\MeetRuleItem;
use App\Model\Entity\MeetSession;
use App\Model\Entity\MeetSessionEvent;
use App\Model\Entity\SwimEvent;
use App\Test\TestCase\AppTestCase;
use App\View\AppView;
use Cake\ORM\Entity;

/**
 * The limits shown where a swimmer chooses events: one for each rule, saying what that rule counts.
 */
class MeetRegistrationRulesTest extends AppTestCase
{
    public function testALimitOnNamedEventsIsNotTheLimitOnAll(): void
    {
        $html = $this->page([
            $this->rule(1, 'max_events', 5),
            $this->rule(2, 'max_events', 1, ['meet_rule_items' => [$this->item('session_event', 11), $this->item('session_event', 12)]]),
        ]);

        $this->assertSame(['1' => 5, '2' => 1], $this->counters($html));
        $this->assertMatchesRegularExpression('~/ 5\s+events selected across all sessions~', $html);
        $this->assertMatchesRegularExpression('~/ 1\s+of these events: ~', $html);
    }

    public function testALimitOnCombosIsNotALimitOnEvents(): void
    {
        $html = $this->page([$this->rule(1, 'max_combos', 2, ['meet_rule_items' => [$this->item('combo', null)]])]);

        $this->assertMatchesRegularExpression('~/ 2\s+combos selected across all sessions~', $html);
        $this->assertStringNotContainsString('events selected across all sessions', $html);
    }

    public function testARuleForOneSessionSaysWhich(): void
    {
        $html = $this->page([
            $this->rule(1, 'exclusive', null, [
                'scope' => 'session', 'session_id' => 7, 'logic' => 'XOR',
                'meet_rule_items' => [$this->item('session_event', 11), $this->item('session_event', 12)],
            ]),
            // As the server does: a session rule that does not say which session counts for nothing.
            $this->rule(2, 'max_events', 1, ['scope' => 'session', 'session_id' => null]),
        ]);

        $this->assertSame([[
            'id' => 1, 'type' => 'exclusive', 'session' => 7, 'category' => null, 'events' => [11, 12], 'max' => null,
        ]], $this->rulesForTheScript($html));
        $this->assertSame([], $this->counters($html));
    }

    /**
     * @param list<\App\Model\Entity\MeetRuleGroup> $rules
     */
    private function page(array $rules): string
    {
        $events = [];
        foreach ([11, 12] as $n) {
            $events[] = new MeetSessionEvent([
                'id' => 100 + $n, 'swim_event_id' => $n, 'event_number' => $n, 'swim_event' => new SwimEvent(['id' => $n]),
            ], ['guard' => false]);
        }
        $session = new MeetSession(['id' => 7, 'name' => 'Morning', 'meet_session_events' => $events], ['guard' => false]);

        return (new AppView())->element('meet_registration/step3', [
            'meet' => new Entity(), 'sessions' => [$session], 'ruleGroups' => $rules, 'wizardData' => [],
            'wizardBase' => '/x', 'meetId' => 1, 'csrfToken' => 'x',
        ]);
    }

    /**
     * @param array<string, mixed> $more
     */
    private function rule(int $id, string $type, ?int $max, array $more = []): MeetRuleGroup
    {
        return new MeetRuleGroup($more + [
            'id' => $id, 'rule_type' => $type, 'max_allowed' => $max, 'scope' => 'meet', 'logic' => 'OR',
            'session_id' => null, 'event_category' => null, 'meet_rule_items' => [],
        ], ['guard' => false]);
    }

    private function item(string $type, ?int $id): MeetRuleItem
    {
        return new MeetRuleItem(['item_type' => $type, 'item_id' => $id], ['guard' => false]);
    }

    /**
     * @return array<int|string, int> The limit shown for each rule.
     */
    private function counters(string $html): array
    {
        preg_match_all('~id="rule-counter-(\d+)">0</strong> / (\d+)~', $html, $m);

        return array_map('intval', array_combine($m[1], $m[2]));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rulesForTheScript(string $html): array
    {
        $this->assertSame(1, preg_match('~var RULES = (.*);~', $html, $m));

        return json_decode($m[1], true);
    }
}
