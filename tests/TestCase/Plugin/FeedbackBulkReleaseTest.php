<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Closing out a deployment in one press.
 *
 * Releasing is the one status change that belongs to a set rather than to a report. The others are
 * judgements made while reading one thing — this is a duplicate, that is not reproducible — and two
 * of them the tool refuses to save without a written reason, because the reporter reads it.
 * "Released" explains itself: a version went out, and everything fixed in it went out with it.
 * Opening fifteen reports to say so is work the deploy has already done.
 */
class FeedbackBulkReleaseTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9bf00000-0000-4000-8000-000000000001';
    private const GROUP = 9996;
    private const FIRST = 9701;
    private const SECOND = 9702;
    private const DONE = 9703;
    private const UNTOUCHED = 9704;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'triage-admin', 'email' => 'triage@example.test',
            'password' => 'x', 'role' => 'admin', 'is_superuser' => 1, 'active' => 1,
            'group_id' => self::GROUP, 'first_name' => 'Tri', 'last_name' => 'Age',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        $seed = [
            [self::FIRST, 'resolved'],
            [self::SECOND, 'resolved'],
            [self::DONE, 'released'],
            [self::UNTOUCHED, 'accepted'],
        ];
        foreach ($seed as [$id, $status]) {
            $conn->insert('feedback_reports', [
                'id' => $id, 'kind' => 'bug', 'source' => 'user', 'status' => $status,
                'title' => 'Report ' . $id, 'is_public' => 1,
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    private function reports(): Table
    {
        return TableRegistry::getTableLocator()->get('Feedback.FeedbackReports');
    }

    #[WithoutErrorHandler]
    public function testAWholeBatchIsReleasedAtOnce(): void
    {
        $this->post('/feedback/triage/release', [
            'ids' => [self::FIRST, self::SECOND],
            'note' => 'went out in 1.6.4',
        ]);
        $this->assertRedirectContains('/feedback/triage');
        $this->assertFlashMessageContains('2 reports are now released');

        $this->assertSame('released', $this->reports()->get(self::FIRST)->status);
        $this->assertSame('released', $this->reports()->get(self::SECOND)->status);
        $this->assertSame(
            'accepted',
            $this->reports()->get(self::UNTOUCHED)->status,
            'a report nobody ticked is untouched',
        );
    }

    /**
     * Each one keeps its own history, so "who released this" answers the same way whether it went
     * out alone or with fourteen others.
     */
    #[WithoutErrorHandler]
    public function testEachReportRecordsItsOwnEvent(): void
    {
        $this->post('/feedback/triage/release', [
            'ids' => [self::FIRST, self::SECOND],
            'note' => 'went out in 1.6.4',
        ]);

        $events = TableRegistry::getTableLocator()->get('Feedback.FeedbackReportEvents');
        foreach ([self::FIRST, self::SECOND] as $id) {
            $event = $events->find()
                ->where(['report_id' => $id, 'event_type' => 'status'])
                ->first();
            $this->assertNotNull($event, 'every release is recorded against the report it released');
            $this->assertSame('resolved', $event->get('from_value'));
            $this->assertSame('released', $event->get('to_value'));
            $this->assertSame('went out in 1.6.4', $event->get('note'), 'the line reaches all of them');
        }
    }

    /**
     * Already released is left alone and said out loud, rather than written over silently.
     */
    #[WithoutErrorHandler]
    public function testOneAlreadyReleasedIsLeftAlone(): void
    {
        $this->post('/feedback/triage/release', ['ids' => [self::FIRST, self::DONE]]);

        $this->assertFlashMessageContains('One report is now released');
        $this->assertFlashMessageContains('already released');

        $events = TableRegistry::getTableLocator()->get('Feedback.FeedbackReportEvents');
        $this->assertSame(
            0,
            $events->find()->where(['report_id' => self::DONE])->count(),
            'nothing is recorded against a report that did not change',
        );
    }

    #[WithoutErrorHandler]
    public function testNothingTickedIsRefused(): void
    {
        $this->post('/feedback/triage/release', ['ids' => []]);
        $this->assertFlashMessageContains('Tick the reports');
        $this->assertSame('resolved', $this->reports()->get(self::FIRST)->status);
    }

    #[WithoutErrorHandler]
    public function testItIsNotOpenToAGet(): void
    {
        $this->get('/feedback/triage/release');
        $this->assertResponseCode(302);
        $this->assertSame('resolved', $this->reports()->get(self::FIRST)->status);
    }

    /**
     * The board offers the set a deploy closes out, so the workflow starts with one press.
     */
    #[WithoutErrorHandler]
    public function testTheBoardOffersWhatIsAwaitingRelease(): void
    {
        $this->get('/feedback/triage');
        $this->assertResponseOk();
        $this->assertResponseContains('Awaiting release');
        $this->assertResponseContains('status=resolved');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = implode(',', [self::FIRST, self::SECOND, self::DONE, self::UNTOUCHED]);
        $conn->execute("DELETE FROM feedback_report_events WHERE report_id IN ({$ids})");
        $conn->execute("DELETE FROM feedback_reports WHERE id IN ({$ids})");
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
