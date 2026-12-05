<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Finishing the meet volunteer wizard saves the volunteer and shows them that it worked.
 *
 * Neither happened. The table's validator still required a `token` on create -- a column
 * meet_volunteers has never had, and which the controller had stopped sending -- so every new
 * volunteer was refused with "Could not save your registration" and sent back to step 1.
 * The last step rendered the confirmation page and then redirected to "/", so the browser followed
 * the redirect and the volunteer landed on the home page with no sign they had signed up. The page
 * itself printed a "volunteer token" nothing ever set -- meet_volunteers has no such column -- so it
 * could not have rendered cleanly either.
 */
class MeetVolunteerConfirmTest extends AppTestCase
{
    // EmailTrait swaps every transport for its own double; see ResendInviteTest.
    use EmailTrait;
    use IntegrationTestTrait;

    private const MEET = 8445;
    private const VOLUNTEER = '8b445000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 0, 'has_club_registration' => 0,
            'is_published' => 1, 'age_rule' => 'age_on_dec31',
        ]);
        $conn->insert('content_translations', [
            'locale' => 'en', 'model' => 'Meets', 'foreign_key' => self::MEET,
            'field' => 'name', 'content' => 'Riverbend Autumn Invitational',
        ]);
        $conn->insert('users', [
            'id' => self::VOLUNTEER, 'username' => 'vol-fb', 'email' => 'vol-fb@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Val', 'last_name' => 'Unteer',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::VOLUNTEER),
            'MeetVolunteer_' . self::MEET => [
                'step1' => ['first_name' => 'Val', 'last_name' => 'Unteer', 'email' => 'vol-fb@example.test'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testSubmittingTheLastStepShowsTheConfirmation(): void
    {
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/meets/volunteer/' . self::MEET . '/3', ['_wizard_action' => 'submit', 'comments' => '']);

        $this->assertResponseOk('the confirmation is shown, not redirected away from');
        $this->assertResponseContains('Thank You for Volunteering!');
        $this->assertResponseContains('Riverbend Autumn Invitational');
        $this->assertSame(
            1,
            TableRegistry::getTableLocator()->get('MeetVolunteers')->find()->where(['meet_id' => self::MEET])->count(),
        );
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM meet_volunteer_assignments WHERE meet_volunteer_id IN '
            . '(SELECT id FROM meet_volunteers WHERE meet_id = ' . self::MEET . ')');
        $conn->execute('DELETE FROM meet_volunteers WHERE meet_id = ' . self::MEET);
        $conn->execute("DELETE FROM content_translations WHERE model = 'Meets' AND foreign_key = " . self::MEET);
        $conn->execute('DELETE FROM meets WHERE id = ' . self::MEET);
        $conn->execute("DELETE FROM users WHERE id = '" . self::VOLUNTEER . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
