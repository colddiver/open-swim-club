<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\SeasonMembership;
use Cake\ORM\TableRegistry;

/**
 * Refunds against a membership.
 *
 * The work itself -- spreading an amount across whatever took the money, sending
 * back through the provider what the provider can send, recording the rest as
 * handed over at the bank -- is the same for anything that takes payments, and
 * lives in RefundService. This names the membership and says what to call it in
 * the notice the member receives.
 */
class MembershipRefundService
{
    /**
     * @param \App\Model\Entity\SeasonMembership $membership
     * @param float       $amount    Total to refund, in dollars.
     * @param int|null    $reasonId  payment_refund_reasons row, or null.
     * @param string|null $actorId   Acting administrator, for the audit columns.
     * @param string|null $paymentId Restrict the refund to this one payment.
     * @return array{refunded: float, stripe: float, manual: float, error: ?string, alreadyRefunded: bool, manualMethod: ?string}
     */
    public function issue(
        SeasonMembership $membership,
        float $amount,
        ?int $reasonId = null,
        ?string $actorId = null,
        ?string $paymentId = null,
        ?string $formToken = null,
        ?string $method = null
    ): array {
        $season = $membership->season ?? TableRegistry::getTableLocator()
            ->get('Seasons')->find()->where(['Seasons.id' => $membership->season_id])->first();

        return (new RefundService())->issue([
            'model'        => 'SeasonMemberships',
            'foreignKey'   => (string)$membership->id,
            'userId'       => $membership->user_id,
            'amount'       => $amount,
            'reasonId'     => $reasonId,
            'actorId'      => $actorId,
            'paymentId'    => $paymentId,
            // Identifies the submitted form, so two presses of one button collapse into one refund
            // at the provider instead of two.
            'formToken'    => $formToken,
            // How the club hands the money back when the provider cannot do it for us.
            'method'       => $method,
            'subjectLabel' => (string)__('your {0} membership', $season?->name ?? __('club')),
        ]);
    }

    /**
     * Whether the provider can send this payment's money back by itself.
     * Kept as a passthrough because the membership screens ask it directly.
     */
    public function isStripeRefundable(\App\Model\Entity\Payment $payment): bool
    {
        return (new RefundService())->refundableByApi($payment);
    }
}
