<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\I18n\Number;

/**
 * What staff are told once money has gone back, to a member or to a buyer.
 */
trait RefundNoticesTrait
{
    /**
     * A refund can be part by card and part recorded by hand, and the two mean different things to
     * whoever pressed the button: one is done, the other is a reminder to go and do it.
     *
     * @param array{refunded: float, stripe: float, manual: float, error: ?string, manualMethod?: ?string} $result
     */
    private function _flashRefund(array $result, bool $toAMember): void
    {
        if ($result['stripe'] > 0) {
            $amount = Number::currency($result['stripe']);
            $this->Flash->success($toAMember
                ? __('A Stripe refund of {0} has been issued to the member.', $amount)
                : __('A refund of {0} has been sent back to the buyer’s card.', $amount));
        }
        if ($result['manual'] > 0) {
            $amount = Number::currency($result['manual']);
            $byWhat = [
                'etransfer' => __('by e-Transfer'),
                'cheque' => __('by cheque'),
                'cash' => __('in cash'),
            ][$result['manualMethod'] ?? ''] ?? '';
            $this->Flash->success($toAMember
                ? __('A refund of {0} {1} has been recorded — pay it to the member yourself.', $amount, $byWhat)
                : __('A refund of {0} {1} has been recorded — pay it to the buyer yourself.', $amount, $byWhat));
        }
        if ($result['error'] !== null) {
            $this->Flash->error($result['error']);
        } elseif ($result['refunded'] <= 0) {
            $this->Flash->error(__('No refund could be issued.'));
        }
    }
}
