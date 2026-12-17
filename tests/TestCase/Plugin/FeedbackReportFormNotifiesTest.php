<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\TestSuite\HttpClientTrait;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Service\AboutLink;

/**
 * Filing a report through the form announces it, and filing it is never the announcement's hostage.
 *
 * {@see \App\Test\TestCase\Plugin\FeedbackInlineNotificationTest} pins what the announcer does;
 * this pins that the form actually calls it, which is the part a refactor loses silently. The
 * reporter's experience is the other half: whatever Telegram does, the report is saved and the
 * answer is the page with their reference number on it.
 */
class FeedbackReportFormNotifiesTest extends AppTestCase
{
    use HttpClientTrait;
    use IntegrationTestTrait;

    /** A block of its own, per the suite's convention — ids collide otherwise. */
    private const REPORTER = '9b721000-0000-4000-8000-000000000001';

    private const TITLE = 'The register button does nothing';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::REPORTER,
            'username' => 'feedback-reporter',
            'email' => 'feedback-reporter@example.invalid',
            'password' => 'x',
            'role' => 'user',
            'is_superuser' => 0,
            'active' => 1,
            'first_name' => 'Fiona',
            'last_name' => 'Reporter',
            'date_of_birth' => '1990-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00',
            'modified' => '2026-01-01 00:00:00',
        ]);

        Configure::write('Feedback.appName', 'openswimclub');
        Configure::write('Feedback.telegram', [
            'enabled' => true,
            'botToken' => '123:abc',
            'chatId' => '-1001',
            'threadId' => null,
            'baseUrl' => 'https://club.example',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        Configure::delete('Feedback.appName');
        Configure::delete('Feedback.telegram');
        parent::tearDown();
    }

    public function testFilingAReportAnnouncesIt(): void
    {
        $this->mockClientPost(
            'https://api.telegram.org/*',
            $this->newClientResponse(200, ['Content-Type: application/json'], '{"ok":true}'),
        );

        $this->fileOne();

        $this->assertRedirect();
        $report = $this->filed();
        $this->assertNotEmpty($report, 'the report itself is the point');
        $this->assertNotNull($report['notified_at'], 'and the chat was told before the page came back');
        // The stamp alone would also be there had the send been skipped, so the timeline entry is
        // what separates "announced" from "written off".
        $this->assertSame(1, $this->events((int)$report['id']));
    }

    /**
     * The failure mode this whole design exists to avoid: a relay having a bad day must not turn
     * "report a problem" into a problem to report.
     */
    public function testARelayThatCannotBeReachedDoesNotCostTheReporterTheirReport(): void
    {
        // The mock adapter is installed but matches nothing the send will ask for, so the client
        // throws exactly as it would with no route out of the container.
        $this->mockClientPost('https://example.invalid/nothing', $this->newClientResponse(200, [], ''));

        $this->fileOne();

        $this->assertRedirect();
        $report = $this->filed();
        $this->assertNotEmpty($report);
        $this->assertNull($report['notified_at'], 'left for bin/cake feedback notify');
    }

    /** A report is answered by who was shown its error page, not by whoever types its number. */
    public function testOnlyWhoSawTheErrorAnswersItsReport(): void
    {
        Configure::write('Feedback.telegram.enabled', false);
        $conn = ConnectionManager::get('test');
        $conn->insert('feedback_reports', [
            'id' => 99601, 'kind' => 'bug', 'source' => 'auto', 'status' => 'new', 'title' => 'It crashed',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $notes = fn(): int => (int)$conn->execute(
            'SELECT COUNT(*) c FROM feedback_report_events WHERE report_id = 99601',
        )->fetch('assoc')['c'];

        $this->fileOne('?about=99601');
        $typed = $notes();
        $this->fileOne('?about=' . AboutLink::make(99601, 'somebody-else'));
        $others = $notes();
        $this->fileOne('?about=' . AboutLink::make(99601, self::REPORTER));
        $own = $notes();
        $conn->execute('DELETE FROM feedback_report_events WHERE report_id = 99601');
        $conn->execute('UPDATE feedback_reports SET duplicate_of_id = NULL WHERE duplicate_of_id = 99601');
        $conn->execute('DELETE FROM feedback_reports WHERE id = 99601');

        $this->assertSame([0, 0, 1], [$typed, $others, $own]);
    }

    private function fileOne(string $query = ''): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::REPORTER)]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();

        $this->post('/feedback/new/bug' . $query, [
            'title' => self::TITLE,
            'summary' => 'I picked a swim group and pressed Register and nothing happened.',
            'expected' => 'It should have taken me to the next step.',
            'steps' => '1. open the page 2. press Register',
        ]);
    }

    private function events(int $id): int
    {
        return (int)ConnectionManager::get('test')->execute(
            'SELECT COUNT(*) c FROM feedback_report_events WHERE report_id = ? AND event_type = ?',
            [$id, 'telegram_notified'],
        )->fetch('assoc')['c'];
    }

    /**
     * @return array<string, mixed>|array{}
     */
    private function filed(): array
    {
        $row = ConnectionManager::get('test')->execute(
            'SELECT id, notified_at FROM feedback_reports WHERE title = ? ORDER BY id DESC LIMIT 1',
            [self::TITLE],
        )->fetch('assoc');

        return $row === false ? [] : $row;
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM feedback_reports WHERE title = ?', [self::TITLE]);
        $conn->execute("DELETE FROM users WHERE id = '" . self::REPORTER . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
