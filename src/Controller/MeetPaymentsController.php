<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\PaymentRefusedException;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\TestMeets;
use App\Service\PaymentReturn;
use App\Service\SandboxStripe;
use App\Service\StripeService;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Routing\Router;
use Throwable;

/**
 * Paying for the entries the club made for a member, through the link they were emailed.
 *
 *   GET  /meet-payments/pay/{token}     what is owed, and the card form
 *   POST /meet-payments/intent/{token}  a payment intent for exactly that amount (JSON)
 *   GET  /meet-payments/done/{token}    where the card processor sends the payer back
 *
 * No sign-in: the link is the permission, and all it permits is paying that registration's amount,
 * which is read from the registration every time, never from the request.
 */
class MeetPaymentsController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authorization->skipAuthorization();
    }

    public function pay(string $token): ?Response
    {
        $registration = $this->registration($token);
        $this->show($registration);

        return null;
    }

    /**
     * JSON: {client_secret, payment_intent_id, error}.
     */
    public function intent(string $token): void
    {
        $this->request->allowMethod('post');
        $this->viewBuilder()->setClassName('Json');
        $this->viewBuilder()->setOption('serialize', ['client_secret', 'payment_intent_id', 'error']);
        $registration = $this->registration($token);
        $amount = (float)$registration->get('total_amount');

        $owed = $registration->get('payment_status') === 'pending'
            && $registration->get('registration_status') === 'confirmed'
            && $amount > 0;
        if (!$owed) {
            $this->refuse(__('There is nothing to pay.'));

            return;
        }
        // A test meet is paid on the processor's sandbox, and refuses rather than use the live keys.
        $stripe = TestMeets::stripe(TestMeets::registrationIsTest((string)$registration->get('id')));
        if (!$stripe->isConfigured()) {
            $this->refuse(__('Payment processing is not available.'));

            return;
        }
        try {
            $swimmer = $registration->get('meet_swimmer');
            $intent = $stripe->createPaymentIntent(
                ClubEntryPayments::owedCents($registration),
                StripeService::currency(),
                [
                    ClubEntryPayments::METADATA_KEY => (string)$registration->get('id'),
                    'meet_id' => (string)$swimmer->get('meet_id'),
                ],
            );
            // The intent this registration is being paid by: the return checks it is this one.
            $registration->set('provider_payment_reference', $intent->id);
            $this->fetchTable('MeetSwimmerRegistrations')->saveOrFail($registration);
            $this->set([
                'client_secret' => $intent->client_secret,
                'payment_intent_id' => $intent->id,
                'error' => null,
            ]);
        } catch (Throwable $e) {
            Log::error('[MeetPayments] intent failed: ' . $e->getMessage(), ['exception' => $e]);
            $this->refuse(__('Payment processing error. Please try again.'));
        }
    }

    public function done(string $token): ?Response
    {
        $registration = $this->registration($token);
        $intentId = (string)$this->request->getQuery('payment_intent');
        $expectedId = (string)$registration->get('provider_payment_reference');
        // Any other payment's id in the address is answered with the page as it stands.
        if ($intentId !== '' && $intentId === $expectedId && !ClubEntryPayments::isPaid($registration)) {
            try {
                $intent = TestMeets::stripe(TestMeets::registrationIsTest((string)$registration->get('id')))
                    ->retrievePaymentIntent($intentId);
                PaymentReturn::check($intent, $expectedId, ClubEntryPayments::owedCents($registration), [
                    ClubEntryPayments::METADATA_KEY => (string)$registration->get('id'),
                ]);
                (new ClubEntryPayments())->settle($registration, $intent->id, (int)$intent->amount_received / 100);
            } catch (PaymentRefusedException $e) {
                // Recorded already is what the page says by itself: the webhook came first.
                if ($e->reason !== PaymentRefusedException::ALREADY_RECORDED) {
                    $this->Flash->error($e->forTheMember());
                }
            } catch (Throwable $e) {
                Log::error('[MeetPayments] return check failed: ' . $e->getMessage(), ['exception' => $e]);
                $this->Flash->error(__(
                    'Your payment could not be confirmed yet. If your card was charged, it will show here shortly.',
                ));
            }
        }

        return $this->redirect(['action' => 'pay', $token]);
    }

    private function refuse(string $error): void
    {
        $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => $error]);
    }

    private function registration(string $token): EntityInterface
    {
        $registration = (new ClubEntryPayments())->byToken($token);
        if ($registration === null) {
            throw new NotFoundException(__('This payment link is not valid. Ask the club for a new one.'));
        }

        return $registration;
    }

    private function show(EntityInterface $registration): void
    {
        $swimmer = $registration->get('meet_swimmer');
        $meet = $this->fetchTable('Meets')->get($swimmer->get('meet_id'));
        $token = (string)$registration->get('payment_token');
        $events = count((array)$registration->get('meet_registration_events'));
        $state = match (true) {
            ClubEntryPayments::isPaid($registration) => 'paid',
            $registration->get('registration_status') !== 'confirmed' => 'withdrawn',
            $registration->get('payment_status') !== 'pending',
            (float)$registration->get('total_amount') <= 0 => 'nothing',
            default => 'owed',
        };
        $this->set([
            'meet' => $meet,
            'swimmer' => $swimmer,
            'registration' => $registration,
            'events' => $events,
            'state' => $state,
            'amount' => (float)$registration->get('total_amount'),
            'intentUrl' => Router::url(['action' => 'intent', $token]),
            'returnUrl' => Router::url(['action' => 'done', $token], true),
            'title' => __('Pay for your meet entry'),
            'publishableKey' => $meet->is_test ? (new SandboxStripe())->publishableKey() : null,
        ]);
        $this->viewBuilder()->setTemplate('pay');
    }
}
