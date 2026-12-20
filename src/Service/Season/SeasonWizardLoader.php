<?php
declare(strict_types=1);

namespace App\Service\Season;

use App\Model\Table\SeasonPracticesTable;
use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;
use DateTime;

/**
 * Reads a season into the steps of its wizard, for editing it. SeasonWizardSaver writes them back.
 */
final class SeasonWizardLoader
{
    use LocatorAwareTrait;

    /**
     * Load an existing season's data into the wizard session format.
     *
     * @param int $id Season ID.
     * @return array Wizard data array keyed by step1..step6.
     */
    public function load(int $id): array
    {
        $season = $this->fetchTable('Seasons')->find('translations')
            ->contain([
                'SeasonMembershipPackages' => fn($q) => $q->find('translations'),
                'StoreProducts'            => fn($q) => $q->contain(['StoreProductVariants']),
            ])
            ->where(['Seasons.id' => $id])
            ->firstOrFail();

        // Query executives and coaches separately to avoid TranslateBehavior interference.
        $rawExecutives = $this->fetchTable('ClubExecutives')
            ->find()
            ->select(['id', 'user_id', 'season_id', 'club_executive_role_id'])
            ->where(['season_id' => $id])
            ->all();

        // find('translations') rather than a plain select: the biography is a
        // translated field, so it only comes back through the behaviour.
        $rawCoaches = $this->fetchTable('ClubCoaches')
            ->find('translations')
            ->where(['ClubCoaches.season_id' => $id])
            ->all();

        $configuredLocales = Configure::read('App.configuredLocales', ['en']);

        // Step 1: basic info + translated names
        $allTrans = $season->get('_translations') ?? [];
        $translations = [];
        foreach ($configuredLocales as $locale) {
            $translations[$locale] = [
                'name'        => $allTrans[$locale]->name        ?? $season->name        ?? '',
                'description' => $allTrans[$locale]->description ?? $season->description ?? '',
            ];
        }

        $step1 = [
            '_translations'            => $translations,
            'start_date'               => $season->start_date?->format('Y-m-d') ?? '',
            'end_date'                 => $season->end_date?->format('Y-m-d') ?? '',
            'club_liability_waiver_id' => $season->club_liability_waiver_id ?? '',
        ];

        // Step 2: fee schedules for this season — governing-body fees are excluded
        // (they are year-owned now, not re-entered per season).
        $existingFeeSchedules = $this->fetchTable('ClubFeeSchedules')
            ->find()
            ->matching('ClubFeeTypes', fn($q) => $q->where(['ClubFeeTypes.is_governing_body_fee' => false]))
            ->where(['ClubFeeSchedules.season_id' => $id])
            ->all();
        $fees = [];
        $feeScheduleIdToIdx = []; // per-season schedule id -> step-2 index (for package checkbox restore)
        /** @var \App\Model\Entity\ClubFeeSchedule $sched */
        foreach ($existingFeeSchedules as $sched) {
            $feeScheduleIdToIdx[(int)$sched->id] = count($fees);
            $fees[] = [
                'id'                    => $sched->id,
                'fee_type_id'           => $sched->club_fee_type_id,
                'amount'                => $sched->amount,
                'non_refundable_amount' => $sched->non_refundable_amount ?? 0,
                'non_refundable_after'  => $sched->non_refundable_after?->format('Y-m-d') ?? '',
                'valid_from'            => $sched->valid_from?->format('Y-m-d') ?? '',
                'valid_until'           => $sched->valid_until?->format('Y-m-d') ?? '',
            ];
        }
        $step2 = ['fees' => $fees];

        // Step 3: reconstruct schedule template from existing practices, grouped by DOW/time/facility.
        $existingPractices = $this->fetchTable('SeasonPractices')
            ->find()
            ->select(['SeasonPractices.id', 'SeasonPractices.date', 'SeasonPractices.start_time',
                      'SeasonPractices.end_time', 'SeasonPractices.place_id', 'SeasonPractices.place_type_id',
                      'SeasonPractices.lanes', 'SeasonPractices.lane_capacity'])
            ->contain(['ClubPracticeGroups'])
            ->where(['SeasonPractices.season_id' => $id])
            // One that was moved is not a slot of its own, every week.
            ->where(SeasonPracticesTable::onScheduleConditions())
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->all();

        // What each place charges per hour, so the wizard shows the rate the club
        // has recorded rather than a zero it will have to retype.
        $placeRates = $this->fetchTable('Places')->find()
            ->select(['id', 'hourly_rental_rate'])
            ->where(['Places.hourly_rental_rate IS NOT' => null])
            ->all()
            ->combine('id', 'hourly_rental_rate')
            ->toArray();

        $slotsByDow = [];
        // A slot shows the lanes of its next practice (of its last one, once they are all past): a
        // change made here reaches the upcoming ones only, so the past ones may still differ.
        $lanesFrom = [];
        $today = date('Y-m-d');
        /** @var \App\Model\Entity\SeasonPractice $p */
        foreach ($existingPractices as $p) {
            $dateStr = $p->date?->format('Y-m-d') ?? '';
            if (!$dateStr) {
                continue;
            }
            $dow = (int)(new DateTime($dateStr))->format('N');
            $st = $p->start_time?->format('H:i') ?? '';
            $et = $p->end_time?->format('H:i') ?? '';
            $fid = $p->place_id ?? '';
            $key = "{$st}_{$et}_{$fid}";
            if (!isset($slotsByDow[$dow][$key])) {
                $slotsByDow[$dow][$key] = [
                    'place_id'              => $fid,
                    'place_type_id'         => (int)($p->place_type_id ?? 1),
                    'start_time'               => $st,
                    'end_time'                 => $et,
                    'practice_group_ids'       => [],
                    'pool_rental_fee_per_hour' => (float)($placeRates[$fid] ?? 0),
                    'coaching_fee_per_hour'    => 0,
                    'cost_type'                => 'per_hour',
                    'lanes'                    => '',
                    'lane_capacity'            => '',
                ];
            }
            if (($lanesFrom[$dow][$key] ?? '') < $today) {
                $lanesFrom[$dow][$key] = $dateStr;
                $slotsByDow[$dow][$key]['lanes'] = $p->lanes ?? '';
                $slotsByDow[$dow][$key]['lane_capacity'] = $p->lane_capacity ?? '';
            }
            foreach ($p->club_practice_groups ?? [] as $pg) {
                if (!in_array($pg->id, $slotsByDow[$dow][$key]['practice_group_ids'], true)) {
                    $slotsByDow[$dow][$key]['practice_group_ids'][] = $pg->id;
                }
            }
        }
        $step3Days = [];
        foreach ($slotsByDow as $dow => $slotsMap) {
            $step3Days[$dow] = ['enabled' => true, 'slots' => array_values($slotsMap)];
        }
        $step3 = ['days' => $step3Days];

        // Step 4: membership packages
        // Restore each package's included-fee checkboxes and practice-group links.
        // Fee checkbox keys are the step-2 index for per-season fees, or 'gov:{id}'
        // for a governing-body year-owned schedule.
        $pkgIds = array_map(fn($p) => $p->id, $season->membership_packages ?? []);
        $pkgFeeIdxs = [];
        $pkgGroupIds = [];
        if (!empty($pkgIds)) {
            /** @var \App\Model\Entity\SeasonMembershipPackageFee $link */
            foreach (
                $this->fetchTable('SeasonMembershipPackageFees')->find()
                    ->contain(['ClubFeeSchedules'])
                    ->where(['SeasonMembershipPackageFees.season_membership_package_id IN' => $pkgIds])
                    ->all() as $link
            ) {
                $sched = $link->club_fee_schedule;
                if (!$sched) {
                    continue;
                }
                if ($sched->club_governing_body_year_id !== null) {
                    $key = 'gov:' . $sched->id;
                } elseif (isset($feeScheduleIdToIdx[(int)$sched->id])) {
                    $key = $feeScheduleIdToIdx[(int)$sched->id];
                } else {
                    continue;
                }
                $pkgFeeIdxs[$link->season_membership_package_id][] = $key;
            }
            foreach (
                $this->fetchTable('SeasonMembershipPackagePracticeGroups')->find()
                    ->where(['season_membership_package_id IN' => $pkgIds])
                    ->all() as $pgLink
            ) {
                $packageId = $pgLink->get('season_membership_package_id');
                $pkgGroupIds[$packageId][] = (int)$pgLink->get('club_practice_group_id');
            }
        }

        $packages = [];
        foreach ($season->membership_packages ?? [] as $pkg) {
            $pkgAllTrans = $pkg->get('_translations') ?? [];
            $pkgTrans = [];
            foreach ($configuredLocales as $locale) {
                $pkgTrans[$locale] = [
                    'name'        => $pkgAllTrans[$locale]->name        ?? $pkg->name        ?? '',
                    'description' => $pkgAllTrans[$locale]->description ?? $pkg->description ?? '',
                ];
            }
            $isForNew = $pkg->is_for_new_swimmers;
            $packages[] = [
                'id'                   => $pkg->id,
                '_translations'        => $pkgTrans,
                'is_for_new_swimmers'  => $isForNew === null ? '' : ($isForNew ? '1' : '0'),
                'is_coach_package'     => !empty($pkg->is_coach_package) ? '1' : '0',
                'fee'                  => $pkg->fee !== null ? (string)$pkg->fee : '',
                'fee_schedule_idxs'    => $pkgFeeIdxs[$pkg->id] ?? [],
                'practice_group_ids'   => $pkgGroupIds[$pkg->id] ?? [],
                'available_start_date' => $pkg->available_start_date?->format('Y-m-d') ?? '',
                'available_end_date'   => $pkg->available_end_date?->format('Y-m-d') ?? '',
                'validity_start_date'  => $pkg->validity_start_date?->format('Y-m-d') ?? '',
                'validity_end_date'    => $pkg->validity_end_date?->format('Y-m-d') ?? '',
                'weekly_practice_limit' => $this->plainNumber($pkg->weekly_practice_limit),
                'total_practice_limit' => $this->plainNumber($pkg->total_practice_limit),
            ];
        }
        $step4 = ['packages' => $packages];

        // Step 5: leave empty (recurring events are additive, not replaced)
        $step5 = [];

        // Step 7: existing regular store products + group order
        $regularProductIds = array_map(fn($p) => $p->id, $season->store_products ?? []);
        /** @var \App\Model\Entity\StoreGroupOrder|null $groupOrder */
        $groupOrder = $this->fetchTable('StoreGroupOrders')
            ->find()
            ->where(['season_id' => $id])
            ->first();
        $groupProductIds = [];
        if ($groupOrder) {
            $variantIds = $this->fetchTable('StoreGroupOrderItems')
                ->unhydratedFind()
                ->select(['store_product_variant_id'])
                ->where(['store_group_order_id' => $groupOrder->id])
                ->all()
                ->map(fn($r) => $r['store_product_variant_id'])
                ->toArray();
            if (!empty($variantIds)) {
                $products = $this->fetchTable('StoreProductVariants')
                    ->unhydratedFind()
                    ->select(['store_product_id'])
                    ->where(['StoreProductVariants.id IN' => $variantIds])
                    ->all()
                    ->toList();
                $productIds = array_map(intval(...), array_column($products, 'store_product_id'));
                $groupProductIds = array_values(array_unique($productIds));
            }
        }
        $step7 = [
            'regular_product_ids' => $regularProductIds,
            'group_product_ids'   => $groupProductIds,
            'deadline'            => $groupOrder?->deadline?->format('Y-m-d\TH:i') ?? '',
        ];

        // Step 6: executives and coaches (from separate queries above)
        $executives = [];
        /** @var \App\Model\Entity\ClubExecutive $exec */
        foreach ($rawExecutives as $exec) {
            $executives[] = [
                'club_role_id' => $exec->club_executive_role_id,
                'user_id'      => $exec->user_id,
            ];
        }
        // Each coach's swimmer membership, as the index of its package in step 4: what the select in
        // step 6 is keyed by. `coach_memberships` remembers which were shown there, because "None" on
        // a membership the step could not show (no package, or one that is not for coaches) is nobody's
        // choice, and the save must not take it for one.
        $coachPkgIdxById = [];
        foreach ($packages as $idx => $pkg) {
            if ($pkg['is_coach_package'] === '1') {
                $coachPkgIdxById[(int)$pkg['id']] = $idx;
            }
        }
        $coachMemberships = [];
        $shownMemberships = [];
        foreach ((new SeasonWizardSaver([], null))->coachMemberships($id) as $uid => $m) {
            $pkgId = (int)$m->season_membership_package_id;
            if (!$m->is_cancelled && isset($coachPkgIdxById[$pkgId])) {
                $coachMemberships[$uid] = [$coachPkgIdxById[$pkgId], $m->club_practice_group_id];
                $shownMemberships[] = (string)$m->id;
            }
        }
        $coaches = [];
        /** @var \App\Model\Entity\ClubCoach $coach */
        foreach ($rawCoaches as $coach) {
            [$coachPkgIdx, $coachGroupId] = $coachMemberships[(string)$coach->get('user_id')] ?? ['', ''];
            $bios = [];
            $coachTrans = $coach->get('_translations') ?? [];
            foreach ($configuredLocales as $locale) {
                $bios[$locale] = (string)($coachTrans[$locale]->biography ?? '');
            }
            $coaches[] = [
                'biography'                    => $bios,
                'user_id'                      => $coach->user_id,
                'fee'                          => $coach->fee ?? 0,
                'fee_type'                     => $coach->fee_type ?? 'hourly',
                'coach_role_id'                => $coach->club_coach_role_id ?? '',
                'coach_package_id'             => $coachPkgIdx,
                'coach_practice_group_id'      => $coachGroupId ?? '',
                'is_swimmer_registration_paid' => !empty($coach->is_swimmer_registration_paid) ? 1 : 0,
                'is_coach_registration_paid'   => !empty($coach->is_coach_registration_paid)   ? 1 : 0,
                'is_place_pass_provided'    => !empty($coach->is_place_pass_provided)    ? 1 : 0,
                'is_club_membership_waived'    => !empty($coach->is_club_membership_waived)    ? 1 : 0,
            ];
        }
        $step6 = [
            'executives' => $executives,
            'coaches'    => $coaches,
        ];

        return compact('step1', 'step2', 'step3', 'step4', 'step5', 'step6', 'step7')
            + [
                'coach_memberships' => $shownMemberships,
                'loaded_lanes' => (new PracticeSchedule($step3Days))->lanesBySlot(),
            ];
    }

    /** A limit without the zeros its column adds: 2, not 2.0. Nothing when there is no limit. */
    private function plainNumber(mixed $limit): string
    {
        return $limit === null ? '' : rtrim(rtrim((string)$limit, '0'), '.');
    }
}
