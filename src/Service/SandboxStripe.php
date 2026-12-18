<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\EncryptedSetting;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * The card processor's sandbox, for a test meet: the payments its entries make, on test keys, so
 * the whole workflow can be tried with the provider's test card and no money moves.
 *
 * It is StripeService on other keys, so a rehearsal is paid, settled, refunded and told of by the
 * webhook through the same code as a member's payment. Every request goes through this object's
 * own client and never the SDK's global key, which StripeService sets for the club's account.
 *
 * The same guard as StripeProbe, for the same reason the other way round: a test key reaching a
 * real checkout would mark registrations paid with nothing behind them, and a live key here would
 * charge a card for a meet that does not exist. Anything that is not a test key counts as no key,
 * and a test meet then refuses to take payment rather than fall back on the live keys.
 *
 * Which test keys, in order:
 *
 * - **Its own**, on a site that takes real payments: the test-payment secret key StripeProbe
 *   already uses and `stripe_test_publishable_key`, with the signing secret of the sandbox webhook
 *   address (`stripe_test_webhook_secret`, PaymentsController::webhookSandbox()).
 * - **The site's**, when the site itself runs on test keys (a sandbox site): there is nothing to
 *   keep apart, and the provider's events reach the ordinary webhook address.
 *
 * The two are taken as pairs, never one key from each: a secret key and a publishable key from
 * different accounts make a card form whose payments the server cannot see.
 */
final class SandboxStripe extends StripeService
{
    public const PUBLISHABLE_SETTING = 'stripe_test_publishable_key';

    /** The signing secret of the endpoint at /payments/webhook/sandbox, stored encrypted. */
    public const WEBHOOK_SECRET_SETTING = 'stripe_test_webhook_secret';

    /** Where the provider sends the sandbox's events, on a site whose own keys are live. */
    public const WEBHOOK_PATH = '/payments/webhook/sandbox';

    private string $publishableKey;

    /**
     * Whether the keys are the site's own, which are test keys: a sandbox site.
     */
    private bool $siteKeys = false;

    /**
     * Never calls StripeService's constructor, which reads the club's keys and sets the SDK's global
     * key: nothing here may touch either.
     *
     * @param string|null $secretKey With $publishableKey, these keys and no others (tests).
     * @param string|null $publishableKey
     * @param string|null $webhookSecret
     * @param bool $ownOnly Only the sandbox's own keys, never the site's: for the sandbox address.
     */
    public function __construct(
        ?string $secretKey = null,
        ?string $publishableKey = null,
        ?string $webhookSecret = null,
        bool $ownOnly = false,
    ) {
        if ($secretKey === null || $publishableKey === null) {
            [$secretKey, $publishableKey, $webhookSecret, $this->siteKeys] = self::keysFromSettings($ownOnly);
        }
        $usable = StripeProbe::isUsableKey($secretKey) && StripeService::keyMode($publishableKey) === 'test';
        $this->secretKey = $usable ? $secretKey : '';
        $this->publishableKey = $usable ? $publishableKey : '';
        $this->webhookSecret = $usable ? (string)$webhookSecret : '';
        $this->siteKeys = $usable && $this->siteKeys;
    }

    /** The sandbox's own keys only, as the sandbox webhook address and its registration use them. */
    public static function own(): self
    {
        return new self(ownOnly: true);
    }

    /**
     * Its own pair when both are test keys, otherwise the site's when both of those are.
     *
     * @return array{0: string, 1: string, 2: string, 3: bool} secret, publishable, signing secret, the site's
     */
    private static function keysFromSettings(bool $ownOnly): array
    {
        try {
            $settings = TableRegistry::getTableLocator()->get('SiteSettings')->findAsKeyValue();
        } catch (Throwable) {
            $settings = [];
        }
        $secret = fn(string $key): string => (string)EncryptedSetting::decrypt((string)($settings[$key] ?? ''));

        $own = [
            $secret(StripeProbe::SETTING_KEY),
            (string)($settings[self::PUBLISHABLE_SETTING] ?? ''),
            $secret(self::WEBHOOK_SECRET_SETTING),
            false,
        ];
        $ownUsable = StripeProbe::isUsableKey($own[0]) && StripeService::keyMode($own[1]) === 'test';
        if ($ownUsable || $ownOnly) {
            return $own;
        }
        $site = [
            $secret('stripe_secret_key'),
            (string)($settings['stripe_publishable_key'] ?? ''),
            $secret('stripe_webhook_secret'),
            true,
        ];

        return StripeProbe::isUsableKey($site[0]) && StripeService::keyMode($site[1]) === 'test' ? $site : $own;
    }

    /** Both sandbox keys are there, and both are test keys. */
    public function isConfigured(): bool
    {
        return $this->secretKey !== '' && $this->publishableKey !== '';
    }

    /** Whether these are the site's own keys, the site running on test keys: then there is no other sandbox. */
    public function isTheSitesKeys(): bool
    {
        return $this->siteKeys;
    }

    /** Whether events signed for the sandbox address can be checked. */
    public function hasWebhookSecret(): bool
    {
        return $this->webhookSecret !== '';
    }

    public function publishableKey(): string
    {
        return $this->publishableKey;
    }

    /**
     * The processor's cut is not asked for: a sandbox charge's is not the club's, and the payment
     * is left out of every figure anyway.
     */
    public function feeForCharge(string $chargeOrIntentId, int $attempts = 1): null
    {
        return null;
    }
}
