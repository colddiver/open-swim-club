<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Club;

use App\Service\AdminSetupChecks;
use App\Service\ExecutiveChanges;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Controller\Admin\Season\SeasonChecksFixtureTrait;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Who the executives are: an executive asks, a superuser decides, by whichever screen it is.
 */
class ExecutiveChangesTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const ROLES = '/admin/season/season-manager/';
    private const REQUESTS = '/admin/club/executive-requests';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipeRequests();
        $this->seedSeasons();
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('club_executive_roles', ['id' => 99402]);
        foreach ([99401 => 'President', 99402 => 'Treasurer'] as $id => $name) {
            $c->insert('content_translations', [
                'model' => 'ClubExecutiveRoles', 'foreign_key' => $id, 'field' => 'name', 'locale' => 'en', 'content' => $name,
            ]);
        }
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        $this->trigger(99401, ExecutiveChanges::REQUESTED, 'superusers', '{{requester.name}} asks: {{request.changes}}');
        $this->trigger(99402, ExecutiveChanges::DECIDED, 'subject', '{{request.what}}: {{request.outcome}}');
    }

    protected function tearDown(): void
    {
        $this->wipeRequests();
        $this->wipeSeasons();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAnExecutiveAsksForSomebodyToBeAdded(): void
    {
        $this->as(self::EXEC);

        $this->post(self::ROLES . 'add-executive/' . self::NOW, [
            'user_id' => self::STRANGER, 'club_executive_role_id' => 99402,
        ]);

        $this->assertResponseCode(302);
        $this->assertSame([self::EXEC . ':99401'], $this->committee());
        $this->assertSame(['add:' . self::STRANGER . ':pending'], $this->requests());
        $this->assertMailCount(1);
        $this->assertMailSentTo('sc-super@example.test');
        $this->assertMailContains('Exec Tester asks: <ul><li>Add Stranger Tester as Treasurer</li></ul>');

        // Asked twice, it is one request and one email.
        $this->post(self::ROLES . 'add-executive/' . self::NOW, [
            'user_id' => self::STRANGER, 'club_executive_role_id' => 99402,
        ]);
        $this->assertCount(1, $this->requests());
        $this->assertMailCount(1);
    }

    #[WithoutErrorHandler]
    public function testAnExecutiveAsksForSomebodyToBeRemoved(): void
    {
        $this->seat(self::MEMBER, 99402);
        $this->as(self::EXEC);
        $id = $this->value("SELECT id FROM club_executives WHERE user_id = '" . self::MEMBER . "'");

        $this->post(self::ROLES . 'delete-executive/' . self::NOW . '/' . $id);
        $this->post('/admin/club/executives/delete/' . $id);

        $this->assertCount(2, $this->committee());
        $this->assertSame(['remove:' . self::MEMBER . ':pending'], $this->requests());
    }

    /** The form on the list of executives, and its edit, which could have put anybody in anybody's place. */
    #[WithoutErrorHandler]
    public function testTheOtherScreenAsksToo(): void
    {
        $this->as(self::EXEC);

        $this->post('/admin/club/executives/add', [
            'user_id' => self::STRANGER, 'club_executive_role_id' => 99402, 'season_id' => self::NOW,
        ]);
        $this->assertSame(['add:' . self::STRANGER . ':pending'], $this->requests());

        $id = $this->value("SELECT id FROM club_executives WHERE user_id = '" . self::EXEC . "'");
        $this->post('/admin/club/executives/edit/' . $id, [
            'user_id' => self::STRANGER, 'club_executive_role_id' => 99402, 'season_id' => self::PAST,
        ]);
        $this->assertSame([self::EXEC . ':99402'], $this->committee(), 'another role, and nothing else');
        $this->get('/admin/club/executives/edit/' . $id);
        $this->assertResponseOk();
    }

    /** Another role, or one more, gives somebody on the committee nothing they do not have. */
    #[WithoutErrorHandler]
    public function testAnotherRoleForSomebodyOnTheCommitteeNeedsNoAsking(): void
    {
        $this->as(self::EXEC);

        $this->post(self::ROLES . 'add-executive/' . self::NOW, [
            'user_id' => self::EXEC, 'club_executive_role_id' => 99402,
        ]);
        $this->assertSame([self::EXEC . ':99401', self::EXEC . ':99402'], $this->committee());

        $id = $this->value('SELECT id FROM club_executives WHERE club_executive_role_id = 99401');
        $this->post(self::ROLES . 'delete-executive/' . self::NOW . '/' . $id);
        $this->assertSame([self::EXEC . ':99402'], $this->committee());
        $this->assertSame([], $this->requests());
        $this->assertMailCount(0);
    }

    #[WithoutErrorHandler]
    public function testASuperuserDoesItAtOnce(): void
    {
        $this->as(self::SUPER);

        $this->post(self::ROLES . 'add-executive/' . self::NOW, [
            'user_id' => self::STRANGER, 'club_executive_role_id' => 99402,
        ]);
        $this->assertCount(2, $this->committee());

        $id = $this->value("SELECT id FROM club_executives WHERE user_id = '" . self::STRANGER . "'");
        $this->post(self::ROLES . 'delete-executive/' . self::NOW . '/' . $id);
        $this->assertSame([self::EXEC . ':99401'], $this->committee());
        $this->assertSame([], $this->requests());
    }

    #[WithoutErrorHandler]
    public function testASuperuserApprovesAndWhoAskedIsTold(): void
    {
        $add = $this->request(self::STRANGER, 'add');
        $this->seat(self::MEMBER, 99401);
        $remove = $this->request(self::MEMBER, 'remove');
        // Given another role since: it is still them who was to leave.
        ConnectionManager::get('test')->update('club_executives', ['club_executive_role_id' => 99402], ['user_id' => self::MEMBER]);
        $this->as(self::SUPER);

        $this->get(self::REQUESTS);
        $this->assertResponseOk();
        $this->assertResponseContains('Add Stranger Tester as Treasurer');
        $this->post(self::REQUESTS . '/approve', ['ids' => [$add, $remove]]);

        $this->assertSame([self::EXEC . ':99401', self::STRANGER . ':99402'], $this->committee());
        $this->assertSame(
            ['add:' . self::STRANGER . ':approved', 'remove:' . self::MEMBER . ':approved'],
            $this->requests(),
        );
        $this->assertSame(self::SUPER, $this->value("SELECT decided_by FROM club_executive_requests WHERE id = $add"));
        $this->assertMailCount(2);
        $this->assertMailSentToAt(0, 'sc-exec@example.test');
        $this->assertMailContainsAt(0, 'Add Stranger Tester as Treasurer: Approved');

        // Decided once.
        $this->post(self::REQUESTS . '/refuse', ['ids' => [$add]]);
        $this->assertSame('approved', $this->value("SELECT status FROM club_executive_requests WHERE id = $add"));
        $this->assertMailCount(2);
    }

    #[WithoutErrorHandler]
    public function testRefusedAndWithdrawnChangeNothingAndCanBeAskedAgain(): void
    {
        $this->as(self::SUPER);
        $this->post(self::REQUESTS . '/refuse', ['ids' => [$this->request(self::STRANGER, 'add')]]);
        $this->assertMailContains('Add Stranger Tester as Treasurer: Refused');
        $second = $this->request(self::STRANGER, 'add');

        $this->as(self::EXEC);
        $this->post(self::REQUESTS . '/withdraw', ['ids' => [$second], 'season_id' => self::NOW]);

        $this->assertRedirectContains(self::ROLES . 'roles/' . self::NOW);
        $this->assertSame(
            ['add:' . self::STRANGER . ':refused', 'add:' . self::STRANGER . ':withdrawn'],
            $this->requests(),
        );
        $this->assertSame([self::EXEC . ':99401'], $this->committee());
    }

    #[WithoutErrorHandler]
    public function testAnExecutiveDoesNotDecide(): void
    {
        $id = $this->request(self::STRANGER, 'add');
        $this->as(self::EXEC);

        foreach (['approve', 'refuse'] as $action) {
            $this->post(self::REQUESTS . '/' . $action, ['ids' => [$id]]);
        }

        $this->assertSame(['add:' . self::STRANGER . ':pending'], $this->requests());
        $this->assertSame([self::EXEC . ':99401'], $this->committee());
    }

    #[WithoutErrorHandler]
    public function testTheRolesPageSaysWhatWaits(): void
    {
        $this->request(self::STRANGER, 'add');

        $this->as(self::EXEC);
        $this->get(self::ROLES . 'roles/' . self::NOW);
        $this->assertResponseOk();
        $this->assertResponseContains('Add Stranger Tester as Treasurer');
        $this->assertResponseContains('Withdraw');
        $this->assertResponseNotContains('Approve');

        $this->as(self::SUPER);
        $this->get(self::ROLES . 'roles/' . self::NOW);
        $this->assertResponseContains('Approve');
    }

    public function testSuperusersAreToldOnTheirPages(): void
    {
        $said = fn(bool $superuser): array => array_column(AdminSetupChecks::all($superuser), 'id');
        $this->assertNotContains('executive_requests_waiting', $said(true));
        $this->request(self::STRANGER, 'add');
        $this->assertContains('executive_requests_waiting', $said(true));
        $this->assertNotContains('executive_requests_waiting', $said(false));
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    private function seat(string $user, int $role): void
    {
        ConnectionManager::get('test')->insert('club_executives', [
            'season_id' => self::NOW, 'user_id' => $user, 'club_executive_role_id' => $role,
        ]);
    }

    private function request(string $user, string $wants): int
    {
        $c = ConnectionManager::get('test');
        $c->insert('club_executive_requests', [
            'season_id' => self::NOW, 'user_id' => $user, 'club_executive_role_id' => $wants === 'add' ? 99402 : 99401,
            'wants' => $wants, 'created_by' => self::EXEC, 'created' => gmdate('Y-m-d H:i:s'),
        ]);

        return (int)$this->value('SELECT MAX(id) FROM club_executive_requests');
    }

    /**
     * @return list<string>
     */
    private function committee(): array
    {
        $rows = ConnectionManager::get('test')->execute(
            'SELECT user_id, club_executive_role_id AS role FROM club_executives WHERE season_id = ' . self::NOW
            . ' ORDER BY user_id, role',
        )->fetchAll('assoc');

        return array_map(fn(array $r): string => $r['user_id'] . ':' . $r['role'], $rows);
    }

    /**
     * @return list<string>
     */
    private function requests(): array
    {
        $rows = ConnectionManager::get('test')
            ->execute('SELECT wants, user_id, status FROM club_executive_requests ORDER BY id')->fetchAll('assoc');

        return array_map(fn(array $r): string => implode(':', $r), $rows);
    }

    private function trigger(int $id, string $event, string $role, string $body): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('email_templates', [
            'id' => $id, 'slug' => 'exec_' . $id, 'name' => 'Exec', 'category' => 'system', 'is_active' => 1,
            'subject' => 'Executives', 'body_html' => '{{body}}', 'default_body' => $body,
        ]);
        foreach (['subject' => 'Executives', 'default_body' => $body] as $field => $text) {
            $c->insert('content_translations', [
                'locale' => 'en', 'model' => 'EmailTemplates', 'foreign_key' => $id, 'field' => $field, 'content' => $text,
            ]);
        }
        $c->insert('email_triggers', [
            'id' => $id, 'event_key' => $event, 'email_template_id' => $id,
            'recipient_roles' => json_encode([$role]), 'is_active' => 1,
        ]);
    }

    private function wipeRequests(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('DELETE FROM club_executive_requests');
        $c->execute('DELETE FROM email_triggers WHERE id IN (99401, 99402)');
        $c->execute('DELETE FROM email_templates WHERE id IN (99401, 99402)');
        $c->execute(
            "DELETE FROM content_translations WHERE model IN ('EmailTemplates', 'ClubExecutiveRoles')
              AND foreign_key IN ('99401', '99402')",
        );
    }
}
