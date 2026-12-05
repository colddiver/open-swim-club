<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\PackageValidity;
use App\Model\Entity\SeasonMembership;
use Cake\ORM\TableRegistry;

/**
 * Assembles what a registrar needs to see before cancelling a paid membership.
 *
 * Cancelling mid-season is a judgement call, not a formula. How much a swimmer
 * got for their money depends on when they leave, how much of the season is
 * still to come, and whether the club has already spent part of the fee on their
 * behalf -- the governing-body registration is paid to the governing body the
 * moment the swimmer is registered and does not come back, whatever the club
 * decides to do about the rest.
 *
 * So this returns the facts, and a suggestion built from them that the registrar
 * is expected to read and may overrule: the arithmetic is handed back alongside
 * the number so the screen can show its working rather than assert a total.
 */
class MembershipCancellationService
{
    /**
     * @return array{
     *   window: array{start: ?object, end: ?object},
     *   practices: array{total: int, remaining: int, attended: int, unused_fraction: float},
     *   fees: array{total_cost: float, package_fee: float, rebates: float, governing_body: float,
     *               governing_body_registered: bool, non_refundable: float, notes: list<string>},
     *   money: array{paid: float, refundable: float},
     *   suggested: float
     * }
     */
    public function context(SeasonMembership $membership): array
    {
        $memberships = TableRegistry::getTableLocator()->get('SeasonMemberships');
        $season      = $membership->season ?? $memberships->Seasons->get($membership->season_id);
        $package     = $membership->season_membership_package ?? null;

        $window    = PackageValidity::window($package, $season);
        $practices = $this->practices($membership, $season, $window);
        $fees      = $this->fees($membership, $season, $package);

        $paid       = $memberships->amountPaid((string)$membership->id);
        $refundable = array_sum(array_column($memberships->refundablePayments((string)$membership->id), 'refundable'));
        $refundable = round((float)$refundable, 2);

        // The suggestion: take back what the club has not yet delivered, after
        // setting aside the part of the fee it can no longer recover.
        $recoverable = max(0.0, round($refundable - $fees['non_refundable'], 2));
        $suggested   = round($recoverable * $practices['unused_fraction'], 2);

        return [
            'window'    => $window,
            'practices' => $practices,
            'fees'      => $fees,
            'money'     => ['paid' => $paid, 'refundable' => $refundable],
            'suggested' => min($suggested, $refundable),
        ];
    }

    /**
     * How much of the season this membership paid for is still ahead of them.
     *
     * Counted in practices rather than calendar days: a season's practices are
     * not spread evenly, and a swimmer leaving in a light month has had more of
     * the season than the dates suggest. Cancelled practices are excluded --
     * the club never delivered those either.
     */
    private function practices(SeasonMembership $membership, object $season, array $window): array
    {
        $practicesTable = TableRegistry::getTableLocator()->get('SeasonPractices');
        $start = $window['start']?->format('Y-m-d') ?? '1900-01-01';
        $end   = $window['end']?->format('Y-m-d')   ?? '2999-12-31';
        $today = date('Y-m-d');

        $base = fn() => $practicesTable->find()->where([
            'SeasonPractices.season_id'      => $season->id,
            'SeasonPractices.is_cancelled'   => false,
            'SeasonPractices.date >='        => $start,
            'SeasonPractices.date <='        => $end,
        ]);

        $total     = $base()->count();
        $remaining = $base()->where(['SeasonPractices.date >=' => $today])->count();

        $attended = TableRegistry::getTableLocator()->get('SeasonPracticesSeasonMemberships')->find()
            ->innerJoinWith('SeasonPractices', fn($q) => $q->where([
                'SeasonPractices.is_cancelled' => false,
                'SeasonPractices.date >='      => $start,
                'SeasonPractices.date <='      => $end,
            ]))
            ->where(['SeasonPracticesSeasonMemberships.season_membership_id' => $membership->id])
            ->count();

        return [
            'total'           => $total,
            'remaining'       => $remaining,
            'attended'        => $attended,
            'unused_fraction' => $total > 0 ? round($remaining / $total, 4) : 0.0,
        ];
    }

    /**
     * What the fee is made of, and how much of it the club cannot get back.
     *
     * The governing-body portion reaches a membership through its package's fee
     * schedules. It is treated as spent once the swimmer is registered with the
     * body -- that is when the club owes it -- and as recoverable before then.
     * A schedule may also declare its own non-refundable amount and the date it
     * starts applying, which is honoured on top.
     */
    private function fees(SeasonMembership $membership, object $season, ?object $package): array
    {
        $packageFee = (float)($package->fee ?? 0);
        $rebates    = 0.0;
        foreach ($membership->season_membership_rebates ?? [] as $rebate) {
            $rebates += (float)$rebate->amount;
        }

        $registered = (bool)($membership->is_registered_with_governing_body ?? false);
        $govFee     = 0.0;
        $nonRefund  = 0.0;
        $notes      = [];

        if ($package !== null) {
            $schedules = TableRegistry::getTableLocator()->get('SeasonMembershipPackageFees')->find()
                ->contain(['ClubFeeSchedules' => ['ClubFeeTypes']])
                ->where(['SeasonMembershipPackageFees.season_membership_package_id' => $package->id])
                ->all();

            foreach ($schedules as $link) {
                $schedule = $link->club_fee_schedule;
                if ($schedule === null) {
                    continue;
                }
                $amount = (float)$schedule->amount;

                if ((bool)($schedule->club_fee_type->is_governing_body_fee ?? false)) {
                    $govFee += $amount;
                    if ($registered) {
                        $nonRefund += $amount;
                    }
                    continue;
                }

                // A club fee can carry its own non-refundable floor, effective
                // from a date the club sets (a deposit that stops being
                // refundable once the season is under way, say).
                $declared = (float)($schedule->non_refundable_amount ?? 0);
                $after    = $schedule->non_refundable_after ?? null;
                if ($declared > 0 && ($after === null || $after->format('Y-m-d') <= date('Y-m-d'))) {
                    $nonRefund += min($declared, $amount);
                    $notes[]    = (string)__('{0} of the {1} fee is non-refundable.',
                        \Cake\I18n\Number::currency(min($declared, $amount)),
                        $schedule->club_fee_type->name ?? __('club')
                    );
                }
            }
        }

        if ($govFee > 0) {
            $notes[] = $registered
                ? (string)__('The {0} governing-body fee has already been paid on the swimmer’s behalf and is not recoverable.', \Cake\I18n\Number::currency($govFee))
                : (string)__('The swimmer is not registered with the governing body yet, so the {0} fee is still recoverable.', \Cake\I18n\Number::currency($govFee));
        }

        return [
            'total_cost'                => (float)($membership->total_cost ?? 0),
            'package_fee'               => $packageFee,
            'rebates'                   => round($rebates, 2),
            'governing_body'            => round($govFee, 2),
            'governing_body_registered' => $registered,
            'non_refundable'            => round($nonRefund, 2),
            'notes'                     => $notes,
        ];
    }
}
