<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Putting one pool against many meets at once.
 *
 * Nearly every meet in this club's data arrived by importing results, and an import carries results
 * and not venues — so eighty-nine of ninety-four meets had no pool against them and nothing ever
 * said so. Meets also repeat: the same invitational at the same pool every year, which is what
 * makes one answer worth applying to a whole search at once.
 */
class MeetPlaceBulkAssignTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9ba00000-0000-4000-8000-000000000001';
    private const GROUP = 9902;
    private const POOL = 9910;
    private const OTHER_POOL = 9911;

    /** meet id => name */
    private const MEETS = [
        9920 => 'Spring Invitational 2024',
        9921 => 'Spring Invitational 2025',
        9922 => 'Provincial Championships',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'meet-admin', 'email' => 'meet-admin@example.test',
            'password' => 'x', 'role' => 'admin', 'is_superuser' => 0, 'active' => 1,
            'group_id' => self::GROUP, 'first_name' => 'Meet', 'last_name' => 'Admin',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        foreach ([self::POOL, self::OTHER_POOL] as $id) {
            $conn->insert('places', ['id' => $id, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);
        }
        foreach (self::MEETS as $id => $name) {
            $conn->insert('meets', [
                'id' => $id, 'is_externally_hosted' => 0, 'has_club_registration' => 0,
                'place_id' => null, 'is_published' => 1, 'age_rule' => 'age_on_dec31',
                'start_datetime' => '2026-03-0' . ($id - 9919) . ' 09:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
            $conn->insert('content_translations', [
                'model' => 'Meets', 'foreign_key' => $id, 'locale' => 'en', 'field' => 'name', 'content' => $name,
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

    /**
     * The gap is announced on the list, not discovered one meet at a time.
     */
    #[WithoutErrorHandler]
    public function testTheMeetsListSaysHowManyHaveNoPool(): void
    {
        $this->get('/admin/meet/meets');
        $this->assertResponseOk();
        $this->assertResponseContains('have no pool against them');
        $this->assertResponseContains('assign-places', 'and offers the screen that fixes it');
    }

    /**
     * Searching by part of the name is the point: the repeats share one.
     */
    #[WithoutErrorHandler]
    public function testASearchNarrowsToTheMeetsThatShareAName(): void
    {
        $this->get('/admin/meet/meets/assign-places?q=Invitational');
        $this->assertResponseOk();
        $this->assertResponseContains('Spring Invitational 2024');
        $this->assertResponseContains('Spring Invitational 2025');
        $this->assertResponseNotContains('Provincial Championships');
    }

    /**
     * One pool, several ticks, one save.
     */
    #[WithoutErrorHandler]
    public function testThePoolIsSetOnEveryTickedMeet(): void
    {
        $this->post('/admin/meet/meets/assign-places', [
            'place_id' => self::POOL,
            'meet_ids' => [9920, 9921],
            'q' => 'Invitational',
        ]);
        $this->assertRedirectContains('assign-places');
        $this->assertFlashMessageContains('set on 2 meets');

        $meets = TableRegistry::getTableLocator()->get('Meets');
        $this->assertSame(self::POOL, (int)$meets->get(9920)->place_id);
        $this->assertSame(self::POOL, (int)$meets->get(9921)->place_id);
        $this->assertNull($meets->get(9922)->place_id, 'a meet nobody ticked is untouched');
    }

    /**
     * Refused rather than half-done, and told which half is missing.
     */
    #[WithoutErrorHandler]
    public function testItRefusesWhenNoPoolWasChosen(): void
    {
        $this->post('/admin/meet/meets/assign-places', ['place_id' => '', 'meet_ids' => [9920]]);
        $this->assertFlashMessageContains('Choose a pool');
        $this->assertNull(TableRegistry::getTableLocator()->get('Meets')->get(9920)->place_id);
    }

    #[WithoutErrorHandler]
    public function testItRefusesWhenNothingIsTicked(): void
    {
        $this->post('/admin/meet/meets/assign-places', ['place_id' => self::POOL, 'meet_ids' => []]);
        $this->assertFlashMessageContains('Tick at least one meet');
    }

    /**
     * A pool id nobody has is not quietly written to the rows.
     */
    #[WithoutErrorHandler]
    public function testAPoolThatDoesNotExistIsRefused(): void
    {
        $this->post('/admin/meet/meets/assign-places', ['place_id' => 424242, 'meet_ids' => [9920]]);
        $this->assertFlashMessageContains('Choose a pool');
        $this->assertNull(TableRegistry::getTableLocator()->get('Meets')->get(9920)->place_id);
    }

    /**
     * By default the screen shows what is wrong; the whole list is one choice away.
     */
    #[WithoutErrorHandler]
    public function testTheDefaultViewIsTheMeetsWithNoPool(): void
    {
        TableRegistry::getTableLocator()->get('Meets')->updateAll(['place_id' => self::OTHER_POOL], ['id' => 9922]);

        $this->get('/admin/meet/meets/assign-places');
        $this->assertResponseNotContains('Provincial Championships');

        $this->get('/admin/meet/meets/assign-places?scope=all');
        $this->assertResponseContains('Provincial Championships');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = implode(',', array_keys(self::MEETS));
        $conn->execute("DELETE FROM content_translations WHERE model = 'Meets' AND foreign_key IN ({$ids})");
        $conn->execute("DELETE FROM meets WHERE id IN ({$ids})");
        $conn->execute('DELETE FROM places WHERE id IN (' . self::POOL . ',' . self::OTHER_POOL . ')');
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
