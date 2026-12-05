<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Lib\EncryptedSetting;
use App\Service\StripeHealth;
use App\Service\StripeProbe;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Error\CrashCapture;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Payment trouble the webhook used to write to a log nobody reads is filed as a *Payment* report.
 *
 * The webhook is the one place in the site anybody on the internet can post to, so the tests that
 * matter most are about who can *not* file one: a refused signature counts only when Stripe sent
 * it, and a young event with no payment row is the ordinary race, asked again rather than reported.
 */
class PaymentWebhookReportsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SECRET = 'whsec_reports_test_9c75';
    private const PAYMENT = '9c750000-0000-4000-8000-000000000001';
    private const PAYMENT_TYPE = 975;

    /** Behind the proxy, the address nginx accepted the connection from. Stripe's first. */
    private const FROM_STRIPE = ['REMOTE_ADDR' => '172.16.0.2', 'HTTP_X_FORWARDED_FOR' => '3.18.12.63'];
    private const FROM_SOMEBODY = ['REMOTE_ADDR' => '172.16.0.2', 'HTTP_X_FORWARDED_FOR' => '93.184.216.34'];

    protected function setUp(): void
    {
        parent::setUp();
        // See FeedbackCaptureTest: `default` is mid-transaction under PHPUnit.
        Configure::write('Feedback.captureConnection', 'test');
        Configure::write('Feedback.capture.payment', true);
        $this->wipe();
        CrashCapture::reset();
        Cache::clear(StripeHealth::CACHE_CONFIG);

        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('site_settings', [
            'setting_key' => 'stripe_webhook_secret',
            'setting_value' => EncryptedSetting::encrypt(self::SECRET),
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::write('Feedback.capture.payment', false);
        Configure::delete('Feedback.captureConnection');
        Configure::write('Stripe.webhookSecret', '');
        Configure::write('Stripe.secretKey', '');
        Cache::clear(StripeHealth::CACHE_CONFIG);
        parent::tearDown();
    }

    // ── The signature ─────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testARefusedSignatureFromStripeIsReported(): void
    {
        $this->deliver($this->event('payment_intent.payment_failed', ['id' => 'pi_x']), 'whsec_wrong', self::FROM_STRIPE);

        $this->assertResponseCode(400);
        $reports = $this->reports();
        $this->assertCount(1, $reports);
        $this->assertSame('Stripe webhook signature rejected', $reports[0]['title']);
        $this->assertSame(1, StripeHealth::delivery()['rejectedCount']);
    }

    #[WithoutErrorHandler]
    public function testARefusedSignatureFromAnybodyElseIsOnlyRefused(): void
    {
        $this->deliver($this->event('payment_intent.payment_failed', ['id' => 'pi_x']), 'whsec_wrong', self::FROM_SOMEBODY);

        $this->assertResponseCode(400);
        $this->assertSame([], $this->reports());
        // Nor a mark against the secret: a stranger's post says nothing about it.
        $this->assertSame(0, StripeHealth::delivery()['rejectedCount']);
    }

    #[WithoutErrorHandler]
    public function testRepeatedRefusalsAreOneReport(): void
    {
        $event = $this->event('payment_intent.payment_failed', ['id' => 'pi_x']);
        $this->deliver($event, 'whsec_wrong', self::FROM_STRIPE);
        $this->deliver($event, 'whsec_wrong', self::FROM_STRIPE);
        $this->deliver($event, 'whsec_wrong', self::FROM_STRIPE);

        $this->assertCount(1, $this->reports());
    }

    // ── Money with no payment ─────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testAChargeWithNoPaymentIsReportedOnceTheRetriesAreOver(): void
    {
        $this->deliver($this->event('payment_intent.succeeded', [
            'id' => 'pi_9c75orphan',
            'latest_charge' => 'ch_9c75orphan',
            'amount' => 4000,
            'currency' => 'cad',
            'created' => time() - 3600,
        ]));

        $this->assertResponseOk();
        $reports = $this->reports();
        $this->assertCount(1, $reports);
        $report = $reports[0];
        $this->assertSame('Stripe charge with no payment here: ch_9c75orphan', $report['title']);
        $this->assertStringContainsString('pi_9c75orphan', $report['summary']);
        $this->assertStringContainsString('40.00', $report['summary']);
        // Amounts and references: triage's to read, nobody else's.
        $this->assertSame(0, (int)$report['is_public']);
        $this->assertNull($report['user_id']);
        $this->assertSame('bug', $report['kind']);
    }

    #[WithoutErrorHandler]
    public function testAYoungChargeWithNoPaymentIsAskedForAgainNotReported(): void
    {
        $this->deliver($this->event('payment_intent.succeeded', [
            'id' => 'pi_9c75young',
            'latest_charge' => 'ch_9c75young',
            'created' => time() - 5,
        ]));

        $this->assertResponseCode(503);
        $this->assertSame([], $this->reports());
    }

    #[WithoutErrorHandler]
    public function testAChargebackOnAChargeWithNoPaymentIsReportedWhenItOpens(): void
    {
        $dispute = ['id' => 'dp_9c75', 'charge' => 'ch_9c75nobody', 'reason' => 'fraudulent', 'amount' => 2500, 'currency' => 'cad'];

        $this->deliver($this->event('charge.dispute.created', $dispute));
        $this->deliver($this->event('charge.dispute.closed', $dispute));

        $reports = $this->reports();
        $this->assertCount(1, $reports);
        $this->assertSame('Chargeback on a charge with no payment here: dp_9c75', $reports[0]['title']);
        $this->assertSame(1, (int)$reports[0]['occurrence_count'], 'the close is not a second sighting');
    }

    #[WithoutErrorHandler]
    public function testAFailedRefundIsReported(): void
    {
        $this->deliver($this->event('refund.failed', [
            'id' => 're_9c75',
            'status' => 'failed',
            'failure_reason' => 'expired_or_canceled_card',
            'charge' => 'ch_9c75nobody',
            'amount' => 1500,
            'currency' => 'cad',
        ]));

        $this->assertResponseOk();
        $reports = $this->reports();
        $this->assertCount(1, $reports);
        $this->assertSame('Refund failed at the bank: re_9c75', $reports[0]['title']);
        $this->assertStringContainsString('expired_or_canceled_card', $reports[0]['summary']);
    }

    // ── The handler itself ────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testAHandlerThatThrowsIsReportedWithWhatItThrew(): void
    {
        // A refund on a payment we hold, with no secret key to ask Stripe about it: the handler
        // throws so Stripe retries, which is exactly the path the crash capture never saw.
        $conn = ConnectionManager::get('test');
        $conn->insert('payment_types', ['id' => self::PAYMENT_TYPE, 'code' => 'webhook-9c75', 'is_system_type' => 1]);
        $conn->insert('payments', [
            'id' => self::PAYMENT, 'payment_type_id' => self::PAYMENT_TYPE, 'direction' => 'inbound', 'amount' => 40, 'fee' => 1.46,
            'provider' => 'stripe', 'provider_transaction_id' => 'ch_9c75held',
            'status' => 'succeeded', 'created' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->deliver($this->event('charge.refunded', ['id' => 'ch_9c75held', 'created' => time() - 3600]));

        $this->assertResponseCode(500);
        $reports = $this->reports();
        $this->assertCount(1, $reports);
        $this->assertSame('Stripe webhook failed on charge.refunded', $reports[0]['title']);
        $this->assertSame('RuntimeException', $reports[0]['exception_class']);
        $this->assertNotEmpty($reports[0]['stack_trace']);
    }

    // ── The page a member returns to ──────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testAReturnThatCannotBeConfirmedIsReportedOnlyForAPaymentOfOurs(): void
    {
        // No secret key, so asking Stripe about the intent fails -- as it does when Stripe is down.
        $this->get('/payments/return?payment_intent=pi_9c75nobody&redirect_status=succeeded');
        $this->assertSame([], $this->reports(), 'an intent nobody here holds is somebody trying the URL');

        $conn = ConnectionManager::get('test');
        $conn->insert('payment_types', ['id' => self::PAYMENT_TYPE, 'code' => 'webhook-9c75', 'is_system_type' => 1]);
        $conn->insert('payments', [
            'id' => self::PAYMENT, 'payment_type_id' => self::PAYMENT_TYPE, 'direction' => 'inbound',
            'amount' => 40, 'provider' => 'stripe', 'provider_transaction_id' => 'pi_9c75pending',
            'status' => 'pending', 'created' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->get('/payments/return?payment_intent=pi_9c75pending&redirect_status=succeeded');

        $reports = $this->reports();
        $this->assertCount(1, $reports);
        $this->assertSame('Payment could not be confirmed with Stripe', $reports[0]['title']);
        $this->assertStringContainsString(self::PAYMENT, $reports[0]['summary']);
    }

    // ── Events that are none of the books' business ───────────────────────────

    /**
     * The probe's own payment, on a sandbox site whose keys share its mode. Without the tag this
     * is exactly testAChargeWithNoPaymentIsReportedOnceTheRetriesAreOver.
     */
    #[WithoutErrorHandler]
    public function testTheProbesOwnChargeIsAcknowledgedAndNotReported(): void
    {
        $this->deliver($this->event('payment_intent.succeeded', [
            'id' => 'pi_9c75probe',
            'latest_charge' => 'ch_9c75probe',
            'amount' => 100,
            'currency' => 'cad',
            'created' => time() - 3600,
            'metadata' => [StripeProbe::METADATA_KEY => '1'],
        ]));

        $this->assertResponseOk();
        $this->assertStringContainsString('connection probe', (string)$this->_response->getBody());
        $this->assertSame([], $this->reports());
    }

    #[WithoutErrorHandler]
    public function testTheProbesRefundIsAcknowledgedAndNotReported(): void
    {
        $this->deliver($this->event('charge.refunded', [
            'id' => 'ch_9c75probe',
            'payment_intent' => 'pi_9c75probe',
            'created' => time() - 3600,
            'metadata' => [StripeProbe::METADATA_KEY => '1'],
        ]));

        $this->assertResponseOk();
        $this->assertSame([], $this->reports());
    }

    /**
     * A probe charge made before the probe's metadata key was renamed (a key configured in
     * `Legacy.stripeProbeMetadataKeys`) can still produce events after an upgrade; they are the
     * probe's and are not reported either.
     */
    #[WithoutErrorHandler]
    public function testAProbeChargeTaggedWithTheFormerKeyIsStillAcknowledged(): void
    {
        Configure::write('Legacy.stripeProbeMetadataKeys', ['oldclub_probe']);
        $this->deliver($this->event('payment_intent.succeeded', [
            'id' => 'pi_9c75probe',
            'latest_charge' => 'ch_9c75probe',
            'amount' => 100,
            'currency' => 'cad',
            'created' => time() - 3600,
            'metadata' => ['oldclub_probe' => '1'],
        ]));

        $this->assertResponseOk();
        $this->assertStringContainsString('connection probe', (string)$this->_response->getBody());
        $this->assertSame([], $this->reports());
    }

    /** A test-mode event reaching a site on live keys: matched against nothing, and so ignored. */
    #[WithoutErrorHandler]
    public function testAnEventFromTheOtherModeIsIgnored(): void
    {
        // Through the setting: every request reloads the keys from there.
        ConnectionManager::get('test')->insert('site_settings', [
            'setting_key' => 'stripe_secret_key',
            'setting_value' => EncryptedSetting::encrypt('sk_live_9c75'),
        ]);
        $payload = json_decode($this->event('payment_intent.succeeded', [
            'id' => 'pi_9c75testmode',
            'latest_charge' => 'ch_9c75testmode',
            'created' => time() - 3600,
        ]), true);
        $payload['livemode'] = false;
        $this->deliver((string)json_encode($payload));

        $this->assertResponseOk();
        $this->assertStringContainsString('test event, live keys', (string)$this->_response->getBody());
        $this->assertSame([], $this->reports());
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $object
     */
    private function event(string $type, array $object): string
    {
        return (string)json_encode([
            'id' => 'evt_9c75_' . md5($type . json_encode($object)),
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => $object],
        ]);
    }

    /**
     * Post an event signed the way Stripe signs it.
     *
     * @param array<string, string> $from
     */
    private function deliver(string $payload, string $secret = self::SECRET, array $from = self::FROM_STRIPE): void
    {
        $t = time();
        $this->configRequest([
            'environment' => $from,
            'headers' => [
                'Content-Type' => 'application/json',
                'Stripe-Signature' => 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $payload, $secret),
            ],
        ]);
        $this->post('/payments/webhook', $payload);
    }

    /** @return list<array<string, mixed>> */
    private function reports(): array
    {
        /** @var list<array<string, mixed>> */
        return ConnectionManager::get('test')->selectQuery('*', 'feedback_reports')
            ->where(['auto_class' => 'payment'])
            ->orderBy(['id' => 'ASC'])
            ->execute()->fetchAll('assoc');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = $conn->selectQuery('id', 'feedback_reports')->where(['auto_class' => 'payment'])
            ->execute()->fetchAll('num');
        if ($ids) {
            $conn->deleteQuery('feedback_report_occurrences')
                ->where(['report_id IN' => array_column($ids, 0)])->execute();
            $conn->deleteQuery('feedback_reports')->where(['auto_class' => 'payment'])->execute();
        }
        $conn->deleteQuery('payments')->where(['id' => self::PAYMENT])->execute();
        $conn->deleteQuery('payment_types')->where(['id' => self::PAYMENT_TYPE])->execute();
        $conn->deleteQuery('site_settings')
            ->where(['setting_key IN' => ['locales', 'stripe_webhook_secret', 'stripe_secret_key', ...StripeHealth::DELIVERY_KEYS]])
            ->execute();
    }
}
