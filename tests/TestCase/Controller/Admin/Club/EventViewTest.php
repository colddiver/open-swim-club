<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Club;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * The admin page of a club event, and its flags.
 *
 * The page read properties no entity has (`event_participants`, `committee`, `requiresTravel`), so
 * the participants, the committee and the travel flag never showed. The forms posted
 * `requiresTravel`, a field with no column, so the flag was never saved; and their flags were raw
 * checkboxes, so unticking one on edit posted nothing and left it set.
 */
class EventViewTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 97311;
    private const TYPE = 97312;
    private const EVENT = 97313;
    private const COMMITTEE = 97314;

    private const ADMIN = '9b973100-0000-4000-8000-000000000001';
    private const DRIVER = '9b973100-0000-4000-8000-000000000002';
    private const RIDER = '9b973100-0000-4000-8000-000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        foreach ([self::ADMIN => ['Ada', 'Admin'], self::DRIVER => ['Dee', 'Zephyr'], self::RIDER => ['Rae', 'Abbott']] as $id => [$first, $last]) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'ev-' . strtolower($last), 'email' => 'ev-' . strtolower($last) . '@example.invalid',
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0,
                'active' => 1, 'first_name' => $first, 'last_name' => $last,
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $conn->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => 'http://localhost']);
        $conn->insert('seasons', ['id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2027-08-31']);
        $conn->insert('club_event_types', ['id' => self::TYPE, 'icon' => 'bi-balloon']);
        $conn->insert('club_committees', ['id' => self::COMMITTEE]);
        $conn->insert('club_events', [
            'id' => self::EVENT, 'season_id' => self::SEASON, 'club_event_type_id' => self::TYPE,
            'club_committee_id' => self::COMMITTEE, 'requires_travel' => 1, 'is_tentative' => 1,
            'date' => '2027-02-13', 'start_time' => '14:00:00', 'end_time' => '17:00:00',
        ]);
        foreach ([['ClubEvents', self::EVENT, 'Winter social'], ['ClubCommittees', self::COMMITTEE, 'Social Committee']] as [$model, $id, $name]) {
            $conn->insert('content_translations', [
                'locale' => 'en', 'model' => $model, 'foreign_key' => $id, 'field' => 'name', 'content' => $name,
            ]);
        }
        foreach ([self::DRIVER => [0, 1], self::RIDER => [1, 0]] as $user => [$needs, $provides]) {
            $conn->insert('club_event_participants', [
                'user_id' => $user, 'club_event_id' => self::EVENT,
                'is_needing_transportation' => $needs, 'is_providing_transportation' => $provides,
            ]);
        }
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testThePageShowsParticipantsByNameTheCommitteeAndTheTravelFlag(): void
    {
        $this->get('/admin/club/events/view/' . self::EVENT);

        $this->assertResponseOk();
        $this->assertResponseContains('Participants (2)');
        $this->assertResponseRegExp('/Rae Abbott.*Dee Zephyr/s');
        $this->assertResponseNotContains(self::DRIVER);
        $this->assertResponseContains('Social Committee');
        $this->assertResponseRegExp('/Requires Travel<\/dt>\s*<dd[^>]*><span class="badge text-bg-warning">Yes/');
    }

    public function testTheFlagsCanBeSetAndCleared(): void
    {
        $this->get('/admin/club/events/edit/' . self::EVENT);
        $this->assertResponseOk();
        foreach (['requires_travel', 'is_tentative', 'is_submitted', 'is_approved'] as $flag) {
            $this->assertResponseRegExp('/type="hidden" name="' . $flag . '"\s+value="0"/', $flag . ' posts 0 when unticked');
        }
        $this->assertResponseRegExp('/name="requires_travel" value="1"[^>]*checked/', 'the stored flag is shown');

        $table = TableRegistry::getTableLocator()->get('ClubEvents');
        $event = $table->patchEntity($table->get(self::EVENT), ['requires_travel' => '0', 'is_tentative' => '0']);
        $table->saveOrFail($event);

        $saved = $table->get(self::EVENT);
        $this->assertFalse($saved->requires_travel);
        $this->assertFalse($saved->is_tentative);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->deleteQuery('club_event_participants')->where(['club_event_id' => self::EVENT])->execute();
        $conn->deleteQuery('content_translations')->where(['OR' => [
            ['model' => 'ClubEvents', 'foreign_key' => self::EVENT],
            ['model' => 'ClubCommittees', 'foreign_key' => self::COMMITTEE],
        ]])->execute();
        $conn->deleteQuery('club_events')->where(['id' => self::EVENT])->execute();
        $conn->deleteQuery('club_committees')->where(['id' => self::COMMITTEE])->execute();
        $conn->deleteQuery('club_event_types')->where(['id' => self::TYPE])->execute();
        $conn->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $conn->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::DRIVER, self::RIDER]])->execute();
        $conn->deleteQuery('site_settings')->where(['setting_key' => 'full_base_url'])->execute();
    }
}
