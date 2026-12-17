<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\User;
use App\Service\Email\EmailDispatcher;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;
use Stripe\Exception\ApiErrorException;

/**
 * Getting a coach ready to be paid straight from the site.
 *
 * The club asks, by email; the coach does it, signed in. What they give the provider is where their
 * money goes, so the club neither sees it nor can be the one to type it. The email holds an address
 * and no secret: whoever opens it still has to sign in as the coach.
 */
class CoachPayoutSetup
{
    use LocatorAwareTrait;

    public const EVENT = 'coach_payouts.invited';

    /** In `additional_data`: when the coach was last asked. */
    private const INVITED_AT = 'payout_invited_at';

    public function __construct(private StripeService $stripe = new StripeService())
    {
    }

    /** Whether somebody coaches here, or has: the only people the club pays this way. */
    public function isForCoach(string $userId): bool
    {
        return $this->fetchTable('ClubCoaches')->exists(['ClubCoaches.user_id' => $userId]);
    }

    /** Whether the invitation would be emailed: some trigger for it is switched on. */
    public function emailIsOn(): bool
    {
        return $this->fetchTable('EmailTriggers')->exists([
            'EmailTriggers.event_key' => self::EVENT,
            'EmailTriggers.is_active' => true,
        ]);
    }

    /** The page the coach sets it up on, on the site's own address. */
    public static function url(): string
    {
        return Router::url(
            ['prefix' => false, 'plugin' => null, 'controller' => 'PayoutSetup', 'action' => 'index'],
            true,
        );
    }

    public function invite(User $coach, ?string $actorId): void
    {
        (new EmailDispatcher())->dispatch(self::EVENT, $coach, [
            'actor_id' => $actorId,
            'force' => true,
            'tokens' => ['payouts.setup_url' => self::url()],
        ]);
        $additional = (array)$coach->get('additional_data');
        $additional[self::INVITED_AT] = (new DateTime())->format(DATE_ATOM);
        $coach->set('additional_data', $additional);
        $this->fetchTable('Users')->saveOrFail($coach, ['checkRules' => false]);
    }

    public static function invitedAt(User $coach): ?DateTime
    {
        $at = ((array)$coach->get('additional_data'))[self::INVITED_AT] ?? null;

        return $at === null ? null : new DateTime((string)$at);
    }

    /**
     * The provider's form for this coach: a link that works once, for a few minutes.
     *
     * @throws \Stripe\Exception\ApiErrorException
     */
    public function formFor(User $coach): string
    {
        if (empty($coach->provider_payout_account_id)) {
            $coach->provider_payout_account_id = $this->stripe->createConnectAccount(
                $coach->email,
                (string)$coach->get('full_name'),
            );
            $coach->provider_payout_onboarding_complete = false;
            $this->fetchTable('Users')->saveOrFail($coach, ['checkRules' => false]);
        }
        // An expired link sends the browser to the second address, which offers to start again.
        $back = self::url() . '?back=1';

        return $this->stripe->createOnboardingLink($coach->provider_payout_account_id, $back, $back);
    }

    /**
     * Ask the provider where this coach stands, and keep the answer. Coming back from the form is not
     * having finished it, so this is the only thing that says so.
     *
     * @param int $attempts How many times to ask, a second apart, while the provider makes up its mind.
     * @return array{transfers: ?string, payouts: ?string, due: list<string>}|null Null when there is
     *   nothing to ask about yet, or no answer.
     */
    public function refresh(User $coach, int $attempts = 1): ?array
    {
        if (empty($coach->provider_payout_account_id) || !$this->stripe->isConfigured()) {
            return null;
        }
        try {
            $state = $this->stripe->connectAccountState($coach->provider_payout_account_id, $attempts);
        } catch (ApiErrorException $e) {
            Log::error('[CoachPayoutSetup] could not read the account of ' . $coach->id, ['exception' => $e]);

            return null;
        }
        $ready = $state['transfers'] === 'active';
        if ($ready !== (bool)$coach->provider_payout_onboarding_complete) {
            $coach->provider_payout_onboarding_complete = $ready;
            $this->fetchTable('Users')->saveOrFail($coach, ['checkRules' => false]);
        }

        return $state;
    }
}
