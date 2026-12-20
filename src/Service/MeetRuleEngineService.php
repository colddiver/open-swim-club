<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\MeetRuleGroup;
use Cake\Database\Expression\QueryExpression;
use Cake\ORM\TableRegistry;

/**
 * MeetRuleEngineService
 *
 * Evaluates registration rule groups for a meet, determining whether
 * a swimmer's event selection is valid given the configured constraints.
 */
class MeetRuleEngineService
{
    /**
     * Validate a swimmer's event selections against all rule groups for the meet.
     *
     * Returns an array of violation messages (empty array = valid).
     *
     * @param int   $meetId                  The meet to validate against.
     * @param int   $meetSwimmerId           The swimmer registration being evaluated (0 = new).
     * @param int[] $selectedSessionEventIds Session event IDs being registered.
     * @param int[] $selectedComboIds        Event combo IDs being registered.
     * @return string[] Validation error messages.
     */
    public function validate(int $meetId, int $meetSwimmerId, array $selectedSessionEventIds, array $selectedComboIds): array
    {
        $events = $this->_selectedEvents($selectedSessionEventIds);
        $combos = $this->_comboSessions($selectedComboIds);

        $errors = [];
        foreach ($this->_groups($meetId) as $group) {
            foreach ($this->_evaluateGroup($group, $events, $combos) as $error) {
                $errors[] = $error;
            }
        }

        return $errors;
    }

    /**
     * The selected events of the program: the swim event each one is, its session, and whether it is a relay.
     *
     * @param int[] $sessionEventIds
     * @return array<int, array{swim_event: int, session: int, relay: bool}> By session event id.
     */
    private function _selectedEvents(array $sessionEventIds): array
    {
        if (empty($sessionEventIds)) {
            return [];
        }
        $rows = TableRegistry::getTableLocator()->get('MeetSessionEvents')
            ->unhydratedFind()
            ->select([
                'MeetSessionEvents.id', 'MeetSessionEvents.swim_event_id', 'MeetSessionEvents.meet_session_id',
                'SwimEventDefinitions.is_relay',
            ])
            ->join([
                'SwimEvents' => [
                    'table'      => 'swim_events',
                    'type'       => 'LEFT',
                    'conditions' => fn(QueryExpression $on): QueryExpression => $on
                        ->equalFields('SwimEvents.id', 'MeetSessionEvents.swim_event_id'),
                ],
                'SwimEventDefinitions' => [
                    'table'      => 'swim_event_definitions',
                    'type'       => 'LEFT',
                    'conditions' => fn(QueryExpression $on): QueryExpression => $on
                        ->equalFields('SwimEventDefinitions.id', 'SwimEvents.swim_event_definition_id'),
                ],
            ])
            ->where(['MeetSessionEvents.id IN' => $sessionEventIds])
            ->all();

        $events = [];
        foreach ($rows as $row) {
            $events[(int)$row['id']] = [
                'swim_event' => (int)$row['swim_event_id'],
                'session' => (int)$row['meet_session_id'],
                'relay' => !empty($row['SwimEventDefinitions']['is_relay']),
            ];
        }

        return $events;
    }

    /**
     * @param array<int> $comboIds
     * @return array<int, int> The selected combos, each with the session it is in.
     */
    private function _comboSessions(array $comboIds): array
    {
        if (empty($comboIds)) {
            return [];
        }

        return TableRegistry::getTableLocator()->get('MeetEventCombos')
            ->unhydratedFind()
            ->select(['id' => 'MeetEventCombos.id', 'session' => 'MeetEventCombos.meet_session_id'])
            ->where(['MeetEventCombos.id IN' => $comboIds])
            ->all()
            ->combine('id', 'session')
            ->toArray();
    }

    /**
     * Evaluate a single rule group against the swimmer's selections.
     *
     * Rule types:
     *   max_events  — swimmer may enter at most N events from the set (or all if set is empty)
     *   min_events  — swimmer must enter at least N events from the set (or all if set is empty)
     *   max_combos  — swimmer may enter at most N relay combos
     *   exclusive   — events in the set are mutually exclusive (pick one)
     *
     * event_category (null/'all', 'individual', 'relay') filters which events count. A rule whose
     * scope is a session counts what is entered in that session only.
     *
     * The events of a rule are swim events, as the wizard's rule builder stores them, whatever their
     * item_type says: not the meet's own session events, which are what a swimmer enters.
     *
     * @param \App\Model\Entity\MeetRuleGroup $group
     * @param array<int, array{swim_event: int, session: int, relay: bool}> $events
     * @param array<int, int> $combos Combo id => its session.
     * @return string[]
     */
    private function _evaluateGroup(MeetRuleGroup $group, array $events, array $combos): array
    {
        if ($group->scope === 'session') {
            if ($group->session_id === null) {
                return []; // Nothing says which session; the registration page leaves it out too.
            }
            $session = (int)$group->session_id;
            $events = array_filter($events, fn(array $event): bool => $event['session'] === $session);
            $combos = array_filter($combos, fn(int $comboSession): bool => $comboSession === $session);
        }

        $errors    = [];
        $items     = $group->meet_rule_items ?? [];
        $ruleType  = $group->rule_type ?? '';
        $category  = $group->event_category ?? null; // null or 'all' = no filter

        // ── Which of the events entered the rule is about ─────────────────────
        // If rule has explicit items, restrict to those; otherwise apply to all selected.
        $itemEventIds  = [];
        $itemComboIds  = [];
        foreach ($items as $item) {
            if ($item->item_type === 'session_event') {
                $itemEventIds[] = (int)$item->item_id;
            } elseif ($item->item_type === 'combo' && $item->item_id !== null) {
                $itemComboIds[] = (int)$item->item_id;
            }
        }

        $applicableEvents = $events;
        if ($itemEventIds) {
            $applicableEvents = array_filter(
                $applicableEvents,
                fn(array $event): bool => in_array($event['swim_event'], $itemEventIds, true),
            );
        }
        if ($category === 'individual' || $category === 'relay') {
            $applicableEvents = array_filter(
                $applicableEvents,
                fn(array $event): bool => $event['relay'] === ($category === 'relay'),
            );
        }
        $countEvents = count($applicableEvents);

        if ($ruleType === 'min_events' && $category === 'relay') {
            return []; // A swimmer does not enter relays, so could never do what it asks.
        }

        $applicableCombos = !empty($itemComboIds)
            ? array_intersect(array_keys($combos), $itemComboIds)
            : [];
        $countCombos = count($applicableCombos);

        $desc = $this->_describe($group);

        // ── Enforce max_events ────────────────────────────────────────────────
        if ($ruleType === 'max_events' && $group->max_allowed !== null) {
            if ($countEvents > (int)$group->max_allowed) {
                $catNote = match ($category) {
                    'individual' => ' ' . __('(individual events)'),
                    'relay'      => ' ' . __('(relay events)'),
                    default      => '',
                };
                $errors[] = __(
                    'Rule "{0}": you may enter at most {1}{2} event(s) (you entered {3}).',
                    $desc,
                    $group->max_allowed,
                    $catNote,
                    $countEvents
                );
            }
        }

        // ── Enforce min_events ────────────────────────────────────────────────
        if ($ruleType === 'min_events' && $group->min_required !== null) {
            if ($countEvents < (int)$group->min_required) {
                $catNote = match ($category) {
                    'individual' => ' ' . __('(individual events)'),
                    'relay'      => ' ' . __('(relay events)'),
                    default      => '',
                };
                $errors[] = __(
                    'Rule "{0}": you must enter at least {1}{2} event(s) (you entered {3}).',
                    $desc,
                    $group->min_required,
                    $catNote,
                    $countEvents
                );
            }
        }

        // ── Enforce max_combos ────────────────────────────────────────────────
        if ($ruleType === 'max_combos' && $group->max_allowed !== null) {
            $totalCombos = count($combos);
            if ($totalCombos > (int)$group->max_allowed) {
                $errors[] = __(
                    'Rule "{0}": you may select at most {1} combo(s) (you selected {2}).',
                    $desc,
                    $group->max_allowed,
                    $totalCombos
                );
            }
        }

        // ── Enforce exclusive (XOR: at most one from the set) ─────────────────
        // An event entered in two sessions does not exclude itself, here or on the registration page.
        $countChoices = count(array_unique(array_column($applicableEvents, 'swim_event'))) + $countCombos;
        if ($ruleType === 'exclusive' && $countChoices > 1) {
            $errors[] = __(
                'Rule "{0}": these events are mutually exclusive — you may only select one (you selected {1}).',
                $desc,
                $countChoices,
            );
        }

        return $errors;
    }

    /**
     * The rules that the meet's entries do not follow: entries made before a rule was there, imported,
     * or accepted while it was not applied.
     *
     * A cancelled registration is left out, and one with nothing chosen yet, which would be short of
     * every minimum.
     *
     * @return array<string, list<string>> The rules' descriptions, by registration id.
     */
    public function brokenRules(int $meetId): array
    {
        $groups = $this->_groups($meetId);
        if ($groups === []) {
            return [];
        }
        $registrations = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->find()
            ->contain(['MeetRegistrationEvents', 'MeetRegistrationEventCombos'])
            ->innerJoinWith('MeetSwimmers')
            ->where([
                'MeetSwimmers.meet_id' => $meetId,
                'MeetSwimmerRegistrations.registration_status !=' => 'cancelled',
            ])
            ->all();
        $chosen = [];
        foreach ($registrations as $registration) {
            $events = array_column($registration->get('meet_registration_events'), 'meet_session_event_id');
            $combos = array_column($registration->get('meet_registration_event_combos'), 'meet_event_combo_id');
            if ($events || $combos) {
                $chosen[$registration->get('id')] = [array_flip($events), array_flip($combos)];
            }
        }
        if ($chosen === []) {
            return [];
        }
        $allEvents = $this->_selectedEvents(array_keys(array_replace(...array_column($chosen, 0))));
        $allCombos = $this->_comboSessions(array_keys(array_replace(...array_column($chosen, 1))));

        $broken = [];
        foreach ($chosen as $id => [$events, $combos]) {
            foreach ($groups as $group) {
                $errors = $this->_evaluateGroup(
                    $group,
                    array_intersect_key($allEvents, $events),
                    array_intersect_key($allCombos, $combos),
                );
                if ($errors) {
                    $broken[$id][] = $this->_describe($group);
                }
            }
        }

        return $broken;
    }

    /**
     * The swimmers the relay teams put past one of the meet's limits: too many relays, or too many
     * events with their own entries counted. Whoever makes up the teams is the only one who can see it.
     *
     * @return array<string, list<string>> The rules' descriptions, by meet swimmer id.
     */
    public function relaysOverTheLimit(int $meetId): array
    {
        $groups = array_filter(
            $this->_groups($meetId),
            fn(MeetRuleGroup $group): bool => $group->rule_type === 'max_events'
                && $group->event_category !== 'individual',
        );
        if ($groups === []) {
            return [];
        }
        $locator = TableRegistry::getTableLocator();
        $relays = $locator->get('MeetRelayTeamMembers')->unhydratedFind()
            ->select(['swimmer' => 'MeetSwimmers.id', 'event' => 'MeetRelayTeams.meet_session_event_id'])
            ->innerJoinWith('MeetSwimmers')
            ->innerJoinWith('MeetRelayTeams')
            ->where(['MeetSwimmers.meet_id' => $meetId])
            ->all();
        $chosen = [];
        foreach ($relays as $row) {
            $chosen[(string)$row['swimmer']][(int)$row['event']] = true;
        }
        if ($chosen === []) {
            return [];
        }
        $own = $locator->get('MeetRegistrationEvents')->unhydratedFind()
            ->select([
                'swimmer' => 'MeetSwimmerRegistrations.meet_swimmer_id',
                'event' => 'MeetRegistrationEvents.meet_session_event_id',
            ])
            ->innerJoinWith('MeetSwimmerRegistrations')
            ->where([
                'MeetSwimmerRegistrations.meet_swimmer_id IN' => array_keys($chosen),
                'MeetSwimmerRegistrations.registration_status' => 'confirmed',
            ])
            ->all();
        foreach ($own as $row) {
            $chosen[(string)$row['swimmer']][(int)$row['event']] = true;
        }
        $events = $this->_selectedEvents(array_keys(array_replace(...array_values($chosen))));

        $over = [];
        foreach ($chosen as $swimmer => $theirs) {
            foreach ($groups as $group) {
                if ($this->_evaluateGroup($group, array_intersect_key($events, $theirs), [])) {
                    $over[$swimmer][] = $this->_describe($group);
                }
            }
        }

        return $over;
    }

    /**
     * @return list<\App\Model\Entity\MeetRuleGroup>
     */
    private function _groups(int $meetId): array
    {
        /** @var list<\App\Model\Entity\MeetRuleGroup> $groups */
        $groups = TableRegistry::getTableLocator()->get('MeetRuleGroups')
            ->find()
            ->where(['meet_id' => $meetId])
            ->contain(['MeetRuleItems'])
            ->all()
            ->toList();

        return $groups;
    }

    private function _describe(MeetRuleGroup $group): string
    {
        return $group->description ?: __('Rule #{0}', $group->id);
    }
}
