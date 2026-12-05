<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Swim;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Admin → Swim Time Services → Swimmers lists the accounts that can be matched to a service.
 *
 * It listed every account, so the sign-ups that never got past the profile form -- no first name,
 * no last name, mostly bots -- sorted to the top as rows reading only ",", hundreds of them, and
 * were counted in every tab.
 */
class SwimmersIndexTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = 'ffffffff-0000-4000-8000-0000000005a1';
    private const NAMED = 'ffffffff-0000-4000-8000-0000000005a2';
    private const NAMELESS = 'ffffffff-0000-4000-8000-0000000005a3';
    private const HALF_NAMED = 'ffffffff-0000-4000-8000-0000000005a4';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $this->user(self::ADMIN, 'swim-admin', 'Avery', 'Admin', ['role' => 'admin', 'is_superuser' => 1]);
        $this->user(self::NAMED, 'swim-named', 'Wren', 'Swimmer');
        $this->user(self::NAMELESS, 'swim-nameless', null, null, ['active' => 0]);
        $this->user(self::HALF_NAMED, 'swim-half', '', 'Onlysurname');
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAnAccountWithNoNameIsNotListed(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN), 'stepUpAt' => time()]);

        $this->get('/admin/swim/swimmers?filter=all');

        $this->assertResponseOk();
        $listed = array_map(fn($row) => (string)$row['user']->id, (array)$this->viewVariable('rows'));
        $this->assertContains(self::NAMED, $listed);
        $this->assertContains(self::HALF_NAMED, $listed, 'one name is still a person');
        $this->assertNotContains(self::NAMELESS, $listed);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function user(string $id, string $username, ?string $first, ?string $last, array $extra = []): void
    {
        ConnectionManager::get('test')->insert('users', $extra + [
            'id' => $id, 'username' => $username, 'email' => $username . '@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => $first, 'last_name' => $last,
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
        $conn->execute("DELETE FROM users WHERE id LIKE 'ffffffff-0000-4000-8000-0000000005a%'");
    }
}
