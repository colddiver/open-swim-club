<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Controller\UsersController as AppUsersController;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Finding the members who registered and cannot sign in, and sending them a working link.
 *
 * Registration leaves the account inactive until the address is confirmed. The link used to last an
 * hour, and nothing anywhere said who was stuck -- so a member who read their mail the next morning
 * had an account they could not use and no way to ask for another.
 */
class ResendInviteTest extends AppTestCase
{
    // EmailTrait, not a transport of this test's own: it already swaps every transport for its
    // own double, and a second one registered beside it robs whichever mail-asserting test runs
    // next of the messages it was waiting for.
    use EmailTrait;
    use IntegrationTestTrait;

    private const ADMIN = '9b970000-0000-4000-8000-000000000001';
    private const STRANDED = '9b970000-0000-4000-8000-000000000002';
    private const FRESH = '9b970000-0000-4000-8000-000000000003';
    private const ACTIVE = '9b970000-0000-4000-8000-000000000004';
    private const GROUP = 9702;
    private const SEASON = 9703;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        // The resend shares the real per-address allowance with the member-facing one, and that
        // counter lives in a cache which outlives the test. Without this the suite passes once and
        // then starts failing for the most confusing possible reason: the code working correctly.
        Cache::clear('rate_limit');

        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2027-06-30',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);

        $day = 86400;
        $people = [
            // id, role, active, created, who they stand for
            [self::ADMIN, 'admin', 1, date('Y-m-d H:i:s', time() - 30 * $day)],
            [self::STRANDED, 'user', 0, date('Y-m-d H:i:s', time() - 5 * $day)],
            [self::FRESH, 'user', 0, date('Y-m-d H:i:s', time() - 600)],
            [self::ACTIVE, 'user', 1, date('Y-m-d H:i:s', time() - 5 * $day)],
        ];
        foreach ($people as $i => [$id, $role, $active, $created]) {
            $conn->insert('users', [
                'id' => $id,
                'username' => 'invite' . $i,
                'email' => 'invite' . $i . '@example.test',
                'password' => 'x',
                'role' => $role,
                'is_superuser' => 0,
                'active' => $active,
                'group_id' => self::GROUP,
                'first_name' => 'Invite',
                'last_name' => 'Case' . $i,
                'date_of_birth' => '1990-01-01',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => $created,
                'modified' => $created,
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * The warning names the people who are stuck, and leaves alone the one who registered minutes
     * ago and is very likely reading the email right now.
     */
    #[WithoutErrorHandler]
    public function testTheDashboardNamesWhoCannotSignIn(): void
    {
        $this->signInAs(self::ADMIN);

        $this->get('/admin');
        $this->assertResponseOk();
        $this->assertResponseContains('invite1@example.test', 'the stranded account should be named');
        $this->assertResponseNotContains('invite2@example.test', 'someone who registered minutes ago is not stranded');
        $this->assertResponseNotContains('invite3@example.test', 'an account that can sign in is not stranded');
    }

    /**
     * Sending again mints a link that is good for the new, longer window.
     */
    #[WithoutErrorHandler]
    public function testSendingAgainIssuesALinkThatLastsAWeek(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();

        $this->post('/admin/users/resend-invite/' . self::STRANDED);
        $this->assertRedirect();

        $user = TableRegistry::getTableLocator()->get('Users')->get(self::STRANDED);
        $this->assertNotEmpty($user->token, 'a fresh token should have been minted');
        $this->assertNotNull($user->token_expires);
        $this->assertGreaterThan(
            6 * 86400,
            $user->token_expires->getTimestamp() - time(),
            'the confirmation link should outlast a weekend, not an hour',
        );
        $this->assertArrayHasKey('invite_sent_at', (array)$user->additional_data);
    }

    /**
     * An account that can already sign in has nothing to confirm, and is told so rather than
     * being sent a link that would do nothing.
     */
    #[WithoutErrorHandler]
    public function testAnActiveAccountIsNotSentAConfirmation(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();

        $this->post('/admin/users/resend-invite/' . self::ACTIVE);
        $this->assertRedirect();

        $user = TableRegistry::getTableLocator()->get('Users')->get(self::ACTIVE);
        $this->assertEmpty($user->token, 'no token should have been minted for an active account');
    }

    /**
     * The password reset keeps its short window: the two lifetimes were one setting, and telling
     * them apart is the point of the change.
     */
    #[WithoutErrorHandler]
    public function testThePasswordResetWindowIsNotWidenedWithIt(): void
    {
        // The plugin's configuration arrives when an Application bootstraps, which happens during
        // a request and not in setUp(); read either value before one and both are empty.
        $this->signInAs(self::ADMIN);
        $this->get('/admin');

        $this->assertSame(3600, (int)Configure::read('Users.Token.expiration'), 'the reset link stays short');
        $this->assertSame(604800, AppUsersController::registrationTokenLife(), 'confirming an address lasts a week');
    }

    /**
     * A member's two-factor state is on their record whatever it is.
     *
     * The reset button was the only trace of two-factor on this page, and it shows itself only when
     * the site has 2FA on, the viewer is a superuser and the member has enrolled -- so a registrar
     * hunting for "the screen that resets two-factor" found a page that never mentioned it.
     */
    #[WithoutErrorHandler]
    public function testAMembersRecordSaysWhereTheyStandOnTwoFactor(): void
    {
        $this->signInAs(self::ADMIN);

        $this->get('/admin/users/view/' . self::ACTIVE);
        $this->assertResponseOk();
        $this->assertResponseContains('Two-factor', 'the record should say where this member stands');
    }

    /**
     * The warning is on every screen where somebody could act on it.
     *
     * It began on the admin dashboard alone, which is the screen people pass through rather than
     * work in. A stranded account is most likely to be dealt with by whoever is already looking at
     * accounts, or already running a season.
     *
     * @param string $url A screen that should carry it.
     */
    #[DataProvider('screensThatCarryTheWarning')]
    #[WithoutErrorHandler]
    public function testTheWarningIsWhereverSomebodyCouldActOnIt(string $url): void
    {
        $this->signInAs(self::ADMIN);

        $this->get($url);
        $this->assertResponseOk();
        $this->assertResponseContains('cannot sign in', 'the card belongs on ' . $url);
        $this->assertResponseContains('resend-invite', 'and carries the button that fixes it');
        $this->assertResponseContains('invite1@example.test', 'naming who is waiting');
    }

    /**
     * The header's button sits at the edge of the header, not adrift in the middle of it.
     *
     * AdminLTE gives every `.card-header` a clearfix `::after`, which in a flex header is a third
     * flex item -- empty, no width, and still counted. `justify-content-between` shared the free
     * space between three items instead of two and left "All accounts" floating in the middle of
     * the card header, which is the glitch FB-0034 reported. An auto margin on the button is the
     * house pattern for exactly this reason, and this pins it: the classes are what the layout
     * depends on, and nothing else in the rendered page says so.
     *
     * @param string $url A screen that carries the card.
     */
    #[DataProvider('screensThatCarryTheWarning')]
    #[WithoutErrorHandler]
    public function testTheCardsButtonIsPinnedToTheEdgeOfItsHeader(string $url): void
    {
        $this->signInAs(self::ADMIN);

        $this->get($url);
        $this->assertResponseOk();

        $found = preg_match(
            '~<div class="card-header ([^"]+)">\s*<span class="card-title">.*?cannot sign in\s*</span>\s*(<a [^>]+>)~s',
            (string)$this->_getBodyAsString(),
            $header,
        );
        $this->assertSame(1, $found, 'the card header should be on ' . $url . ' to be checked');
        $this->assertStringNotContainsString(
            'justify-content-between',
            $header[1],
            'space-between shares the header with AdminLTE\'s clearfix pseudo-element',
        );
        $this->assertStringContainsString('ms-auto', $header[2], 'the button holds itself at the edge');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function screensThatCarryTheWarning(): array
    {
        return [
            'the admin dashboard' => ['/admin'],
            'the users list' => ['/admin/users'],
            "a season's overview" => ['/admin/season/season-manager/manage/' . self::SEASON],
        ];
    }

    private function signInAs(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = "'" . implode("','", [self::ADMIN, self::STRANDED, self::FRESH, self::ACTIVE]) . "'";
        $conn->execute("DELETE FROM users WHERE id IN ({$ids})");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
