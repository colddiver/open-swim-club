<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Club;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Controller\Admin\Season\SeasonChecksFixtureTrait;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The governing body's fees, the events somebody can be put on, and what a member's own pages say.
 */
class ClubScreenChecksTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const FEES = '/admin/club/governing-body-years/save-fees/' . self::GB_YEAR;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $this->as(self::EXEC);
    }

    protected function tearDown(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('DELETE FROM club_events WHERE season_id BETWEEN 99401 AND 99499');
        $this->wipeSeasons();
        parent::tearDown();
    }

    /** "12,50" was stored as 12.00 and a typo as 0.00, both reported saved. */
    #[WithoutErrorHandler]
    public function testAFeeThatIsNotAnAmountSavesNoneOfThem(): void
    {
        $c = ConnectionManager::get('test');
        foreach ([99401, 99402] as $id) {
            $c->insert('club_fee_types', ['id' => $id, 'code' => 'sc-' . $id, 'applies_to' => 'swimmer']);
        }
        $fees = fn(): string => (string)$this->value(
            'SELECT GROUP_CONCAT(amount ORDER BY club_fee_type_id) FROM club_fee_schedules '
            . 'WHERE club_governing_body_year_id = '
            . self::GB_YEAR,
        );

        $this->post(self::FEES, ['fee' => [99401 => ['amount' => '10.00'], 99402 => ['amount' => '12,50']]]);
        $this->assertSame('', $fees());
        $this->assertFlashElement('flash/error');

        $this->as(self::EXEC);
        $this->post(self::FEES, ['fee' => [99401 => ['amount' => '10.00'], 99402 => ['amount' => '12.50']]]);
        $this->assertSame('10.00,12.50', $fees());

        // Who set it first stays on record.
        $this->as(self::SUPER);
        $this->post(self::FEES, ['fee' => [99401 => ['amount' => '11.00'], 99402 => ['amount' => '']]]);
        $this->assertSame('11.00', $fees());
        $this->assertSame(self::EXEC . '|' . self::SUPER, $this->value(
            "SELECT CONCAT(created_by, '|', modified_by) FROM club_fee_schedules WHERE club_fee_type_id = 99401",
        ));
    }

    #[WithoutErrorHandler]
    public function testEveryEventIsOfferedWithItsDay(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        for ($i = 0; $i <= 200; $i++) {
            $c->insert('club_events', [
                'id' => 98001 + $i, 'season_id' => self::NOW, 'date' => '2026-03-04',
                'start_time' => '18:00:00', 'end_time' => '19:00:00', 'club_event_type_id' => 1,
            ]);
        }
        $c->execute('SET FOREIGN_KEY_CHECKS=1');

        $this->get('/admin/club/event-participants/add');

        $this->assertResponseOk();
        $this->assertResponseContains('<option value="98001"');
        $this->assertResponseContains('<option value="98201"');
        $this->assertResponseContains('Mar 4, 2026');
    }

    /** The page the profile replaced read a table that has another name, and linked to nothing. */
    #[WithoutErrorHandler]
    public function testTheOldAccountPageIsTheProfile(): void
    {
        $this->as(self::SUPER);
        $this->get('/users/view');
        $this->assertRedirectContains('/profile');
        $this->as(self::SUPER);
        $this->get('/admin/users/view/' . self::MEMBER);
        $this->assertResponseOk();
    }

    /** `role` has not said so since the flag took over, so a superuser got a 404. */
    #[WithoutErrorHandler]
    public function testASuperuserSeesASeasonTheyAreNotIn(): void
    {
        $this->as(self::SUPER);
        $this->get('/seasons/view/' . self::NOW);
        $this->assertResponseOk();
    }
}
