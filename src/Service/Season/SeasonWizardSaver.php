<?php
declare(strict_types=1);

namespace App\Service\Season;

use App\Model\Entity\Season;
use App\Model\Entity\SeasonMembership;
use App\Model\Entity\SeasonMembershipPackage;
use App\Service\ExecutiveChanges;
use ArrayAccess;
use Cake\Core\Configure;
use Cake\Database\Exception\QueryException;
use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Utility\Hash;
use Cake\Utility\Text;

/**
 * Saves a season, and everything the season wizards ask about it, from the wizard's steps: all of it
 * or none.
 *
 * Both wizards save through here, the one that makes a season and the one that edits it: a new season
 * is one that has nothing yet. Each row is checked, and one that is refused undoes the rest and is
 * said to be in its step (SeasonWizardRefused).
 *
 * Rows keep their ids: members hold a package, coaches are assigned to practices, fees are linked to
 * packages. What was taken out of a step is removed only while nothing hangs off it.
 */
final class SeasonWizardSaver
{
    use LocatorAwareTrait;

    /**
     * The step being saved, for what is refused in it.
     */
    private int $step = 1;

    private readonly ?string $userId;

    /**
     * @param array<string, mixed> $data The wizard's data, keyed step1..step8.
     * @param \ArrayAccess<string, mixed>|null $actor Who is saving: the request's identity. What they say about who the
     *   executives are is done or only asked for, as ExecutiveChanges has it.
     */
    public function __construct(private readonly array $data, private readonly ?ArrayAccess $actor)
    {
        $this->userId = $actor['id'] ?? null;
    }

    /**
     * Give the season what step 1 says, without saving it.
     */
    public function fill(Season $season): Season
    {
        $s1 = $this->step(1);
        $fields = ['_translations' => $s1['_translations'] ?? []] + $s1;
        $fields['club_liability_waiver_id'] = (int)($s1['club_liability_waiver_id'] ?? 0) ?: null;
        if ($season->isNew()) {
            $fields['is_closed_for_registration'] = 0;
            $season->set('created_by', $this->userId, ['guard' => false]);
        }
        $this->fetchTable('Seasons')->patchEntity($season, $fields);
        $season->set('modified_by', $this->userId, ['guard' => false]);

        return $season;
    }

    /**
     * @param \App\Model\Entity\Season $season The season, filled in from step 1.
     * @param callable|null $first What must hold before anything is written, with the season locked.
     * @param callable|null $then More to save with it.
     * @return array{invited: list<string>, cancelled: int,
     *   executives: list<\App\Model\Entity\ClubExecutive|\App\Model\Entity\ClubExecutiveRequest>}
     *   The coach memberships that are new, how many were cancelled because they could not be deleted,
     *   and what changed or was asked about the executives.
     * @throws \App\Service\Season\SeasonWizardRefused When something could not be saved; nothing then is.
     */
    public function save(Season $season, ?callable $first = null, ?callable $then = null): array
    {
        // A wizard saves everybody's roles and coaching at once: nobody is told that they were given
        // what they had. The screens that assign one person still tell them.
        $suppressed = Configure::read('App.emailTriggers.suppress');
        Configure::write('App.emailTriggers.suppress', true);
        try {
            return $this->fetchTable('Seasons')->getConnection()->transactional(
                function () use ($season, $first, $then): array {
                    if (!$season->isNew()) {
                        $this->fetchTable('Seasons')->find()
                            ->select(['Seasons.id'])
                            ->where(['Seasons.id' => $season->id])
                            ->epilog('FOR UPDATE')
                            ->first();
                    }
                    if ($first !== null) {
                        $first();
                    }
                    $result = $this->saveSteps($season);
                    $this->step = 8;
                    if ($then !== null) {
                        $then();
                    }

                    return $result;
                },
            );
        } catch (PersistenceFailedException $e) {
            $reasons = array_unique(array_filter(Hash::flatten($e->getEntity()->getErrors()), is_string(...)));
            if ($reasons === []) {
                $this->log($e->getMessage(), $e);
            }
            $why = $reasons === [] ? __('something in this step was refused') : implode('; ', $reasons);
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            throw new SeasonWizardRefused($this->step, __('Nothing was saved: {0}. Correct it here, and save again.', rtrim($why, '.')), $e);
        } catch (QueryException $e) {
            $this->log($e->getMessage(), $e);
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            throw new SeasonWizardRefused($this->step, __('Nothing was saved: something in this step could not be. Check it, and save again.'), $e);
        } finally {
            Configure::write('App.emailTriggers.suppress', $suppressed);
        }
    }

    private function log(string $message, PersistenceFailedException|QueryException $e): void
    {
        Log::error('[SeasonWizard] step ' . $this->step . ' not saved: ' . $message, ['exception' => $e]);
    }

    /**
     * @return array{invited: list<string>, cancelled: int,
     *   executives: list<\App\Model\Entity\ClubExecutive|\App\Model\Entity\ClubExecutiveRequest>}
     */
    private function saveSteps(Season $season): array
    {
        $isNew = $season->isNew();
        $this->step = 1;
        $this->fetchTable('Seasons')->saveOrFail($season);

        $this->step = 3;
        $days = (array)($this->step(3)['days'] ?? []);
        $this->saveRentalRates($days);
        $this->savePractices($season, $isNew, $days);

        $this->step = 2;
        $feeIds = $this->saveFees($season);
        $this->step = 4;
        $coachPackages = $this->savePackages($season, $feeIds);
        $this->step = 5;
        $this->saveEvents($season);
        $this->step = 6;
        $executives = $this->saveExecutives($season);
        $result = $this->saveCoaches($season, $coachPackages) + ['executives' => $executives];
        $this->step = 7;
        $this->saveStore($season);

        return $result;
    }

    /**
     * Keep the rate a place charges where it belongs: on the place.
     *
     * Only an hourly rate: a slot priced per practice is not an hourly figure, and recording it as one
     * would misstate every projection drawn from it.
     *
     * @param array<int|string, mixed> $days
     */
    private function saveRentalRates(array $days): void
    {
        $places = $this->fetchTable('Places');
        foreach ($days as $day) {
            foreach ((array)($day['slots'] ?? []) as $slot) {
                $rate = (float)($slot['pool_rental_fee_per_hour'] ?? 0);
                if (empty($slot['place_id']) || $rate <= 0 || ($slot['cost_type'] ?? 'per_hour') !== 'per_hour') {
                    continue;
                }
                $place = $places->find()->where(['Places.id' => (int)$slot['place_id']])->first();
                if ($place instanceof EntityInterface && (float)$place->get('hourly_rental_rate') !== $rate) {
                    $places->saveOrFail($place->set('hourly_rental_rate', $rate));
                }
            }
        }
    }

    /**
     * Step 3: all of them for a new season; for one there is, only when asked, and around what would
     * lose something (PracticeSchedule::irreplaceable()).
     *
     * @param array<int|string, mixed> $days
     */
    private function savePractices(Season $season, bool $isNew, array $days): void
    {
        $s3 = $this->step(3);
        $start = $season->start_date->format('Y-m-d');
        $end = $season->end_date->format('Y-m-d');
        $schedule = new PracticeSchedule($days);
        if ($isNew) {
            $schedule->add($season->id, $start, $end, $this->userId);

            return;
        }
        if ($days === []) {
            return;
        }
        if (!empty($s3['regenerate_practices'])) {
            $from = PracticeSchedule::startingFrom(
                $s3['regenerate_from'] ?? null,
                $s3['regenerate_from_custom'] ?? null,
                $start,
            );
            $practices = $this->fetchTable('SeasonPractices');
            // Those to be replaced, and those the season's new dates leave outside it.
            $going = $practices->find()
                ->where([
                    'SeasonPractices.season_id' => $season->id,
                    'OR' => [
                        ['SeasonPractices.date >=' => $from],
                        ['SeasonPractices.date <' => $start],
                        ['SeasonPractices.date >' => $end],
                    ],
                ])
                ->all();
            $kept = $schedule->irreplaceable(array_map(intval(...), $going->extract('id')->toList()));
            $practices->deleteManyOrFail(
                $going->reject(fn(EntityInterface $p): bool => in_array($p->get('id'), $kept, true))->toList(),
            );
            $schedule->add($season->id, $from, $end, $this->userId);
        }
        // Lanes changed in step 3 apply to the practices to come even when nothing is made again, and
        // to those that are kept.
        $this->saveLanes($season, $schedule, (array)($this->data['loaded_lanes'] ?? []));
    }

    /**
     * Writes the lanes that were changed in step 3 onto the slot's practices to come. What was not
     * changed is left alone, because a single practice can have lanes of its own, and so are past
     * practices, which record what was used.
     *
     * @param array<string, array{lanes: string|null, lane_capacity: int|null}> $loaded As they were opened.
     */
    private function saveLanes(Season $season, PracticeSchedule $schedule, array $loaded): void
    {
        $places = $this->fetchTable('Places')->unhydratedFind()
            ->select(['Places.id', 'Places.lanes', 'Places.lane_capacity'])
            ->all()
            ->indexBy('id')
            ->toArray();

        foreach ($schedule->lanesBySlot() as $key => $now) {
            // A slot that was not there had no practices to bring up to date.
            if (!isset($loaded[$key])) {
                continue;
            }
            [$weekday, $start, $end, $placeId] = explode('_', $key);

            // The step ticks every lane, and fills in the pool's usual number, where none was set.
            $was = $loaded[$key];
            $lanes = (int)($places[$placeId]['lanes'] ?? 0);
            $untouched = [
                'lanes' => $was['lanes'] ?? ($lanes > 0 ? json_encode(range(1, $lanes)) : null),
                'lane_capacity' => $was['lane_capacity'] ?? ($places[$placeId]['lane_capacity'] ?? null),
            ];
            $changes = array_filter(
                $now,
                fn($value, $field): bool => $value !== $was[$field] && $value !== $untouched[$field],
                ARRAY_FILTER_USE_BOTH,
            );
            if ($changes === []) {
                continue;
            }

            $practices = $this->fetchTable('SeasonPractices');
            $upcoming = $practices->find()->where(
                fn(QueryExpression $where, SelectQuery $query): QueryExpression => $where
                    ->add([
                        'season_id' => $season->id,
                        'date >=' => DateTime::now()->format('Y-m-d'),
                        'start_time' => $start,
                        'end_time' => $end,
                        'place_id IS' => (int)$placeId ?: null,
                    ])
                    // It counts from Sunday, as 1.
                    ->eq($query->func()->dayOfWeek('date', ['date']), (int)$weekday % 7 + 1, 'integer'),
            )->all();
            foreach ($upcoming as $practice) {
                foreach ($changes as $field => $value) {
                    $practice->set($field, $value);
                }
                $practices->saveOrFail($practice);
            }
        }
    }

    /**
     * Step 2: the season's own fees. The governing body's belong to its year: they are never copied here,
     * and one the season does hold is not shown, so it is not this step's to remove.
     *
     * @return array<int|string, int> The saved fee of each row of the step.
     */
    private function saveFees(Season $season): array
    {
        $schedules = $this->fetchTable('ClubFeeSchedules');
        $ofTheBody = $this->fetchTable('ClubFeeTypes')->find()
            ->where(['ClubFeeTypes.is_governing_body_fee' => true])
            ->all()
            ->extract('id')
            ->toList();
        $there = $schedules->find()
            ->where(['ClubFeeSchedules.season_id' => $season->id])
            ->all()
            ->reject(fn(EntityInterface $fee): bool => in_array($fee->get('club_fee_type_id'), $ofTheBody, true))
            ->indexBy('id')
            ->toArray();
        $saved = [];
        foreach ((array)($this->step(2)['fees'] ?? []) as $row => $fee) {
            $type = (int)($fee['fee_type_id'] ?? 0);
            if ($type === 0 || !isset($fee['amount']) || in_array($type, $ofTheBody, true)) {
                continue;
            }
            $schedule = $there[(int)($fee['id'] ?? 0)] ?? $schedules->newEmptyEntity();
            $schedules->patchEntity($schedule, [
                'club_fee_type_id' => $type,
                'season_id' => $season->id,
                'amount' => (float)$fee['amount'],
                'non_refundable_amount' => (float)($fee['non_refundable_amount'] ?? 0),
                'non_refundable_after' => $fee['non_refundable_after'] ?? null ?: null,
                'valid_from' => $fee['valid_from'] ?? null ?: null,
                'valid_until' => $fee['valid_until'] ?? null ?: null,
            ]);
            $this->write($schedules, $schedule);
            $saved[$row] = (int)$schedule->get('id');
        }
        foreach ($there as $id => $schedule) {
            if (!in_array($id, $saved, true)) {
                // Change History has the fee being deleted.
                $this->fetchTable('SeasonMembershipPackageFees')->deleteAll(['club_fee_schedule_id' => $id]);
                $schedules->deleteOrFail($schedule);
            }
        }

        return $saved;
    }

    /**
     * Step 4: the packages, each with the fees and the practice groups it includes.
     *
     * @param array<int|string, int> $feeIds The saved fee of each row of step 2.
     * @return array<int|string, \App\Model\Entity\SeasonMembershipPackage> The coaches' packages, by their
     *   row in the step, which is how step 6 names them.
     */
    private function savePackages(Season $season, array $feeIds): array
    {
        $packages = $this->fetchTable('SeasonMembershipPackages');
        $there = $packages->find('translations')
            ->where(['SeasonMembershipPackages.season_id' => $season->id])
            ->all()
            ->indexBy('id')
            ->toArray();
        $unseen = $this->feesNotOffered();
        $kept = [];
        $forCoaches = [];
        foreach ((array)($this->step(4)['packages'] ?? []) as $row => $pkg) {
            if (!self::isNamed($pkg)) {
                continue;
            }
            $package = $there[(int)($pkg['id'] ?? 0)] ?? $packages->newEmptyEntity();
            $packages->patchEntity($package, $this->packageFields($season, $pkg, $package));
            $this->write($packages, $package);
            $id = (int)$package->get('id');
            $kept[$id] = true;
            if (!empty($pkg['is_coach_package']) && $package instanceof SeasonMembershipPackage) {
                $forCoaches[$row] = $package;
            }
            $this->includeInPackage($id, $pkg, $feeIds, $unseen);
        }
        // A package somebody registered for stays: their registration is for it.
        foreach (array_diff_key($there, $kept) as $id => $package) {
            $used = $this->fetchTable('SeasonMemberships')->exists(['season_membership_package_id' => $id]);
            if (!$used) {
                $packages->deleteOrFail($package);
            }
        }

        return $forCoaches;
    }

    /**
     * The governing body's fees step 4 does not list: those that are not a swimmer's, and those of no year.
     *
     * @return list<int>
     */
    private function feesNotOffered(): array
    {
        return $this->fetchTable('ClubFeeSchedules')->find()
            ->innerJoinWith('ClubFeeTypes')
            ->where([
                'ClubFeeTypes.is_governing_body_fee' => true,
                'OR' => [
                    'ClubFeeTypes.applies_to !=' => 'swimmer',
                    'ClubFeeSchedules.club_governing_body_year_id IS' => null,
                ],
            ])
            ->all()
            ->extract('id')
            ->toList();
    }

    /**
     * @param array<string, mixed> $pkg The package's row in step 4.
     * @param \Cake\Datasource\EntityInterface $package The package as it is.
     * @return array<string, mixed>
     */
    private function packageFields(Season $season, array $pkg, EntityInterface $package): array
    {
        $forCoaches = !empty($pkg['is_coach_package']);
        $number = fn(string $field): ?float => ($pkg[$field] ?? '') === '' ? null : (float)$pkg[$field];
        $until = $pkg['available_end_date'] ?? null ?: $season->end_date->format('Y-m-d');

        $audience = (string)($pkg['is_for_new_swimmers'] ?? '');

        $fields = [
            '_translations' => $pkg['_translations'] ?? [],
            'season_id' => $season->id,
            'fee' => $number('fee'),
            'is_coach_package' => $forCoaches,
            // Practice limits are for swimmers; null is no limit.
            'weekly_practice_limit' => $forCoaches ? null : $number('weekly_practice_limit'),
            'total_practice_limit' => $forCoaches ? null : $number('total_practice_limit'),
            // A swimmer's package must say (SeasonWizardValidator); a coach's follows the season.
            'available_start_date' => $pkg['available_start_date'] ?? null ?: $season->start_date->format('Y-m-d'),
            'available_end_date' => $until,
            // What the package covers, as opposed to when it can be bought. Left null when blank, which
            // means the whole season: a copy of its dates would go stale when they move.
            'validity_start_date' => $pkg['validity_start_date'] ?? null ?: null,
            'validity_end_date' => $pkg['validity_end_date'] ?? null ?: null,
            'is_for_new_swimmers' => $audience === '' ? null : (bool)$audience,
            'expiry_date' => $until . ' 23:59:59',
        ];
        if (!$package->isNew()) {
            // The step does not ask these of a coach's package, which can have them all the same.
            $asked = ['validity_start_date', 'validity_end_date', 'is_for_new_swimmers'];
            $fields = array_diff_key($fields, array_diff_key(array_flip($asked), $pkg));
            if ($package->get('available_end_date')?->format('Y-m-d') === $until) {
                unset($fields['expiry_date']);
            }
        }

        return $fields;
    }

    /**
     * Link a package to its fees and groups. Nothing points at these rows, so those the step lists are made again.
     *
     * @param array<string, mixed> $pkg The package's row in step 4.
     * @param array<int|string, int> $feeIds
     * @param list<int> $unseen The fees the step does not list, whose links stay.
     */
    private function includeInPackage(int $packageId, array $pkg, array $feeIds, array $unseen): void
    {
        $fees = $this->fetchTable('SeasonMembershipPackageFees');
        $groups = $this->fetchTable('SeasonMembershipPackagePracticeGroups');
        // Change History has the links that replace them.
        $fees->deleteAll(['season_membership_package_id' => $packageId]
            + ($unseen === [] ? [] : ['club_fee_schedule_id NOT IN' => $unseen]));
        $groups->deleteAll(['season_membership_package_id' => $packageId]);

        foreach ((array)($pkg['fee_schedule_idxs'] ?? []) as $ticked) {
            // `gov:{id}` is a fee of the governing body's year; a number is a row of step 2, the first
            // of which is 0.
            $feeId = str_starts_with((string)$ticked, 'gov:')
                ? (int)substr((string)$ticked, 4)
                : ($feeIds[$ticked] ?? 0);
            if ($feeId > 0) {
                $fees->saveOrFail($fees->newEntity([
                    'season_membership_package_id' => $packageId,
                    'club_fee_schedule_id' => $feeId,
                    'sort_order' => 0,
                ]));
            }
        }
        foreach (array_filter((array)($pkg['practice_group_ids'] ?? [])) as $groupId) {
            $groups->saveOrFail($groups->newEntity([
                'season_membership_package_id' => $packageId,
                'club_practice_group_id' => (int)$groupId,
            ]));
        }
    }

    /**
     * Step 5: the series that were redefined, from the day chosen, and the new ones.
     */
    private function saveEvents(Season $season): void
    {
        $s5 = $this->step(5);
        $events = new SeasonEvents();
        $redefined = array_filter((array)($s5['redefinitions'] ?? []), fn($r): bool => !empty($r['enabled']));
        $series = $redefined === [] ? [] : array_column($events->series($season->id), null, 'key');
        foreach (array_intersect_key($redefined, $series) as $key => $rule) {
            $from = PracticeSchedule::startingFrom(
                $rule['from_label'] ?? null,
                $rule['from_date_custom'] ?? null,
                $season->start_date->format('Y-m-d'),
            );
            [$going] = $events->removable($series[$key], $from);
            if ($going !== []) {
                $table = $this->fetchTable('ClubEvents');
                $table->deleteManyOrFail($table->find()->where(['ClubEvents.id IN' => $going])->all());
            }
            $events->add([
                '_translations' => array_map(fn(string $n): array => ['name' => $n], $series[$key]['translations']),
                'event_type_id' => $series[$key]['type_id'],
            ] + $rule, $season, $this->userId, $from);
        }
        foreach ((array)($s5['events'] ?? []) as $rule) {
            if (self::isNamed($rule)) {
                $events->add($rule, $season, $this->userId);
            }
        }
    }

    /**
     * Step 6: who holds which role, once each however often the step lists them.
     *
     * @return list<\App\Model\Entity\ClubExecutive|\App\Model\Entity\ClubExecutiveRequest>
     */
    private function saveExecutives(Season $season): array
    {
        $listed = [];
        foreach ((array)($this->step(6)['executives'] ?? []) as $row) {
            if (!empty($row['user_id']) && !empty($row['club_role_id'])) {
                $listed[] = ['user' => (string)$row['user_id'], 'role' => (int)$row['club_role_id']];
            }
        }
        $made = (new ExecutiveChanges($this->actor))->set($season->id, $listed);
        $last = end($made);
        if ($last !== false && $last->hasErrors()) {
            throw new PersistenceFailedException($last, ['executive']);
        }

        return $made;
    }

    /**
     * Step 6: the coaches, and the swimmer's membership each was given.
     *
     * @param array<int|string, \App\Model\Entity\SeasonMembershipPackage> $packages
     * @return array{invited: list<string>, cancelled: int}
     */
    private function saveCoaches(Season $season, array $packages): array
    {
        $coaches = $this->fetchTable('ClubCoaches');
        $there = $coaches->find()
            ->where(['ClubCoaches.season_id' => $season->id])
            ->all()
            ->indexBy('user_id')
            ->toArray();
        $memberships = $this->coachMemberships($season->id);
        $listed = [];
        $keeps = [];
        $invited = [];
        foreach ((array)($this->step(6)['coaches'] ?? []) as $row) {
            $userId = (string)($row['user_id'] ?? '');
            if ($userId === '' || isset($listed[$userId])) {
                continue;
            }
            $listed[$userId] = true;
            $coach = $there[$userId] ?? $coaches->newEntity(['user_id' => $userId, 'season_id' => $season->id]);
            $coach->patch([
                'fee' => round((float)($row['fee'] ?? 0), 2),
                'fee_type' => $row['fee_type'] ?? 'hourly',
                'club_coach_role_id' => (int)($row['coach_role_id'] ?? 0) ?: null,
                'is_place_pass_provided' => !empty($row['is_place_pass_provided']),
                'is_club_membership_waived' => !empty($row['is_club_membership_waived']),
            ]);
            $this->setBiography($coach, $row);
            $this->write($coaches, $coach);

            $package = (string)($row['coach_package_id'] ?? '');
            if ($package !== '' || !array_key_exists('coach_package_id', $row)) {
                // Only "None", chosen on the step, takes a membership away: not a step shown without
                // the question, nor a package that was itself taken out of step 4.
                $keeps[$userId] = true;
            }
            if ($package !== '' && isset($packages[$package])) {
                $group = (int)($row['coach_practice_group_id'] ?? 0) ?: null;
                $held = $memberships[$userId] ?? null;
                $new = $this->giveMembership($season, $userId, $packages[$package], $group, $held);
                if ($new !== null) {
                    $invited[] = $new;
                }
            }
        }

        // The memberships the wizard showed and that are no longer chosen: the coach was removed, or
        // "None" was selected.
        $cancelled = 0;
        $shown = (array)($this->data['coach_memberships'] ?? []);
        foreach (array_diff_key($memberships, $keeps) as $membership) {
            if (in_array((string)$membership->id, $shown, true) && $this->takeAway($membership)) {
                $cancelled++;
            }
        }
        foreach (array_diff_key($there, $listed) as $coach) {
            $coaching = $this->fetchTable('ClubCoachesSeasonPractices');
            $coaching->deleteManyOrFail($coaching->find()->where(['club_coach_id' => $coach->get('id')])->all());
            $coaches->deleteOrFail($coach);
        }

        return ['invited' => $invited, 'cancelled' => $cancelled];
    }

    /**
     * Give a coach a membership for a package, or change the one they have.
     *
     * One for that package already is left as it is, but for the group: its fee may have been agreed
     * with the coach, and its age group set by hand.
     *
     * @return string|null The membership's id when it is new, and the coach is to be told.
     */
    private function giveMembership(
        Season $season,
        string $userId,
        SeasonMembershipPackage $package,
        ?int $groupId,
        ?SeasonMembership $held,
    ): ?string {
        $memberships = $this->fetchTable('SeasonMemberships');
        if ($held !== null && !$held->is_cancelled && $held->season_membership_package_id === $package->id) {
            if ($groupId !== null && $groupId !== $held->club_practice_group_id) {
                $held->club_practice_group_id = $groupId;
                $this->write($memberships, $held);
            }

            return null;
        }
        $born = $this->fetchTable('Users')->find()
            ->select(['Users.id', 'Users.date_of_birth'])
            ->where(['Users.id' => $userId])
            ->first()?->get('date_of_birth');
        $membership = $held ?? $memberships->newEntity([
            'user_id' => $userId,
            'season_id' => $season->id,
            'is_coach_membership' => true,
        ]);
        $isNew = $membership->isNew();
        $membership->patch([
            'season_membership_package_id' => $package->id,
            'club_practice_group_id' => $groupId,
            'swim_age_group_id' => $this->fetchTable('SwimAgeGroups')->idForDateOfBirth($born, $season->start_date),
            'total_cost' => $package->fee ?? 0,
            // Choosing a package brings back a membership that was cancelled.
            'is_cancelled' => false,
            'cancelled_at' => null,
            'cancellation_notes' => null,
        ], ['guard' => false]);
        if ($isNew) {
            // Only then: one that was paid stays paid.
            $isFree = (float)($package->fee ?? 0) <= 0;
            $membership->patch(['is_paid' => $isFree, 'is_complete' => $isFree], ['guard' => false]);
        }
        $this->write($memberships, $membership);

        return $isNew ? (string)$membership->get('id') : null;
    }

    /**
     * Take away a coach's membership that was deselected. Deleted only when nothing hangs off it: one
     * the coach has swum on, or that money was taken for, is cancelled.
     *
     * @return bool Whether it was cancelled rather than deleted.
     */
    private function takeAway(SeasonMembership $membership): bool
    {
        $memberships = $this->fetchTable('SeasonMemberships');
        $id = (string)$membership->id;
        $used = $this->fetchTable('SeasonPracticesSeasonMemberships')->exists(['season_membership_id' => $id])
            || $this->fetchTable('PaymentItems')->exists(['model' => 'SeasonMemberships', 'foreign_key' => $id]);
        if (!$used) {
            $memberships->deleteOrFail($membership);

            return false;
        }
        $membership->is_cancelled = true;
        $membership->set('cancelled_at', DateTime::now(), ['guard' => false]);
        $this->write($memberships, $membership);

        return true;
    }

    /**
     * The swimmer memberships a season's coaches hold, by user id. Where a coach has several, the
     * newest that is not cancelled.
     *
     * @return array<string, \App\Model\Entity\SeasonMembership>
     */
    public function coachMemberships(int $seasonId): array
    {
        $held = [];
        $memberships = $this->fetchTable('SeasonMemberships')->find()
            ->where(['SeasonMemberships.season_id' => $seasonId, 'SeasonMemberships.is_coach_membership' => true])
            ->orderBy(['SeasonMemberships.is_cancelled' => 'DESC', 'SeasonMemberships.created' => 'ASC'])
            ->all();
        foreach ($memberships as $membership) {
            if ($membership instanceof SeasonMembership) {
                $held[(string)$membership->user_id] = $membership;
            }
        }

        return $held;
    }

    /**
     * The biography step 6 has for a coach. Each season's coach is a new row, so the wizard offers last
     * season's words, and this keeps what was settled on. A blank one is not made for a new coach.
     *
     * @param array<string, mixed> $row The coach's row in step 6.
     */
    private function setBiography(EntityInterface $coach, array $row): void
    {
        $submitted = $row['biography'] ?? [];
        if (!is_array($submitted)) {
            return;
        }
        $words = [];
        foreach ((array)Configure::read('App.configuredLocales', ['en']) as $locale) {
            $words[$locale] = trim((string)($submitted[$locale] ?? ''));
        }
        $isBlank = trim(strip_tags(implode('', $words))) === '';
        if (($isBlank && $coach->isNew()) || !method_exists($coach, 'translation')) {
            return;
        }
        // Through translation(): the behaviour expects translation entities, and raw arrays only
        // survive when they go through the marshaller.
        foreach ($words as $locale => $value) {
            $coach->translation($locale)->set('biography', $value);
        }
        $coach->setDirty('_translations', true);
    }

    /**
     * Step 7: the products the season sells, and its group order. Nothing anybody ordered is taken out.
     */
    private function saveStore(Season $season): void
    {
        $s7 = $this->step(7);
        $seasons = $this->fetchTable('Seasons');
        $products = $this->fetchTable('StoreProducts');
        $sells = array_map(intval(...), array_filter((array)($s7['regular_product_ids'] ?? [])));
        $seasons->StoreProducts->replaceLinks(
            $seasons->get($season->id, contain: ['StoreProducts']),
            $sells === [] ? [] : $products->find()->where(['StoreProducts.id IN' => $sells])->all()->toList(),
        );

        $orders = $this->fetchTable('StoreGroupOrders');
        $ordered = fn(array $where): bool => $this->fetchTable('StoreGroupOrderUserItems')->exists($where);
        $order = $orders->find()->where(['StoreGroupOrders.season_id' => $season->id])->first();
        $offers = array_map(intval(...), array_filter((array)($s7['group_product_ids'] ?? [])));
        if ($offers === []) {
            if ($order instanceof EntityInterface && !$ordered(['store_group_order_id' => $order->get('id')])) {
                $orders->deleteOrFail($order);
            }

            return;
        }
        if (!$order instanceof EntityInterface) {
            $order = $orders->newEntity([
                'id' => Text::uuid(),
                'season_id' => $season->id,
                'store_order_status_id' => $this->fetchTable('StoreOrderStatuses')->idForCode('pending'),
            ]);
        }
        $order->set('deadline', trim((string)($s7['deadline'] ?? '')) ?: null);
        $this->write($orders, $order);

        $items = $this->fetchTable('StoreGroupOrderItems');
        $there = $items->find()
            ->where(['StoreGroupOrderItems.store_group_order_id' => $order->get('id')])
            ->all()
            ->indexBy('store_product_variant_id')
            ->toArray();
        $variants = $this->fetchTable('StoreProductVariants')->find()
            ->where(['StoreProductVariants.store_product_id IN' => $offers])
            ->all()
            ->extract('id')
            ->toList();
        foreach (array_diff($variants, array_keys($there)) as $variantId) {
            $items->saveOrFail($items->newEntity([
                'store_group_order_id' => $order->get('id'),
                'store_product_variant_id' => $variantId,
            ]));
        }
        foreach (array_diff_key($there, array_flip($variants)) as $variantId => $item) {
            $where = ['store_group_order_id' => $order->get('id'), 'store_product_variant_id' => $variantId];
            if (!$ordered($where)) {
                $items->deleteOrFail($item);
            }
        }
    }

    /**
     * Save a row, with who made it and who changed it last.
     */
    private function write(Table $table, EntityInterface $entity): void
    {
        if ($entity->isNew()) {
            $entity->set('created_by', $this->userId, ['guard' => false]);
        }
        $entity->set('modified_by', $this->userId, ['guard' => false]);
        $table->saveOrFail($entity);
    }

    /**
     * Whether a row of a step has a name in some language: the steps post blank rows too.
     *
     * @param array<string, mixed> $row
     */
    public static function isNamed(array $row): bool
    {
        return array_filter(array_column((array)($row['_translations'] ?? []), 'name')) !== [];
    }

    /**
     * @return array<string, mixed> What a step was answered.
     */
    private function step(int $number): array
    {
        return (array)($this->data['step' . $number] ?? []);
    }
}
