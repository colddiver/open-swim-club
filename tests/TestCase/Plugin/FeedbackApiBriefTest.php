<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Model\Table\FeedbackApiTokensTable;
use Feedback\Service\AgentBrief;
use Feedback\Service\ApiScopes;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The agent brief, over the machine API.
 *
 * `GET /feedback/api/reports/{ref}` answers what a pipeline routes on. This answers what somebody
 * about to fix the thing needs: the four form answers behind the trust notice, the route, the
 * failure the application recorded, and where to start looking. Until this endpoint existed the
 * brief could only be read off the triage screen and pasted by hand.
 *
 * Three properties are worth a test each.
 *
 * **The same audience as `describe()`.** `reports:read` and nothing new — a token that may read a
 * report may read it properly, and a token without the scope is refused exactly as it is refused
 * anywhere else here.
 *
 * **The envelope survives the trip.** The brief's whole argument is its order: the trust notice,
 * then what a stranger typed, then what the application observed. A caller reads the document, not
 * a bag of fields, so the document has to arrive intact.
 *
 * **It still names nobody.** The brief carries what somebody typed, never who typed it — and an
 * address typed *into* it goes no further than the triage screen either.
 */
class FeedbackApiBriefTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const GROUP = 9961;
    private const MEMBER = '9bf00000-0000-4000-8000-0000000009c1';
    private const MEMBER_EMAIL = 'brief-member@example.test';

    private const REPORT_TYPED = 9881;
    private const REPORT_CRASH = 9882;
    private const REPORT_BARE = 9883;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('groups', [
            'id' => self::GROUP,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'brief-member', 'email' => self::MEMBER_EMAIL,
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'group_id' => self::GROUP, 'first_name' => 'Bri', 'last_name' => 'Effing',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        // What the form collects when somebody fills it in properly — and one address they left in
        // the prose, which is how an address actually gets into a report.
        $this->addReport(self::REPORT_TYPED, [
            'kind' => 'bug', 'source' => 'user', 'user_id' => self::MEMBER,
            'title' => 'The export button produces an empty file',
            'summary' => 'I clicked Export and got a file with nothing in it.',
            'expected' => 'A CSV with the season in it.',
            'steps' => "1. Open the season\n2. Click Export",
            'page_url' => 'https://club.example.test/seasons/export/4',
            'page_route' => 'Admin/Seasons::export',
            'page_title' => 'Seasons',
            'locale' => 'en', 'app_version' => '1.4.1', 'viewport' => '1280x800',
        ]);
        // What the application files about itself: no person behind it, and a failure to read.
        $this->addReport(self::REPORT_CRASH, [
            'kind' => 'bug', 'source' => 'auto', 'auto_class' => 'crash', 'user_id' => null,
            'title' => 'SQLSTATE[42S22]: Column not found: swimmers.grup_id',
            'page_route' => 'Swimmers::index',
            'exception_class' => 'Cake\Database\Exception\DatabaseException',
            'exception_message' => 'Column not found while loading brief-member@example.test',
            'exception_file' => 'src/Model/Table/SwimmersTable.php',
            'exception_line' => 214,
            'stack_trace' => "#0 src/Controller/Admin/SwimmersController.php(88)\n#1 [internal]",
            'occurrence_count' => 6, 'affected_users' => 4,
        ]);
        // The edge: a row with nothing on it but a title. There is no such thing as a report with
        // no brief, and this is the closest there is to one.
        $this->addReport(self::REPORT_BARE, [
            'kind' => 'enhancement', 'source' => 'user', 'user_id' => null,
            'title' => 'A way to sort the roster by age',
        ]);

        [$token, $secret] = $this->tokens()->mint('brief (test)', [ApiScopes::REPORTS_READ]);
        $this->tokens()->saveOrFail($token);
        $this->secret = $secret;

        // No session on purpose: the API is session-less, and a signed-in browser must not be what
        // lets a request through.
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /** @param array<string, mixed> $row */
    private function addReport(int $id, array $row): void
    {
        ConnectionManager::get('test')->insert('feedback_reports', $row + [
            'id' => $id, 'status' => 'new', 'is_public' => 1,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = implode(',', [self::REPORT_TYPED, self::REPORT_CRASH, self::REPORT_BARE]);
        $conn->execute('DELETE FROM feedback_report_events WHERE report_id IN (' . $ids . ')');
        $conn->execute('DELETE FROM feedback_reports WHERE id IN (' . $ids . ')');
        $conn->execute("DELETE FROM feedback_api_tokens WHERE name LIKE 'brief%'");
        $conn->execute("DELETE FROM users WHERE id = '" . self::MEMBER . "'");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }

    private function tokens(): FeedbackApiTokensTable
    {
        /** @var \Feedback\Model\Table\FeedbackApiTokensTable $table */
        $table = TableRegistry::getTableLocator()->get('Feedback.FeedbackApiTokens');

        return $table;
    }

    /** Ask for one brief. `$secret` empty means no Authorization header at all. */
    private function ask(int|string $ref, ?string $secret = null): void
    {
        $headers = ['Accept' => 'application/json'];
        $secret ??= $this->secret;
        if ($secret !== '') {
            $headers['Authorization'] = 'Bearer ' . $secret;
        }
        $this->configRequest(['headers' => $headers]);
        $this->get('/feedback/api/reports/' . $ref . '/brief');
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        return (array)json_decode((string)$this->_getBodyAsString(), true);
    }

    /**
     * Read one brief and hand back its payload.
     *
     * @return array<string, mixed>
     */
    private function read(int $ref): array
    {
        $this->ask($ref);
        $this->assertResponseOk();

        return (array)$this->body()['brief'];
    }

    /** The whole point of a brief that carries words rather than a reporter. */
    private function assertNamesNobody(mixed $payload): void
    {
        $json = (string)json_encode($payload);

        $this->assertStringNotContainsString('@', $json, 'no address may reach the payload');
        $this->assertStringNotContainsString('Effing', $json, 'nor a name');
        $this->assertStringNotContainsString('brief-member', $json, 'nor a username');
        $this->assertStringNotContainsString(self::MEMBER, $json, 'nor the id behind it');
    }

    /** The ordinary read: a token with the scope gets the document. */
    #[WithoutErrorHandler]
    public function testAReadTokenIsAnsweredWithTheBrief(): void
    {
        $brief = $this->read(self::REPORT_TYPED);

        $this->assertSame('FB-' . self::REPORT_TYPED, $brief['reference']);
        $this->assertSame(self::REPORT_TYPED, $brief['id']);
        $this->assertSame('markdown', $brief['format']);
        $this->assertSame(AgentBrief::TRUST_NOTICE, $brief['trust_notice']);

        $markdown = (string)$brief['markdown'];
        $this->assertStringContainsString('FB-' . self::REPORT_TYPED, $markdown);
        $this->assertStringContainsString('The export button produces an empty file', $markdown);
        $this->assertStringContainsString('I clicked Export and got a file with nothing in it.', $markdown);
        $this->assertStringContainsString('Admin/Seasons::export', $markdown);
    }

    /**
     * The envelope, intact.
     *
     * The order is the argument: the notice, then what a stranger typed, then what the application
     * worked out for itself. A caller that reads this document must be able to tell the two halves
     * apart, which is exactly what it cannot do if the pieces arrive separately.
     */
    #[WithoutErrorHandler]
    public function testTheTrustEnvelopeArrivesIntact(): void
    {
        $markdown = (string)$this->read(self::REPORT_TYPED)['markdown'];

        $notice = strpos($markdown, AgentBrief::TRUST_NOTICE);
        $reporter = strpos($markdown, AgentBrief::REPORTER_HEADING);
        $observed = strpos($markdown, AgentBrief::OBSERVED_HEADING);

        $this->assertIsInt($notice, 'the notice is in the document, not only in its own field');
        $this->assertIsInt($reporter);
        $this->assertIsInt($observed);
        $this->assertLessThan($reporter, $notice, 'the notice comes before the words it is about');
        $this->assertLessThan($observed, $reporter, 'and the typed half before the observed one');

        // Everything a person typed is quoted, so a reporter's own heading cannot read as a
        // section of the brief.
        $typed = explode(AgentBrief::REPORTER_HEADING, $markdown, 2)[1] ?? '';
        $typed = explode(AgentBrief::OBSERVED_HEADING, $typed, 2)[0];
        $this->assertStringContainsString('> **Title:**', $typed);
    }

    /** Where to start looking, as a list rather than something to scrape out of Markdown. */
    #[WithoutErrorHandler]
    public function testLikelyFilesArriveAsAList(): void
    {
        $brief = $this->read(self::REPORT_CRASH);

        $paths = array_column($brief['likely_files'], 'path');
        $this->assertContains('src/Controller/SwimmersController.php', $paths, 'from the route');
        $this->assertContains('src/Model/Table/SwimmersTable.php:214', $paths, 'and where it threw');
        foreach ($brief['likely_files'] as $entry) {
            $this->assertArrayHasKey('why', $entry, 'each one says why it is listed');
        }
    }

    /** The failure the application recorded — which is the half of the brief worth having. */
    #[WithoutErrorHandler]
    public function testAnAutomaticReportCarriesWhatTheApplicationObserved(): void
    {
        $markdown = (string)$this->read(self::REPORT_CRASH)['markdown'];
        $observed = explode(AgentBrief::OBSERVED_HEADING, $markdown, 2)[1] ?? '';

        $this->assertStringContainsString('Cake\Database\Exception\DatabaseException', $observed);
        $this->assertStringContainsString('src/Model/Table/SwimmersTable.php:214', $observed);
        $this->assertStringContainsString('#0 src/Controller/Admin/SwimmersController.php(88)', $observed);
        $this->assertStringContainsString('Seen 6 time(s) by 4 person/people.', $markdown);
    }

    /** Scope is the whole of it: a token that may not read a report may not read its brief. */
    #[WithoutErrorHandler]
    public function testATokenWithoutTheReadScopeIsRefused(): void
    {
        [$narrow, $secret] = $this->tokens()->mint('brief-narrow', [ApiScopes::REPORTS_NOTE]);
        $this->tokens()->saveOrFail($narrow);

        $this->ask(self::REPORT_TYPED, $secret);

        $this->assertResponseCode(403);
        $this->assertSame('out_of_scope', $this->body()['error']);
        $this->assertArrayNotHasKey('brief', $this->body());
    }

    /** And a caller with no token at all reads the same as one with a bad one. */
    #[WithoutErrorHandler]
    public function testAnUntokenedRequestIsRefused(): void
    {
        $this->ask(self::REPORT_TYPED, '');
        $this->assertResponseCode(401);
        $this->assertSame('no_token', $this->body()['error']);

        $this->ask(self::REPORT_TYPED, 'fbk_notARealTokenAtAll0000000000000000000');
        $this->assertResponseCode(401);
        $this->assertSame('bad_token', $this->body()['error']);
    }

    /** A withdrawn token stops reading briefs the moment it is withdrawn. */
    #[WithoutErrorHandler]
    public function testARevokedTokenIsRefused(): void
    {
        $token = $this->tokens()->findBySecret($this->secret);
        $this->assertNotNull($token);
        $this->tokens()->revoke($token);

        $this->ask(self::REPORT_TYPED);

        $this->assertResponseCode(401);
    }

    /**
     * Nobody is named, whatever the report says.
     *
     * The typed report was filed by a member whose address and surname are in the database; the
     * crash message has an address written into it. Neither may leave.
     */
    #[WithoutErrorHandler]
    public function testTheBriefNamesNobodyAndCarriesNoAddress(): void
    {
        foreach ([self::REPORT_TYPED, self::REPORT_CRASH, self::REPORT_BARE] as $id) {
            $brief = $this->read($id);

            foreach (['user_id', 'reporter', 'reporter_name', 'email', 'screenshots'] as $withheld) {
                $this->assertArrayNotHasKey($withheld, $brief, $withheld . ' is not a machine\'s to read');
            }
            $this->assertNamesNobody($brief);
        }
    }

    /** An address typed into the prose is taken out, and the sentence around it survives. */
    #[WithoutErrorHandler]
    public function testAnAddressInsideTheReportIsRedactedRatherThanTheSentenceDropped(): void
    {
        $markdown = (string)$this->read(self::REPORT_CRASH)['markdown'];

        $this->assertStringNotContainsString(self::MEMBER_EMAIL, $markdown);
        $this->assertStringContainsString('Column not found while loading [redacted]', $markdown);
    }

    /**
     * A report with nothing on it but a title.
     *
     * There is no such thing as a report without a brief — the document is built from what is
     * there — so the answer is a thin brief and a 200, not a 404 and not an empty string.
     */
    #[WithoutErrorHandler]
    public function testAReportWithAlmostNothingOnItStillAnswersABrief(): void
    {
        $brief = $this->read(self::REPORT_BARE);

        $markdown = (string)$brief['markdown'];
        $this->assertStringContainsString('FB-' . self::REPORT_BARE, $markdown);
        $this->assertStringContainsString('A way to sort the roster by age', $markdown);
        $this->assertStringContainsString(AgentBrief::OBSERVED_HEADING, $markdown, 'both halves, even empty');
        $this->assertSame([], $brief['likely_files'], 'no route and no crash means nowhere to point');
        $this->assertStringNotContainsString('Stack trace', $markdown);
    }

    /** A reference nobody filed is a 404, not a 500 and not an empty brief. */
    #[WithoutErrorHandler]
    public function testAnUnknownReferenceIs404(): void
    {
        $this->ask('FB-999999');

        $this->assertResponseCode(404);
        $this->assertSame('no_such_report', $this->body()['error']);
    }

    /** `FB-0412` and `412` are the same report, here as everywhere else in this API. */
    #[WithoutErrorHandler]
    public function testTheReferenceMayBeWrittenEitherWay(): void
    {
        $this->ask('FB-' . self::REPORT_TYPED);
        $this->assertResponseOk();
        $padded = $this->body()['brief']['markdown'];

        $this->ask(self::REPORT_TYPED);
        $this->assertResponseOk();
        $this->assertSame($padded, $this->body()['brief']['markdown']);
    }
}
