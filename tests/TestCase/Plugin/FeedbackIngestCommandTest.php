<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

/**
 * `bin/cake feedback ingest`: what the capture could not write at the time, written now.
 *
 * The capture log is the record of an outage -- the case where the database was the thing that
 * broke -- so the replay has to fold the way a live capture does, or one failure seen a hundred
 * times becomes a hundred reports, and has to put each line's times back where they were.
 */
class FeedbackIngestCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    private const USER = '9b991000-0000-4000-8000-000000000011';
    private const OTHER_USER = '9b991000-0000-4000-8000-000000000012';
    private const EXISTING = 99921;

    private string $log;

    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        // A club that is not on UTC, whatever the machine running the suite is on: in UTC a time
        // read in the wrong zone is still the right time, and nothing here could be seen.
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('America/Halifax');
        $this->log = TMP . 'feedback-ingest-test-' . getmypid() . '.log';
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        if (is_file($this->log)) {
            unlink($this->log);
        }
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    public function testANewFailureBecomesAReportWithItsOccurrence(): void
    {
        $this->writeLog([$this->line('fp-new')]);

        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertExitSuccess();
        $this->assertOutputContains('1 new report(s), 0 folded into existing ones, 0 skipped');
        $this->assertOutputContains('Capture log cleared.');
        $this->assertSame('', (string)file_get_contents($this->log));

        $report = $this->report('fp-new');
        $this->assertSame('RuntimeException in Meets::view', $report['title']);
        $this->assertSame('auto', $report['source']);
        $this->assertSame('crash', $report['auto_class']);
        $this->assertSame(1, (int)$report['occurrence_count']);
        $this->assertSame(1, (int)$report['affected_users']);
        $this->assertSame(self::USER, $report['user_id']);
        $this->assertSame('2026-09-12 19:26:42', $report['created']);
        $this->assertNull($report['duplicate_of_id']);

        $occurrences = $this->occurrences((int)$report['id']);
        $this->assertCount(1, $occurrences);
        $this->assertSame(self::USER, $occurrences[0]['user_id']);
        $this->assertSame('GET', $occurrences[0]['request_method']);
        $this->assertSame('2026-09-12 19:26:42', $occurrences[0]['occurred_at']);
    }

    public function testTheSameFailureTwiceIsOneReportWithTwoOccurrences(): void
    {
        $this->writeLog([
            $this->line('fp-twice', '2026-09-12 19:26:42'),
            $this->line('fp-twice', '2026-09-12 19:40:00'),
        ]);

        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertOutputContains('1 new report(s), 1 folded into existing ones, 0 skipped');
        $report = $this->report('fp-twice');
        $this->assertSame(2, (int)$report['occurrence_count']);
        $this->assertSame('2026-09-12 19:40:00', $report['last_seen_at']);
        $this->assertCount(2, $this->occurrences((int)$report['id']));
        $this->assertSame(1, $this->reportCount());
    }

    public function testALineFoldsIntoAnOpenReportAlreadyInTheTable(): void
    {
        $this->existing('triaged');
        $this->writeLog([$this->line('fp-existing', '2026-09-12 19:40:00')]);

        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertOutputContains('0 new report(s), 1 folded into existing ones, 0 skipped');
        $report = $this->report('fp-existing');
        $this->assertSame(self::EXISTING, (int)$report['id']);
        $this->assertSame(4, (int)$report['occurrence_count']);
        $this->assertSame('2026-09-12 19:40:00', $report['last_seen_at']);
        $this->assertCount(1, $this->occurrences(self::EXISTING));
        $this->assertSame(1, $this->reportCount());
    }

    public function testATruncatedLineIsSkippedAndTheLogKept(): void
    {
        $this->writeLog([$this->line('fp-whole'), '{"report":{"fingerprint":"fp-cut","tit']);

        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertExitSuccess();
        $this->assertOutputContains('1 new report(s), 0 folded into existing ones, 1 skipped');
        $this->assertOutputContains('Log kept');
        $this->assertNotSame('', (string)file_get_contents($this->log));
    }

    public function testKeepLeavesTheLogInPlace(): void
    {
        $this->writeLog([$this->line('fp-keep')]);

        $this->exec('feedback ingest --keep --file ' . $this->log);

        $this->assertOutputNotContains('Capture log cleared.');
        $this->assertNotSame('', (string)file_get_contents($this->log));
        $this->assertSame(1, $this->reportCount());
    }

    public function testNoLogIsNothingToDo(): void
    {
        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertExitSuccess();
        $this->assertOutputContains('Nothing to ingest');
    }

    /**
     * The capture writes its times as UTC strings with no offset (CrashCapture::record()). Read
     * in the club's timezone and then converted to UTC, each replayed time moved by the club's
     * offset -- three hours, in Halifax in September.
     */
    public function testAnOffsetLessTimeIsReadAsTheUtcItWasWrittenIn(): void
    {
        $this->writeLog([$this->line('fp-utc', '2026-09-12 19:26:42')]);

        $this->exec('feedback ingest --file ' . $this->log);

        $report = $this->report('fp-utc');
        $this->assertSame('2026-09-12 19:26:42', $report['created']);
        $this->assertSame('2026-09-12 19:26:42', $report['first_seen_at']);
        $this->assertSame('2026-09-12 19:26:42', $this->occurrences((int)$report['id'])[0]['occurred_at']);
    }

    /** An older log line carries an ISO-8601 time with its offset, and the offset still counts. */
    public function testATimeWithAnOffsetIsConvertedToUtc(): void
    {
        $this->writeLog([$this->line('fp-offset', '2026-09-12T16:26:42-03:00')]);

        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertSame('2026-09-12 19:26:42', $this->report('fp-offset')['created']);
    }

    // ── The live capture's rules (AutoReportRules) ───────────────────────────

    public function testAFixThatCameUndoneIsReopenedAsARegressionNotCountedOntoTheClosedReport(): void
    {
        $this->existing('resolved');
        $this->writeLog([$this->line('fp-existing', '2026-09-12 19:40:00')]);

        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertOutputContains('1 new report(s), 0 folded into existing ones, 0 skipped');
        $closed = ConnectionManager::get('test')
            ->execute('SELECT * FROM feedback_reports WHERE id = ?', [self::EXISTING])->fetch('assoc');
        $this->assertSame(3, (int)$closed['occurrence_count'], 'the closed report is left alone');

        $regression = $this->report('fp-existing');
        $this->assertNotSame(self::EXISTING, (int)$regression['id']);
        $this->assertSame(self::EXISTING, (int)$regression['duplicate_of_id']);
        $this->assertSame('[regression] RuntimeException in Meets::view', $regression['title']);
        $this->assertCount(1, $this->occurrences((int)$regression['id']));
    }

    public function testAffectedUsersMovesOnlyForSomebodyNotAlreadyCounted(): void
    {
        $this->writeLog([
            $this->line('fp-people', '2026-09-12 19:00:00'),
            $this->line('fp-people', '2026-09-12 19:10:00'),
            $this->line('fp-people', '2026-09-12 19:20:00', self::OTHER_USER),
        ]);

        $this->exec('feedback ingest --file ' . $this->log);

        $report = $this->report('fp-people');
        $this->assertSame(3, (int)$report['occurrence_count']);
        $this->assertSame(2, (int)$report['affected_users']);
        $this->assertSame('2026-09-12 19:20:00', $report['modified'], 'modified follows last seen, as live');
    }

    public function testRetriesWithinAMinuteOfEachOtherAreOneOccurrence(): void
    {
        $this->writeLog([
            $this->line('fp-retry', '2026-09-12 19:00:00'),
            $this->line('fp-retry', '2026-09-12 19:00:20'),
            $this->line('fp-retry', '2026-09-12 19:00:40'),
            $this->line('fp-retry', '2026-09-12 19:05:00'),
        ]);

        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertOutputContains('1 new report(s), 3 folded into existing ones, 0 skipped');
        $report = $this->report('fp-retry');
        $this->assertSame(2, (int)$report['occurrence_count']);
        $this->assertCount(2, $this->occurrences((int)$report['id']));
    }

    public function testAnOlderLineDoesNotMoveLastSeenBackwards(): void
    {
        $this->existing('triaged');
        ConnectionManager::get('test')->execute(
            "UPDATE feedback_reports SET last_seen_at = '2026-09-20 10:00:00', modified = '2026-09-20 10:00:00'",
        );
        $this->writeLog([$this->line('fp-existing', '2026-09-12 19:40:00')]);

        $this->exec('feedback ingest --file ' . $this->log);

        $report = $this->report('fp-existing');
        $this->assertSame(4, (int)$report['occurrence_count']);
        $this->assertSame('2026-09-20 10:00:00', $report['last_seen_at']);
        $this->assertSame('2026-09-20 10:00:00', $report['modified']);
    }

    public function testADeclinedObservationStaysSilent(): void
    {
        $this->existing('declined');
        ConnectionManager::get('test')->execute("UPDATE feedback_reports SET auto_class = 'long_list'");
        $line = $this->line('fp-existing');
        $line['report']['auto_class'] = 'long_list';
        $this->writeLog([$line]);

        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertSame(1, $this->reportCount());
        $this->assertSame(3, (int)$this->report('fp-existing')['occurrence_count']);
        $this->assertCount(0, $this->occurrences(self::EXISTING));
    }

    public function testALineCannotChooseItsOwnId(): void
    {
        // With a row at 99921, the table's own next id is above it, so a 5 can only be the line's.
        $this->existing('triaged');
        $line = $this->line('fp-id');
        $line['report']['id'] = 5;
        $this->writeLog([$line]);

        $this->exec('feedback ingest --file ' . $this->log);

        $this->assertGreaterThan(self::EXISTING, (int)$this->report('fp-id')['id']);
    }

    /**
     * Open Swim Club types these columns as UTC (`$instantColumns` in config/bootstrap.php); the suite's
     * TestCase resets the global event manager that does it, so the tests above run on plain
     * `datetime`. The times have to come out right either way.
     */
    public function testTimesAreRightWhenTheHostTypesTheColumnsAsUtc(): void
    {
        $locator = TableRegistry::getTableLocator();
        foreach (['Feedback.FeedbackReports', 'Feedback.FeedbackReportOccurrences'] as $alias) {
            $schema = $locator->get($alias)->getSchema();
            foreach (['first_seen_at', 'last_seen_at', 'occurred_at', 'created', 'modified'] as $column) {
                if ($schema->hasColumn($column)) {
                    $schema->setColumnType($column, 'datetimeutc');
                }
            }
        }
        $this->existing('triaged');
        $this->writeLog([
            $this->line('fp-typed', '2026-09-12 19:26:42'),
            $this->line('fp-existing', '2026-09-12 19:40:00'),
        ]);

        $this->exec('feedback ingest --file ' . $this->log);

        $report = $this->report('fp-typed');
        $this->assertSame('2026-09-12 19:26:42', $report['created']);
        $this->assertSame('2026-09-12 19:26:42', $this->occurrences((int)$report['id'])[0]['occurred_at']);
        $this->assertSame('2026-09-12 19:40:00', $this->report('fp-existing')['last_seen_at']);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /**
     * One capture-log line, shaped as CrashCapture::toLog() writes it.
     *
     * @return array<string, mixed>
     */
    private function line(string $fingerprint, string $at = '2026-09-12 19:26:42', string $user = self::USER): array
    {
        return [
            'report' => [
                'kind' => 'bug', 'source' => 'auto', 'auto_class' => 'crash', 'http_status' => 500,
                'status' => 'new', 'title' => 'RuntimeException in Meets::view',
                'summary' => 'The application stopped with an error on /meets/view/4172.',
                'is_public' => 1, 'url_is_relevant' => 1,
                'page_url' => '/meets/view/4172', 'page_route' => 'Meets::view', 'referer' => null,
                'locale' => 'en', 'user_id' => $user, 'user_agent' => 'PHPUnit',
                'app_version' => 'test', 'fingerprint' => $fingerprint,
                'exception_class' => 'RuntimeException', 'exception_message' => 'it broke',
                'exception_file' => 'src/Controller/MeetsController.php', 'exception_line' => 42,
                'stack_trace' => '#0 {main}',
                'occurrence_count' => 1, 'affected_users' => 1,
                'first_seen_at' => $at, 'last_seen_at' => $at, 'created' => $at, 'modified' => $at,
            ],
            'occurrence' => [
                'user_id' => $user, 'page_url' => '/meets/view/4172', 'request_method' => 'GET',
                'referer' => null, 'occurred_at' => $at, 'created' => $at,
            ],
        ];
    }

    /** @param list<array<string, mixed>|string> $lines */
    private function writeLog(array $lines): void
    {
        $text = '';
        foreach ($lines as $line) {
            $text .= (is_string($line) ? $line : json_encode($line, JSON_UNESCAPED_SLASHES)) . "\n";
        }
        file_put_contents($this->log, $text);
    }

    private function existing(string $status, int $users = 2): void
    {
        ConnectionManager::get('test')->insert('feedback_reports', [
            'id' => self::EXISTING, 'kind' => 'bug', 'source' => 'auto', 'auto_class' => 'crash',
            'status' => $status, 'title' => 'RuntimeException in Meets::view', 'is_public' => 1,
            'fingerprint' => 'fp-existing', 'user_id' => self::OTHER_USER,
            'occurrence_count' => 3, 'affected_users' => $users,
            'first_seen_at' => '2026-09-01 10:00:00', 'last_seen_at' => '2026-09-01 10:00:00',
            'created' => '2026-09-01 10:00:00', 'modified' => '2026-09-01 10:00:00',
        ]);
    }

    /** @return array<string, mixed> */
    private function report(string $fingerprint): array
    {
        $row = ConnectionManager::get('test')->execute(
            'SELECT * FROM feedback_reports WHERE fingerprint = ? ORDER BY id DESC LIMIT 1',
            [$fingerprint],
        )->fetch('assoc');
        $this->assertIsArray($row, "No report with fingerprint {$fingerprint}.");

        return $row;
    }

    /** @return list<array<string, mixed>> */
    private function occurrences(int $reportId): array
    {
        return ConnectionManager::get('test')->execute(
            'SELECT * FROM feedback_report_occurrences WHERE report_id = ? ORDER BY id',
            [$reportId],
        )->fetchAll('assoc');
    }

    private function reportCount(): int
    {
        return (int)ConnectionManager::get('test')
            ->execute('SELECT COUNT(*) c FROM feedback_reports')
            ->fetch('assoc')['c'];
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM feedback_report_occurrences');
        $conn->execute('DELETE FROM feedback_reports');
    }
}
