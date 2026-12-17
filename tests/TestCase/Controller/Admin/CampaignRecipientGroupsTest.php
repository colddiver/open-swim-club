<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Service\Email\RecipientGroups;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Coaches are reached by club email, and one email can go to several groups.
 *
 * A coach who was not also a member of the season was in no recipient group, so the newsletter to
 * Season Members never reached them. Coaches is now a group of its own, the send screen ticks it
 * beside Season Members to begin with, and any groups can be combined: everyone in any of them
 * gets the email once.
 */
class CampaignRecipientGroupsTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const SEASON = 95301;
    private const OLD_SEASON = 95302;
    private const TEMPLATE = 95303;
    private const ROLE = 95304;

    private const ADMIN = '9b953000-0000-4000-8000-000000000001';
    private const SWIMMER = '9b953000-0000-4000-8000-000000000002';
    private const COACH = '9b953000-0000-4000-8000-000000000003';
    private const SWIMMING_COACH = '9b953000-0000-4000-8000-000000000004';
    private const OLD_COACH = '9b953000-0000-4000-8000-000000000005';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        // Any setting at all, or every page sends the admin to the first-run wizard.
        $conn->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => 'http://localhost']);

        foreach (
            [
                self::ADMIN => 'admin', self::SWIMMER => 'swimmer', self::COACH => 'coach',
                self::SWIMMING_COACH => 'swimcoach', self::OLD_COACH => 'oldcoach',
            ] as $id => $name
        ) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'rg-' . $name, 'email' => 'rg-' . $name . '@example.invalid',
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0,
                'active' => 1, 'first_name' => 'Rg', 'last_name' => ucfirst($name),
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $conn->insert('seasons', ['id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2027-06-30']);
        $conn->insert('seasons', ['id' => self::OLD_SEASON, 'start_date' => '2025-09-01', 'end_date' => '2026-06-30']);

        // The swimmer and the coach who also swims are members; the other coaches are not.
        foreach ([self::SWIMMER => 1, self::SWIMMING_COACH => 2] as $user => $n) {
            $conn->insert('season_memberships', [
                'id' => '9b953000-0000-4000-8000-00000000010' . $n, 'user_id' => $user, 'season_id' => self::SEASON,
                'is_complete' => 1,
            ]);
        }
        $conn->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON, 'fee_type' => 'none']);
        $conn->insert('club_coaches', ['user_id' => self::SWIMMING_COACH, 'season_id' => self::SEASON, 'fee_type' => 'none']);
        $conn->insert('club_coaches', ['user_id' => self::OLD_COACH, 'season_id' => self::OLD_SEASON, 'fee_type' => 'none']);

        $conn->insert('email_templates', [
            'id' => self::TEMPLATE, 'slug' => 'rg-test', 'name' => 'RG test',
            'category' => 'group', 'body_html' => '<div>{{body}}</div>', 'is_active' => 1,
        ]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testSeasonMembersAloneMissesACoachWhoIsNotAMember(): void
    {
        $this->assertSame(
            ['rg-swimmer@example.invalid', 'rg-swimcoach@example.invalid'],
            $this->resolve(['season_members']),
        );
    }

    public function testCoachesAreTheSeasonsCoachingStaff(): void
    {
        $this->assertSame(
            ['rg-coach@example.invalid', 'rg-swimcoach@example.invalid'],
            $this->resolve(['coaches']),
        );
    }

    public function testMembersAndCoachesTogetherReachEveryoneOnce(): void
    {
        $this->assertSame(
            ['rg-swimmer@example.invalid', 'rg-swimcoach@example.invalid', 'rg-coach@example.invalid'],
            $this->resolve(['coaches', 'season_members']),
        );
    }

    public function testSeasonMembersNeedASeason(): void
    {
        $this->assertSame([], $this->resolve(['season_members'], null));
    }

    public function testGroupsAreReadFromAListAStringOrAStoredValue(): void
    {
        $this->assertSame(['season_members', 'coaches'], RecipientGroups::normalise(['coaches', 'season_members', 'nope']));
        $this->assertSame(['coaches'], RecipientGroups::normalise('coaches'));
        $this->assertSame(['season_members', 'coaches'], RecipientGroups::normalise('season_members,coaches'));
        $this->assertSame([], RecipientGroups::normalise(''));
        $this->assertSame('Season Members, Coaches', RecipientGroups::describe('season_members,coaches'));
    }

    public function testTheComposeScreenStartsOnMembersAndCoachesOfTheCurrentSeason(): void
    {
        $this->signIn();
        $this->get('/admin/email/campaigns/add');

        $this->assertResponseOk();
        $this->assertResponseRegExp('/<input type="checkbox"[^>]*name="recipient_groups\[\]" value="season_members"[^>]*checked/');
        $this->assertResponseRegExp('/<input type="checkbox"[^>]*name="recipient_groups\[\]" value="coaches"[^>]*checked/');
        $this->assertResponseNotRegExp('/value="club_executives"[^>]*checked/');
    }

    #[WithoutErrorHandler]
    public function testTheCountCoversEveryChosenGroup(): void
    {
        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/recipient-count', [
            'recipient_groups' => ['season_members', 'coaches'],
            'recipient_filter' => ['season_id' => self::SEASON],
        ]);

        $this->assertResponseOk();
        $this->assertSame(['count' => 3, 'optedOut' => 0], json_decode((string)$this->_response->getBody(), true));
    }

    #[WithoutErrorHandler]
    public function testASendToMembersAndCoachesReachesTheCoachAndIsLoggedUnderBoth(): void
    {
        $this->signIn();
        $this->enableCsrfToken();
        $this->post('/admin/email/campaigns/add', [
            'email_template_id' => self::TEMPLATE,
            'recipient_groups'  => ['season_members', 'coaches'],
            'recipient_filter'  => ['season_id' => self::SEASON],
            'subject_override'  => ['en' => 'Club news'],
            'body_content_en'   => '<p>Hello</p>',
        ]);

        $this->assertRedirect('/admin/email/logs');
        $this->assertFlashMessage('Email sent to 3 recipients.');
        $this->assertMailSentWith('rg-coach@example.invalid', 'bcc');

        $log = TableRegistry::getTableLocator()->get('EmailLogs')->find()
            ->where(['email_template_id' => self::TEMPLATE])->firstOrFail();
        $this->assertSame('season_members,coaches', $log->recipient_group);
        $this->assertSame(3, $log->sent_to_count);

        // The log's group filter finds a send that named the group among others.
        $this->get('/admin/email/logs?group=coaches');
        $this->assertResponseOk();
        $this->assertResponseContains('Season Members, Coaches');
    }

    /**
     * @param list<string> $groups
     * @return list<string>
     */
    private function resolve(array $groups, ?int $season = self::SEASON): array
    {
        $people = (new RecipientGroups())->resolve($groups, ['season_id' => $season ?? '']);

        return array_column($people, 'email');
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $users = "'" . implode("','", [self::ADMIN, self::SWIMMER, self::COACH, self::SWIMMING_COACH, self::OLD_COACH]) . "'";
        $conn->execute('DELETE FROM email_logs WHERE email_template_id = ' . self::TEMPLATE);
        $conn->execute('DELETE FROM email_templates WHERE id = ' . self::TEMPLATE);
        $conn->execute("DELETE FROM club_coaches WHERE user_id IN ($users)");
        $conn->execute("DELETE FROM season_memberships WHERE user_id IN ($users)");
        $conn->execute('DELETE FROM seasons WHERE id IN (' . self::SEASON . ',' . self::OLD_SEASON . ')');
        $conn->execute("DELETE FROM users WHERE id IN ($users)");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'full_base_url'");
    }
}
