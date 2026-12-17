<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\CoachPayoutSetup;
use App\Service\StripeService;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Log\Log;
use Stripe\Exception\ApiErrorException;

/**
 * Where a coach sets up being paid straight to their bank account: the page the invitation links to,
 * and the one the payment provider sends them back to. It is always about the person signed in.
 */
class PayoutSetupController extends AppController
{
    public function index(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $this->Authorization->skipAuthorization();

        /** @var \App\Model\Entity\User $coach */
        $coach = $this->fetchTable('Users')->get((string)$this->request->getAttribute('identity')?->getIdentifier());
        $setup = new CoachPayoutSetup();
        if (!$setup->isForCoach($coach->id)) {
            throw new NotFoundException();
        }
        $configured = (new StripeService())->isConfigured();

        if ($configured && $this->request->is('post')) {
            // It decides where their money goes, and an open session is not the person.
            if (!$this->_hasRecentStepUp()) {
                return $this->_stepUpFirst('/payout-setup');
            }
            try {
                return $this->redirect($setup->formFor($coach));
            } catch (ApiErrorException $e) {
                Log::error('[PayoutSetup] could not open the form for ' . $coach->id, ['exception' => $e]);
                $this->Flash->error(__('The payment provider could not open its form. Please try again later.'));

                return $this->redirect(['action' => 'index']);
            }
        }

        // Transfers are switched on a moment after they are sent back here, so then it is worth asking twice.
        $state = $setup->refresh($coach, $this->request->getQuery('back') !== null ? 3 : 1);
        $this->set(compact('coach', 'state', 'configured'));

        return null;
    }
}
