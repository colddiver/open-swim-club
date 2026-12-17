<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A change somebody will look for in Change History is there, however many rows it reached.
 */
class BulkChangesInHistoryTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const PRACTICE = 99407;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $this->as(self::EXEC);
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->execute('DELETE FROM season_practices_season_memberships WHERE season_practice_id = ' . self::PRACTICE);
        ConnectionManager::get('test')->execute("DELETE FROM email_triggers WHERE event_key LIKE 'history-probe%'");
        $this->wipeSeasons();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testFilingAMemberIsOnTheMembership(): void
    {
        $this->post('/admin/season/season-manager/mark-governing-body-registration/' . self::NOW, ['reg' => [
            self::MEMBER => ['registered' => '1', 'number' => '123'],
        ]]);

        $this->assertSame(['update'], $this->history('season_memberships', self::M_NOW));
    }

    #[WithoutErrorHandler]
    public function testTheGoverningBodyYearASeasonIsGivenIsThere(): void
    {
        ConnectionManager::get('test')->execute('UPDATE seasons SET club_governing_body_year_id = NULL WHERE id = ' . self::NOW);

        $this->get('/admin/season/season-manager/roles/' . self::NOW);

        $this->assertSame(self::GB_YEAR, (int)$this->value('SELECT club_governing_body_year_id FROM seasons WHERE id = ' . self::NOW));
        $this->assertSame(['update'], $this->history('seasons', (string)self::NOW));
    }

    #[WithoutErrorHandler]
    public function testAnAttendanceTakenAwayIsThere(): void
    {
        $this->practice();
        $c = ConnectionManager::get('test');
        $c->insert('season_practices_season_memberships', [
            'season_practice_id' => self::PRACTICE, 'season_membership_id' => self::M_NOW,
        ]);
        $id = (string)$this->value('SELECT id FROM season_practices_season_memberships WHERE season_practice_id = ' . self::PRACTICE);

        $this->post('/season-practices/remove-attendee/' . self::PRACTICE, ['type' => 'member', 'record_id' => $id]);

        $this->assertResponseOk();
        $this->assertNull($this->value("SELECT id FROM season_practices_season_memberships WHERE id = $id"));
        $this->assertSame(['delete'], $this->history('season_practices_season_memberships', $id));
    }

    /** What a coach was to be paid for goes when the practice is cancelled. */
    #[WithoutErrorHandler]
    public function testTheCoachTakenOffACancelledPracticeIsThere(): void
    {
        $this->practice();
        ConnectionManager::get('test')->insert('club_coaches_season_practices', [
            'club_coach_id' => 99401, 'season_practice_id' => self::PRACTICE, 'is_paid' => 0,
        ]);
        $id = (string)$this->value('SELECT id FROM club_coaches_season_practices WHERE season_practice_id = ' . self::PRACTICE);

        $this->post('/admin/season/practices/edit/' . self::PRACTICE, ['is_cancelled' => '1']);

        $this->assertNull($this->value("SELECT id FROM club_coaches_season_practices WHERE id = $id"));
        $this->assertSame(['delete'], $this->history('club_coaches_season_practices', $id));
    }

    #[WithoutErrorHandler]
    public function testEveryEmailTriggerSwitchedOffIsThere(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('email_triggers', ['event_key' => 'history-probe-on', 'is_active' => 1]);
        $c->insert('email_triggers', ['event_key' => 'history-probe-off', 'is_active' => 0]);
        $id = fn(string $key): string => (string)$this->value("SELECT id FROM email_triggers WHERE event_key = 'history-probe-$key'");
        $others = array_column($c->execute("SELECT id FROM email_triggers WHERE is_active = 1 AND event_key NOT LIKE 'history-%'")->fetchAll(), 0);

        $this->as(self::SUPER);
        $this->post('/admin/email/triggers/toggle-all', ['active' => '0']);

        $this->assertSame(0, (int)$this->value('SELECT COUNT(*) FROM email_triggers WHERE is_active = 1'));
        $this->assertSame(['update'], $this->history('email_triggers', $id('on')));
        $this->assertSame([], $this->history('email_triggers', $id('off')), 'it was off already');
        if ($others !== []) {
            $c->execute('UPDATE email_triggers SET is_active = 1 WHERE id IN (' . implode(',', $others) . ')');
        }
    }

    private function practice(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::NOW, 'date' => Date::now()->format('Y-m-d'),
            'start_time' => '00:00:00', 'end_time' => '23:59:00', 'is_cancelled' => 0,
        ]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }

    /** @return list<string> */
    private function history(string $source, string $key): array
    {
        return array_column(ConnectionManager::get('test')->execute(
            "SELECT type FROM audit_logs WHERE source = '$source' AND primary_key = '$key' AND user_id LIKE '9cb95400-%' ORDER BY id",
        )->fetchAll(), 0);
    }
}
