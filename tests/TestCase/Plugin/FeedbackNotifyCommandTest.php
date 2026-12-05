<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\TestSuite\HttpClientTrait;

/**
 * The outbox: told once, told never twice, and never all at once.
 *
 * `notified_at` is the whole mechanism — the column is the queue, the stamp is the receipt — so
 * what is worth pinning is the behaviour that falls out of it. A send that worked can never
 * happen again; a send that failed is simply still there next time; and switching Telegram on
 * after months of reports does not empty the archive into somebody's phone.
 *
 * The last one is the reason this file exists rather than a note in the README. It is the failure
 * that would only ever be discovered by causing it, once, in the real chat.
 */
class FeedbackNotifyCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;
    use HttpClientTrait;

    /** A block of its own, per the suite's convention — ids collide otherwise. */
    private const FIRST = 9711;
    private const SECOND = 9712;
    private const ALREADY = 9713;

    private const SEND_URL = 'https://api.telegram.org/*';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        foreach ([self::FIRST, self::SECOND] as $id) {
            $conn->insert('feedback_reports', [
                'id' => $id, 'kind' => 'bug', 'source' => 'user', 'status' => 'new',
                'title' => 'Report ' . $id, 'summary' => 'Something went wrong on the way in.',
                'is_public' => 1, 'notified_at' => null,
                'created' => '2026-09-01 10:00:00', 'modified' => '2026-09-01 10:00:00',
            ]);
        }
        $conn->insert('feedback_reports', [
            'id' => self::ALREADY, 'kind' => 'bug', 'source' => 'user', 'status' => 'new',
            'title' => 'Report ' . self::ALREADY, 'summary' => 'Told about this one already.',
            'is_public' => 1, 'notified_at' => '2026-09-01 10:05:00',
            'created' => '2026-09-01 10:00:00', 'modified' => '2026-09-01 10:00:00',
        ]);

        $this->telegram(true);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        Configure::delete('Feedback.appName');
        Configure::delete('Feedback.telegram');
        parent::tearDown();
    }

    private function telegram(bool $enabled): void
    {
        Configure::write('Feedback.appName', 'openswimclub');
        Configure::write('Feedback.telegram', [
            'enabled' => $enabled,
            'botToken' => '123:abc',
            'chatId' => '-1001',
            'threadId' => null,
            'baseUrl' => 'https://club.example',
        ]);
    }

    private function accepts(): void
    {
        $this->mockClientPost(
            self::SEND_URL,
            $this->newClientResponse(200, ['Content-Type: application/json'], '{"ok":true}'),
        );
    }

    /**
     * @return array<string, mixed>|false
     */
    private function row(int $id): array|false
    {
        return ConnectionManager::get('test')
            ->execute('SELECT notified_at FROM feedback_reports WHERE id = ?', [$id])
            ->fetch('assoc');
    }

    private function events(int $id): int
    {
        return (int)ConnectionManager::get('test')->execute(
            'SELECT COUNT(*) c FROM feedback_report_events WHERE report_id = ? AND event_type = ?',
            [$id, 'telegram_notified'],
        )->fetch('assoc')['c'];
    }

    public function testEveryWaitingReportIsSentAndStamped(): void
    {
        $this->accepts();

        $this->exec('feedback notify');

        $this->assertExitSuccess();
        $this->assertOutputContains('2 report(s); 0 could not be sent');
        $this->assertNotNull($this->row(self::FIRST)['notified_at']);
        $this->assertNotNull($this->row(self::SECOND)['notified_at']);
    }

    /** Visible on the report's own timeline, beside the status changes, where triage looks. */
    public function testTheSendIsOnTheReportsTimeline(): void
    {
        $this->accepts();

        $this->exec('feedback notify');

        $this->assertSame(1, $this->events(self::FIRST));
    }

    public function testAReportAlreadyToldAboutIsLeftAlone(): void
    {
        $this->accepts();

        $this->exec('feedback notify');

        $this->assertSame(0, $this->events(self::ALREADY), 'stamped means done, for good');
    }

    public function testASecondRunSendsNothing(): void
    {
        $this->accepts();
        $this->exec('feedback notify');

        // No mock response is registered for this run, so an attempted send would throw rather
        // than quietly pass -- which is the assertion.
        $this->exec('feedback notify');

        $this->assertExitSuccess();
        $this->assertOutputContains('Nothing to notify');
    }

    /**
     * The decision the proposal left open, settled: **stamp anyway**.
     *
     * Leaving the rows queued would mean the day somebody sets the two environment variables, the
     * chat receives however many months of reports have accumulated, twenty to a run, and the
     * feature's first impression is a flood nobody can read.
     */
    public function testWithTelegramOffTheReportsAreStampedAndNothingIsSent(): void
    {
        $this->telegram(false);

        $this->exec('feedback notify');

        $this->assertExitSuccess();
        $this->assertOutputContains('Telegram is off');
        $this->assertNotNull($this->row(self::FIRST)['notified_at']);
        $this->assertSame(0, $this->events(self::FIRST), 'nothing was sent, so nothing is recorded');
    }

    /**
     * A 429 stops the run where it stands.
     *
     * Not a sleep: the next run starts exactly where this one stopped, and nothing in the outbox
     * is urgent enough to hold a process open for.
     */
    public function testRateLimitingStopsTheRunAndLeavesTheRestWaiting(): void
    {
        $this->mockClientPost(
            self::SEND_URL,
            $this->newClientResponse(
                429,
                ['Content-Type: application/json'],
                '{"ok":false,"error_code":429,"parameters":{"retry_after":17}}',
            ),
        );

        $this->exec('feedback notify');

        $this->assertExitSuccess();
        $this->assertErrorContains('17 second(s)');
        $this->assertNull($this->row(self::FIRST)['notified_at'], 'an unsent report stays in the outbox');
        $this->assertNull($this->row(self::SECOND)['notified_at']);
    }

    /** A refusal is not a reason to give the report up — it is unstamped, so it is retried. */
    public function testAReportTelegramRefusesIsTriedAgainNextRun(): void
    {
        $this->mockClientPost(
            self::SEND_URL,
            $this->newClientResponse(400, ['Content-Type: application/json'], '{"ok":false,"description":"chat not found"}'),
        );

        $this->exec('feedback notify');

        $this->assertOutputContains('2 could not be sent');
        $this->assertNull($this->row(self::FIRST)['notified_at']);
    }

    /** A bad morning is a trickle, not a burst. */
    public function testTheRunIsCapped(): void
    {
        $this->accepts();

        $this->exec('feedback notify --limit 1');

        $this->assertOutputContains('1 report(s); 0 could not be sent');
        $this->assertNotNull($this->row(self::FIRST)['notified_at'], 'oldest first');
        $this->assertNull($this->row(self::SECOND)['notified_at']);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = implode(',', [self::FIRST, self::SECOND, self::ALREADY]);
        $conn->execute("DELETE FROM feedback_report_events WHERE report_id IN ({$ids})");
        $conn->execute("DELETE FROM feedback_reports WHERE id IN ({$ids})");
    }
}
