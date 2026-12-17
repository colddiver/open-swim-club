<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A closed season's figures stay as they are: a row cannot be moved out of it, or be given an owner
 * the lock does not know, or the season be given a later end.
 */
class ClosedBooksTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $this->as(self::EXEC);
    }

    protected function tearDown(): void
    {
        $this->wipeSeasons();
        parent::tearDown();
    }

    #[DataProvider('ledgers')]
    #[WithoutErrorHandler]
    public function testARowIsNotMovedOutOfAClosedSeason(string $controller, string $table, string $type): void
    {
        $id = $this->row($table, $type, self::PAST);
        $this->post("/admin/season/$controller/edit/$id", ['season_id' => self::NOW, 'amount' => '1.00']);
        $this->assertSame(self::PAST . '|100.00', $this->value("SELECT CONCAT(foreign_key, '|', amount) FROM $table WHERE id = $id"));
        $this->assertFlashMessageContains('closed');
    }

    /** An owner the lock has never heard of was no season's, so never closed. */
    #[DataProvider('ledgers')]
    #[WithoutErrorHandler]
    public function testARowBelongsToSomethingTheSiteKnows(string $controller, string $table, string $type): void
    {
        $id = $this->row($table, $type, self::NOW);
        $this->post("/admin/season/$controller/edit/$id", ['model' => 'Nobody', 'foreign_key' => self::NOW, 'amount' => '1.00']);
        $this->assertSame('Seasons|100.00', $this->value("SELECT CONCAT(model, '|', amount) FROM $table WHERE id = $id"));
    }

    #[DataProvider('ledgers')]
    #[WithoutErrorHandler]
    public function testAnOpenSeasonsRowIsEdited(string $controller, string $table, string $type): void
    {
        $id = $this->row($table, $type, self::NOW);
        $this->get("/admin/season/$controller/edit/$id");
        $this->assertResponseOk();
        $this->as(self::EXEC);
        $this->post("/admin/season/$controller/edit/$id", ['season_id' => self::NOW, 'amount' => '42.00']);
        $this->assertSame('42.00', $this->value("SELECT amount FROM $table WHERE id = $id"));
    }

    /** @return array<string, array{string, string, string}> */
    public static function ledgers(): array
    {
        return [
            'expenses' => ['expenses', 'club_expenses', 'club_expense_type_id'],
            'revenues' => ['revenues', 'club_revenues', 'club_revenue_type_id'],
        ];
    }

    #[WithoutErrorHandler]
    public function testMovingTheEndDoesNotReopenTheBooks(): void
    {
        $end = (string)$this->value('SELECT end_date FROM seasons WHERE id = ' . self::PAST);
        $later = ['end_date' => Date::now()->addDays(10)->format('Y-m-d')];

        $this->post('/admin/season/seasons/edit/' . self::PAST, $later);
        $this->assertSame($end, $this->value('SELECT end_date FROM seasons WHERE id = ' . self::PAST));

        // A few days either way leaves them closed, and is only a correction.
        $this->as(self::EXEC);
        $near = Date::parseDate($end, 'yyyy-MM-dd')?->addDays(2)->format('Y-m-d');
        $this->post('/admin/season/seasons/edit/' . self::PAST, ['end_date' => $near]);
        $this->assertSame($near, $this->value('SELECT end_date FROM seasons WHERE id = ' . self::PAST));

        $this->as(self::SUPER);
        $this->post('/admin/season/seasons/edit/' . self::PAST, $later);
        $this->assertSame($later['end_date'], $this->value('SELECT end_date FROM seasons WHERE id = ' . self::PAST));
    }

    private function row(string $table, string $type, int $season): int
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert(str_replace('_id', 's', $type), ['id' => 99401]);
        $c->insert($table, [
            'model' => 'Seasons', 'foreign_key' => (string)$season, $type => 99401, 'amount' => 100,
            'date' => (string)$this->value("SELECT start_date FROM seasons WHERE id = $season"),
        ]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');

        return (int)$this->value("SELECT MAX(id) FROM $table");
    }
}
