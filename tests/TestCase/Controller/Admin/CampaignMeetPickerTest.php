<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Inspector\LongListInspector;

/**
 * The meet a group email goes to is searched for, not scrolled for (FB-0045).
 *
 * Every meet the club has ever held was an option in one dropdown, 95 of them by the time it was
 * reported, and it grows each season. The picker is the one the admin screens use for people; the
 * date in each label tells this year's meet from last year's of the same name.
 */
class CampaignMeetPickerTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b961000-0000-4000-8000-000000000001';
    private const FIRST_MEET = 96100;
    private const MEETS = 60;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        // Any setting at all, or every page sends a first install to the setup wizard.
        $conn->insert('site_settings', ['setting_key' => 'fb_meet_picker', 'setting_value' => '1']);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'fb-meet-admin', 'email' => 'fb-meet-admin@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Meet', 'last_name' => 'Admin',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        // Ids rise as the dates fall, so the newest meet has the lowest id.
        for ($i = 0; $i < self::MEETS; $i++) {
            $id = self::FIRST_MEET + $i;
            $conn->insert('meets', [
                'id' => $id, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'is_published' => 1,
                'age_rule' => 'age_on_dec31',
                'start_datetime' => date('Y-m-d 09:00:00', strtotime('2026-09-01 -' . ($i * 7) . ' days')),
            ]);
            $conn->insert('content_translations', [
                'locale' => 'en', 'model' => 'Meets', 'foreign_key' => $id,
                'field' => 'name', 'content' => 'FB Picker Meet ' . $i,
            ]);
        }
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testTheMeetIsASearchNotADropdown(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->get('/admin/email/campaigns/add');

        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        $this->assertStringNotContainsString('<select name="recipient_filter[meet_id]"', $body);
        $this->assertResponseContains('name="recipient_filter[meet_id]" class="user-ac-hidden"');
        $this->assertResponseContains('FB Picker Meet 0 — Sep 1, 2026');

        $newest = strpos($body, '"id":"' . self::FIRST_MEET . '"');
        $oldest = strpos($body, '"id":"' . (self::FIRST_MEET + self::MEETS - 1) . '"');
        $this->assertNotFalse($newest);
        $this->assertNotFalse($oldest);
        $this->assertLessThan($oldest, $newest, 'The newest meet comes first, as the dropdown had it.');

        // What the Feedback plugin reads off the served page: 60 meets, and no list long enough to report.
        $this->assertSame([], array_values(array_filter(
            LongListInspector::lists($body),
            fn(array $l): bool => $l['count'] > LongListInspector::DEFAULT_THRESHOLD,
        )));
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $last = self::FIRST_MEET + self::MEETS - 1;
        $conn->execute("DELETE FROM content_translations WHERE model = 'Meets' AND foreign_key BETWEEN "
            . self::FIRST_MEET . ' AND ' . $last);
        $conn->execute('DELETE FROM meets WHERE id BETWEEN ' . self::FIRST_MEET . ' AND ' . $last);
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'fb_meet_picker'");
    }
}
