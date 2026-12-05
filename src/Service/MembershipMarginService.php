<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Table\PaymentItemsTable;
use Cake\Database\ExpressionInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;

/**
 * What one registration actually left the club with.
 *
 * The season's finances tab answers this for a whole season, which is the right scale for a budget
 * and the wrong one for a question about a person. A treasurer looking at a single membership can
 * see what was charged and what was paid, and has had no way to see the two things that sit between
 * those and the club's bank balance: the processor's cut, which is not returned when a payment is,
 * and the fee the club owes the governing body for filing that swimmer.
 *
 * Those two are why a comped membership is not free. Refund a swimmer in full and the club is out
 * the processing fee on the money it briefly held, plus whatever it must still pay to register
 * them -- a real loss, on a registration every screen describes as costing nothing.
 *
 * Everything here is read from the ledger rather than from the flags on the membership, so it says
 * what happened rather than what the record claims.
 */
class MembershipMarginService
{
    /**
     * @return array{charged: float, received: float, refunded: float, netReceived: float,
     *     processorFees: float, governingBody: float, net: float, hasActivity: bool,
     *     uncostedPayments: int}
     */
    public function for(string $membershipId, float $totalCost, bool $filedWithGoverningBody): array
    {
        $money = $this->money($membershipId);
        $gov   = $filedWithGoverningBody ? $this->governingBodyFee($membershipId) : 0.0;

        $netReceived = round($money['received'] - $money['refunded'], 2);

        return [
            'charged'          => round($totalCost, 2),
            'received'         => $money['received'],
            'refunded'         => $money['refunded'],
            'netReceived'      => $netReceived,
            'processorFees'    => $money['fees'],
            'governingBody'    => $gov,
            'net'              => round($netReceived - $money['fees'] - $gov, 2),
            'hasActivity'      => $money['received'] > 0 || $money['refunded'] > 0,
            'uncostedPayments' => $money['uncosted'],
        ];
    }

    /**
     * Money in, money back out, and the processor's cut of what came in.
     *
     * A single charge can cover a membership and a store order, so the fee is divided by that
     * payment's own item total and only this membership's share is taken -- the same attribution
     * the season's finances use, asked about one row.
     *
     * The cut is counted on money coming in only. A refund does not give the processing fee back,
     * which is the whole reason refunding somebody in full still costs the club something.
     *
     * `uncosted` counts payments, not their lines: one charge split over two lines for the same
     * membership is one payment whose fee is missing.
     *
     * @return array{received: float, refunded: float, fees: float, uncosted: int}
     */
    private function money(string $membershipId): array
    {
        $items = $this->paymentItems();
        $query = $items->unhydratedFind();
        $amount = $query->identifier('PaymentItems.amount');
        $sumWhen = fn(array $when, ExpressionInterface $value) => $query->func()->sum(
            $query->expr()->case()->when($when)->then($value)->else(0, 'integer'),
        );

        $row = $this->succeededItems($query, $membershipId)
            ->select([
                'received' => $sumWhen(['p.direction' => 'inbound'], $amount),
                'refunded' => $sumWhen(['p.direction' => 'outbound'], $amount),
                'fees'     => $sumWhen(['p.direction' => 'inbound', 'p.fee IS NOT' => null], $items->feeShare($query)),
            ])
            ->innerJoin(['t' => $items->unhydratedFind('itemTotals')], [
                't.payment_id' => $query->identifier('PaymentItems.payment_id'),
            ])
            ->first() ?? [];

        // Counted apart, as payments rather than lines: one charge whose fee is missing is one
        // payment however many lines of this membership it carries.
        $uncosted = $items->unhydratedFind();
        $uncosted = $this->succeededItems($uncosted, $membershipId)
            ->select(['p.id'])
            ->distinct()
            ->where(['p.direction' => 'inbound', 'p.fee IS' => null])
            ->count();

        return [
            'received' => round((float)($row['received'] ?? 0), 2),
            'refunded' => round((float)($row['refunded'] ?? 0), 2),
            'fees'     => round((float)($row['fees'] ?? 0), 2),
            'uncosted' => $uncosted,
        ];
    }

    /**
     * This membership's lines on payments that went through, the payment joined as `p`.
     */
    private function succeededItems(SelectQuery $query, string $membershipId): SelectQuery
    {
        return $query
            ->innerJoin(['p' => 'payments'], ['p.id' => $query->identifier('PaymentItems.payment_id')])
            ->where([
                'PaymentItems.model'       => 'SeasonMemberships',
                'PaymentItems.foreign_key' => $membershipId,
                'p.status'                 => 'succeeded',
            ]);
    }

    private function paymentItems(): PaymentItemsTable
    {
        /** @var \App\Model\Table\PaymentItemsTable */
        return TableRegistry::getTableLocator()->get('PaymentItems');
    }

    /**
     * What the club owes the governing body for filing this swimmer.
     *
     * Reached through the package's fee schedules, so it can differ between packages in the same
     * season, and counted only for a membership actually filed -- an unfiled swimmer costs nothing
     * yet. This is the club's money either way: the governing body bills the club, not the member.
     */
    private function governingBodyFee(string $membershipId): float
    {
        $row = TableRegistry::getTableLocator()->get('SeasonMemberships')
            ->unhydratedFind('governingBodyFees')
            ->where(['SeasonMemberships.id' => $membershipId])
            ->first() ?? [];

        return round((float)($row['owed'] ?? 0), 2);
    }
}
