<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Lib\EncryptedSetting;
use App\Service\StripeProbe;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Cache\Engine\ArrayEngine;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Feedback\Error\CrashCapture;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The command around the probe: what it does with no key, with a site that never answers, and
 * with a failure. No case here reaches the provider.
 */
class StripeProbeCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    private ?array $cacheConfigBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheConfigBefore = Cache::getConfig(StripeProbe::CACHE_CONFIG);
        Cache::drop(StripeProbe::CACHE_CONFIG);
        Cache::setConfig(StripeProbe::CACHE_CONFIG, ['className' => ArrayEngine::class]);
        // See FeedbackCaptureTest: `default` is mid-transaction under PHPUnit.
        Configure::write('Feedback.captureConnection', 'test');
        Configure::write('Feedback.capture.payment', true);
        CrashCapture::reset();
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::write('Feedback.capture.payment', false);
        Configure::delete('Feedback.captureConnection');
        Cache::drop(StripeProbe::CACHE_CONFIG);
        if ($this->cacheConfigBefore !== null) {
            Cache::setConfig(StripeProbe::CACHE_CONFIG, $this->cacheConfigBefore);
        }
        parent::tearDown();
    }

    public function testWithoutAKeyItDoesNothingAndSaysSo(): void
    {
        $this->exec('stripe_probe');

        $this->assertExitSuccess();
        $this->assertOutputContains('nothing to probe');
        $this->assertSame([], $this->reports());
    }

    public function testASiteThatNeverAnswersIsNotProbed(): void
    {
        $this->storeKey('sk_live_9c78');

        // Port 9 (discard) on loopback: refused at once, so the wait gives up without sleeping long.
        $this->exec('stripe_probe --wait-for http://127.0.0.1:9/ --wait-timeout 0');

        $this->assertExitError();
        $this->assertErrorContains('did not answer in time');
        $this->assertNull(StripeProbe::last(), 'no probe was made');
        $this->assertSame([], $this->reports());
    }

    #[WithoutErrorHandler]
    public function testAFailureFilesOneReportPerStepHoweverOftenItRuns(): void
    {
        // Not a test key: refused before any request, which is what lets this run offline.
        $this->storeKey('sk_live_9c78');

        $this->exec('stripe_probe');
        $this->exec('stripe_probe');

        $this->assertExitError();
        $this->assertErrorContains('failed at "key"');
        $reports = $this->reports();
        $this->assertCount(1, $reports);
        $this->assertSame('Stripe test payment failed at "key"', $reports[0]['title']);
        $this->assertStringContainsString('not a test-mode secret key', $reports[0]['summary']);
    }

    private function storeKey(string $key): void
    {
        ConnectionManager::get('test')->insert('site_settings', [
            'setting_key' => StripeProbe::SETTING_KEY,
            'setting_value' => EncryptedSetting::encrypt($key),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function reports(): array
    {
        /** @var list<array<string, mixed>> */
        return ConnectionManager::get('test')->selectQuery('*', 'feedback_reports')
            ->where(['auto_class' => 'payment'])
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
        $conn->deleteQuery('site_settings')->where(['setting_key' => StripeProbe::SETTING_KEY])->execute();
    }
}
