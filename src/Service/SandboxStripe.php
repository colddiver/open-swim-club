<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\EncryptedSetting;
use Cake\ORM\TableRegistry;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Throwable;

/**
 * The card processor's sandbox, for a test meet: the payments its entries make, on test keys, so
 * the whole workflow can be tried with the provider's test card and no money moves.
 *
 * The same guard as StripeProbe, for the same reason the other way round: a test key reaching a
 * real checkout would mark registrations paid with nothing behind them, and a live key here would
 * charge a card for a meet that does not exist.
 *
 * - The keys are their own settings: the test-payment secret key StripeProbe already uses, and
 *   `stripe_test_publishable_key` for the card form. Anything that is not a test key counts as no
 *   key, and a test meet then refuses to take payment rather than fall back on the live keys.
 * - It talks through its own StripeClient and never touches the SDK's global key, which
 *   StripeService sets, so nothing else in the request can end up on the sandbox.
 * - The methods a meet's checkout calls have StripeService's names and answers, and their
 *   parameters come from StripeService::paymentIntentParams(), so a test pays the way a member does.
 */
final class SandboxStripe
{
    public const PUBLISHABLE_SETTING = 'stripe_test_publishable_key';

    private string $secretKey;

    private string $publishableKey;

    private ?StripeClient $client = null;

    public function __construct(?string $secretKey = null, ?string $publishableKey = null)
    {
        if ($secretKey === null || $publishableKey === null) {
            try {
                $settings = TableRegistry::getTableLocator()->get('SiteSettings')->findAsKeyValue();
            } catch (Throwable) {
                $settings = [];
            }
            $secretKey ??= (string)EncryptedSetting::decrypt((string)($settings[StripeProbe::SETTING_KEY] ?? ''));
            $publishableKey ??= (string)($settings[self::PUBLISHABLE_SETTING] ?? '');
        }
        $this->secretKey = StripeProbe::isUsableKey($secretKey) ? $secretKey : '';
        $this->publishableKey = StripeService::keyMode($publishableKey) === 'test' ? $publishableKey : '';
    }

    /** Both sandbox keys are there, and both are test keys. */
    public function isConfigured(): bool
    {
        return $this->secretKey !== '' && $this->publishableKey !== '';
    }

    public function publishableKey(): string
    {
        return $this->publishableKey;
    }

    /**
     * @param array<string, string> $metadata
     */
    public function createPaymentIntent(int $amountCents, string $currency, array $metadata = []): PaymentIntent
    {
        return $this->client()->paymentIntents->create(
            StripeService::paymentIntentParams($amountCents, $currency, $metadata),
        );
    }

    public function retrievePaymentIntent(string $intentId): PaymentIntent
    {
        return $this->client()->paymentIntents->retrieve($intentId, ['expand' => ['latest_charge']]);
    }

    /**
     * The processor's cut is not asked for: a sandbox charge's is not the club's, and the payment
     * is left out of every figure anyway.
     */
    public function feeForCharge(string $chargeOrIntentId, int $attempts = 1): null
    {
        return null;
    }

    private function client(): StripeClient
    {
        return $this->client ??= new StripeClient([
            'api_key' => $this->secretKey,
            'stripe_version' => StripeService::API_VERSION,
        ]);
    }
}
