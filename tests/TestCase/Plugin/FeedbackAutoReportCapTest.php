<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Event\Event;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Feedback\Error\CrashCapture;
use RuntimeException;

/**
 * One account cannot fill the triage board by itself.
 *
 * `Feedback.brokenLinkCap` is global and the deduplication is per fingerprint, so neither of them
 * was a bound on one signed-in person: fifty distinct failures are fifty distinct fingerprints and
 * fifty distinct reports, and nothing about that is hard to arrange from one session.
 *
 * `Feedback.autoReportsPerUserPerHour` is the bound, and — like the submission limit it sits beside
 * — it is written to catch a stuck script rather than to police anybody, so the people who run the
 * club are outside it.
 */
class FeedbackAutoReportCapTest extends AppTestCase
{
    private const ORDINARY = '9b602000-0000-4000-8000-000000000001';
    private const TRUSTED = '9b602000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        // See FeedbackCaptureTest: `default` is mid-transaction under PHPUnit, and the capture
        // rightly refuses to write into a transaction that is about to be discarded.
        Configure::write('Feedback.captureConnection', 'test');
        Configure::write('Feedback.capture', ['crash' => true, 'blocked_action' => true, 'broken_link' => false]);
        Configure::write('Feedback.autoReportsPerUserPerHour', 5);
        // The host's rule, in miniature. Which of Open Swim Club's roles it answers yes for is
        // FeedbackRateLimitTest's subject; what matters here is that the capture asks.
        Configure::write('Feedback.isTrusted', fn(mixed $identity): bool => $identity !== null
            && (bool)$identity->get('is_coach'));
        $this->wipe();
        CrashCapture::reset();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::delete('Feedback.captureConnection');
        Configure::delete('Feedback.autoReportsPerUserPerHour');
        Configure::delete('Feedback.isTrusted');
        parent::tearDown();
    }

    public function testTheSixthAutoReportFromOneOrdinaryAccountIsRefused(): void
    {
        $identity = new Entity(['id' => self::ORDINARY, 'is_coach' => false]);

        // Six failures that are genuinely different from one another — different messages mean
        // different fingerprints, so the dedupe is not what is being measured here.
        foreach (range('a', 'f') as $letter) {
            CrashCapture::handle($this->crashOf($identity, 'the widget named ' . $letter . ' is missing'));
            CrashCapture::reset();
        }

        $this->assertSame(5, $this->reportCount(), 'The per-account cap did not hold.');
        $this->assertSame(5, $this->reportCount(self::ORDINARY));
    }

    public function testAnAccountTheHostTrustsIsUnaffected(): void
    {
        $identity = new Entity(['id' => self::TRUSTED, 'is_coach' => true]);

        foreach (range('a', 'f') as $letter) {
            CrashCapture::handle($this->crashOf($identity, 'the coach widget named ' . $letter . ' is missing'));
            CrashCapture::reset();
        }

        $this->assertSame(
            6,
            $this->reportCount(self::TRUSTED),
            'A coach walking the site looking for what is broken is the use this lane exists for.',
        );
    }

    public function testTheCapIsPerAccountRatherThanGlobal(): void
    {
        $one = new Entity(['id' => self::ORDINARY, 'is_coach' => false]);
        $two = new Entity(['id' => self::TRUSTED, 'is_coach' => false]);

        foreach (range('a', 'f') as $letter) {
            CrashCapture::handle($this->crashOf($one, 'the first widget named ' . $letter . ' is missing'));
            CrashCapture::reset();
        }
        // The next person through the door has their own allowance, and a crash of their own.
        CrashCapture::handle($this->crashOf($two, 'the second widget is missing'));

        $this->assertSame(5, $this->reportCount(self::ORDINARY));
        $this->assertSame(1, $this->reportCount(self::TRUSTED));
    }

    public function testZeroMeansNoLimit(): void
    {
        Configure::write('Feedback.autoReportsPerUserPerHour', 0);
        $identity = new Entity(['id' => self::ORDINARY, 'is_coach' => false]);

        foreach (range('a', 'f') as $letter) {
            CrashCapture::handle($this->crashOf($identity, 'the widget named ' . $letter . ' is missing'));
            CrashCapture::reset();
        }

        $this->assertSame(6, $this->reportCount(self::ORDINARY));
    }

    /**
     * Crashes with no session are bounded too, by a ceiling of their own on distinct faults an hour:
     * there is no account to count them against, and a caller with none could otherwise write a
     * report per distinct failure.
     */
    public function testAnonymousCrashesStopAtTheirOwnCeiling(): void
    {
        Configure::write('Feedback.anonymousCrashesPerHour', 3);
        try {
            foreach (range('a', 'f') as $letter) {
                CrashCapture::handle($this->crashOf(null, 'the public widget named ' . $letter . ' is missing'));
                CrashCapture::reset();
            }
        } finally {
            Configure::delete('Feedback.anonymousCrashesPerHour');
        }

        $this->assertSame(3, $this->reportCount());
    }

    /** The event the exception trap dispatches for an unhandled failure, as a given person. */
    private function crashOf(?Entity $identity, string $message): Event
    {
        $request = (new ServerRequest(['url' => '/meets/view/4172']))
            ->withAttribute('identity', $identity);

        return new Event('Exception.beforeRender', null, [
            'exception' => new RuntimeException($message),
            'request' => $request,
        ]);
    }

    private function reportCount(?string $userId = null): int
    {
        $sql = 'SELECT COUNT(*) c FROM feedback_reports WHERE source = :source'
            . ($userId !== null ? ' AND user_id = :user' : '');
        $params = ['source' => 'auto'] + ($userId !== null ? ['user' => $userId] : []);

        return (int)ConnectionManager::get('test')->execute($sql, $params)->fetch('assoc')['c'];
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM feedback_report_occurrences');
        $conn->execute('DELETE FROM feedback_reports');
    }
}
