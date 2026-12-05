<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Model\Table\FeedbackApiTokensTable;
use Feedback\Service\ApiScopes;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Where a report came from, as the machine API tells it.
 *
 * A pipeline treats three things differently and cannot tell them apart from the fields the API
 * used to answer with: a crash the application filed about itself, a bug a member typed out, and a
 * committee member's own note to the queue. `source`, `auto_class` and `reporter_can_triage` are
 * that distinction.
 *
 * The constraint the last of those has to satisfy is the interesting one. It is computed from the
 * reporter's record, and **nothing about the reporter may leave with it** — the API names nobody,
 * and a boolean derived from someone is not their identity. Every test here checks the answer and
 * then checks that the payload still has no name, no id and no address in it.
 */
class FeedbackApiProvenanceTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const GROUP = 9971;
    private const MEMBER = '9bf00000-0000-4000-8000-0000000009b1';
    private const CHAIR = '9bf00000-0000-4000-8000-0000000009b2';
    private const MEMBER_EMAIL = 'ordinary-member@example.test';
    private const CHAIR_EMAIL = 'the-chair@example.test';

    private const REPORT_BY_MEMBER = 9871;
    private const REPORT_BY_CHAIR = 9872;
    private const REPORT_BY_MACHINE = 9873;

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

        // An ordinary member: no role that reaches the queue. They sit on no committee either,
        // so the virtual `is_executive` the host's rule also reads answers false on its own.
        $this->addUser(self::MEMBER, 'provenance-member', self::MEMBER_EMAIL, [
            'role' => 'user', 'is_superuser' => 0,
        ]);
        // And somebody who runs the club.
        $this->addUser(self::CHAIR, 'provenance-chair', self::CHAIR_EMAIL, [
            'role' => 'admin', 'is_superuser' => 1,
        ]);

        $this->addReport(self::REPORT_BY_MEMBER, [
            'source' => 'user', 'user_id' => self::MEMBER,
            'title' => 'The export button produces an empty file',
        ]);
        $this->addReport(self::REPORT_BY_CHAIR, [
            'source' => 'user', 'user_id' => self::CHAIR,
            'title' => 'The season page needs the practice count',
        ]);
        // What a crash capture writes: no person behind it at all.
        $this->addReport(self::REPORT_BY_MACHINE, [
            'source' => 'auto', 'auto_class' => 'crash', 'user_id' => null,
            'title' => 'SQLSTATE[42S22]: Column not found: swimmers.grup_id',
        ]);

        [$token, $secret] = $this->tokens()->mint('provenance (test)', [ApiScopes::REPORTS_READ]);
        $this->tokens()->saveOrFail($token);
        $this->secret = $secret;
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /** @param array<string, mixed> $extra */
    private function addUser(string $id, string $username, string $email, array $extra): void
    {
        ConnectionManager::get('test')->insert('users', [
            'id' => $id, 'username' => $username, 'email' => $email,
            'password' => 'x', 'active' => 1, 'group_id' => self::GROUP,
            'first_name' => 'Pro', 'last_name' => 'Venance',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ] + $extra);
    }

    /** @param array<string, mixed> $row */
    private function addReport(int $id, array $row): void
    {
        ConnectionManager::get('test')->insert('feedback_reports', $row + [
            'id' => $id, 'kind' => 'bug', 'status' => 'new', 'is_public' => 1,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = implode(',', [self::REPORT_BY_MEMBER, self::REPORT_BY_CHAIR, self::REPORT_BY_MACHINE]);
        $conn->execute('DELETE FROM feedback_report_events WHERE report_id IN (' . $ids . ')');
        $conn->execute('DELETE FROM feedback_reports WHERE id IN (' . $ids . ')');
        $conn->execute("DELETE FROM feedback_api_tokens WHERE name LIKE 'provenance%'");
        $conn->execute("DELETE FROM users WHERE id IN ('" . self::MEMBER . "', '" . self::CHAIR . "')");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }

    private function tokens(): FeedbackApiTokensTable
    {
        /** @var \Feedback\Model\Table\FeedbackApiTokensTable $table */
        $table = TableRegistry::getTableLocator()->get('Feedback.FeedbackApiTokens');

        return $table;
    }

    /**
     * Read one report and hand back its payload.
     *
     * @return array<string, mixed>
     */
    private function read(int $id): array
    {
        $this->configRequest(['headers' => [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $this->secret,
        ]]);
        $this->get('/feedback/api/reports/' . $id);
        $this->assertResponseOk();

        $body = (array)json_decode((string)$this->_getBodyAsString(), true);

        return (array)$body['report'];
    }

    /**
     * The whole point of deriving a boolean rather than returning the reporter.
     *
     * @param array<string, mixed> $report
     */
    private function assertNamesNobody(array $report): void
    {
        foreach (['user_id', 'reporter', 'reporter_name', 'email'] as $withheld) {
            $this->assertArrayNotHasKey($withheld, $report, $withheld . ' is not a machine\'s to read');
        }

        $json = (string)json_encode($report);
        $this->assertStringNotContainsString('@', $json, 'no address may reach the payload');
        $this->assertStringNotContainsString('Venance', $json, 'nor a name');
        $this->assertStringNotContainsString(self::MEMBER, $json, 'nor the id behind it');
        $this->assertStringNotContainsString(self::CHAIR, $json, 'nor the id behind it');
    }

    /** A member's bug report: theirs to file, not theirs to answer. */
    #[WithoutErrorHandler]
    public function testAReportFiledByAnOrdinaryMemberSaysTheyCannotTriage(): void
    {
        $report = $this->read(self::REPORT_BY_MEMBER);

        $this->assertSame('user', $report['source']);
        $this->assertNull($report['auto_class'], 'a person filed it, so there is no classification');
        $this->assertFalse($report['reporter_can_triage']);
        $this->assertNamesNobody($report);
    }

    /**
     * And one filed by somebody who runs the club.
     *
     * Worth telling apart: a pipeline can escalate a member's report and leave a committee
     * member's own note to them, without either report naming anybody.
     */
    #[WithoutErrorHandler]
    public function testAReportFiledByASuperuserSaysTheyCanTriage(): void
    {
        $report = $this->read(self::REPORT_BY_CHAIR);

        $this->assertSame('user', $report['source']);
        $this->assertTrue($report['reporter_can_triage']);
        $this->assertNamesNobody($report);
    }

    /** A report the application filed about itself carries its classification and no reporter. */
    #[WithoutErrorHandler]
    public function testAnAutomaticReportSaysSoAndCarriesItsClass(): void
    {
        $report = $this->read(self::REPORT_BY_MACHINE);

        $this->assertSame('auto', $report['source']);
        $this->assertSame('crash', $report['auto_class']);
        $this->assertFalse($report['reporter_can_triage'], 'nobody filed it, so nobody could triage it');
        $this->assertNamesNobody($report);
    }

    /**
     * The three fields are an addition, not a replacement.
     *
     * A caller written against the old payload keeps working — which is the property that lets a
     * deployment script outlive the plugin version it was written for.
     */
    #[WithoutErrorHandler]
    public function testTheFieldsThatWereThereBeforeAreStillThere(): void
    {
        $report = $this->read(self::REPORT_BY_MEMBER);

        $before = [
            'reference', 'id', 'kind', 'status', 'priority', 'title',
            'decline_reason', 'resolution', 'is_closed', 'page_route', 'created',
        ];
        foreach ($before as $field) {
            $this->assertArrayHasKey($field, $report);
        }
        $this->assertSame('FB-' . self::REPORT_BY_MEMBER, $report['reference']);
    }
}
