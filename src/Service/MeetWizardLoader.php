<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Reads a meet into the steps of its wizard, for editing it. MeetWizardSaver writes them back.
 */
final class MeetWizardLoader
{
    use LocatorAwareTrait;

    public function load(int $meetId): array
    {
        /** @var \App\Model\Entity\Meet $meet */
        $meet = $this->fetchTable('Meets')
            ->find('translations')
            ->where(['Meets.id' => $meetId])
            ->contain([
                'MeetSessions' => fn($q) => $q
                    ->find('translations')
                    ->contain([
                        'MeetSessionEvents' => fn($q2) => $q2->orderBy([
                            'MeetSessionEvents.display_order' => 'ASC',
                            'MeetSessionEvents.event_number' => 'ASC',
                            'MeetSessionEvents.event_letter' => 'ASC',
                        ]),
                        'MeetSessionRoleRequirements',
                        'MeetEventCombos' => fn($q2) => $q2
                            ->find('translations')
                            ->contain(['MeetEventComboItems' => ['MeetSessionEvents']]),
                    ]),
                'MeetRuleGroups' => ['MeetRuleItems'],
                'MeetFees',
                'StoreProducts',
                'Places' => ['Locations'],
            ])
            ->firstOrFail();

        // ── Step 1: Basic meet info ───────────────────────────────────────────
        $allTrans = $meet->get('_translations') ?? [];
        $translations = [];
        foreach ($allTrans as $locale => $t) {
            $translations[$locale] = [
                'name'        => $t->name        ?? '',
                'description' => $t->description ?? '',
                'url'         => $t->url         ?? '',
            ];
        }

        // Base swimmer fee: load from meet_fees record with fee_type = 'base'
        $baseFeeRecord = null;
        foreach ($meet->meet_fees as $mf) {
            if ($mf->fee_type === 'base') {
                $baseFeeRecord = $mf;
                break;
            }
        }

        $step1 = [
            '_translations'                => $translations,
            'start_datetime' => $meet->start_datetime?->format('Y-m-d H:i:s') ?? '',
            'end_datetime' => $meet->end_datetime?->format('Y-m-d H:i:s') ?? '',
            'registration_deadline' => $meet->registration_deadline?->format('Y-m-d H:i:s') ?? '',
            'registration_change_deadline' => $meet->registration_change_deadline?->format('Y-m-d H:i:s') ?? '',
            'manager_name'                 => $meet->manager_name  ?? '',
            'manager_email'                => $meet->manager_email ?? '',
            'age_rule'                     => $meet->age_rule      ?? 'age_on_dec31',
            'age_rule_date'                => $meet->age_rule_date ? $meet->age_rule_date->format('Y-m-d') : '',
            'place_id'                  => $meet->place_id ?? '',
            '_place_name'               => $meet->place ? ($meet->place->name ?? '') : '',
            'swim_course_id'               => $meet->swim_course_id ?? '',
            'is_externally_hosted'         => $meet->is_externally_hosted ? '1' : '0',
            'has_club_registration'        => $meet->has_club_registration ? '1' : '0',
            'base_swimmer_fee'             => $baseFeeRecord ? (string)$baseFeeRecord->amount : '',
            'is_published'                 => $meet->is_published ? '1' : '0',
            'place_type_id'             => $meet->place_type_id ?? '',
            '_pkg_file'                    => $meet->meet_package_file ?? '',
            '_pkg_dir'                     => $meet->meet_package_dir  ?? '',
        ];

        // ── Step 2: Sessions ─────────────────────────────────────────────────
        $sessions = [];
        foreach ($meet->meet_sessions as $idx => $s) {
            $sTrans = $s->get('_translations') ?? [];
            $sessionTrans = [];
            foreach ($sTrans as $locale => $t) {
                $sessionTrans[$locale] = [
                    'name'        => $t->name        ?? '',
                    'event_notes' => $t->event_notes ?? '',
                ];
            }
            $sessions[$idx] = [
                '_db_id'              => $s->id,
                '_translations'       => $sessionTrans,
                'swim_course_id'      => $s->swim_course_id,
                'date'                => $s->date       ? $s->date->format('Y-m-d') : '',
                'start_time'          => $s->start_time ? $s->start_time->format('H:i') : '',
                'end_time'            => $s->end_time   ? $s->end_time->format('H:i') : '',
                'warm_up_start_time'  => $s->warm_up_start_time ? $s->warm_up_start_time->format('H:i') : '',
                'warm_up_end_time'    => $s->warm_up_end_time   ? $s->warm_up_end_time->format('H:i')   : '',
                'place_id'         => $s->place_id         ?? '',
                'place_hourly_cost' => $s->place_hourly_cost ?? '',
                'lanes'               => $s->lanes ?? '[]',
            ];
        }
        $step2 = ['sessions' => $sessions];

        // ── Step 3: Assignments, pauses, event notes, combos ─────────────────
        $assignments  = [];
        $pauses       = [];
        $eventNotes   = [];
        $combos       = [];
        $pauseCounter = 0;
        $comboCounter = 0;

        foreach ($meet->meet_sessions as $idx => $s) {
            // Assignments
            foreach ($s->meet_session_events as $mse) {
                $key = $idx . '_' . $mse->swim_event_id;
                $assignments[$key] = [
                    'session_index' => (string)$idx,
                    'swim_event_id' => (string)$mse->swim_event_id,
                    'event_number'  => (string)($mse->event_number ?? ''),
                    'is_open'       => !empty($mse->is_open) ? '1' : '',
                    'sort_order'    => (string)($mse->display_order ?? $mse->event_number ?? 0),
                ];
            }

            // Pauses (stored as JSON in the session column)
            $pauseData = json_decode($s->pauses ?? '[]', true) ?? [];
            foreach ($pauseData as $p) {
                $pKey = $idx . '_p' . $pauseCounter;
                $pauses[$pKey] = [
                    'session_index'    => (string)$idx,
                    'sort_order'       => (string)($p['sort_order'] ?? 0),
                    'duration_minutes' => (string)($p['duration_minutes'] ?? 5),
                ];
                $pauseCounter++;
            }

            // Event notes from session translations
            $sTrans = $s->get('_translations') ?? [];
            foreach ($sTrans as $locale => $t) {
                if (!empty($t->event_notes)) {
                    $eventNotes[$idx][$locale] = $t->event_notes;
                }
            }

            // Combos
            foreach ($s->meet_event_combos as $combo) {
                $ci        = $comboCounter++;
                $cTrans    = $combo->get('_translations') ?? [];
                $comboTrans = [];
                foreach ($cTrans as $locale => $t) {
                    $comboTrans[$locale] = ['name' => $t->name ?? ''];
                }
                $swimEventIds = array_map(
                    fn($item) => $item->meet_session_event->swim_event_id ?? null,
                    $combo->meet_event_combo_items ?? [],
                );
                $swimEventIds = array_filter($swimEventIds);

                $combos[$ci] = [
                    '_translations'  => $comboTrans,
                    'session_index'  => (string)$idx,
                    'fee'            => $combo->fee            ?? '',
                    'event_number'   => $combo->event_number   ?? '',
                    'swim_event_ids' => array_values($swimEventIds),
                ];
            }
        }

        $step3 = [
            'assignments' => $assignments,
            'pauses'      => $pauses,
            'event_notes' => $eventNotes,
            'combos'      => $combos,
        ];

        // ── Step 4: Registration rules ───────────────────────────────────────
        // Build a map of DB session ID → wizard session index
        $sessionDbIdToIdx = [];
        foreach ($meet->meet_sessions as $idx => $s) {
            $sessionDbIdToIdx[$s->id] = $idx;
        }

        $rules = [];
        foreach ($meet->meet_rule_groups as $rIdx => $group) {
            $items = [];
            foreach ($group->meet_rule_items as $item) {
                $items[] = [
                    'item_type' => $item->item_type,
                    'item_id'   => $item->item_id,
                ];
            }
            $rules[$rIdx] = [
                'rule_type'      => $group->rule_type      ?? '',
                'scope'          => $group->scope          ?? 'meet',
                'session_idx'    => $group->session_id ? ($sessionDbIdToIdx[$group->session_id] ?? null) : null,
                'logic'          => $group->logic          ?? 'OR',
                'event_category' => $group->event_category ?? null,
                'min_required'   => $group->min_required   ?? '',
                'max_allowed'    => $group->max_allowed    ?? '',
                'description'    => $group->description    ?? '',
                'items'          => $items,
            ];
        }
        $step4 = ['rules' => $rules];

        // ── Step 5: Volunteering + Tech Meeting ──────────────────────────────
        $requirements = [];
        $techMeeting  = [];
        foreach ($meet->meet_sessions as $idx => $s) {
            foreach ($s->meet_session_role_requirements as $req) {
                $requirements[$idx][$req->meet_role_id] = [
                    'enabled' => '1',
                    'count'   => (string)$req->required_count,
                ];
            }

            // Tech meeting data per session
            $tmTrans = [];
            $sTrans  = $s->get('_translations') ?? [];
            foreach ($sTrans as $locale => $t) {
                if (!empty($t->additional_instructions)) {
                    $tmTrans[$locale] = ['additional_instructions' => $t->additional_instructions];
                }
            }
            $techMeeting[$idx] = [
                'place_id'    => $s->tech_meeting_place_id ?? '',
                'datetime'       => $s->tech_meeting_datetime
                    ? $s->tech_meeting_datetime->format('Y-m-d H:i:s')
                    : '',
                '_translations'  => $tmTrans,
            ];
        }
        $step5 = ['requirements' => $requirements, 'tech_meeting' => $techMeeting];

        // ── Step 6: Store products + group order ─────────────────────────────
        // Regular products come from the meets_store_products join table
        $regularProductIds = array_map(fn($p) => $p->id, $meet->store_products ?? []);

        // Group order products: find distinct store_product_id values via join
        /** @var \App\Model\Entity\StoreGroupOrder|null $groupOrder */
        $groupOrder = $this->fetchTable('StoreGroupOrders')
            ->find()
            ->where(['meet_id' => $meetId])
            ->first();
        $groupProductIds = [];
        if ($groupOrder) {
            // Collect variant IDs for this group order, then map to product IDs
            $variantIds = $this->fetchTable('StoreGroupOrderItems')
                ->unhydratedFind()
                ->select(['store_product_variant_id'])
                ->where(['store_group_order_id' => $groupOrder->id])
                ->all()
                ->map(fn($r) => $r['store_product_variant_id'])
                ->toArray();

            if (!empty($variantIds)) {
                $groupProductIds = $this->fetchTable('StoreProductVariants')
                    ->unhydratedFind()
                    ->select(['store_product_id'])
                    ->where(['StoreProductVariants.id IN' => $variantIds])
                    ->all()
                    ->reduce(function (array $carry, array $row): array {
                        $pid = $row['store_product_id'];
                        if (!in_array($pid, $carry, true)) {
                            $carry[] = $pid;
                        }

                        return $carry;
                    }, []);
            }
        }
        $step6 = [
            'regular_product_ids' => $regularProductIds,
            'group_product_ids'   => $groupProductIds,
            'deadline'            => $groupOrder?->deadline?->format('Y-m-d\TH:i') ?? '',
        ];

        // ── Step 7: Financials ───────────────────────────────────────────────
        // Load additional fees (exclude 'base' — that lives in step1.base_swimmer_fee)
        $fees = [];
        foreach ($meet->meet_fees as $fee) {
            if ($fee->fee_type === 'base') {
                continue;
            }
            $fees[] = [
                'fee_type' => $fee->fee_type,
                'amount'   => $fee->amount,
                'label'    => $fee->label ?? '',
            ];
        }

        // Load per-session facility costs indexed by wizard session index
        $placeCosts = [];
        foreach ($meet->meet_sessions as $idx => $s) {
            if ($s->place_hourly_cost !== null) {
                $placeCosts[$idx] = (string)$s->place_hourly_cost;
            }
        }

        $step7 = [
            'fees'                  => $fees,
            'per_meet_sanction_fee' => $meet->per_meet_sanction_fee ?? '',
            'per_swimmer_fee'       => $meet->per_swimmer_fee       ?? '',
            'place_costs'        => $placeCosts,
        ];

        return compact('step1', 'step2', 'step3', 'step4', 'step5', 'step6', 'step7');
    }

    /**
     * What the meet is now, as one string: the meet's own stamp, and every session and event with
     * theirs. The edit wizard keeps the one it opened with, and a copy whose fingerprint no longer
     * matches is out of date (see editWizard()).
     *
     * Ids as well as stamps, so an event added or deleted shows even within the same second.
     */
    public function fingerprint(int $meetId): string
    {
        $meet = $this->fetchTable('Meets')->find()
            ->select(['Meets.id', 'Meets.modified'])
            ->where(['Meets.id' => $meetId])
            ->firstOrFail();
        $sessions = $this->fetchTable('MeetSessions')->unhydratedFind()
            ->select(['MeetSessions.id', 'MeetSessions.modified'])
            ->where(['MeetSessions.meet_id' => $meetId])
            ->orderBy(['MeetSessions.id' => 'ASC'])
            ->all()
            ->toList();
        $sessionIds = array_column($sessions, 'id');
        $events = $sessionIds === [] ? [] : $this->fetchTable('MeetSessionEvents')->unhydratedFind()
            ->select(['MeetSessionEvents.id', 'MeetSessionEvents.modified'])
            ->where(['MeetSessionEvents.meet_session_id IN' => $sessionIds])
            ->orderBy(['MeetSessionEvents.id' => 'ASC'])
            ->all()
            ->toList();

        return sha1((string)json_encode([$meet->get('modified'), $sessions, $events]));
    }
}
