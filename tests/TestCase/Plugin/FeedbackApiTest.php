<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Model\Table\FeedbackApiTokensTable;
use Feedback\Model\Table\FeedbackReportsTable;
use Feedback\Service\ApiScopes;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The machine API: what a deployment calls to close the loop.
 *
 * Two properties carry most of the weight.
 *
 * **Nothing happens without a token.** The endpoint is exempt from CSRF protection — see
 * `App\Application::middleware()` for why that is sound rather than a hole — so the token is the
 * whole of the protection, and an untokened POST must change nothing.
 *
 * **A repeat is not a failure.** A pipeline step that runs twice has not done anything wrong, and a
 * build that goes red for succeeding twice teaches people to ignore red builds.
 */
class FeedbackApiTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9bf00000-0000-4000-8000-0000000000a1';
    private const REPORT = 9801;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'api-admin', 'email' => 'api@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Ap', 'last_name' => 'I',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('feedback_reports', [
            'id' => self::REPORT, 'kind' => 'bug', 'source' => 'user', 'status' => 'new',
            'title' => 'The export button produces an empty file', 'is_public' => 1,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        [$token, $secret] = $this->tokens()->mint('triage-bot (test)', [
            ApiScopes::REPORTS_READ,
            ApiScopes::REPORTS_STATUS,
            ApiScopes::REPORTS_NOTE,
        ]);
        $this->tokens()->saveOrFail($token);
        $this->secret = $secret;

        // No session on purpose: the API is session-less, and leaving one signed in would prove
        // nothing about whether the token is what let the request through.
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM feedback_report_events WHERE report_id = ' . self::REPORT);
        $conn->execute('DELETE FROM feedback_reports WHERE id = ' . self::REPORT);
        $conn->execute("DELETE FROM feedback_api_tokens WHERE name LIKE 'triage-bot%' OR name = 'reader'");
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }

    private function tokens(): FeedbackApiTokensTable
    {
        /** @var \Feedback\Model\Table\FeedbackApiTokensTable $table */
        $table = TableRegistry::getTableLocator()->get('Feedback.FeedbackApiTokens');

        return $table;
    }

    private function reports(): Table
    {
        return TableRegistry::getTableLocator()->get('Feedback.FeedbackReports');
    }

    private function call(string $path, array $data = [], ?string $secret = null): void
    {
        $headers = ['Accept' => 'application/json'];
        $secret ??= $this->secret;
        if ($secret !== '') {
            $headers['Authorization'] = 'Bearer ' . $secret;
        }
        $this->configRequest(['headers' => $headers]);
        // Deliberately no enableCsrfToken(): a machine has none to send and must not need one.
        $this->post('/feedback/api/reports/FB-' . str_pad((string)self::REPORT, 4, '0', STR_PAD_LEFT) . $path, $data);
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        return (array)json_decode((string)$this->_getBodyAsString(), true);
    }

    private function statusNow(): string
    {
        return (string)$this->reports()->get(self::REPORT)->get('status');
    }

    /** The whole of the protection, since CSRF deliberately is not. */
    #[WithoutErrorHandler]
    public function testAnUntokenedPostIsRefusedAndChangesNothing(): void
    {
        $this->call('/status', ['status' => 'accepted'], '');

        $this->assertResponseCode(401);
        $this->assertSame('no_token', $this->body()['error']);
        $this->assertSame('new', $this->statusNow(), 'an unauthenticated call must not move anything');
    }

    /** A token that is not one of ours reads the same as none at all. */
    #[WithoutErrorHandler]
    public function testAnUnknownTokenIsRefused(): void
    {
        $this->call('/status', ['status' => 'accepted'], 'fbk_notARealTokenAtAll0000000000000000000');

        $this->assertResponseCode(401);
        $this->assertSame('bad_token', $this->body()['error']);
        $this->assertSame('new', $this->statusNow());
    }

    /** A withdrawn token stops working the moment it is withdrawn. */
    #[WithoutErrorHandler]
    public function testARevokedTokenIsRefused(): void
    {
        $token = $this->tokens()->findBySecret($this->secret);
        $this->assertNotNull($token);
        $this->tokens()->revoke($token);

        $this->call('/status', ['status' => 'accepted']);

        $this->assertResponseCode(401);
        $this->assertSame('new', $this->statusNow());
    }

    /** Scope is enforced per endpoint, not merely per token. */
    #[WithoutErrorHandler]
    public function testATokenWithoutTheScopeIsRefused(): void
    {
        [$narrow, $secret] = $this->tokens()->mint('reader', [ApiScopes::REPORTS_READ]);
        $this->tokens()->saveOrFail($narrow);

        $this->call('/status', ['status' => 'accepted'], $secret);

        $this->assertResponseCode(403);
        $this->assertSame('out_of_scope', $this->body()['error']);
        $this->assertSame('new', $this->statusNow());
    }

    /** The ordinary move, and the trail says which machine made it. */
    #[WithoutErrorHandler]
    public function testMovingAStatusWorksAndIsAttributedToTheToken(): void
    {
        $this->call('/status', ['status' => 'accepted']);

        $this->assertResponseOk();
        $body = $this->body();
        $this->assertTrue($body['ok']);
        $this->assertTrue($body['changed']);
        $this->assertSame('accepted', $this->statusNow());

        $event = TableRegistry::getTableLocator()->get('Feedback.FeedbackReportEvents')->find()
            ->where(['report_id' => self::REPORT])
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertSame('token:triage-bot (test)', $event->get('created_by'));
    }

    /** A status the tool does not know is a 400, and nothing moves. */
    #[WithoutErrorHandler]
    public function testAnUnknownStatusIsRefused(): void
    {
        $this->call('/status', ['status' => 'wontfix']);

        $this->assertResponseCode(400);
        $this->assertSame('unknown_status', $this->body()['error']);
        $this->assertSame('new', $this->statusNow());
    }

    /** The server's rule, not the page's: a closing status still has to say why. */
    #[WithoutErrorHandler]
    public function testClosingWithoutAReasonIsRefused(): void
    {
        $this->call('/status', ['status' => 'declined']);

        $this->assertResponseCode(422);
        $this->assertSame('needs_reason', $this->body()['error']);
        $this->assertSame('new', $this->statusNow());

        $this->call('/status', ['status' => 'declined', 'note' => 'Superseded by FB-0002.']);
        $this->assertResponseOk();
        $this->assertSame('declined', $this->statusNow());
    }

    /**
     * FB-0052: a sentence where one of the six reasons belongs reached the database, which refused it,
     * and the caller got a 500 that was not JSON. It is told what it may send instead.
     */
    #[WithoutErrorHandler]
    public function testADeclineReasonThatIsNotOneOfOursIsRefusedWithTheList(): void
    {
        // Too long for the column, short enough to have been stored, and beside a status that takes none.
        $wrong = [
            ['status' => 'declined', 'decline_reason' => 'Not a defect: stale page across a deploy'],
            ['status' => 'declined', 'decline_reason' => 'not_a_defect'],
            ['status' => 'duplicate', 'decline_reason' => 'not_a_defect'],
        ];
        foreach ($wrong as $data) {
            $this->call('/status', $data + ['note' => 'The page was open across a deploy.']);

            $this->assertResponseCode(422);
            $this->assertContentType('application/json');
            $body = $this->body();
            $this->assertFalse($body['ok']);
            $this->assertSame('unknown_decline_reason', $body['error']);
            foreach (FeedbackReportsTable::DECLINE_REASONS as $allowed) {
                $this->assertStringContainsString($allowed, $body['message']);
            }
            $this->assertSame('new', $this->statusNow());
        }
        $this->assertSame(0, TableRegistry::getTableLocator()->get('Feedback.FeedbackReportEvents')->find()
            ->where(['report_id' => self::REPORT])
            ->count(), 'a refusal leaves no trail');
    }

    /** One of the six is kept, and answered back. */
    #[WithoutErrorHandler]
    public function testADeclineReasonFromTheListIsKept(): void
    {
        $this->call('/status', [
            'status' => 'declined',
            'decline_reason' => 'works_as_intended',
            'note' => 'The page was open across a deploy.',
        ]);

        $this->assertResponseOk();
        $this->assertSame('declined', $this->statusNow());
        $this->assertSame('works_as_intended', $this->body()['report']['decline_reason']);
        $this->assertSame('works_as_intended', $this->reports()->get(self::REPORT)->get('decline_reason'));
    }

    /** The reason goes with the note and does not stand in for it: the note is what the reporter reads. */
    #[WithoutErrorHandler]
    public function testADeclineReasonDoesNotReplaceTheNote(): void
    {
        $this->call('/status', ['status' => 'declined', 'decline_reason' => 'works_as_intended']);

        $this->assertResponseCode(422);
        $this->assertSame('needs_reason', $this->body()['error']);
        $this->assertSame('new', $this->statusNow());
    }

    /** Only a decline has a decline reason: a good one sent with another status is left out. */
    #[WithoutErrorHandler]
    public function testADeclineReasonIsNotKeptForAnotherStatus(): void
    {
        $this->call('/status', [
            'status' => 'duplicate', 'decline_reason' => 'superseded', 'note' => 'Same as FB-0002.',
        ]);

        $this->assertResponseOk();
        $this->assertSame('duplicate', $this->statusNow());
        $this->assertNull($this->body()['report']['decline_reason']);
    }

    /** The triage screen goes through the same rule, and says so rather than failing. */
    #[WithoutErrorHandler]
    public function testTheTriageScreenRefusesTheSameDeclineReason(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();

        $this->post('/feedback/triage/answer/' . self::REPORT, [
            'status' => 'declined',
            'decline_reason' => 'Not a defect: stale page across a deploy',
            'note' => 'The page was open across a deploy.',
        ]);

        $this->assertRedirectContains('/feedback/triage/view/' . self::REPORT);
        $this->assertFlashMessageContains('works_as_intended');
        $this->assertSame('new', $this->statusNow());
    }

    /**
     * Running the same call twice is not an error, and does not say it twice either.
     *
     * This is what keeps a retried deployment from turning a build red for succeeding, and from
     * emailing the reporter a second identical "fixed in 1.4.2".
     */
    #[WithoutErrorHandler]
    public function testRepeatingACallIsAcceptedAndAddsNothingTheSecondTime(): void
    {
        $this->call('/released', ['version' => '1.4.2']);
        $this->assertResponseOk();
        $this->assertTrue($this->body()['changed']);

        $events = TableRegistry::getTableLocator()->get('Feedback.FeedbackReportEvents');
        $after = $events->find()->where(['report_id' => self::REPORT])->count();

        $this->call('/released', ['version' => '1.4.2']);
        $this->assertResponseOk();
        $body = $this->body();
        $this->assertTrue($body['ok'], 'a repeat is still a success');
        $this->assertFalse($body['changed'], 'but it says it did nothing');
        $this->assertSame('released', $this->statusNow());
        $this->assertSame(
            $after,
            $events->find()->where(['report_id' => self::REPORT])->count(),
            'and leaves no second note behind',
        );
    }

    /**
     * The loop-closer: the version reaches the history the reporter reads.
     *
     * As an event of its own, phrased when the page is read: written into the note it was English
     * for everybody, since this call has no reader to choose a language for.
     */
    #[WithoutErrorHandler]
    public function testReleasingNamesTheVersionWhereTheReporterWillSeeIt(): void
    {
        $this->call('/released', ['version' => '1.4.2']);

        $this->assertResponseOk();
        $this->assertSame('released', $this->statusNow());

        $event = TableRegistry::getTableLocator()->get('Feedback.FeedbackReportEvents')->find()
            ->where(['report_id' => self::REPORT, 'event_type' => 'version'])
            ->firstOrFail();
        $this->assertSame('1.4.2', $event->get('to_value'));
        $this->assertTrue((bool)$event->get('is_visible_to_reporter'), 'released is the one they are waiting for');
    }

    /** Reading is scoped too, and tells the caller nothing it should not have. */
    #[WithoutErrorHandler]
    public function testReadingAReportOmitsWhatNoTokenMaySee(): void
    {
        $this->configRequest(['headers' => ['Authorization' => 'Bearer ' . $this->secret]]);
        $this->get('/feedback/api/reports/' . self::REPORT);

        $this->assertResponseOk();
        $report = $this->body()['report'];
        $this->assertSame('FB-' . self::REPORT, $report['reference']);
        foreach (['stack_trace', 'user_id', 'screenshots', 'exception_message', 'user_agent'] as $withheld) {
            $this->assertArrayNotHasKey($withheld, $report, $withheld . ' is not a machine\'s to read');
        }
    }

    /** People put addresses in what they write, and a token is not a person who may read them. */
    public function testNoAddressIsInWhatATokenReads(): void
    {
        $this->reports()->updateAll([
            'title' => 'Write to kim@example.test', 'decline_reason' => 'Ask kim@example.test',
            'resolution' => 'Told kim@example.test',
        ], ['id' => self::REPORT]);

        $this->call('/status', ['status' => 'accepted']);

        $this->assertResponseOk();
        $this->assertResponseContains('Write to');
        $this->assertResponseNotContains('kim@example.test');
    }

    /** A reference nobody filed is a 404, not a 500. */
    #[WithoutErrorHandler]
    public function testAnUnknownReferenceIs404(): void
    {
        $this->configRequest(['headers' => ['Authorization' => 'Bearer ' . $this->secret]]);
        $this->get('/feedback/api/reports/FB-999999');

        $this->assertResponseCode(404);
        $this->assertSame('no_such_report', $this->body()['error']);
    }

    /**
     * An address the API does not have says so, rather than falling through to the login gate and
     * coming back 401 "session_expired" -- which reads as a token fault and sent a debugging
     * session after one. With a token or without: the address is wrong either way.
     */
    #[WithoutErrorHandler]
    public function testAnAddressTheApiDoesNotHaveIs404WithOrWithoutAToken(): void
    {
        $ref = 'FB-' . str_pad((string)self::REPORT, 4, '0', STR_PAD_LEFT);
        $cases = [
            'no list endpoint' => ['GET', '/feedback/api/reports'],
            'a GET on a POST route' => ['GET', '/feedback/api/reports/' . $ref . '/status'],
            'a ref the pattern refuses' => ['GET', '/feedback/api/reports/fb-12'],
            'a path glued to a URL' => ['GET', '/feedback/api/reports/https://club.example.org/feedback/api/activity'],
            'an unknown POST' => ['POST', '/feedback/api/reports/' . $ref . '/close'],
        ];
        foreach ($cases as $label => [$method, $path]) {
            foreach (['with a token' => $this->secret, 'without one' => ''] as $how => $secret) {
                $headers = ['Accept' => 'application/json'];
                if ($secret !== '') {
                    $headers['Authorization'] = 'Bearer ' . $secret;
                }
                $this->configRequest(['headers' => $headers]);
                $method === 'GET' ? $this->get($path) : $this->post($path);

                $this->assertResponseCode(404, "$label, $how");
                $this->assertSame('not_found', $this->body()['error'] ?? null, "$label, $how");
                $this->assertStringContainsString($method, (string)$this->body()['message'], "$label, $how");
            }
        }
        $this->assertSame('new', $this->statusNow(), 'and nothing moved');
    }
}
