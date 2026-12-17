<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The season manager's Roles and Awards tabs.
 *
 * Coaches and executives had a tab each and committees lived under Club in the side menu, where
 * nobody running a season found them -- so people helping with social events were entered as
 * executives, the one role that opens the administration panel. The Roles tab puts the three side
 * by side under a statement of what each grants; the Awards tab does the same for awards.
 *
 * The committee and award forms under /admin/club also posted `committee_id` and `award_id` long
 * after the columns were renamed, so adding a member, an objective or a recipient always failed.
 * The tabs send people back to those forms, so they are tested here too.
 */
class SeasonRolesTabTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9571;
    private const OTHER_SEASON = 9572;
    private const COMMITTEE = 9571;
    private const AWARD = 9571;
    private const EXEC_ROLE = 9571;

    private const ADMIN = '9b571000-0000-4000-8000-000000000001';
    private const SOCIAL = '9b571000-0000-4000-8000-000000000002';
    private const TREASURER = '9b571000-0000-4000-8000-000000000003';
    private const LAST_YEAR = '9b571000-0000-4000-8000-000000000004';

    private const ROLES = '/admin/season/season-manager/roles/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $today = Date::now();

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => $today->subDays(30)->format('Y-m-d'),
            'end_date' => $today->addDays(30)->format('Y-m-d'),
        ]);
        $conn->insert('seasons', [
            'id' => self::OTHER_SEASON,
            'start_date' => $today->subDays(400)->format('Y-m-d'),
            'end_date' => $today->subDays(330)->format('Y-m-d'),
        ]);

        foreach (
            [
                self::ADMIN => ['Roles', 'Admin', 1],
                self::SOCIAL => ['Sally', 'Social', 0],
                self::TREASURER => ['Terry', 'Treasurer', 0],
                self::LAST_YEAR => ['Lars', 'Lastyear', 0],
            ] as $id => [$first, $last, $superuser]
        ) {
            $conn->insert('users', [
                'id' => $id, 'username' => strtolower($first . '-' . $last),
                'email' => strtolower($first) . '@example.test', 'password' => 'x', 'role' => 'user',
                'is_superuser' => $superuser, 'active' => 1,
                'first_name' => $first, 'last_name' => $last,
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        // Names are translated, so they live in content_translations and nowhere else.
        $conn->insert('club_committees', ['id' => self::COMMITTEE]);
        $this->translate('ClubCommittees', self::COMMITTEE, 'name', 'Social Committee');
        $conn->insert('club_awards', ['id' => self::AWARD]);
        $this->translate('ClubAwards', self::AWARD, 'name', 'Volunteer of the Year');
        $conn->insert('club_executive_roles', ['id' => self::EXEC_ROLE]);
        $this->translate('ClubExecutiveRoles', self::EXEC_ROLE, 'name', 'Treasurer');

        $conn->insert('club_executives', [
            'season_id' => self::SEASON, 'user_id' => self::TREASURER, 'club_executive_role_id' => self::EXEC_ROLE,
        ]);

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheRolesTabSaysWhatEachRoleGrants(): void
    {
        $this->member(self::SOCIAL, self::SEASON, chair: true);
        $conn = ConnectionManager::get('test');
        $conn->insert('club_committee_objectives', [
            'id' => 9571, 'club_committee_id' => self::COMMITTEE, 'season_id' => self::SEASON,
        ]);
        $this->translate('ClubCommitteeObjectives', 9571, 'title', 'Hold a year-end party');

        $this->get(self::ROLES . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseContains('What each role gives on the website');
        $this->assertResponseContains('No site permissions and no automatic emails.');
        $this->assertResponseContains('The whole administration panel:');
        foreach (['coaches', 'executives', 'committees'] as $section) {
            $this->assertResponseContains('id="' . $section . '"');
        }
        $this->assertResponseContains('Terry Treasurer', 'the executive is listed');
        $this->assertResponseContains('Social Committee');
        $this->assertResponseContains('Sally Social', 'the committee member is listed');
        $this->assertResponseContains('Hold a year-end party', 'the objective is listed under its committee');
    }

    #[WithoutErrorHandler]
    public function testAMemberFromAnotherSeasonIsNotShown(): void
    {
        $this->member(self::LAST_YEAR, self::OTHER_SEASON);

        $this->get(self::ROLES . self::SEASON);

        $this->assertResponseOk();
        // By address: every user's name is on the page anyway, in the picker's option list.
        $this->assertResponseNotContains('lars@example.test');
        $this->assertResponseContains('Nobody on this committee this season.');
    }

    #[WithoutErrorHandler]
    public function testTheOldTabsLandOnTheirSection(): void
    {
        $this->get('/admin/season/season-manager/coaches/' . self::SEASON);
        $this->assertRedirectContains(self::ROLES . self::SEASON . '#coaches');

        $this->get('/admin/season/season-manager/executives/' . self::SEASON);
        $this->assertRedirectContains(self::ROLES . self::SEASON . '#executives');
    }

    #[WithoutErrorHandler]
    public function testACommitteeMemberIsFiledAgainstTheSeasonInTheUrl(): void
    {
        $this->enableCsrfToken();
        $this->post('/admin/season/season-manager/add-committee-member/' . self::SEASON, [
            'club_committee_id' => self::COMMITTEE,
            'user_id' => self::SOCIAL,
            'is_chair' => '1',
            // Not a field this form has; the URL decides.
            'season_id' => self::OTHER_SEASON,
        ]);

        $this->assertRedirectContains(self::ROLES . self::SEASON . '#committees');
        $row = $this->memberRow(self::SOCIAL);
        $this->assertNotNull($row, 'the member was saved');
        $this->assertSame(self::SEASON, (int)$row['season_id']);
        $this->assertSame(1, (int)$row['is_chair']);
    }

    #[WithoutErrorHandler]
    public function testACommitteeMemberCannotBeRemovedThroughAnotherSeason(): void
    {
        $id = $this->member(self::LAST_YEAR, self::OTHER_SEASON);

        $this->enableCsrfToken();
        $this->post('/admin/season/season-manager/delete-committee-member/' . self::SEASON . '/' . $id);

        $this->assertResponseCode(404);
        $this->assertNotNull($this->memberRow(self::LAST_YEAR), 'still there');
    }

    #[WithoutErrorHandler]
    public function testTheAwardsTabListsThisSeasonsRecipientsOnly(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('club_award_recipients', [
            'season_id' => self::SEASON, 'user_id' => self::SOCIAL, 'club_award_id' => self::AWARD,
        ]);
        $conn->insert('club_award_recipients', [
            'season_id' => self::OTHER_SEASON, 'user_id' => self::LAST_YEAR, 'club_award_id' => self::AWARD,
        ]);

        $this->get('/admin/season/season-manager/awards/' . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseContains('Volunteer of the Year');
        $this->assertResponseContains('Sally Social');
        $this->assertResponseNotContains('Lars Lastyear');
    }

    #[WithoutErrorHandler]
    public function testTheSideMenuNoLongerListsCommitteesOrAwards(): void
    {
        $this->get(self::ROLES . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseNotContains('href="/admin/club/committee-members"');
        $this->assertResponseNotContains('href="/admin/club/award-recipients"');
    }

    /**
     * The form posted `committee_id` for a column called `club_committee_id`, the entity dropped
     * the unknown field, and validation refused the row. Every attempt ended in "could not be saved".
     */
    #[WithoutErrorHandler]
    public function testTheCommitteeMemberFormSavesAndReturnsToTheTab(): void
    {
        $back = self::ROLES . self::SEASON . '#committees';

        $this->enableCsrfToken();
        $this->post('/admin/club/committee-members/add?' . http_build_query(['redirect' => $back]), [
            'club_committee_id' => self::COMMITTEE,
            'season_id' => self::SEASON,
            'user_id' => self::SOCIAL,
        ]);

        $this->assertRedirectContains($back);
        $this->assertNotNull($this->memberRow(self::SOCIAL));
    }

    #[WithoutErrorHandler]
    public function testTheAwardRecipientFormSaves(): void
    {
        $this->enableCsrfToken();
        $this->post('/admin/club/award-recipients/add', [
            'club_award_id' => self::AWARD,
            'season_id' => self::SEASON,
            'user_id' => self::SOCIAL,
        ]);

        $this->assertRedirectContains('/admin/club/award-recipients');
        $count = ConnectionManager::get('test')
            ->execute('SELECT COUNT(*) FROM club_award_recipients WHERE user_id = ?', [self::SOCIAL])
            ->fetchColumn(0);
        $this->assertSame(1, (int)$count);
    }

    #[WithoutErrorHandler]
    public function testABackThatLeavesTheSiteIsIgnored(): void
    {
        $this->enableCsrfToken();
        $this->post('/admin/club/committee-members/add?' . http_build_query(['redirect' => 'https://elsewhere.example/']), [
            'club_committee_id' => self::COMMITTEE,
            'season_id' => self::SEASON,
            'user_id' => self::SOCIAL,
        ]);

        $this->assertRedirectContains('/admin/club/committee-members');
        $this->assertHeaderNotContains('Location', 'elsewhere.example');
    }

    #[WithoutErrorHandler]
    public function testAnObjectiveOpenedFromTheTabArrivesWithCommitteeAndSeasonChosen(): void
    {
        $this->get('/admin/club/committee-objectives/add?' . http_build_query([
            'club_committee_id' => self::COMMITTEE,
            'season_id' => self::SEASON,
            'redirect' => self::ROLES . self::SEASON . '#committees',
        ]));

        $this->assertResponseOk();
        $this->assertResponseContains('<option value="' . self::COMMITTEE . '" selected="selected">');
        $this->assertResponseContains('<option value="' . self::SEASON . '" selected="selected">');
    }

    /**
     * The committee page is the long view the Roles tab is not: every season, newest first.
     *
     * It used to read `committee_members` for an association called ClubCommitteeMembers, and a
     * `user_name` nothing ever set, so it listed nobody at all.
     */
    #[WithoutErrorHandler]
    public function testTheCommitteePageShowsItsHistoryNewestFirst(): void
    {
        $this->member(self::SOCIAL, self::SEASON, chair: true);
        $this->member(self::LAST_YEAR, self::OTHER_SEASON);
        ConnectionManager::get('test')->insert('club_committee_objectives', [
            'id' => 9571, 'club_committee_id' => self::COMMITTEE, 'season_id' => self::OTHER_SEASON,
        ]);
        $this->translate('ClubCommitteeObjectives', 9571, 'title', 'Hold a year-end party');

        $this->get('/admin/club/committees/view/' . self::COMMITTEE);

        $this->assertResponseOk();
        $this->assertResponseContains('Social Committee');
        $this->assertResponseContains('Sally Social');
        $this->assertResponseContains('Lars Lastyear');
        $this->assertResponseContains('Chair');
        $this->assertResponseContains('Hold a year-end party');
        // The seasons have no names in this fixture, so each heading falls back to its id.
        $body = (string)$this->_response->getBody();
        $this->assertLessThan(
            strpos($body, 'Season ' . self::OTHER_SEASON),
            strpos($body, 'Season ' . self::SEASON),
            'the current season comes before last year',
        );
        $this->assertResponseContains(self::ROLES . self::OTHER_SEASON . '#committees');
    }

    /** It read `award_recipients` for ClubAwardRecipients and never showed a single recipient. */
    #[WithoutErrorHandler]
    public function testTheAwardPageListsEveryRecipientNewestFirst(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('club_award_recipients', [
            'season_id' => self::OTHER_SEASON, 'user_id' => self::LAST_YEAR, 'club_award_id' => self::AWARD,
        ]);
        $conn->insert('club_award_recipients', [
            'season_id' => self::SEASON, 'user_id' => self::SOCIAL, 'club_award_id' => self::AWARD,
        ]);

        $this->get('/admin/club/awards/view/' . self::AWARD);

        $this->assertResponseOk();
        $this->assertResponseContains('Volunteer of the Year');
        $body = (string)$this->_response->getBody();
        $this->assertNotFalse(strpos($body, 'Lars Lastyear'));
        $this->assertLessThan(strpos($body, 'Lars Lastyear'), strpos($body, 'Sally Social'), 'newest season first');
        $this->assertResponseContains('/admin/season/season-manager/awards/' . self::SEASON);
    }

    /**
     * The award, committee and objective editors are rich text, printed unescaped, and were missing
     * from the sanitiser's list -- so an executive could store a script that ran for whoever opened
     * the page next, a superuser included.
     */
    public function testAnAwardMessageIsSanitisedOnSave(): void
    {
        $translations = TableRegistry::getTableLocator()->get('ContentTranslations');
        $translations->saveOrFail($translations->newEntity([
            'locale' => 'en', 'model' => 'ClubAwardRecipients', 'foreign_key' => 9571,
            'field' => 'message', 'content' => '<p>Well done</p><script>alert(1)</script>',
        ]));

        $stored = (string)ConnectionManager::get('test')
            ->execute(
                "SELECT content FROM content_translations WHERE model = 'ClubAwardRecipients' AND foreign_key = 9571",
            )
            ->fetchColumn(0);
        $this->assertStringContainsString('Well done', $stored);
        $this->assertStringNotContainsString('<script', $stored);
    }

    private function member(string $userId, int $seasonId, bool $chair = false): int
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('club_committee_members', [
            'season_id' => $seasonId, 'club_committee_id' => self::COMMITTEE,
            'user_id' => $userId, 'is_chair' => $chair ? 1 : 0,
        ]);

        return (int)$this->memberRow($userId)['id'];
    }

    /** @return array<string, mixed>|null */
    private function memberRow(string $userId): ?array
    {
        $row = ConnectionManager::get('test')
            ->execute('SELECT * FROM club_committee_members WHERE user_id = ?', [$userId])
            ->fetch('assoc');

        return $row ?: null;
    }

    private function translate(string $model, int $id, string $field, string $content): void
    {
        ConnectionManager::get('test')->insert('content_translations', [
            'locale' => 'en', 'model' => $model, 'foreign_key' => $id, 'field' => $field, 'content' => $content,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $users = "'" . implode("','", [self::ADMIN, self::SOCIAL, self::TREASURER, self::LAST_YEAR]) . "'";
        $seasons = self::SEASON . ',' . self::OTHER_SEASON;
        $conn->execute('DELETE FROM club_award_recipients WHERE season_id IN (' . $seasons . ')');
        $conn->execute('DELETE FROM club_committee_members WHERE season_id IN (' . $seasons . ')');
        $conn->execute('DELETE FROM club_committee_objectives WHERE season_id IN (' . $seasons . ')');
        $conn->execute('DELETE FROM club_executives WHERE season_id IN (' . $seasons . ')');
        $conn->execute('DELETE FROM club_committees WHERE id = ' . self::COMMITTEE);
        $conn->execute('DELETE FROM club_awards WHERE id = ' . self::AWARD);
        $conn->execute('DELETE FROM club_executive_roles WHERE id = ' . self::EXEC_ROLE);
        $conn->execute(
            "DELETE FROM content_translations WHERE (model = 'ClubCommittees' AND foreign_key = " . self::COMMITTEE
            . ") OR (model = 'ClubAwards' AND foreign_key = " . self::AWARD
            . ") OR (model = 'ClubExecutiveRoles' AND foreign_key = " . self::EXEC_ROLE
            . ") OR (model IN ('ClubCommitteeObjectives', 'ClubAwardRecipients') AND foreign_key = 9571)",
        );
        $conn->execute('DELETE FROM users WHERE id IN (' . $users . ')');
        $conn->execute('DELETE FROM seasons WHERE id IN (' . $seasons . ')');
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
