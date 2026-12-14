<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Service\BrowserLog;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A report carries what the reporter's browser showed on the page: its console, and the requests
 * that failed, were slow or were still waiting — and the agent brief carries it on.
 *
 * Ported from a sibling project, where it was asked for after a slow typeahead took two screenshots of
 * DevTools to diagnose: a lookup at sixteen seconds and a tab still pending. A report filed from
 * that page now says both by itself.
 */
class FeedbackBrowserLogTest extends AppTestCase
{
    use IntegrationTestTrait;

    /** A block of its own, per the suite's convention. */
    private const ADMIN = '9bc20000-0000-4000-8000-000000000001';
    private const TITLE = 'Browser log test';

    private const SNAPSHOT = [
        'v' => 1,
        'page' => '/admin/club/events?season_id=3',
        'age' => 41200,
        'nav' => ['ttfb' => 120, 'domReady' => 189, 'load' => 350],
        'entries' => [
            [
                'kind' => 'error',
                't' => 1520,
                'message' => "Uncaught TypeError: Cannot read properties of undefined (reading 'map')",
                'source' => '/js/osc-pickers.js:3:100',
                'stack' => 'TypeError: …' . "\n" . '    at osc-pickers.js:3:100',
            ],
            ['kind' => 'csp', 't' => 2000, 'message' => '[report only] img-src blocked https://cdn.example.invalid/x.jpg', 'source' => ''],
            // Not a kind the recorder writes: dropped.
            ['kind' => 'alert', 't' => 1, 'message' => 'nope'],
        ],
        'requests' => [
            ['method' => 'get', 'url' => '/admin/members/search?q=dupont', 'status' => 200, 'state' => 'done', 'start' => 30000, 'duration' => 16730],
            ['method' => 'GET', 'url' => '/admin/club/events/participants', 'status' => null, 'state' => 'pending', 'start' => 400, 'duration' => 33100],
            ['method' => 'GET', 'url' => '/x?token=s3cret&q=1', 'status' => 500, 'state' => 'failed', 'start' => 10, 'duration' => 20],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        // Any row at all: an empty site_settings sends every page to the setup wizard.
        $conn->insert('site_settings', ['setting_key' => 'fb_browser_log_test', 'setting_value' => '1']);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'fb-log-admin', 'email' => 'fb-log-admin@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Log', 'last_name' => 'Admin', 'date_of_birth' => '1990-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /** The snapshot is stored cleaned: unknown kinds dropped, secrets out of URLs, methods named. */
    #[WithoutErrorHandler]
    public function testTheSnapshotIsStoredCleaned(): void
    {
        $log = BrowserLog::decode($this->stored($this->file(true)));

        $this->assertNotNull($log);
        $this->assertSame(['error', 'csp'], array_column($log['entries'], 'kind'));
        // Slowest first, whatever order they were posted in.
        $this->assertSame(
            ['/admin/club/events/participants', '/admin/members/search?q=dupont', '/x?token=[redacted]&q=1'],
            array_column($log['requests'], 'url'),
            'and a secret in a URL never reaches the column',
        );
        $this->assertNull($log['requests'][0]['status'], 'still waiting has no status');
        $this->assertSame('GET', $log['requests'][1]['method'], 'posted as "get"');
    }

    /** Untick the box and nothing is stored, whatever the form carried. */
    #[WithoutErrorHandler]
    public function testUntickedMeansNotSent(): void
    {
        $this->assertNull($this->stored($this->file(false)));
    }

    /** The agent brief says what the browser saw: the console in a block, the requests in a table. */
    #[WithoutErrorHandler]
    public function testTheBriefCarriesIt(): void
    {
        $id = $this->file(true);

        $this->signIn();
        $this->get('/feedback/triage/view/' . $id . '?format=md');
        $this->assertResponseOk();
        $brief = (string)$this->_getBodyAsString();

        $this->assertStringContainsString('**Browser console and requests**', $brief);
        $this->assertStringContainsString("Uncaught TypeError: Cannot read properties of undefined (reading 'map')", $brief);
        $this->assertStringContainsString('(/js/osc-pickers.js:3:100)', $brief);
        $this->assertStringContainsString('| pending | `GET /admin/club/events/participants` | — | +0.4s | 33.1 s so far |', $brief);
        $this->assertStringContainsString('| done | `GET /admin/members/search?q=dupont` | 200 | +30.0s | 16.7 s |', $brief);
        $this->assertStringContainsString('first byte 120 ms · DOM ready 189 ms · loaded 350 ms', $brief);
        $this->assertLessThan(strpos($brief, 'search?q='), strpos($brief, 'participants'), 'slowest first');
    }

    /** Both report pages show it, to the reporter and to triage. */
    #[WithoutErrorHandler]
    public function testBothPagesShowIt(): void
    {
        $id = $this->file(true);

        foreach (['/feedback/view/' . $id, '/feedback/triage/view/' . $id] as $url) {
            $this->signIn();
            $this->get($url);
            $this->assertResponseOk();
            $this->assertResponseContains('What the browser recorded');
            $this->assertResponseContains('/admin/club/events/participants');
        }
    }

    /** Signed in, a page loads the recorder before any other script, and the report link hands it over. */
    #[WithoutErrorHandler]
    public function testPagesLoadTheRecorderFirstAndMarkTheLink(): void
    {
        $this->signIn();
        $this->get('/admin/club/events');
        $this->assertResponseOk();
        $body = (string)$this->_getBodyAsString();

        $recorder = strpos($body, '/feedback/js/console-recorder.js');
        $this->assertNotFalse($recorder, 'the recorder is on the page');
        $this->assertSame($recorder, strpos($body, '<script') + strlen('<script src="'), 'ahead of every other script');
        $this->assertMatchesRegularExpression('/id="fb-trigger"[^>]*data-feedback-capture/', $body);
    }

    /** Nobody signed in, no recorder: they cannot file a report. */
    #[WithoutErrorHandler]
    public function testAnonymousPagesDoNotLoadIt(): void
    {
        $this->get('/');
        $this->assertResponseNotContains('console-recorder.js');
    }

    /** The form offers the snapshot only when the link handed one over. */
    #[WithoutErrorHandler]
    public function testTheFormOffersItOnlyWithAKey(): void
    {
        $this->signIn();
        $this->get('/feedback/new/bug?capture=abc123');
        $this->assertResponseContains('id="fb-browser-log"');
        $this->assertResponseContains('console-recorder.js');

        $this->signIn();
        $this->get('/feedback/new/bug');
        $this->assertResponseNotContains('id="fb-browser-log"');

        $this->signIn();
        $this->get('/feedback/new/bug?capture=' . urlencode('<script>'));
        $this->assertResponseNotContains('id="fb-browser-log"', 'a key that is not one is ignored');
    }

    /** The chooser passes the key on to whichever form is picked. */
    #[WithoutErrorHandler]
    public function testTheChooserCarriesTheKey(): void
    {
        $this->signIn();
        $this->get('/feedback?from=' . urlencode('/admin/club/events') . '&capture=abc123');
        $this->assertResponseOk();
        $this->assertResponseContains('capture=abc123');
    }

    /**
     * The source map that hides the recorder from DevTools' stack traces has one line per line of
     * the script — an edit that adds a line without it makes the bottom of the file unmapped.
     */
    public function testTheSourceMapCoversEveryLine(): void
    {
        $dir = ROOT . '/plugins/Feedback/webroot/js/';
        $lines = count(file($dir . 'console-recorder.js') ?: []);
        $map = json_decode((string)file_get_contents($dir . 'console-recorder.js.map'), true);

        $this->assertSame([0], $map['x_google_ignoreList']);
        $this->assertSame(
            $lines,
            count(explode(';', $map['mappings'])),
            'regenerate console-recorder.js.map: one "AACA" per line after the first "AAAA"',
        );
    }

    /** Nothing posted, garbage posted, or a snapshot with nothing in it: nothing stored. */
    public function testNothingWorthKeepingIsNotKept(): void
    {
        $this->assertNull(BrowserLog::fromPost(null));
        $this->assertNull(BrowserLog::fromPost(['entries' => []]));
        $this->assertNull(BrowserLog::fromPost('not json'));
        $this->assertNull(BrowserLog::fromPost((string)json_encode(['page' => '/x', 'entries' => [], 'requests' => []])));
    }

    /** However much arrives, what is stored fits the column. */
    public function testItIsCapped(): void
    {
        $entries = [];
        for ($i = 0; $i < 50; $i++) {
            $entries[] = ['kind' => 'console.warn', 't' => $i, 'message' => str_repeat('w', 1000), 'stack' => str_repeat('s', 2000)];
        }
        $json = BrowserLog::fromPost((string)json_encode(['page' => '/x', 'entries' => $entries]));

        $this->assertNotNull($json);
        $this->assertLessThanOrEqual(BrowserLog::MAX_BYTES, strlen($json));
        $log = BrowserLog::decode($json);
        $this->assertNotNull($log);
        $this->assertSame(49, end($log['entries'])['t'], 'the newest are the ones kept');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    private function file(bool $include): int
    {
        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/feedback/new/bug?from=' . urlencode('/admin/club/events') . '&capture=abc123', [
            'title' => self::TITLE,
            'summary' => 'The participant list on the events screen never finishes loading.',
            'include_browser_log' => $include ? '1' : '0',
            'browser_log' => json_encode(self::SNAPSHOT),
        ]);
        $this->assertRedirect();

        $row = ConnectionManager::get('test')->execute(
            'SELECT id FROM feedback_reports WHERE title = ? ORDER BY id DESC LIMIT 1',
            [self::TITLE],
        )->fetch('assoc');
        $this->assertNotFalse($row, 'the report was filed');

        return (int)$row['id'];
    }

    private function stored(int $id): ?string
    {
        $row = ConnectionManager::get('test')->execute(
            'SELECT browser_log FROM feedback_reports WHERE id = ?',
            [$id],
        )->fetch('assoc');

        return $row['browser_log'] ?? null;
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute(
            'DELETE e FROM feedback_report_events e JOIN feedback_reports r ON r.id = e.report_id WHERE r.title = ?',
            [self::TITLE],
        );
        $conn->execute('DELETE FROM feedback_reports WHERE title = ?', [self::TITLE]);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'fb_browser_log_test'");
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
    }
}
