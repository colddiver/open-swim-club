<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The page a member lands on once registered for a season, with the next practices on it.
 *
 * It crashed for every season that had a practice to come (FB-0053). The smoke test leaves out any
 * action with "register" in its name, so this is what opens the page.
 */
class RegistrationCompleteTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ID = 98953;
    private const RETURNING = 98954;
    private const NEWCOMER = 98955;
    private const ANYBODY = 98956;
    private const MEMBER = '9ca53000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('places', [
            'id' => self::ID, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0,
        ]);
        $c->insert('seasons', [
            'id' => self::ID, 'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $c->insert('users', [
            'id' => self::MEMBER, 'username' => 'registered', 'email' => 'registered@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Rhea', 'last_name' => 'Gistered',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('season_memberships', [
            'id' => self::MEMBER, 'user_id' => self::MEMBER, 'season_id' => self::ID,
            'is_complete' => 1, 'is_cancelled' => 0, 'created' => '2026-01-01 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testItShowsWhenTheNextPracticesAre(): void
    {
        ConnectionManager::get('test')->insert('season_practices', [
            'id' => self::ID, 'season_id' => self::ID, 'place_id' => self::ID,
            'date' => date('Y-m-d', strtotime('+3 days')), 'start_time' => '19:10:00', 'end_time' => '20:25:00',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)]);

        $this->get('/seasons/registration-complete/' . self::ID);

        $this->assertResponseOk();
        // Some versions of ICU put a narrow space before "PM".
        $page = str_replace("\u{202F}", ' ', (string)$this->_response->getBody());
        $this->assertStringContainsString('7:10 PM', $page);
        $this->assertStringContainsString('8:25 PM', $page);
    }

    /**
     * The fall is over, and winter is sold twice under one name: with the governing body's fee for a
     * new swimmer, and without it for one who is registered.
     *
     * @param list<int> $offered
     */
    #[WithoutErrorHandler]
    #[DataProvider('registrations')]
    public function testTheNextSessionIsSoldAsNewOrReturning(?bool $registered, array $offered): void
    {
        $this->sessions($registered);

        $this->get('/seasons/registration-complete/' . self::ID);
        $this->assertResponseOk();
        $page = (string)$this->_response->getBody();
        foreach ([self::RETURNING => 'Returning swimmer', self::NEWCOMER => 'New swimmer'] as $id => $label) {
            $shown = in_array($id, $offered, true);
            $this->assertSame($shown, str_contains($page, '/register-session/' . self::ID . '/' . $id), $label);
            $this->assertSame($shown, str_contains($page, $label), $label);
        }
        $this->assertStringContainsString('/register-session/' . self::ID . '/' . self::ANYBODY, $page);

        // The address is anybody's to write, so the one left out is refused too.
        foreach ([self::RETURNING, self::NEWCOMER] as $id) {
            $this->get('/seasons/register-session/' . self::ID . '/' . $id);
            $this->assertRedirectContains(
                in_array($id, $offered, true)
                    ? '/seasons/register/' . self::ID . '/2'
                    : '/seasons/registration-complete/' . self::ID,
            );
        }
    }

    /** Somebody joining now chooses from the same packages in the wizard. */
    #[WithoutErrorHandler]
    #[DataProvider('registrations')]
    public function testTheWizardOffersTheSame(?bool $registered, array $offered): void
    {
        $this->sessions($registered);
        ConnectionManager::get('test')->delete('season_memberships', ['id' => self::MEMBER]);

        $this->get('/seasons/register/' . self::ID . '/2');
        $this->assertResponseOk();
        $page = (string)$this->_response->getBody();
        foreach ([self::RETURNING, self::NEWCOMER, self::ANYBODY] as $id) {
            $shown = $id === self::ANYBODY || in_array($id, $offered, true);
            $this->assertSame($shown, str_contains($page, 'id="pkg-' . $id . '"'), (string)$id);
        }

        foreach (array_diff([self::RETURNING, self::NEWCOMER], $offered) as $id) {
            $this->enableCsrfToken();
            $this->enableSecurityToken();
            $this->post('/seasons/register/' . self::ID . '/2', [
                'season_membership_package_id' => $id, '_wizard_action' => 'next',
            ]);
            $this->assertRedirectContains('/seasons/register/' . self::ID . '/2');
        }
    }

    /**
     * @return array<string, array{0: bool|null, 1: list<int>}> filed with the governing body, and what they are sold
     */
    public static function registrations(): array
    {
        return [
            'registered' => [true, [self::RETURNING]],
            'not registered' => [false, [self::NEWCOMER]],
            'no year to be registered for' => [null, [self::RETURNING, self::NEWCOMER]],
        ];
    }

    private function sessions(?bool $registered): void
    {
        $c = ConnectionManager::get('test');
        if ($registered !== null) {
            $c->insert('club_governing_bodies', ['id' => self::ID]);
            $c->insert('club_governing_body_years', [
                'id' => self::ID, 'club_governing_body_id' => self::ID, 'year_label' => 'This year',
                'start_date' => date('Y-m-d', strtotime('-1 month')), 'end_date' => date('Y-m-d', strtotime('+6 months')),
            ]);
            $c->update('seasons', ['club_governing_body_year_id' => self::ID], ['id' => self::ID]);
        }
        if ($registered) {
            $c->insert('club_governing_body_registrations', [
                'user_id' => self::MEMBER, 'club_governing_body_year_id' => self::ID, 'registered_on' => date('Y-m-d'),
            ]);
        }
        $packages = [
            self::ID => [null, '-1 month', '-1 day'],
            self::RETURNING => [0, '+10 days', '+6 months'],
            self::NEWCOMER => [1, '+10 days', '+6 months'],
            self::ANYBODY => [null, '+10 days', '+6 months'],
        ];
        foreach ($packages as $id => [$new, $from, $to]) {
            $c->insert('season_membership_packages', [
                'id' => $id, 'season_id' => self::ID, 'fee' => 100, 'is_coach_package' => 0, 'is_for_new_swimmers' => $new,
                'available_start_date' => date('Y-m-d', strtotime('-1 month')),
                'available_end_date' => date('Y-m-d', strtotime('+1 month')),
                'validity_start_date' => date('Y-m-d', strtotime($from)), 'validity_end_date' => date('Y-m-d', strtotime($to)),
            ]);
        }
        $c->update('season_memberships', ['season_membership_package_id' => self::ID], ['id' => self::MEMBER]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('club_governing_body_registrations', ['user_id' => self::MEMBER]);
        $c->delete('season_practices', ['season_id' => self::ID]);
        $c->delete('season_memberships', ['season_id' => self::ID]);
        $c->delete('season_membership_packages', ['season_id' => self::ID]);
        $c->delete('users', ['id' => self::MEMBER]);
        $c->delete('seasons', ['id' => self::ID]);
        $c->delete('club_governing_body_years', ['id' => self::ID]);
        $c->delete('club_governing_bodies', ['id' => self::ID]);
        $c->delete('places', ['id' => self::ID]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
