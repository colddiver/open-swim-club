<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Lib\PaymentRefusedException;
use App\Model\Entity\Meet;
use App\Service\Email\EmailDispatcher;
use App\Service\MeetSignUp;
use App\Service\PaymentLedgerService;
use App\Service\PaymentReturn;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;
use Stripe\Exception\InvalidRequestException;
use Throwable;

/**
 * What a member owes for the entries the club made for them, and how it is collected.
 *
 * The club settles the host's fees for every swimmer in its entry file, whether or not the swimmer
 * pays the club. So each entry the club makes says what the member owes: nothing, an amount the
 * club has already collected by hand (recorded in the books as cash, a cheque or a transfer), or
 * an amount still owed, with a link the member pays by card through. The link needs no sign-in: a
 * parent rarely knows the swimmer's password, and the link can do one thing only, pay that amount.
 *
 * The amount starts as what the member wizard would charge for those events (the meet's base,
 * per-event and late fees) plus the club's own charge for the meet, mostly to cover what the card
 * processor keeps; the administrator may change it for anyone.
 */
final class ClubEntryPayments
{
    use LocatorAwareTrait;

    /** The payment intent's metadata key naming the registration a card payment is for. */
    public const METADATA_KEY = 'club_entry_registration';

    /** The email event that sends the link. */
    public const EVENT = 'meet_registration.payment_requested';

    /** Ways the club collects by hand, as payment type codes. */
    public const BY_HAND = ['cash', 'cheque', 'etransfer'];

    /**
     * The host's fees for a swimmer entered in this many individual events, as the member wizard
     * would charge them. The club enters event by event, so there is no combination to charge for.
     */
    public function hostFees(Meet $meet, int $events): float
    {
        return round((float)array_sum(array_column((new MeetSignUp())->feeLines($meet, $events, 0), 'amount')), 2);
    }

    /** The host's fees plus the club's charge for the meet. */
    public function suggested(Meet $meet, int $events): float
    {
        if ($events === 0) {
            return 0.0;
        }

        return self::withCharge($meet, $this->hostFees($meet, $events));
    }

    /** Nothing is added where there are no fees to pay. */
    public static function withCharge(Meet $meet, float $hostFees): float
    {
        if ($hostFees <= 0) {
            return 0.0;
        }
        $percent = (float)($meet->club_charge_percent ?? 0);
        $fixed = (float)($meet->club_charge_fixed ?? 0);

        return round($hostFees * (1 + $percent / 100) + $fixed, 2);
    }

    /** Whether a payment link would be emailed: some trigger for it is switched on. */
    public function emailIsOn(): bool
    {
        return $this->fetchTable('EmailTriggers')->exists([
            'EmailTriggers.event_key' => self::EVENT,
            'EmailTriggers.is_active' => true,
        ]);
    }

    /** Whether a registration is paid for, by hand or by card. */
    public static function isPaid(EntityInterface $registration): bool
    {
        return $registration->get('payment_status') === 'paid';
    }

    /** What a registration's card payment has to be for, in cents. */
    public static function owedCents(EntityInterface $registration): int
    {
        return (int)round((float)$registration->get('total_amount') * 100);
    }

    /** Whether a registration was paid by card (through its link or the member wizard). */
    public static function paidByCard(EntityInterface $registration): bool
    {
        return self::isPaid($registration)
            && str_starts_with((string)$registration->get('provider_payment_reference'), 'pi_');
    }

    /**
     * Settle what the member owes for the club's entries, as the administrator decided.
     *
     * - `none`: nothing to pay.
     * - `paid`: collected by hand; recorded in the books as `$method`.
     * - `request`: owed; the link is emailed when it is new or the amount changed, or `$resend`.
     *
     * A registration already paid is left as it is: the money is in the books, and taking it back
     * is a refund, made from Payments. So is one whose card payment is under way (`paying`).
     *
     * @return array{state: string, emailed: bool}
     */
    public function apply(
        EntityInterface $registration,
        string $mode,
        float $amount,
        string $method,
        ?string $actorId,
        bool $resend = false,
    ): array {
        if (self::isPaid($registration)) {
            return ['state' => 'already_paid', 'emailed' => false];
        }
        $registrations = $this->fetchTable('MeetSwimmerRegistrations');
        $amount = round(max($amount, 0.0), 2);
        $changed = $registration->get('payment_status') !== 'pending'
            || abs((float)$registration->get('total_amount') - $amount) >= 0.005;
        $isSameDebt = $mode === 'request' && !$changed && $registration->get('registration_status') !== 'cancelled';
        if (!$isSameDebt && !$this->endIntent($registration)) {
            return ['state' => 'paying', 'emailed' => false];
        }
        if ($registration->get('registration_status') === 'cancelled' || $mode === 'none' || $amount <= 0) {
            $registration->patch(['payment_status' => 'not_required', 'total_amount' => 0]);
            $registrations->saveOrFail($registration);

            return ['state' => 'none', 'emailed' => false];
        }
        if ($mode === 'paid') {
            $method = in_array($method, self::BY_HAND, true) ? $method : 'cash';
            $swimmer = $this->fetchTable('MeetSwimmers')->get($registration->get('meet_swimmer_id'));
            (new PaymentLedgerService())->record([
                'userId' => $swimmer->get('user_id'),
                'amount' => $amount,
                'method' => $method,
                'items' => [[
                    'model' => 'MeetSwimmerRegistrations',
                    'foreign_key' => (string)$registration->get('id'),
                    'amount' => $amount,
                ]],
                'notes' => 'meet_registration:' . $registration->get('id'),
                'actorId' => $actorId,
            ]);
            $registration->patch([
                'payment_status' => 'paid',
                'total_amount' => $amount,
                'provider_payment_reference' => $method,
            ]);
            $registrations->saveOrFail($registration);

            return ['state' => 'paid', 'emailed' => false];
        }

        $registration->patch(['payment_status' => 'pending', 'total_amount' => $amount]);
        if ($registration->get('payment_token') === null) {
            $registration->set('payment_token', bin2hex(random_bytes(24)));
        }
        $registrations->saveOrFail($registration);

        $emailed = ($changed || $resend) && $this->request($registration, $actorId);

        return ['state' => 'owed', 'emailed' => $emailed];
    }

    /**
     * Close the card payment opened for a registration, before another is, or before what is owed changes:
     * a form left open in another tab could otherwise still take the old amount.
     *
     * @return bool False when it is paid or being paid, or the processor could not say: leave things as they are.
     */
    public function endIntent(EntityInterface $registration): bool
    {
        $id = (string)$registration->get('provider_payment_reference');
        if (!str_starts_with($id, 'pi_')) {
            return true;
        }
        $stripe = TestMeets::stripe(TestMeets::registrationIsTest((string)$registration->get('id')));
        if (!$stripe->isConfigured()) {
            return true;
        }
        try {
            $status = $stripe->retrievePaymentIntent($id)->status;
            if (in_array($status, ['succeeded', 'processing', 'requires_capture'], true)) {
                return false;
            }
            if ($status !== 'canceled') {
                $stripe->cancelPaymentIntent($id);
            }
        } catch (Throwable $e) {
            // One this account does not have (the site's keys were changed) cannot be paid here either.
            if (!$e instanceof InvalidRequestException || $e->getStripeCode() !== 'resource_missing') {
                Log::error('[ClubEntryPayments] payment not closed: ' . $e->getMessage(), ['exception' => $e]);

                return false;
            }
        }
        $registration->set('provider_payment_reference', null);
        $this->fetchTable('MeetSwimmerRegistrations')->saveOrFail($registration);

        return true;
    }

    /**
     * Email the member the link to pay. False when no email went: payment emails are switched off,
     * or the swimmer has no address. The link works either way, to be sent by other means.
     */
    public function request(EntityInterface $registration, ?string $actorId): bool
    {
        $swimmer = $this->fetchTable('MeetSwimmers')->get($registration->get('meet_swimmer_id'));
        if (!$this->emailIsOn() || (string)$swimmer->get('email') === '') {
            return false;
        }
        try {
            (new EmailDispatcher())->dispatch(self::EVENT, $registration, [
                'actor_id' => $actorId,
                'force' => true,
                'subject' => ['email' => (string)$swimmer->get('email'), 'name' => (string)$swimmer->get('first_name')],
                'tokens' => [
                    'registration.pay_url' => (string)$this->payUrl($registration),
                    'registration.amount' => number_format((float)$registration->get('total_amount'), 2),
                    'registration.events' => (string)$this->fetchTable('MeetRegistrationEvents')->find()
                        ->where(['meet_swimmer_registration_id' => $registration->get('id')])
                        ->count(),
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('[ClubEntryPayments] payment request dispatch failed: ' . $e->getMessage());

            return false;
        }
        $registration->set('payment_requested_at', new DateTime());
        $this->fetchTable('MeetSwimmerRegistrations')->saveOrFail($registration);

        return true;
    }

    /** The link a member pays through; null until there is one. */
    public function payUrl(EntityInterface $registration): ?string
    {
        $token = $registration->get('payment_token');
        if ($token === null) {
            return null;
        }

        // Array form: Router::url() prepends the full base only for a routed array, and a relative
        // link in an email is a dead link.
        return Router::url([
            'prefix' => false,
            'plugin' => null,
            'controller' => 'MeetPayments',
            'action' => 'pay',
            $token,
        ], true);
    }

    /** The club registration a link is for, with its swimmer and entries; null for no such link. */
    public function byToken(string $token): ?EntityInterface
    {
        if (preg_match('/^[0-9a-f]{48}$/', $token) !== 1) {
            return null;
        }

        return $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->where(['payment_token' => $token])
            ->contain(['MeetSwimmers', 'MeetRegistrationEvents'])
            ->first();
    }

    /**
     * Record a card payment through a link: the payment in the books, the registration paid. Done
     * by whichever comes first, the member's browser coming back or Stripe's webhook, so the second
     * finds it done and does nothing.
     */
    public function settle(EntityInterface $registration, string $intentId, float $amount): void
    {
        $registrations = $this->fetchTable('MeetSwimmerRegistrations');
        $registration = $registrations->get($registration->get('id'));
        if (self::isPaid($registration) || PaymentReturn::isRecorded($intentId)) {
            return;
        }
        $swimmer = $this->fetchTable('MeetSwimmers')->get($registration->get('meet_swimmer_id'));
        // Written already-succeeded, so the webhook that would fill in the processor's cut finds
        // nothing to do: ask for it now, or it is lost. Null means the processor could not say.
        $stripe = TestMeets::stripe(TestMeets::registrationIsTest((string)$registration->get('id')));
        $settlement = $stripe->isConfigured() ? $stripe->feeForCharge($intentId, 3) : null;
        // Asking for the fee takes seconds, and the other of the two arrives within them: the browser
        // and the webhook both found nothing above, and both recorded the payment. So the question is
        // asked again with the registration locked, where only one of them can be.
        $recorded = $registrations->getConnection()->transactional(
            function () use ($registrations, $registration, $intentId, $amount, $settlement, $swimmer): bool {
                $locked = $registrations->find()
                    ->where(['MeetSwimmerRegistrations.id' => $registration->get('id')])
                    ->epilog('FOR UPDATE')
                    ->firstOrFail();
                if (self::isPaid($locked) || PaymentReturn::isRecorded($intentId)) {
                    return false;
                }
                (new PaymentLedgerService())->record([
                    'userId' => $swimmer->get('user_id'),
                    'amount' => $amount,
                    'method' => 'stripe',
                    'providerTransactionId' => $intentId,
                    'providerIntentId' => $intentId,
                    'fee' => $settlement['fee'] ?? null,
                    'rawMetadata' => $settlement['raw'] ?? null,
                    'items' => [[
                        'model' => 'MeetSwimmerRegistrations',
                        'foreign_key' => (string)$registration->get('id'),
                        'amount' => $amount,
                    ]],
                    'notes' => 'meet_registration:' . $registration->get('id'),
                ]);
                $registration->patch([
                    'payment_status' => 'paid',
                    'total_amount' => $amount,
                    'provider_payment_reference' => $intentId,
                ]);
                $registrations->saveOrFail($registration);

                return true;
            },
        );
        if (!$recorded) {
            return;
        }

        try {
            (new EmailDispatcher())->dispatch('meet_registration.confirmed', $registration, [
                'actor_id' => $swimmer->get('user_id'),
                'subject' => ['email' => (string)$swimmer->get('email'), 'name' => (string)$swimmer->get('first_name')],
            ]);
        } catch (Throwable $e) {
            Log::error('[ClubEntryPayments] confirmation dispatch failed: ' . $e->getMessage());
        }
    }

    /**
     * A succeeded card payment the webhook found no payment row for: when it was made through a
     * link, record it. False when the intent is not one of ours to settle, or is not for what is
     * owed now: the webhook then reports it as money that nothing here accounts for.
     */
    public function settleFromWebhook(object $intent): bool
    {
        $registrationId = (string)PaymentReturn::metadata($intent, self::METADATA_KEY);
        if ($registrationId === '') {
            return false;
        }
        $registration = $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->where(['id' => $registrationId])
            ->first();
        if ($registration === null) {
            return false;
        }
        if (self::isPaid($registration)) {
            // By this payment, or by another: then this one is money nothing here accounts for.
            return PaymentReturn::isRecorded((string)$intent->id);
        }
        try {
            PaymentReturn::check($intent, null, self::owedCents($registration), [
                self::METADATA_KEY => $registrationId,
            ]);
        } catch (PaymentRefusedException $e) {
            return $e->reason === PaymentRefusedException::ALREADY_RECORDED;
        }
        $this->settle($registration, (string)$intent->id, (int)$intent->amount_received / 100);

        // Not necessarily by that: the registration may have been paid another way in the meantime.
        return PaymentReturn::isRecorded((string)$intent->id);
    }

    /**
     * The swimmers the club entered who still owe, for a warning before the file goes.
     *
     * @return array{count: int, total: float, names: list<string>}
     */
    public function owing(int $meetId): array
    {
        $rows = $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $meetId]))
            ->contain(['MeetSwimmers'])
            ->where([
                'MeetSwimmerRegistrations.registration_status' => 'confirmed',
                'MeetSwimmerRegistrations.payment_status' => 'pending',
            ])
            ->all()
            ->filter(fn($r) => AdminEntries::isClubs($r));
        $total = 0.0;
        $names = [];
        foreach ($rows as $row) {
            $total += (float)$row->get('total_amount');
            $swimmer = $row->get('meet_swimmer');
            $names[] = trim($swimmer->get('first_name') . ' ' . $swimmer->get('last_name'));
        }

        return ['count' => count($names), 'total' => round($total, 2), 'names' => $names];
    }
}
