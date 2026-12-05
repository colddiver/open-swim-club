<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Event\Event;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Feedback\Error\CrashCapture;

/**
 * A captured failure has to reach the database, not the fallback log.
 *
 * CrashCapture writes through a raw insertQuery() with no column types, so anything it binds goes
 * in as whatever __toString() gives back. A Cake\I18n\DateTime stringifies to *locale* format,
 * MariaDB refused '9/12/26, 4:27 PM' as a datetime, and every report fell through to
 * logs/feedback-capture.log -- which is exactly what that fallback is for, so nothing said a word.
 * 1,656 reports piled up in a file nobody reads while the triage board stayed empty.
 *
 * Written against the database rather than against the datetime, because the next thing to break
 * this will not be a datetime.
 */
class FeedbackCaptureTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        /*
         * Name the connection explicitly.
         *
         * Left to itself CrashCapture takes `default` and refuses to write while a transaction is
         * open -- rightly, since a row enlisted in a transaction that is about to be rolled back
         * looks exactly like a row that was written and was not. Under PHPUnit that is always the
         * case, so every test would exercise the fallback and never the insert this is about.
         */
        Configure::write('Feedback.captureConnection', 'test');
        /*
         * And turn the capture back on. tests/bootstrap.php switches it off for the whole suite,
         * because several tests assert that an action is refused and each of those was filing a
         * passing assertion as a finding. This is the one test the capture is the subject of.
         */
        Configure::write('Feedback.capture', [
            'crash' => true,
            'blocked_action' => true,
            'broken_link' => 'authenticated',
        ]);
        $this->wipe();
        CrashCapture::reset();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::delete('Feedback.captureConnection');
        parent::tearDown();
    }

    public function testARefusedActionIsRecordedInTheDatabase(): void
    {
        $before = $this->reportCount();

        CrashCapture::handle($this->refusalOf('/admin/impersonate/user'));

        $this->assertSame(
            $before + 1,
            $this->reportCount(),
            'The report went to logs/feedback-capture.log instead of the triage board. '
            . 'Something CrashCapture binds is not acceptable to the database.',
        );

        $row = ConnectionManager::get('test')->execute(
            'SELECT auto_class, http_status, first_seen_at FROM feedback_reports ORDER BY id DESC LIMIT 1',
        )->fetch('assoc');

        $this->assertSame('blocked_action', $row['auto_class']);
        $this->assertSame(403, (int)$row['http_status']);
        $this->assertNotEmpty($row['first_seen_at'], 'first_seen_at is what the driver rejected.');
    }

    public function testTheSameFailureTwiceIsOneReport(): void
    {
        CrashCapture::handle($this->refusalOf('/admin/impersonate/user'));
        CrashCapture::reset();
        CrashCapture::handle($this->refusalOf('/admin/impersonate/user'));

        // Whether the second one is counted as an occurrence is up to the rate limiter, which is
        // its own decision and its own test. What must hold here is that it did not open a second
        // report for the same fingerprint.
        $this->assertSame(1, $this->reportCount());
    }

    /** The event CakePHP's exception trap dispatches, for a signed-in user being refused. */
    private function refusalOf(string $path): Event
    {
        $request = (new ServerRequest(['url' => $path]))
            ->withAttribute('identity', new Entity(['id' => 'someone']));

        return new Event('Exception.beforeRender', null, [
            'exception' => new ForbiddenException(),
            'request' => $request,
        ]);
    }

    private function reportCount(): int
    {
        return (int)ConnectionManager::get('test')
            ->execute('SELECT COUNT(*) c FROM feedback_reports')->fetch('assoc')['c'];
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM feedback_report_occurrences');
        $conn->execute('DELETE FROM feedback_reports');
    }
}
