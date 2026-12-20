<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Meet;
use Cake\Database\Exception\QueryException;
use Cake\Datasource\EntityInterface;
use Cake\Log\Log;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;
use Cake\Utility\Hash;
use Cake\Utility\Text;
use IntlDateFormatter;

/**
 * Saves a meet, and everything the meet wizards ask about it, from the wizard's steps: all of it or
 * none.
 *
 * Both wizards save through here, the one that makes a meet and the one that edits it. Each row is
 * checked: one that is refused undoes the rest and is said to be in its step (MeetWizardRefused), so
 * that a meet is never short of the fee, session or rule that could not be saved.
 *
 * A session and an event keep their ids, since volunteers sign up to the one and relay teams are
 * entered in the other. What nothing points at (fees, rules, combos, role requirements, products) is
 * made again.
 */
final class MeetWizardSaver
{
    use LocatorAwareTrait;

    private const OPEN_WATER = 2;
    private const RULE_CATEGORIES = ['all', 'individual', 'relay'];

    /**
     * The step being saved, for what the database itself refuses.
     */
    private int $step = 1;

    /**
     * @param array<string, mixed> $data The wizard's data, keyed step1..step8.
     * @param string|null $userId Who is saving.
     */
    public function __construct(private readonly array $data, private readonly ?string $userId)
    {
    }

    /**
     * @param \App\Model\Entity\Meet $meet The meet being edited, or a new one.
     * @param array{0: string|null, 1: string|null} $package The meet document's file and folder.
     * @param array<string, mixed> $locks What is not to be touched: `sessions` (with their events, rules and
     *   fees) and `store`.
     * @param callable|null $then More to save with it.
     * @return array{sessions: list<string>, events: int} What the steps no longer have and was kept,
     *   because somebody signed up for it.
     * @throws \App\Service\MeetWizardRefused When something could not be saved; nothing then is.
     */
    public function save(Meet $meet, array $package, array $locks = [], ?callable $then = null): array
    {
        try {
            return $this->fetchTable('Meets')->getConnection()->transactional(
                function () use ($meet, $package, $locks, $then): array {
                    $this->step = 1;
                    $this->saveMeet($meet, $package);
                    $kept = $this->saveSteps($meet, !empty($locks['sessions']), !empty($locks['store']));
                    $this->step = 8;
                    if ($then !== null) {
                        $then();
                    }

                    return $kept;
                },
            );
        } catch (QueryException | PersistenceFailedException $e) {
            Log::error('[MeetWizard] step ' . $this->step . ' not saved: ' . $e->getMessage(), ['exception' => $e]);
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            throw new MeetWizardRefused($this->step, __('Nothing was saved: something in this step could not be. Check it, and save again.'), $e);
        }
    }

    /**
     * @param array{0: string|null, 1: string|null} $package
     */
    private function saveMeet(Meet $meet, array $package): void
    {
        $s1 = $this->data['step1'] ?? [];
        $s7 = $this->data['step7'] ?? [];
        $meets = $this->fetchTable('Meets');
        $meets->patchEntity($meet, [
            '_translations' => $s1['_translations'] ?? [],
            'start_datetime' => $s1['start_datetime'] ?? null ?: null,
            'end_datetime' => $s1['end_datetime'] ?? null ?: null,
            'registration_deadline' => $s1['registration_deadline'] ?? null ?: null,
            'registration_change_deadline' => $s1['registration_change_deadline'] ?? null ?: null,
            'manager_name' => $s1['manager_name'] ?? null ?: null,
            'manager_email' => $s1['manager_email'] ?? null ?: null,
            'age_rule' => $s1['age_rule'] ?? null ?: 'age_on_dec31',
            'age_rule_date' => $s1['age_rule_date'] ?? null ?: null,
            'place_id' => $s1['place_id'] ?? null ?: null,
            'swim_course_id' => $s1['swim_course_id'] ?? null ?: null,
            'is_externally_hosted' => empty($s1['is_externally_hosted']) ? 0 : 1,
            'has_club_registration' => empty($s1['has_club_registration']) ? 0 : 1,
            'per_meet_sanction_fee' => $s7['per_meet_sanction_fee'] ?? null ?: null,
            'per_swimmer_fee' => $s7['per_swimmer_fee'] ?? null ?: null,
            'is_published' => empty($s1['is_published']) ? 0 : 1,
            'place_type_id' => $s1['place_type_id'] ?? null ?: null,
        ]);
        // Set rather than marshalled: Proffer takes neither from request data.
        $meet->set('meet_package_file', $package[0]);
        $meet->set('meet_package_dir', $package[1]);
        $meet->set('modified_by', $this->userId);
        $this->write($meets, $meet, __('the meet'));

        // The sanction fee is a real cost the club owes the moment the meet is set up, so it is filed as
        // an expense rather than left for a treasurer to remember. Saving again corrects it.
        (new MeetFinanceService())->syncSanctionFeeExpense($meet, $this->userId);
    }

    /**
     * @return array{sessions: list<string>, events: int}
     */
    private function saveSteps(Meet $meet, bool $sessionsLocked, bool $storeLocked): array
    {
        $kept = ['sessions' => [], 'events' => 0];
        // A meet each swimmer enters with its host has no session steps: its sessions are the host's
        // file's, and are kept.
        $hasSessionSteps = !$meet->is_externally_hosted || $meet->has_club_registration;

        if (!$sessionsLocked) {
            $this->step = 4;
            $rules = $this->fetchTable('MeetRuleGroups');
            foreach ($rules->find()->where(['meet_id' => $meet->id])->all() as $group) {
                $rules->deleteOrFail($group);
            }
            if ($hasSessionSteps) {
                $this->step = 2;
                [$sessionIds, $eventIds, $kept] = $this->saveSessions($meet);
                $this->saveCombos($sessionIds, $eventIds);
                $this->saveRules($meet, $sessionIds);
                if (!$meet->is_externally_hosted) {
                    $this->saveRoleRequirements($sessionIds);
                }
            }
        }
        if (!$storeLocked) {
            $this->step = 6;
            $this->saveProducts($meet);
        }
        if (!$sessionsLocked) {
            $this->step = 7;
            $this->saveFees($meet);
        }

        return $kept;
    }

    /**
     * Save one row, or say which it was and why not.
     */
    private function write(Table $table, EntityInterface $entity, string $what): void
    {
        if ($table->save($entity)) {
            return;
        }
        $reasons = array_unique(array_filter(Hash::flatten($entity->getErrors()), is_string(...)));
        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        throw new MeetWizardRefused($this->step, __('Nothing was saved, because of {0}: {1} Correct it here, and save again.', $what, self::sentence($reasons)));
    }

    /**
     * @param array<string> $reasons
     */
    private static function sentence(array $reasons): string
    {
        $said = $reasons === [] ? __('it was refused') : implode('; ', $reasons);

        return rtrim($said, '.') . '.';
    }

    /**
     * What a session is called in a message: its name, its day, or its number.
     *
     * @param array<string, mixed> $row The session's row in step 2.
     */
    private function sessionName(int|string $idx, array $row): string
    {
        $names = array_filter(array_column($row['_translations'] ?? [], 'name'));

        return __('session {0}', reset($names) ?: $row['date'] ?? null ?: (int)$idx + 1);
    }

    /**
     * @param array<int|string, int> $sessionIds Session ids by wizard index.
     * @param array<int|string, array<int|string, int>> $eventIds Event ids by session index and swim event.
     */
    private function saveCombos(array $sessionIds, array $eventIds): void
    {
        $this->step = 3;
        $combos = $this->fetchTable('MeetEventCombos');
        $items = $this->fetchTable('MeetEventComboItems');
        foreach ($this->data['step3']['combos'] ?? [] as $row) {
            $idx = $row['session_index'] ?? null;
            $names = array_filter(array_column($row['_translations'] ?? [], 'name'));
            if ($idx === null || !isset($sessionIds[$idx]) || $names === []) {
                continue;
            }
            $what = __('combo {0}', reset($names));
            $combo = $combos->newEntity([
                '_translations' => $row['_translations'],
                'meet_session_id' => $sessionIds[$idx],
                'fee' => $row['fee'] ?? null ?: null,
                'event_number' => $row['event_number'] ?? null ?: null,
            ]);
            $this->stamp($combo);
            $this->write($combos, $combo, $what);
            foreach ($row['swim_event_ids'] ?? [] as $swimEventId) {
                // An event taken out of the session is out of its combos too.
                if (isset($eventIds[$idx][$swimEventId])) {
                    $this->write($items, $items->newEntity([
                        'combo_id' => $combo->get('id'),
                        'meet_session_event_id' => $eventIds[$idx][$swimEventId],
                    ]), $what);
                }
            }
        }
    }

    /**
     * @param array<int|string, int> $sessionIds Session ids by wizard index.
     */
    private function saveRules(Meet $meet, array $sessionIds): void
    {
        $this->step = 4;
        $groups = $this->fetchTable('MeetRuleGroups');
        $items = $this->fetchTable('MeetRuleItems');
        foreach ($this->data['step4']['rules'] ?? [] as $n => $row) {
            if (empty($row['rule_type'])) {
                continue;
            }
            $what = __('rule {0}', $row['description'] ?? null ?: (int)$n + 1);
            $scope = $row['scope'] ?? 'meet';
            $category = $row['event_category'] ?? '';
            $group = $groups->newEntity([
                'meet_id' => $meet->id,
                'session_id' => $scope === 'session' ? ($sessionIds[$row['session_idx'] ?? ''] ?? null) : null,
                'rule_type' => $row['rule_type'],
                'scope' => $scope,
                'logic' => $row['logic'] ?? 'OR',
                'event_category' => in_array($category, self::RULE_CATEGORIES, true) ? $category : null,
                'min_required' => (int)($row['min_required'] ?? 0) ?: null,
                'max_allowed' => (int)($row['max_allowed'] ?? 0) ?: null,
                'description' => $row['description'] ?? null ?: null,
            ]);
            $this->stamp($group);
            $this->write($groups, $group, $what);
            foreach ($row['items'] ?? [] as $item) {
                if (!empty($item['item_type'])) {
                    $this->write($items, $items->newEntity([
                        'meet_rule_group_id' => $group->get('id'),
                        'item_type' => $item['item_type'],
                        'item_id' => isset($item['item_id']) ? (int)$item['item_id'] : null,
                    ]), $what);
                }
            }
        }
    }

    /**
     * How many volunteers each session needs, by role.
     *
     * @param array<int|string, int> $sessionIds Session ids by wizard index.
     */
    private function saveRoleRequirements(array $sessionIds): void
    {
        $this->step = 5;
        $requirements = $this->fetchTable('MeetSessionRoleRequirements');
        foreach ($this->data['step5']['requirements'] ?? [] as $idx => $roles) {
            foreach (isset($sessionIds[$idx]) ? $roles : [] as $roleId => $row) {
                $count = (int)($row['count'] ?? 1);
                if (!empty($row['enabled']) && $count > 0) {
                    $this->write($requirements, $requirements->newEntity([
                        'meet_session_id' => $sessionIds[$idx],
                        'meet_role_id' => (int)$roleId,
                        'required_count' => $count,
                    ]), __('the volunteers needed'));
                }
            }
        }
    }

    /** The products sold with an entry, and the group order: none at a meet another club hosts. */
    private function saveProducts(Meet $meet): void
    {
        /** @var \App\Model\Table\MeetsTable $meets */
        $meets = $this->fetchTable('Meets');
        /** @var \App\Model\Entity\Meet $current */
        $current = $meets->get($meet->id, contain: ['StoreProducts']);
        if ($current->store_products) {
            $meets->StoreProducts->unlink($current, $current->store_products);
        }
        $chosen = $meet->is_externally_hosted ? [] : (array)($this->data['step6'] ?? []);
        $ids = array_filter($chosen['regular_product_ids'] ?? []);
        if ($ids !== []) {
            $products = $this->fetchTable('StoreProducts')->find()->where(['StoreProducts.id IN' => $ids])->all();
            $meets->StoreProducts->link($meets->get($meet->id), $products->toList());
        }
        $this->saveGroupOrder((int)$meet->id, $chosen);
    }

    /** The base fee of step 1, and the fees of step 7. */
    private function saveFees(Meet $meet): void
    {
        $fees = $this->fetchTable('MeetFees');
        // Change History has the fees that replace them.
        $fees->deleteAll(['meet_id' => $meet->id]);
        $base = (string)($this->data['step1']['base_swimmer_fee'] ?? '');
        $rows = $base === '' ? [] : [['fee_type' => 'base', 'amount' => (float)$base]];
        foreach (array_merge($rows, $this->data['step7']['fees'] ?? []) as $n => $row) {
            if (empty($row['fee_type'])) {
                continue;
            }
            $label = $row['label'] ?? null ?: null;
            $fee = $fees->newEntity([
                'meet_id' => $meet->id,
                'fee_type' => $row['fee_type'],
                'amount' => $row['amount'] ?? 0,
                'label' => $label,
            ]);
            $this->stamp($fee);
            $name = (string)($label ?? ($base === '' ? $n + 1 : $n));
            $this->write($fees, $fee, __('fee {0}', mb_substr($name, 0, 60)));
        }
    }

    private function stamp(EntityInterface $entity): void
    {
        $entity->set('created_by', $this->userId);
        $entity->set('modified_by', $this->userId);
    }

    /**
     * Save the wizard's sessions, and the events in them, onto the meet's own.
     *
     * Each keeps its id where the meet has it already: volunteers sign up to a session and relay teams
     * are entered in an event, and the database deletes both with the row they are on. The sessions'
     * combos and role requirements, which nothing points at, are cleared for the caller to make again.
     *
     * @return array{
     *     0: array<int|string, int>,
     *     1: array<int|string, array<int|string, int>>,
     *     2: array{sessions: list<string>, events: int}
     * } Session ids by wizard index; event ids by session index and swim event; what was not removed.
     */
    private function saveSessions(Meet $meet): array
    {
        $sessionsTable = $this->fetchTable('MeetSessions');
        $existing = [];
        $meetSessions = $sessionsTable->find('translations')->where(['MeetSessions.meet_id' => $meet->id])->all();
        foreach ($meetSessions as $session) {
            $existing[(int)$session->get('id')] = $session;
        }
        // Read before any session goes, with its events: see saveSessionEvents().
        $ages = $this->agesByEvent(array_keys($existing));

        $sessionIds = [];
        foreach ($this->data['step2']['sessions'] ?? [] as $idx => $row) {
            $names = array_filter(array_column($row['_translations'] ?? [], 'name'));
            if ($names === [] && empty($row['date'])) {
                continue;
            }
            $session = $existing[(int)($row['_db_id'] ?? 0)] ?? null;
            if ($session !== null && in_array($session->get('id'), $sessionIds, true)) {
                $session = null;
            }
            $fields = $this->sessionFields($meet, $idx, $row, $session) + ['meet_id' => $meet->id];
            if ($session === null) {
                $session = $sessionsTable->newEntity($fields);
                $session->set('created_by', $this->userId);
            } else {
                $session = $sessionsTable->patchEntity($session, $fields);
            }
            $session->set('modified_by', $this->userId);
            $this->write($sessionsTable, $session, $this->sessionName($idx, $row));
            $sessionIds[$idx] = (int)$session->get('id');
        }

        $keptSessions = $this->removeSessionsNotIn($existing, array_values($sessionIds));
        if ($sessionIds === []) {
            return [[], [], ['sessions' => $keptSessions, 'events' => 0]];
        }

        $inSessions = ['meet_session_id IN' => array_values($sessionIds)];
        // Change History has the ones that replace them.
        $this->fetchTable('MeetSessionRoleRequirements')->deleteAll($inSessions);
        $this->step = 3;
        $combosTable = $this->fetchTable('MeetEventCombos');
        foreach ($combosTable->find()->where($inSessions)->all() as $combo) {
            $combosTable->deleteOrFail($combo);
        }
        [$eventIds, $keptEvents] = $this->saveSessionEvents(
            $this->data['step3']['assignments'] ?? [],
            $sessionIds,
            $ages,
        );

        return [$sessionIds, $eventIds, ['sessions' => $keptSessions, 'events' => $keptEvents]];
    }

    /**
     * One session's columns and texts, gathered from the steps that ask for them.
     *
     * @param array<string, mixed> $row The session's row in step 2.
     * @param \Cake\Datasource\EntityInterface|null $session The meet's session it is, when it has it already.
     * @return array<string, mixed>
     */
    private function sessionFields(Meet $meet, int|string $idx, array $row, ?EntityInterface $session): array
    {
        $tech = ($this->data['step5']['tech_meeting'][$idx] ?? []) + ['place_id' => null, 'datetime' => null];
        $row += array_fill_keys([
            'swim_course_id', 'date', 'start_time', 'end_time', 'warm_up_start_time', 'warm_up_end_time',
            'place_id', 'lanes',
        ], null);
        $texts = $row['_translations'] ?? [];
        foreach ($this->data['step3']['event_notes'][$idx] ?? [] as $locale => $notes) {
            $texts[$locale]['event_notes'] = $notes;
        }
        foreach ($tech['_translations'] ?? [] as $locale => $text) {
            if (!empty($text['additional_instructions'])) {
                $texts[$locale]['additional_instructions'] = $text['additional_instructions'];
            }
        }
        // A text taken out on its step is not in the wizard's data at all.
        foreach ($session?->get('_translations') ?? [] as $locale => $was) {
            foreach (['event_notes', 'additional_instructions'] as $field) {
                if ((string)$was->get($field) !== '') {
                    $texts[$locale][$field] ??= '';
                }
            }
        }
        $pauses = [];
        foreach ($this->data['step3']['pauses'] ?? [] as $pause) {
            if ((string)($pause['session_index'] ?? '') === (string)$idx) {
                $pauses[] = [
                    'sort_order' => (int)($pause['sort_order'] ?? 0),
                    'duration_minutes' => (int)($pause['duration_minutes'] ?? 0),
                ];
            }
        }

        $course = $row['swim_course_id'] ?: $meet->swim_course_id;
        if (!$course && (int)$meet->place_type_id !== self::OPEN_WATER) {
            throw new MeetWizardRefused(2, __(
                'Nothing was saved: choose a course for {0}, and save again.',
                $this->sessionName($idx, $row),
            ));
        }

        // Open water has no course, and the column has a default: it is left out.
        return ($course ? ['swim_course_id' => $course] : []) + [
            '_translations' => $texts,
            'date' => $row['date'] ?: null,
            'start_time' => $row['start_time'] ?: null,
            'end_time' => $row['end_time'] ?: null,
            'warm_up_start_time' => $row['warm_up_start_time'] ?: null,
            'warm_up_end_time' => $row['warm_up_end_time'] ?: null,
            'place_id' => $row['place_id'] ?: null,
            'place_hourly_cost' => $this->data['step7']['place_costs'][$idx] ?? null,
            'lanes' => $row['lanes'] ?: null,
            'pauses' => $pauses !== [] ? json_encode($pauses) : null,
            'tech_meeting_place_id' => $tech['place_id'] ?: null,
            'tech_meeting_datetime' => $tech['datetime'] ?: null,
        ];
    }

    /**
     * The ages each event is open to, and the letter of its age group, by event number and swim event.
     *
     * They are not on the wizard's screens: they come from the host's meet events file (Entry Files).
     *
     * @param list<int> $sessionIds
     * @return array<string, array{age_min: int|null, age_max: int|null, event_letter: string|null}>
     */
    private function agesByEvent(array $sessionIds): array
    {
        if ($sessionIds === []) {
            return [];
        }
        $events = $this->fetchTable('MeetSessionEvents')->find()
            ->where([
                'meet_session_id IN' => $sessionIds,
                'OR' => ['age_min IS NOT' => null, 'age_max IS NOT' => null, 'event_letter IS NOT' => null],
            ])
            ->all();
        $ages = [];
        foreach ($events as $event) {
            $ages[$event->get('event_number') . ':' . $event->get('swim_event_id')] = [
                'age_min' => $event->get('age_min'),
                'age_max' => $event->get('age_max'),
                'event_letter' => $event->get('event_letter'),
            ];
        }

        return $ages;
    }

    /**
     * Save the events assigned to each session; the ones no longer assigned go, unless a relay team is
     * entered in one.
     *
     * An event that stays in its session keeps its ages and letter. One moved to another session is a
     * new row there, and takes them from `$ages`. (A meet with two age groups of one swim event in a
     * session never gets here: see MeetsController::_eventsBeyondWizard().)
     *
     * @param array<array<string, mixed>> $assignments Step 3's.
     * @param array<int|string, int> $sessionIds Session ids by wizard index.
     * @param array<string, array<string, mixed>> $ages From agesByEvent().
     * @return array{0: array<int|string, array<int|string, int>>, 1: int} Event ids by session index and
     *     swim event, and how many were not removed.
     */
    private function saveSessionEvents(array $assignments, array $sessionIds, array $ages): array
    {
        $events = $this->fetchTable('MeetSessionEvents');
        $existing = [];
        foreach ($events->find()->where(['meet_session_id IN' => array_values($sessionIds)])->all() as $event) {
            $existing[$event->get('meet_session_id') . ':' . $event->get('swim_event_id')] = $event;
        }

        $eventIds = [];
        foreach ($assignments as $a) {
            $idx = $a['session_index'] ?? null;
            $swimEventId = $a['swim_event_id'] ?? null;
            if (!$swimEventId || $idx === null || !isset($sessionIds[$idx])) {
                continue;
            }
            $number = empty($a['event_number']) ? null : $a['event_number'];
            $fields = [
                'event_number' => $number,
                'is_open' => !empty($a['is_open']) ? 1 : 0,
                'display_order' => (int)($a['sort_order'] ?? 0),
            ];
            $key = $sessionIds[$idx] . ':' . $swimEventId;
            if (isset($existing[$key])) {
                $event = $events->patchEntity($existing[$key], $fields);
                unset($existing[$key]);
            } else {
                $fields += ['meet_session_id' => $sessionIds[$idx], 'swim_event_id' => $swimEventId];
                $event = $events->newEntity($fields + ($ages[$number . ':' . $swimEventId] ?? []));
                $event->set('created_by', $this->userId);
            }
            $event->set('modified_by', $this->userId);
            $this->write($events, $event, __('event {0}', $number ?? $swimEventId));
            $eventIds[$idx][$swimEventId] = (int)$event->get('id');
        }

        $kept = 0;
        foreach ($existing as $event) {
            if ($this->fetchTable('MeetRelayTeams')->exists(['meet_session_event_id' => $event->get('id')])) {
                $kept++;
            } else {
                $events->deleteOrFail($event);
            }
        }

        return [$eventIds, $kept];
    }

    /**
     * Delete the meet's sessions that are no longer in the wizard, except those somebody signed up for.
     *
     * The database deletes a session's volunteer assignments, and its events' relay teams, with it.
     *
     * @param array<int, \Cake\Datasource\EntityInterface> $sessions The meet's sessions, by id.
     * @param list<int> $wanted The ids that stay.
     * @return list<string> The names of the sessions kept although the wizard no longer has them.
     */
    private function removeSessionsNotIn(array $sessions, array $wanted): array
    {
        $sessionsTable = $this->fetchTable('MeetSessions');
        $kept = [];
        foreach (array_diff_key($sessions, array_flip($wanted)) as $id => $session) {
            $hasVolunteers = $this->fetchTable('MeetVolunteerAssignments')->exists(['meet_session_id' => $id]);
            $hasRelayTeams = $this->fetchTable('MeetRelayTeams')->find()
                ->innerJoinWith('MeetSessionEvents')
                ->where(['MeetSessionEvents.meet_session_id' => $id])
                ->count() > 0;
            if ($hasVolunteers || $hasRelayTeams) {
                $name = $session->get('name') ?: $session->get('date')?->i18nFormat(IntlDateFormatter::LONG);
                $kept[] = (string)($name ?: $id);
            } else {
                $sessionsTable->deleteOrFail($session);
            }
        }

        return $kept;
    }

    /**
     * Upsert the meet's StoreGroupOrder from step 6 wizard data, NON-DESTRUCTIVELY.
     *
     * One group order per meet; one catalog item per variant of each selected
     * product. The order is reused (not deleted + recreated) so member purchase
     * history — including cancelled/refunded user items — survives a wizard
     * re-save. Catalog items are reconciled, and an offered variant is only
     * removed when nobody has ordered it.
     *
     * @param array<string, mixed> $s6
     */
    private function saveGroupOrder(int $meetId, array $s6): void
    {
        $productIds = array_filter($s6['group_product_ids'] ?? []);
        $deadline   = trim($s6['deadline'] ?? '');

        $groupOrdersTable = $this->fetchTable('StoreGroupOrders');
        $itemsTable       = $this->fetchTable('StoreGroupOrderItems');
        $variantsTable    = $this->fetchTable('StoreProductVariants');
        $userItemsTable   = $this->fetchTable('StoreGroupOrderUserItems');

        $existing = $groupOrdersTable->find()->where(['meet_id' => $meetId])->first();

        if (empty($productIds)) {
            // No products configured. Only remove the order if nobody has ordered
            // from it; otherwise keep it to preserve the purchase history.
            if ($existing && !$userItemsTable->exists(['store_group_order_id' => $existing->get('id')])) {
                $groupOrdersTable->deleteOrFail($existing);
            }

            return;
        }

        $groupOrder = $existing ?? $groupOrdersTable->newEntity([
            'id'                    => Text::uuid(),
            'meet_id'               => $meetId,
            'store_order_status_id' => $this->fetchTable('StoreOrderStatuses')->idForCode('pending'),
        ]);
        $groupOrder->set('deadline', $deadline !== '' ? $deadline : null);
        if ($groupOrder->isNew()) {
            $groupOrder->set('created_by', $this->userId, ['guard' => false]);
        }
        $groupOrder->set('modified_by', $this->userId, ['guard' => false]);
        $this->write($groupOrdersTable, $groupOrder, __('the group order'));

        // Desired catalog variants from the selected products.
        $desired = [];
        $offered = $variantsTable->find()->where(['store_product_id IN' => array_map(intval(...), $productIds)]);
        foreach ($offered->all() as $variant) {
            $desired[(int)$variant->get('id')] = true;
        }
        // Current catalog items for this order.
        $current = [];
        foreach ($itemsTable->find()->where(['store_group_order_id' => $groupOrder->get('id')])->all() as $it) {
            $current[(int)$it->get('store_product_variant_id')] = $it;
        }
        // Add newly-offered variants.
        foreach (array_keys($desired) as $vid) {
            if (!isset($current[$vid])) {
                $this->write($itemsTable, $itemsTable->newEntity([
                    'store_group_order_id'     => $groupOrder->get('id'),
                    'store_product_variant_id' => $vid,
                ]), __('the group order'));
            }
        }
        // Remove variants no longer offered — but only if nobody has ordered them.
        foreach ($current as $vid => $itemEntity) {
            if (isset($desired[$vid])) {
                continue;
            }
            $ordered = $userItemsTable->exists([
                'store_group_order_id'     => $groupOrder->get('id'),
                'store_product_variant_id' => $vid,
            ]);
            if (!$ordered) {
                $itemsTable->deleteOrFail($itemEntity);
            }
        }
    }
}
