<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Event\Event;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\ServerRequest;
use Cake\Http\TestSuite\HttpClientTrait;
use Cake\ORM\Entity;
use Feedback\Error\CrashCapture;
use Feedback\Model\Entity\FeedbackReport;
use Feedback\Service\ReportAnnouncer;

/**
 * A report is announced the moment it is filed — and never at the reporter's expense.
 *
 * Sending inline is the thing the plugin spent a year not doing, for reasons that have not stopped
 * being true: a slow relay is a slow page, and a dead relay reached from `CrashCapture` is a second
 * failure inside the tool that reports failures. What makes it safe is not the send, it is
 * everything around it — so that is what this pins. A refusal, an unreachable relay, a chat that
 * does not exist: the report survives all of them, unstamped, for `bin/cake feedback notify`.
 *
 * `notified_at` still decides everything. It is the receipt on a send that worked and the queue
 * entry on one that did not, and it is checked before either path sends, which is why the inline
 * attempt and the catch-up command cannot between them tell anybody twice.
 */
class FeedbackInlineNotificationTest extends AppTestCase
{
    use HttpClientTrait;

    /** A block of its own, per the suite's convention — ids collide otherwise. */
    private const REPORT = 9721;

    private const SEND_URL = 'https://api.telegram.org/*';

    /**
     * Somewhere for the mock adapter to be installed without matching a send.
     *
     * Registering any mock response makes every request go through the mock adapter, which throws
     * when nothing matches. Without one of these, a test that expects no send would make a real
     * HTTPS request to Telegram from the suite.
     */
    private const ELSEWHERE = 'https://example.invalid/nothing';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        CrashCapture::reset();

        ConnectionManager::get('test')->insert('feedback_reports', [
            'id' => self::REPORT, 'kind' => 'bug', 'source' => 'user', 'status' => 'new',
            'title' => 'The register button does nothing',
            'summary' => 'I picked a swim group and pressed Register and nothing happened.',
            'is_public' => 1, 'notified_at' => null,
            'created' => '2026-09-01 10:00:00', 'modified' => '2026-09-01 10:00:00',
        ]);

        $this->telegram(true);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::delete('Feedback.appName');
        Configure::delete('Feedback.telegram');
        Configure::delete('Feedback.captureConnection');
        parent::tearDown();
    }

    // ── The report a person filed ─────────────────────────────────────────────

    public function testAReportIsAnnouncedTheMomentItIsFiled(): void
    {
        $this->accepts();

        $this->assertTrue(ReportAnnouncer::announce($this->saved()));

        $this->assertNotNull($this->notifiedAt(), 'a send that worked is its own receipt');
        $this->assertSame(1, $this->events(), 'and shows on the report’s own timeline');
    }

    /**
     * The whole promise: the report is already saved, and nothing after that may take it away.
     */
    public function testARelayThatRefusesDoesNotCostTheReport(): void
    {
        $this->mockClientPost(
            self::SEND_URL,
            $this->newClientResponse(400, ['Content-Type: application/json'], '{"ok":false,"description":"chat not found"}'),
        );

        $this->assertFalse(ReportAnnouncer::announce($this->saved()));

        $this->assertNull($this->notifiedAt(), 'still in the outbox, for the catch-up run');
        $this->assertSame(0, $this->events());
    }

    /** Not a refusal but no answer at all — the case that would otherwise be an exception. */
    public function testARelayThatIsNotThereIsNotAnError(): void
    {
        $this->mockClientPost(self::ELSEWHERE, $this->newClientResponse(200, [], ''));

        $this->assertFalse(
            ReportAnnouncer::announce($this->saved()),
            'the client throws when it cannot reach the API; nothing may escape from here',
        );
        $this->assertNull($this->notifiedAt());
    }

    /**
     * With Telegram off the row is stamped unsent — the same decision the command makes, for the
     * same reason: turning the feature on later announces what happens next, not the archive.
     */
    public function testWithTelegramOffTheReportIsStampedUnsent(): void
    {
        $this->telegram(false);
        $this->mockClientPost(self::ELSEWHERE, $this->newClientResponse(200, [], ''));

        $this->assertFalse(ReportAnnouncer::announce($this->saved()));

        $this->assertNotNull($this->notifiedAt());
        $this->assertSame(0, $this->events(), 'nothing was sent, so nothing is recorded');
    }

    /**
     * The guard that lets an inline attempt and a catch-up run coexist.
     *
     * Telegram is on and would accept the message; the stamp is what stops it.
     */
    public function testAReportAlreadyAnnouncedIsNotAnnouncedAgain(): void
    {
        $this->accepts();
        ConnectionManager::get('test')->execute(
            'UPDATE feedback_reports SET notified_at = ? WHERE id = ?',
            ['2026-09-01 10:05:00', self::REPORT],
        );

        $this->assertFalse(ReportAnnouncer::announce($this->saved()));

        $this->assertSame('2026-09-01 10:05:00', (string)$this->notifiedAt(), 'the first receipt stands');
        $this->assertSame(0, $this->events());
    }

    // ── The report the application filed about itself ─────────────────────────

    /**
     * The harder half: a network call from inside exception handling.
     *
     * Through `CrashCapture`'s own connection, because the default one may be holding a transaction
     * about to be rolled back — a stamp written into that would be written and then discarded, and
     * the catch-up run would announce the same failure a second time.
     */
    public function testAnAutomaticReportAnnouncesItselfThroughTheCapture(): void
    {
        $this->captureOn();
        $this->accepts();

        CrashCapture::handle($this->refusalOf('/admin/impersonate/user'));

        $row = $this->lastAutomatic();
        $this->assertNotEmpty($row, 'the capture has to have written a report at all');
        $this->assertNotNull($row['notified_at']);
        $this->assertSame(1, $this->events((int)$row['id']));
    }

    /**
     * And it may not cost the crash report, which is the record that matters most: an exception
     * raised while handling an exception is a white screen instead of the error page.
     */
    public function testATelegramFailureNeverCostsTheCrashReport(): void
    {
        $this->captureOn();
        $this->mockClientPost(self::ELSEWHERE, $this->newClientResponse(200, [], ''));

        CrashCapture::handle($this->refusalOf('/admin/impersonate/user'));

        $row = $this->lastAutomatic();
        $this->assertNotEmpty($row, 'the report is the point; the announcement is not');
        $this->assertNull($row['notified_at'], 'left for the catch-up run');
    }

    // ── Internals ─────────────────────────────────────────────────────────────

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

    /**
     * Turn the capture back on, and onto the test connection.
     *
     * Both are needed: the suite switches capture off wholesale (tests/bootstrap.php), and left to
     * itself the capture takes `default`, finds PHPUnit's transaction open and writes to the
     * fallback log instead of the table.
     */
    private function captureOn(): void
    {
        Configure::write('Feedback.captureConnection', 'test');
        Configure::write('Feedback.capture', [
            'crash' => true,
            'blocked_action' => true,
            'broken_link' => 'authenticated',
        ]);
    }

    private function accepts(): void
    {
        $this->mockClientPost(
            self::SEND_URL,
            $this->newClientResponse(200, ['Content-Type: application/json'], '{"ok":true}'),
        );
    }

    /** The report as the controller holds it after a successful save. */
    private function saved(): FeedbackReport
    {
        return new FeedbackReport([
            'id' => self::REPORT,
            'kind' => 'bug',
            'source' => 'user',
            'status' => 'new',
            'title' => 'The register button does nothing',
            'summary' => 'I picked a swim group and pressed Register and nothing happened.',
            'occurrence_count' => 1,
            'affected_users' => 1,
        ]);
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

    private function notifiedAt(): ?string
    {
        $row = ConnectionManager::get('test')
            ->execute('SELECT notified_at FROM feedback_reports WHERE id = ?', [self::REPORT])
            ->fetch('assoc');

        return $row === false ? null : $row['notified_at'];
    }

    /**
     * @return array<string, mixed>|array{}
     */
    private function lastAutomatic(): array
    {
        $row = ConnectionManager::get('test')->execute(
            "SELECT id, notified_at FROM feedback_reports WHERE source = 'auto' ORDER BY id DESC LIMIT 1",
        )->fetch('assoc');

        return $row === false ? [] : $row;
    }

    private function events(?int $id = null): int
    {
        return (int)ConnectionManager::get('test')->execute(
            'SELECT COUNT(*) c FROM feedback_report_events WHERE report_id = ? AND event_type = ?',
            [$id ?? self::REPORT, 'telegram_notified'],
        )->fetch('assoc')['c'];
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM feedback_report_events WHERE report_id = ' . self::REPORT);
        $conn->execute('DELETE FROM feedback_reports WHERE id = ' . self::REPORT);
        // The automatic half files its own rows and cannot know their ids in advance.
        $conn->execute('DELETE FROM feedback_report_occurrences');
        $conn->execute("DELETE FROM feedback_reports WHERE source = 'auto'");
    }
}
