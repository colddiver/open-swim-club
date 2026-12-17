<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Service\AdminSetupChecks;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use DOMDocument;
use DOMElement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Whoever leaves the season manager to change something comes back to the tab they left.
 *
 * The screens it opens belong to their own lists, and saving or cancelling went there: an expense edited
 * from a season's books ended on the expense's own page, and an event added from the Events tab asked
 * which season it was for.
 */
class BackToTheSeasonManagerTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ID = 99811;
    private const USER = '9b998110-0000-4000-8000-000000000001';
    private const MANAGER = '/admin/season/season-manager/';

    /** Links that go to a whole list on purpose. */
    private const LISTS = ['/admin/season/seasons', '/admin/users', '/admin/club/practice-groups'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $today = Date::now();
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('seasons', [
            'id' => self::ID,
            'start_date' => $today->subDays(30)->format('Y-m-d'), 'end_date' => $today->addDays(30)->format('Y-m-d'),
        ]);
        $c->insert('users', [
            'id' => self::USER, 'username' => 'back-to-manager', 'email' => 'back-to-manager@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Back', 'last_name' => 'Tester', 'date_of_birth' => '1990-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('club_expense_types', ['id' => self::ID]);
        $c->insert('club_expenses', [
            'id' => self::ID, 'club_expense_type_id' => self::ID, 'model' => 'Seasons', 'foreign_key' => self::ID,
            'amount' => 40, 'date' => $today->format('Y-m-d'),
        ]);
        $c->insert('club_event_types', ['id' => self::ID, 'icon' => 'bi-star']);
        $c->insert('club_events', [
            'id' => self::ID, 'season_id' => self::ID, 'club_event_type_id' => self::ID,
            'date' => $today->addDays(5)->format('Y-m-d'), 'start_time' => '18:00:00', 'end_time' => '20:00:00',
        ]);
        $c->insert('season_practices', [
            'id' => self::ID, 'season_id' => self::ID, 'date' => $today->addDays(3)->format('Y-m-d'),
            'start_time' => '18:00:00', 'end_time' => '19:00:00',
        ]);
        $c->insert('season_membership_packages', [
            'id' => self::ID, 'season_id' => self::ID,
            'available_start_date' => $today->subDays(30)->format('Y-m-d'),
            'available_end_date' => $today->addDays(30)->format('Y-m-d'),
        ]);
        $c->insert('season_memberships', [
            'id' => self::ID, 'season_id' => self::ID, 'user_id' => self::USER,
            'season_membership_package_id' => self::ID,
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::USER)]);
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function tabs(): array
    {
        $tabs = [
            'manage', 'registrations', 'governing-body', 'packages', 'practices', 'meets', 'events', 'roles',
            'awards', 'finances',
        ];

        return array_combine($tabs, array_map(fn(string $tab): array => [$tab], $tabs));
    }

    /** Every link and form that leaves a tab says where to come back to, and the page it opens listens. */
    #[DataProvider('tabs')]
    #[WithoutErrorHandler]
    public function testWhatATabOpensComesBackToIt(string $tab): void
    {
        $here = self::MANAGER . $tab . '/' . self::ID;
        $this->get($here);
        $this->assertResponseOk();
        // What is left to set up is listed above every admin page, and leads to its own screens.
        $lists = [...self::LISTS, ...array_column(AdminSetupChecks::all(true), 'url')];
        $open = [];
        foreach ($this->addresses() as [$tag, $url]) {
            $path = (string)parse_url($url, PHP_URL_PATH);
            $stays = !str_starts_with($path, '/admin/') || str_starts_with($path, self::MANAGER);
            if ($stays || in_array($path, $lists, true)) {
                continue;
            }
            $this->assertStringStartsWith($here, $this->returnOf($url), $tab . ' opens ' . $url);
            // The season's wizard is left by a button: see testCancellingTheSeasonWizardComesBack().
            if ($tag === 'a' && preg_match('~/delete|/edit-wizard/~', $path) !== 1) {
                $open[$path] = $url;
            }
        }

        foreach ($open as $path => $url) {
            $this->get($url);
            $this->assertResponseOk($url);
            $ways = array_filter(
                $this->addresses(),
                fn(array $link): bool => preg_match('/^(Back|Cancel|Cancel Setup|Never mind)$/', $link[2]) === 1,
            );
            $this->assertNotEmpty($ways, $path . ' has a way back');
            foreach ($ways as [, $way, $words]) {
                $this->assertStringStartsWith($here, $way, $words . ' on ' . $path);
            }
        }
    }

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function saves(): array
    {
        $id = self::ID;

        return [
            'an expense' => ['/admin/season/expenses/edit/' . $id, ['amount' => '41.00'], 'finances'],
            'an event' => ['/admin/club/events/edit/' . $id, ['max_participants' => '12'], 'events'],
            'an event removed' => ['/admin/club/events/delete/' . $id, [], 'events'],
            'an event type' => ['/admin/club/event-types/edit/' . $id, ['name' => 'Social'], 'events'],
            'a practice' => ['/admin/season/practices/edit/' . $id, ['start_time' => '18:30'], 'practices'],
            'a new practice group' => ['/admin/club/practice-groups/add', ['name' => 'Back Testers'], 'practices'],
            'a package' => ['/admin/season/membership-packages/edit/' . $id, ['name' => 'Full'], 'packages'],
            'an account' => ['/admin/users/edit/' . self::USER, ['first_name' => 'Backed'], 'manage'],
            'the season' => ['/admin/season/seasons/edit/' . $id, ['name' => 'This one'], 'manage'],
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('saves')]
    #[WithoutErrorHandler]
    public function testSavingComesBackToTheTab(string $address, array $data, string $tab): void
    {
        $here = self::MANAGER . $tab . '/' . self::ID;
        $this->post($address . '?redirect=' . urlencode($here), $data);

        $this->assertRedirectEquals($here);

        $this->cleanup();
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::USER)]);
        $this->enableCsrfToken();
        $this->post($address . '?redirect=' . urlencode('https://elsewhere.example/'), $data);
        if ($this->_response->getStatusCode() !== 404) {
            $this->assertRedirect();
            $this->assertHeaderNotContains('Location', 'elsewhere.example');
        }
    }

    /** @return array<string, array{string}> */
    public static function wizards(): array
    {
        return [
            'practices' => ['/admin/season/seasons/add-practices/' . self::ID],
            'events' => ['/admin/season/seasons/add-events/' . self::ID],
            'a new meet' => ['/admin/meet/meets/wizard'],
        ];
    }

    /** A wizard's steps redirect to each other, so it remembers; and forgets once opened from elsewhere. */
    #[DataProvider('wizards')]
    #[WithoutErrorHandler]
    public function testAWizardRemembersWhereItWasOpenedFrom(string $wizard): void
    {
        $here = self::MANAGER . 'meets/' . self::ID;
        $this->get($wizard . '/1?redirect=' . urlencode($here));
        $this->assertResponseOk();
        $this->assertResponseContains('href="' . $here . '" class="btn btn-outline-secondary');
        $kept = $_SESSION['WizardExit'] ?? [];
        $this->assertSame([$here], array_values($kept));

        $this->session(['WizardExit' => $kept]);
        $this->configRequest(['headers' => ['Referer' => 'http://localhost' . $wizard . '/1']]);
        $this->get($wizard . '/1');
        $this->assertResponseContains('href="' . $here . '" class="btn btn-outline-secondary');

        $this->session(['WizardExit' => $kept]);
        $this->configRequest(['headers' => ['Referer' => 'http://localhost/admin']]);
        $this->get($wizard . '/1');
        $this->assertResponseNotContains('href="' . $here . '" class="btn btn-outline-secondary');
    }

    /** The season's wizard is left by a button, which also drops what was typed. */
    #[WithoutErrorHandler]
    public function testCancellingTheSeasonWizardComesBack(): void
    {
        $here = self::MANAGER . 'finances/' . self::ID;
        $wizard = '/admin/season/seasons/edit-wizard/' . self::ID . '/1';
        $this->get($wizard . '?redirect=' . urlencode($here));
        $this->assertResponseOk();

        $this->session(['WizardExit' => $_SESSION['WizardExit'] ?? []]);
        $this->post($wizard, ['_wizard_action' => 'cancel']);

        $this->assertRedirectEquals($here);
    }

    /** @return array<string, array{string}> */
    public static function addForms(): array
    {
        $forms = [
            '/admin/club/events/add', '/admin/season/practices/add', '/admin/season/expenses/add',
            '/admin/season/revenues/add', '/admin/season/membership-packages/add', '/admin/season/memberships/add',
            '/admin/club/executives/add', '/admin/club/coaches/add', '/admin/club/award-recipients/add',
        ];

        return array_combine($forms, array_map(fn(string $form): array => [$form], $forms));
    }

    /** A form opened for a season has it chosen. */
    #[DataProvider('addForms')]
    #[WithoutErrorHandler]
    public function testAFormOpenedForASeasonHasItChosen(string $form): void
    {
        $this->get($form . '?season_id=' . self::ID);

        $this->assertResponseOk();
        $page = $this->page();
        foreach ($page->getElementsByTagName('select') as $select) {
            if ($select->getAttribute('name') !== 'season_id') {
                continue;
            }
            foreach ($select->getElementsByTagName('option') as $option) {
                if ($option->hasAttribute('selected')) {
                    $this->assertSame((string)self::ID, $option->getAttribute('value'));

                    return;
                }
            }
        }
        $this->fail('No season is chosen on ' . $form);
    }

    /** @return list<array{string, string, string}> Tag, address and words of what is in the page itself. */
    private function addresses(): array
    {
        $found = [];
        $main = $this->page()->getElementsByTagName('main')->item(0);
        $this->assertInstanceOf(DOMElement::class, $main);
        foreach (['a' => 'href', 'form' => 'action'] as $tag => $attribute) {
            foreach ($main->getElementsByTagName($tag) as $node) {
                $found[] = [$tag, $node->getAttribute($attribute), trim($node->textContent)];
            }
        }

        return $found;
    }

    private function page(): DOMDocument
    {
        $page = new DOMDocument();
        $page->loadHTML('<?xml encoding="utf-8"?>' . $this->_response->getBody(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return $page;
    }

    private function returnOf(string $url): string
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

        return (string)($query['redirect'] ?? '');
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $tables = [
            'season_memberships', 'season_membership_packages', 'season_practices', 'club_events',
            'club_event_types', 'club_expenses', 'club_expense_types', 'seasons',
        ];
        foreach ($tables as $table) {
            $c->deleteQuery($table)->where(['id' => self::ID])->execute();
        }
        $groups = $c->selectQuery('foreign_key', 'content_translations')
            ->where(['model' => 'ClubPracticeGroups', 'content' => 'Back Testers'])->execute()->fetchAll('assoc');
        foreach (array_column($groups, 'foreign_key') as $group) {
            $c->deleteQuery('club_practice_groups')->where(['id' => $group])->execute();
            $c->deleteQuery('content_translations')
                ->where(['model' => 'ClubPracticeGroups', 'foreign_key' => $group])->execute();
        }
        $c->deleteQuery('content_translations')->where(['foreign_key' => (string)self::ID])->execute();
        $c->deleteQuery('users')->where(['id' => self::USER])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }
}
