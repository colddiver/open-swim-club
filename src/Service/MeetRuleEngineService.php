<?php
declare(strict_types=1);

namespace App\Service;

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
        $groups = TableRegistry::getTableLocator()->get('MeetRuleGroups')
            ->find()
            ->where(['meet_id' => $meetId])
            ->contain(['MeetRuleItems'])
            ->all();

        // Build a map of session_event_id → is_relay (for category filtering)
        $relayMap = $this->_buildRelayMap($selectedSessionEventIds);

        $errors = [];
        foreach ($groups as $group) {
            foreach ($this->_evaluateGroup($group, $selectedSessionEventIds, $selectedComboIds, $relayMap) as $error) {
                $errors[] = $error;
            }
        }

        return $errors;
    }

    /**
     * Build a map of meet_session_event_id → bool(is_relay) for the given IDs.
     *
     * @param int[] $sessionEventIds
     * @return array<int, bool>
     */
    private function _buildRelayMap(array $sessionEventIds): array
    {
        if (empty($sessionEventIds)) {
            return [];
        }
        $rows = TableRegistry::getTableLocator()->get('MeetSessionEvents')
            ->unhydratedFind()
            ->select(['MeetSessionEvents.id', 'SwimEventDefinitions.is_relay'])
            ->join([
                'SwimEvents' => [
                    'table'      => 'swim_events',
                    'type'       => 'LEFT',
                    'conditions' => 'SwimEvents.id = MeetSessionEvents.swim_event_id',
                ],
                'SwimEventDefinitions' => [
                    'table'      => 'swim_event_definitions',
                    'type'       => 'LEFT',
                    'conditions' => 'SwimEventDefinitions.id = SwimEvents.swim_event_definition_id',
                ],
            ])
            ->where(['MeetSessionEvents.id IN' => $sessionEventIds])
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['id']] = !empty($row['SwimEventDefinitions']['is_relay']);
        }
        return $map;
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
     * event_category (null/'all', 'individual', 'relay') filters which events count.
     *
     * @param \App\Model\Entity\MeetRuleGroup $group
     * @param int[] $selectedSessionEventIds
     * @param int[] $selectedComboIds
     * @param array<int, bool> $relayMap  sessionEventId → is_relay
     * @return string[]
     */
    private function _evaluateGroup($group, array $selectedSessionEventIds, array $selectedComboIds, array $relayMap): array
    {
        $errors    = [];
        $items     = $group->meet_rule_items ?? [];
        $ruleType  = $group->rule_type ?? '';
        $category  = $group->event_category ?? null; // null or 'all' = no filter

        // ── Build the set of applicable session event IDs ─────────────────────
        // If rule has explicit items, restrict to those; otherwise apply to all selected.
        $itemEventIds  = [];
        $itemComboIds  = [];
        foreach ($items as $item) {
            if ($item->item_type === 'session_event') {
                $itemEventIds[] = (int)$item->item_id;
            } elseif ($item->item_type === 'combo') {
                $itemComboIds[] = (int)$item->item_id;
            }
        }

        $applicableEvents = !empty($itemEventIds)
            ? array_intersect($selectedSessionEventIds, $itemEventIds)
            : $selectedSessionEventIds;

        // Apply event_category filter
        if ($category === 'individual') {
            $applicableEvents = array_filter($applicableEvents, fn($id) => !($relayMap[$id] ?? false));
        } elseif ($category === 'relay') {
            $applicableEvents = array_filter($applicableEvents, fn($id) => ($relayMap[$id] ?? false));
        }
        $countEvents = count($applicableEvents);

        $applicableCombos = !empty($itemComboIds)
            ? array_intersect($selectedComboIds, $itemComboIds)
            : [];
        $countCombos = count($applicableCombos);

        $desc = $group->description ?: __('Rule #{0}', $group->id);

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
            $totalCombos = count($selectedComboIds);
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
        if ($ruleType === 'exclusive' && ($countEvents + $countCombos) > 1) {
            $errors[] = __(
                'Rule "{0}": these events are mutually exclusive — you may only select one (you selected {1}).',
                $desc,
                $countEvents + $countCombos
            );
        }

        return $errors;
    }

    /**
     * Quick check: does the swimmer's current registration violate any rules?
     *
     * Loads existing events and combos from the DB.
     *
     * @param int $meetId
     * @param int $meetSwimmerId
     * @return string[]
     */
    public function validateExisting(int $meetId, int $meetSwimmerId): array
    {
        $sessionEventIds = TableRegistry::getTableLocator()->get('MeetRegistrationEvents')
            ->find()
            ->where(['meet_swimmer_id' => $meetSwimmerId, 'status !=' => 'scratched'])
            ->extract('meet_session_event_id')
            ->toArray();

        $comboIds = TableRegistry::getTableLocator()->get('MeetRegistrationEventCombos')
            ->find()
            ->where(['meet_swimmer_id' => $meetSwimmerId, 'status !=' => 'scratched'])
            ->extract('meet_event_combo_id')
            ->toArray();

        return $this->validate($meetId, $meetSwimmerId, $sessionEventIds, $comboIds);
    }
}
