<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\ProviderAlreadyRefundedException;
use App\Model\Entity\Payment;
use Cake\I18n\Number;
use Cake\Log\Log;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;
use Closure;
use Stripe\Exception\InvalidRequestException;

/**
 * Hands money back for anything that took it.
 *
 * A refund is an amount, not a transaction. Whatever it is against may have been
 * paid in more than one go -- a deposit in cash and the balance on a card -- and
 * the processor refunds one specific charge, so "give back $80" has to be spread
 * across whatever actually took the money. Payments are drawn down newest first:
 * the order a club would use by hand, and it leaves the oldest, most likely
 * offline, payments untouched longest.
 *
 * Money a provider can send back is sent back for real. Everything else -- cash,
 * a cheque, an imported legacy charge, a provider we hold no integration for --
 * is recorded as handed back outside the system, because that is the only way it
 * can travel.
 *
 * This is deliberately about (model, foreign_key) rather than about memberships.
 * A membership, a store order and a meet registration all take payments the same
 * way, and giving each its own refund routine is how the three of them drifted
 * apart the first time.
 */
class RefundService
{
    /** References that mean there is no real charge behind a payment. */
    private const NOT_A_CHARGE = ['', 'offline', 'manual', 'legacy'];

    /**
     * Ways the club can hand money back by itself.
     *
     * Offered when the provider cannot do it -- cash at the door, a cheque, a legacy PayPal charge
     * older than any integration we hold. The club chooses how it actually pays, which need not be
     * how the member originally paid: somebody who paid by cheque is usually refunded by transfer.
     *
     * `stripe` is absent deliberately. Recording a Stripe refund that nobody asked Stripe for would
     * put a figure in the books with nothing behind it, which is the disagreement this whole area
     * exists to prevent. `paypal` too: the club can no longer issue one, only record paying it back
     * some other way.
     */
    public const MANUAL_METHODS = ['etransfer', 'cheque', 'cash'];

    /**
     * @param array{
     *   model: string, foreignKey: string, userId: ?string, amount: float,
     *   reasonId?: ?int, actorId?: ?string, paymentId?: ?string,
     *   subjectLabel?: ?string, notes?: ?string, formToken?: ?string, method?: ?string,
     *   paymentIds?: list<string>
     * } $opts
     * @return array{refunded: float, stripe: float, manual: float, error: ?string, alreadyRefunded: bool, manualMethod: ?string}
     */
    public function issue(array $opts): array
    {
        $items    = TableRegistry::getTableLocator()->get('PaymentItems');
        $ledger   = new PaymentLedgerService();
        $model    = (string)$opts['model'];
        $key      = (string)$opts['foreignKey'];
        $reasonId = $opts['reasonId'] ?? null;

        $remaining = round((float)$opts['amount'], 2);
        $out       = [
            'refunded' => 0.0, 'stripe' => 0.0, 'manual' => 0.0,
            'error' => null, 'alreadyRefunded' => false, 'manualMethod' => null,
        ];

        $entries = $items->refundableFor($model, $key);
        if (!empty($opts['paymentId'])) {
            $entries = array_values(array_filter(
                $entries,
                fn($e) => (string)$e['payment']->id === (string)$opts['paymentId']
            ));
        }

        if (isset($opts['paymentIds'])) {
            $entries = array_values(array_filter(
                $entries,
                fn($e) => in_array((string)$e['payment']->id, $opts['paymentIds'], true),
            ));
        }

        $providerReason = $this->providerReasonFor($reasonId);
        $notes          = $opts['notes'] ?? $this->noteFor($reasonId);

        foreach ($entries as $entry) {
            if ($remaining <= 0) {
                break;
            }
            $slice = round(min($remaining, $entry['refundable']), 2);
            if ($slice <= 0) {
                continue;
            }

            $payment = $entry['payment'];
            $common  = [
                'userId'            => $opts['userId'] ?? $payment->user_id,
                'amount'            => $slice,
                'status'            => 'succeeded',
                'refundedPaymentId' => $payment->id,
                'refundReasonId'    => $reasonId,
                'actorId'           => $opts['actorId'] ?? null,
                'subjectLabel'      => $opts['subjectLabel'] ?? null,
                'notes'             => $notes,
                'items'             => [[
                    'model'       => $model,
                    'foreign_key' => $key,
                    'amount'      => $slice,
                ]],
            ];

            if ($this->refundableByApi($payment)) {
                try {
                    $refund = $this->sendToProvider($payment, $slice, $providerReason, $this->keyFor($opts, $payment));
                } catch (ProviderAlreadyRefundedException) {
                    // Not "we failed to refund" but "this was refunded elsewhere". Say so, and say
                    // what to do about it, rather than reporting money as stuck.
                    $out['error'] = (string)__(
                        'The payment provider has already returned the {0} payment — that money is '
                            . 'on its way back to the member and must not be sent again. What is '
                            . 'missing is the record of it here; use “Record a refund made '
                            . 'elsewhere” on that payment to put the books right.',
                        Number::currency((float)$entry['amount']),
                    );
                    $out['alreadyRefunded'] = true;
                    break;
                }
                if ($refund === null) {
                    // Stop rather than quietly take the shortfall from another
                    // payment: the operator asked for one figure and needs telling.
                    $out['error'] = (string)__(
                        'The provider would not process the refund on the {0} payment. {1} was not returned.',
                        Number::currency((float)$entry['amount']),
                        Number::currency(round($remaining, 2))
                    );
                    break;
                }
                $recorded = $this->recordOnce($payment, $refund['id'], $common + [
                    'method'                => 'stripe',
                    'providerTransactionId' => $refund['id'],
                    'fee'                   => $refund['fee'],
                ]);
                if (!$recorded) {
                    /*
                     * The same form, sent twice: the same idempotency key, so the provider sent
                     * nothing and answered with the first refund again. A second row for it would
                     * show twice the money gone back.
                     */
                    $out['error'] = (string)__(
                        'This refund had already been sent and recorded. Nothing more was returned.',
                    );
                    break;
                }
                $out['stripe'] += $slice;
            } else {
                $ledger->refund($common + [
                    'method'                => $this->manualMethod($opts, $payment),
                    'providerTransactionId' => 'manual',
                ]);
                $out['manual'] += $slice;
                // Which way, so the screens can tell the operator what they have undertaken to do
                // rather than just that something was recorded.
                $out['manualMethod'] = $this->manualMethod($opts, $payment);
            }

            $out['refunded'] = round($out['refunded'] + $slice, 2);
            $remaining       = round($remaining - $slice, 2);
        }

        if ($out['error'] === null && $remaining > 0) {
            $out['error'] = (string)__(
                'Only {0} could be refunded — the payments on this do not cover the rest.',
                Number::currency($out['refunded'])
            );
        }

        return $out;
    }

    /**
     * Give one buyer their money back out of something many people paid into: a group order.
     *
     * The books hold every member's payment against the same group order, so issue() on its own
     * would take the newest, whoever's it was. Without a way of paying by hand, only money their
     * card can be sent is used, and when that does not cover it nothing is sent and the caller is
     * told to ask. With one, whatever the books do not hold is recorded as paid back that way.
     *
     * @param array{
     *   model: string, foreignKey: string, userId: string, amount: float, reasonId?: ?int,
     *   actorId?: ?string, subjectLabel?: ?string, formToken?: ?string, method?: ?string
     * } $opts
     * @return array{refunded: float, error: ?string, needsMethod: bool}
     */
    public function issueToBuyer(array $opts): array
    {
        /** @var \App\Model\Table\PaymentItemsTable $items */
        $items = TableRegistry::getTableLocator()->get('PaymentItems');
        $method = in_array($opts['method'] ?? null, self::MANUAL_METHODS, true) ? (string)$opts['method'] : null;
        $theirs = array_values(array_filter(
            $items->refundableFor($opts['model'], $opts['foreignKey']),
            fn($e) => (string)$e['payment']->user_id === $opts['userId']
                && ($method !== null || $this->refundableByApi($e['payment'])),
        ));
        $amount = round($opts['amount'], 2);
        $held = min($amount, round((float)array_sum(array_column($theirs, 'refundable')), 2));
        if ($method === null && $held < $amount) {
            return [
                'refunded' => 0.0,
                'error' => (string)__(
                    'This was not paid by card through the site. Choose how the club is paying it back.',
                ),
                'needsMethod' => true,
            ];
        }

        $refunded = 0.0;
        if ($held > 0) {
            $result = $this->issue([
                'amount' => $held,
                'paymentIds' => array_map(fn($e) => (string)$e['payment']->id, $theirs),
            ] + $opts);
            $refunded = $result['refunded'];
            if ($result['error'] !== null) {
                return ['refunded' => $refunded, 'error' => $result['error'], 'needsMethod' => false];
            }
        }
        $rest = round($amount - $held, 2);
        if ($rest > 0) {
            (new PaymentLedgerService())->refund([
                'userId' => $opts['userId'],
                'amount' => $rest,
                'method' => (string)$method,
                'status' => 'succeeded',
                'providerTransactionId' => 'manual',
                'refundReasonId' => $opts['reasonId'] ?? null,
                'actorId' => $opts['actorId'] ?? null,
                'subjectLabel' => $opts['subjectLabel'] ?? null,
                'items' => [['model' => $opts['model'], 'foreign_key' => $opts['foreignKey'], 'amount' => $rest]],
            ]);
        }

        return ['refunded' => $amount, 'error' => null, 'needsMethod' => false];
    }

    /**
     * Write down refunds the provider made without being asked from here.
     *
     * A charge can be refunded in the provider's own dashboard, by a support agent, or
     * automatically, and none of that passes through this application. When it happens the money
     * really has gone back while the site goes on showing the full amount as received -- the season
     * is overstated, the member still reads as paid, and the only sign is the refund button
     * answering "already refunded" to whoever tries next.
     *
     * This asks the provider what it actually holds, compares it with what is recorded here, and
     * writes the difference. The difference, rather than the total, is what makes it safe to run
     * twice and safe to share with the webhook: a refund this club issued is already recorded, so
     * it contributes nothing.
     *
     * @return array{recorded: float, alreadyKnown: float, atProvider: float, error: ?string}
     */
    public function reconcileFromProvider(Payment $payment, ?string $actorId = null): array
    {
        $out = ['recorded' => 0.0, 'alreadyKnown' => 0.0, 'atProvider' => 0.0, 'error' => null];

        $stripe = self::stripeFor($payment);
        if (!$this->refundableByApi($payment)) {
            $out['error'] = (string)__('This payment was not taken through a provider we can ask.');

            return $out;
        }

        $charge = $stripe->chargeFor((string)$payment->provider_transaction_id);
        $refunds = $charge === null ? null : $stripe->refundsForCharge($charge);
        if ($refunds === null) {
            // Not the same as "no refunds": we could not ask. Recording nothing is right, and so is
            // saying why, because the alternative is an operator believing the books were checked.
            $out['error'] = (string)__('The payment provider could not be reached, so nothing was checked.');

            return $out;
        }

        $moved = self::movedMoney($refunds);
        $out['atProvider'] = round(array_sum(array_column($moved, 'amount')), 2);

        return $this->whileHeld($payment, fn(): array => $this->recordMoved(
            $payment,
            $moved,
            $actorId,
            $out,
        ));
    }

    /**
     * The refunds that moved money, or still will. One the bank turns down days later sent nothing back,
     * and counting it would put a refund in the books that never happened.
     *
     * @param list<array{id: string, amount: float, fee: float|null, created: int, status: string}> $refunds
     * @return list<array{id: string, amount: float, fee: float|null, created: int, status: string}>
     */
    public static function movedMoney(array $refunds): array
    {
        return array_values(array_filter(
            $refunds,
            fn(array $refund): bool => in_array($refund['status'], StripeService::REFUND_MOVED_MONEY, true),
        ));
    }

    /**
     * What the books say was given back of a payment, to hold against the provider's refunds.
     *
     * Chargebacks are left out. They are outbound rows pointing at the payment they reverse too, but the
     * provider does not list them among a charge's refunds, so every disputed payment would disagree.
     *
     * @return \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Payment>
     */
    public function refundsOnBooks(Payment $payment): SelectQuery
    {
        $chargedBack = TableRegistry::getTableLocator()->get('PaymentRefundReasons')->idForCode('charged_back');
        $query = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['Payments.refunded_payment_id' => $payment->id]);
        if ($chargedBack !== null) {
            $query->where(['OR' => [
                'Payments.payment_refund_reason_id IS' => null,
                'Payments.payment_refund_reason_id !=' => $chargedBack,
            ]]);
        }

        return $query;
    }

    /**
     * The rest of reconcileFromProvider(), with the payment locked: the provider tells the site about
     * one refund in two messages at once, and each would find it missing.
     *
     * @param list<array{id: string, amount: float, fee: float|null, created: int, status: string}> $moved
     * @param array{recorded: float, alreadyKnown: float, atProvider: float, error: ?string} $out
     * @return array{recorded: float, alreadyKnown: float, atProvider: float, error: ?string}
     */
    private function recordMoved(Payment $payment, array $moved, ?string $actorId, array $out): array
    {
        $known = $this->refundsOnBooks($payment)->all();

        $out['alreadyKnown'] = round((float)$known->sumOf('amount'), 2);

        $missing = round($out['atProvider'] - $out['alreadyKnown'], 2);
        if ($missing <= 0) {
            /*
             * The books show more refunded than the provider holds.
             *
             * Usually innocent -- a cheque written by hand and noted against a card payment. The
             * other reading is a refund that was recorded here and then failed at the provider, in
             * which case the club has the money back and the books do not know. Either way this is
             * not something to correct automatically: reversing a refund is a decision, and writing
             * a compensating entry nobody asked for would be worse than saying so.
             */
            if ($missing < 0) {
                Log::warning(sprintf(
                    '[Refund] Payment %s shows %.2f refunded here but the provider holds %.2f. '
                        . 'A refund may have failed after it was recorded.',
                    $payment->id,
                    $out['alreadyKnown'],
                    $out['atProvider'],
                ));
            }

            return $out;
        }

        // One row for each refund that has none, under its own reference. What is missing is the limit:
        // an older row may hold the money of several under the last one's name, so the newest are
        // taken first and the rest is already in the books.
        $recordedIds = $known->extract('provider_transaction_id')->toList();
        $unrecorded = array_filter($moved, fn(array $r): bool => !in_array($r['id'], $recordedIds, true));
        $toRecord = [];
        $left = $missing;
        foreach (array_reverse($unrecorded ?: array_slice($moved, -1)) as $refund) {
            $amount = round(min($left, (float)$refund['amount']), 2);
            if ($amount <= 0) {
                break;
            }
            $toRecord[] = ['amount' => $amount] + $refund;
            $left = round($left - $amount, 2);
        }
        $reasonId = $this->atProviderReason();
        foreach (array_reverse($toRecord) as $refund) {
            (new PaymentLedgerService())->refund([
                'userId'                => $payment->user_id,
                'amount'                => $refund['amount'],
                'status'                => 'succeeded',
                'method'                => 'stripe',
                'providerTransactionId' => $refund['id'],
                // Read from the refund's own balance transaction rather than assumed to be nothing.
                'fee'                   => $refund['fee'],
                'refundedPaymentId'     => $payment->id,
                'refundReasonId'        => $reasonId,
                'actorId'               => $actorId,
                'notes'                 => (string)__('Refunded at the payment provider, recorded here afterwards.'),
                'items'                 => $this->sharedOut($payment, $refund['amount']),
            ]);
        }

        $out['recorded'] = round($missing - $left, 2);

        Log::info(sprintf(
            '[Refund] Recorded %.2f refunded at the provider for payment %s (provider holds %.2f, '
                . 'site already had %.2f).',
            $out['recorded'],
            $payment->id,
            $out['atProvider'],
            $out['alreadyKnown'],
        ));

        return $out;
    }

    /**
     * How the club is handing this money back, when it is handing it back itself.
     *
     * The caller's choice, if it is one of the ways the club can actually pay. Otherwise the method
     * the payment arrived by, which is the best guess available and what this did before the screens
     * offered a choice -- refunding a cheque by cheque is a reasonable default, just not always the
     * right one.
     *
     * A method is never invented: an unrecognised choice falls back rather than being written,
     * because `payment_types` is what the finance screens group by and a code that is not there
     * would quietly land in no group at all.
     */
    private function manualMethod(array $opts, Payment $payment): string
    {
        $chosen = (string)($opts['method'] ?? '');
        if (in_array($chosen, self::MANUAL_METHODS, true)) {
            return $chosen;
        }

        return $payment->provider ?: 'cash';
    }

    /**
     * Write down money a cardholder's bank took back.
     *
     * The one movement nobody at the club set in motion. The bank reverses the payment and the
     * provider charges a fee on top, both immediately and both before anyone can argue -- a $250
     * payment disputed costs the club $265. Until now none of that reached the books at all: the
     * season went on counting the $250 as revenue, the member went on reading as paid, and the only
     * trace was an email from the provider to whoever set the account up.
     *
     * Recorded as one outbound row per dispute, reason "charged back", covering the payment and the
     * fee together, because that is what actually left. Only what is not already recorded is
     * written, so this is safe to run again and safe to share with the webhook.
     *
     * A dispute the club later wins is not unwound here. The provider returns the money, the
     * comparison then shows less taken than recorded, and that surfaces as a warning for a person
     * to settle -- reversing an entry is a decision, and one made from a webhook is a decision
     * nobody made.
     *
     * @return array{recorded: float, alreadyKnown: float, atProvider: float, error: ?string}
     */
    public function recordChargebacks(Payment $payment, ?string $actorId = null): array
    {
        $out = ['recorded' => 0.0, 'alreadyKnown' => 0.0, 'atProvider' => 0.0, 'error' => null];

        $stripe = self::stripeFor($payment);
        if (!$this->refundableByApi($payment)) {
            $out['error'] = (string)__('This payment was not taken through a provider we can ask.');

            return $out;
        }

        $charge = $stripe->chargeFor((string)$payment->provider_transaction_id);
        $disputes = $charge === null ? null : $stripe->disputesForCharge($charge);
        if ($disputes === null) {
            $out['error'] = (string)__('The payment provider could not be reached, so nothing was checked.');

            return $out;
        }

        $reasons  = TableRegistry::getTableLocator()->get('PaymentRefundReasons');
        $reasonId = $reasons->idForCode('charged_back');
        // What the club is out, across every dispute on this charge.
        $out['atProvider'] = round(array_sum(array_column($disputes, 'cost')), 2);

        return $this->whileHeld($payment, fn(): array => $this->recordTaken(
            $payment,
            $disputes,
            $reasonId,
            $actorId,
            $out,
        ));
    }

    /**
     * The rest of recordChargebacks(), with the payment locked.
     *
     * @param list<array<string, mixed>> $disputes Oldest first.
     * @param array{recorded: float, alreadyKnown: float, atProvider: float, error: ?string} $out
     * @return array{recorded: float, alreadyKnown: float, atProvider: float, error: ?string}
     */
    private function recordTaken(Payment $payment, array $disputes, ?int $reasonId, ?string $actorId, array $out): array
    {
        $already = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['refunded_payment_id' => $payment->id, 'payment_refund_reason_id' => $reasonId])
            ->all();
        $out['alreadyKnown'] = round((float)$already->sumOf('amount'), 2);

        $missing = round($out['atProvider'] - $out['alreadyKnown'], 2);
        if ($missing <= 0) {
            if ($missing < 0) {
                Log::warning(sprintf(
                    '[Chargeback] Payment %s has %.2f recorded as charged back but the provider is '
                        . 'now out only %.2f — a dispute may have been won and the money returned.',
                    $payment->id,
                    $out['alreadyKnown'],
                    $out['atProvider'],
                ));
            }

            return $out;
        }

        $latest = $disputes[count($disputes) - 1];

        (new PaymentLedgerService())->refund([
            'userId' => $payment->user_id,
            'amount' => $missing,
            'status' => 'succeeded',
            'method' => 'stripe',
            'providerTransactionId' => $latest['id'],
            'fee' => 0.0,
            'refundedPaymentId' => $payment->id,
            'refundReasonId' => $reasonId,
            'actorId' => $actorId,
            'notes' => (string)__(
                'Charged back by the cardholder’s bank ({0}). Includes the provider’s dispute fee.',
                $latest['reason'],
            ),
            'items' => $this->sharedOut($payment, $missing),
        ]);

        $out['recorded'] = $missing;

        Log::warning(sprintf(
            '[Chargeback] Recorded %.2f taken back on payment %s (dispute %s, %s, status %s).',
            $missing,
            $payment->id,
            $latest['id'],
            $latest['reason'],
            $latest['status'],
        ));

        return $out;
    }

    /**
     * The account a payment was taken on: the sandbox for a rehearsal's, the club's otherwise. A test
     * payment asked about with the live keys is "no such charge", and a refund of one fails.
     */
    public static function stripeFor(Payment $payment): StripeService
    {
        return $payment->is_test ? new SandboxStripe() : new StripeService();
    }

    /**
     * Whether the provider can send this money back by itself. A payment typed
     * in by an administrator carries a placeholder reference rather than a charge
     * id, and a PayPal charge from 2016 predates any integration we hold, so both
     * are returned by hand.
     */
    public function refundableByApi(Payment $payment): bool
    {
        return $payment->provider === 'stripe'
            && !in_array((string)$payment->provider_transaction_id, self::NOT_A_CHARGE, true);
    }

    /**
     * Issue the refund at the provider.
     *
     * Returns its reference and what it cost, or null (logged) when the provider refused.
     *
     * The fee is read rather than assumed. A refund normally costs nothing -- the provider keeps
     * the fee from the original payment instead of charging a second one -- but the ledger used to
     * write a hard zero, which is a claim about the provider's pricing rather than an observation
     * of it. Everywhere else in this application an unread fee is recorded as unknown rather than
     * as nothing, and this is now the same. Measured on the sandbox, a refund's balance transaction
     * carries a fee of 0.00 and, unlike a charge's, is attached immediately.
     *
     * @return array{id: string, fee: float|null}|null
     */
    private function sendToProvider(
        Payment $payment,
        float $amount,
        ?string $reason,
        ?string $idempotencyKey = null,
    ): ?array {
        $stripe = self::stripeFor($payment);
        if (!$stripe->isConfigured()) {
            Log::error('[Refund] The payment provider is not configured; refund not issued.');

            return null;
        }

        try {
            $charge = $stripe->chargeFor((string)$payment->provider_transaction_id);
            if ($charge === null) {
                throw new \RuntimeException('No charge id available for refund.');
            }

            $refund = $stripe->createRefund($charge, (int)round($amount * 100), $reason, $idempotencyKey);
            $bt     = $refund->balance_transaction ?? null;

            return [
                'id'  => (string)$refund->id,
                'fee' => is_object($bt) ? abs((int)$bt->fee) / 100 : null,
            ];
        } catch (InvalidRequestException $e) {
            /*
             * One failure is not like the others: the provider has already sent this money back.
             *
             * Everything else here means nothing moved. This means it did, and the site's record is
             * what is wrong. Folded in with the rest it reached the registrar as "$730 was not
             * returned", which is false and invites posting a cheque for money the member already
             * has -- the one way a refund can pay somebody twice.
             */
            if ($e->getStripeCode() === 'charge_already_refunded') {
                Log::warning(
                    '[Refund] Provider reports payment ' . $payment->id . ' is already refunded: '
                        . $e->getMessage(),
                );

                throw new ProviderAlreadyRefundedException($e->getMessage(), 0, $e);
            }

            Log::error('[Refund] Provider refund failed for payment ' . $payment->id . ': ' . $e->getMessage());

            return null;
        } catch (\Throwable $e) {
            Log::error('[Refund] Provider refund failed for payment ' . $payment->id . ': ' . $e->getMessage());

            return null;
        }
    }

    /**
     * The idempotency key for one payment's share of one submitted refund.
     *
     * Scoped to the form the operator submitted -- `formToken` -- and then to the payment within
     * it, because a single submission can draw on several payments and each is its own call to the
     * provider. Two presses of the same button reuse the same keys and collapse into one refund; a
     * fresh page, and so a fresh token, is a fresh decision and goes through.
     *
     * No token means no key, which is the old behaviour: the caller has not been taught to supply
     * one yet, and inventing one per call would protect nothing.
     */
    private function keyFor(array $opts, Payment $payment): ?string
    {
        $token = (string)($opts['formToken'] ?? '');

        return $token === '' ? null : 'refund_' . sha1($token . '|' . $payment->id);
    }

    /**
     * Write down a refund the provider has just made for us, unless it is in the books already.
     *
     * The provider also tells the webhook, which can be the first to arrive and then records it as made
     * over there. That row is this refund, and becomes ours: the reason and what it was for are known
     * here.
     *
     * @param array<string, mixed> $refund As PaymentLedgerService::refund() takes it.
     * @return bool False when this same request had been made and recorded before.
     */
    private function recordOnce(Payment $payment, string $refundId, array $refund): bool
    {
        return $this->whileHeld($payment, function () use ($payment, $refundId, $refund): bool {
            $payments = TableRegistry::getTableLocator()->get('Payments');
            $known = $payments->find('outbound')
                ->where(['Payments.provider_transaction_id' => $refundId])
                ->first();
            if ($known === null) {
                (new PaymentLedgerService())->refund($refund);

                return true;
            }
            $atProvider = $this->atProviderReason();
            if (
                $atProvider === null
                || $known->get('payment_refund_reason_id') !== $atProvider
                || $refund['refundReasonId'] === $atProvider
            ) {
                return false;
            }

            $actorId = $refund['actorId'] ?? $payment->user_id;
            $payments->saveOrFail($known->patch([
                'payment_refund_reason_id' => $refund['refundReasonId'],
                'notes' => $refund['notes'],
                'created_by' => $actorId,
                'modified_by' => $actorId,
            ], ['guard' => false]));
            $items = TableRegistry::getTableLocator()->get('PaymentItems');
            foreach ($items->find()->where(['payment_id' => $known->get('id')])->all() as $item) {
                $items->deleteOrFail($item);
            }
            foreach ($refund['items'] as $item) {
                $items->saveOrFail($items->newEntity(['payment_id' => $known->get('id')] + $item));
            }

            return true;
        });
    }

    /**
     * Do something about a payment's refunds that nobody else may be doing at the same moment.
     *
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    private function whileHeld(Payment $payment, Closure $work): mixed
    {
        $payments = TableRegistry::getTableLocator()->get('Payments');

        return $payments->getConnection()->transactional(function () use ($payments, $payment, $work): mixed {
            $payments->find()->where(['Payments.id' => $payment->id])->epilog('FOR UPDATE')->firstOrFail();

            return $work();
        });
    }

    /**
     * An amount spread across whatever a payment paid for, in the proportions it was split.
     *
     * A payment can cover a membership and a store order at once, and a refund that landed wholly on
     * one of them would make both of those ledgers wrong to make the total right.
     *
     * @return list<array{model: string, foreign_key: string, amount: float}>
     */
    private function sharedOut(Payment $payment, float $amount): array
    {
        $lines = TableRegistry::getTableLocator()->get('PaymentItems')->find()
            ->where(['payment_id' => $payment->id])
            ->all()
            ->toList();
        $paid = round(array_sum(array_map(fn($l): float => (float)$l->amount, $lines)), 2);
        if ($paid <= 0) {
            return [];
        }

        $share = [];
        $running = 0.0;
        foreach ($lines as $index => $line) {
            // The last line takes the remainder, so rounding never loses or invents a cent.
            $part = $index === count($lines) - 1
                ? round($amount - $running, 2)
                : round($amount * (float)$line->amount / $paid, 2);
            $running += $part;
            $share[] = ['model' => $line->model, 'foreign_key' => $line->foreign_key, 'amount' => $part];
        }

        return $share;
    }

    /** The reason given to a refund made at the provider, and not from here. */
    private function atProviderReason(): ?int
    {
        return TableRegistry::getTableLocator()->get('PaymentRefundReasons')->idForCode('refunded_at_provider');
    }

    private function providerReasonFor(?int $reasonId): ?string
    {
        $value = $this->reason($reasonId)?->provider_reason;

        return in_array($value, \App\Model\Table\PaymentRefundReasonsTable::PROVIDER_REASONS, true)
            ? $value
            : null;
    }

    private function noteFor(?int $reasonId): string
    {
        return (string)($this->reason($reasonId)?->name ?? __('Refund issued by an administrator.'));
    }

    private function reason(?int $reasonId): ?object
    {
        return $reasonId === null ? null : TableRegistry::getTableLocator()
            ->get('PaymentRefundReasons')
            ->find('translations')
            ->where(['PaymentRefundReasons.id' => $reasonId])
            ->first();
    }
}
