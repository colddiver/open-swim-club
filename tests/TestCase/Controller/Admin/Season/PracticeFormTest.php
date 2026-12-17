<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A practice is changed in the form it was added in: who it is for could be chosen when adding one,
 * and neither seen nor changed afterwards.
 */
class PracticeFormTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const PRACTICE = 99702;
    private const JUNIORS = 99702;
    private const MASTERS = 99703;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        foreach ([self::JUNIORS => 'Juniors 99702', self::MASTERS => 'Masters 99703'] as $id => $name) {
            $c->insert('club_practice_groups', ['id' => $id]);
            $c->insert('content_translations', [
                'model' => 'ClubPracticeGroups', 'foreign_key' => $id, 'field' => 'name', 'locale' => 'en', 'content' => $name,
            ]);
        }
        $c->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::NOW, 'date' => Date::now()->addDays(3)->format('Y-m-d'),
            'start_time' => '18:00:00', 'end_time' => '19:00:00', 'place_id' => 99702, 'place_type_id' => 1,
            'is_cancelled' => 0,
        ]);
        $c->insert('club_practice_groups_season_practices', [
            'club_practice_group_id' => self::JUNIORS, 'season_practice_id' => self::PRACTICE,
        ]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        $this->as(self::SUPER);
        $this->enableSecurityToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        $this->wipeSeasons();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testChangingAPracticeShowsWhoItIsFor(): void
    {
        $this->get('/admin/season/practices/edit/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseContains('Masters 99703');
        $this->assertResponseRegExp('/value="' . self::JUNIORS . '"[^>]*checked/');
        $this->assertResponseNotRegExp('/value="' . self::MASTERS . '"[^>]*checked/');
    }

    #[WithoutErrorHandler]
    public function testWhoAPracticeIsForCanBeChanged(): void
    {
        $this->post('/admin/season/practices/edit/' . self::PRACTICE, [
            'club_practice_groups' => ['_ids' => [(string)self::MASTERS]],
        ]);

        $this->assertRedirect();
        $this->assertSame((string)self::MASTERS, (string)$this->value(
            'SELECT GROUP_CONCAT(club_practice_group_id) FROM club_practice_groups_season_practices'
            . ' WHERE season_practice_id = ' . self::PRACTICE,
        ));
    }

    /** A form that does not carry the groups leaves them. */
    #[WithoutErrorHandler]
    public function testWhatIsNotPostedStays(): void
    {
        $this->post('/admin/season/practices/edit/' . self::PRACTICE, ['start_time' => '18:30']);

        $this->assertRedirect();
        $this->assertSame((string)self::JUNIORS, (string)$this->value(
            'SELECT GROUP_CONCAT(club_practice_group_id) FROM club_practice_groups_season_practices'
            . ' WHERE season_practice_id = ' . self::PRACTICE,
        ));
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->execute('DELETE FROM club_practice_groups_season_practices WHERE season_practice_id = ' . self::PRACTICE);
        $c->execute('DELETE FROM season_practices WHERE id = ' . self::PRACTICE);
        $c->execute('DELETE FROM club_practice_groups WHERE id IN (99702, 99703)');
        $c->execute("DELETE FROM content_translations WHERE model = 'ClubPracticeGroups' AND foreign_key IN ('99702', '99703')");
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }
}
