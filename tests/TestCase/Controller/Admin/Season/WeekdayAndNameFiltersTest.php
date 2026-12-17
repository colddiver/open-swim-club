<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The lists narrowed by a day of the week, a whole name, or what is still good.
 */
class WeekdayAndNameFiltersTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const MONDAY = 99408;
    private const SUNDAY = 99409;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $monday = Date::now()->modify('next monday');
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('club_event_types', ['id' => self::MONDAY, 'icon' => '']);
        foreach ([self::MONDAY => $monday, self::SUNDAY => $monday->addDays(6)] as $id => $day) {
            $row = [
                'id' => $id, 'season_id' => self::NOW, 'date' => $day->format('Y-m-d'),
                'start_time' => '06:00:00', 'end_time' => '07:00:00',
            ];
            $c->insert('season_practices', $row + ['is_cancelled' => 0]);
            $c->insert('club_events', $row + ['club_event_type_id' => self::MONDAY]);
        }
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        $this->as(self::SUPER);
    }

    protected function tearDown(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('DELETE FROM club_events WHERE id IN (99408, 99409)');
        $c->execute('DELETE FROM club_event_types WHERE id = 99408');
        $c->execute("DELETE FROM feedback_api_tokens WHERE name LIKE 'filters-%'");
        $this->wipeSeasons();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testPracticesAndEventsOfADayOfTheWeek(): void
    {
        foreach (['/admin/season/practices' => 'practices', '/admin/club/events' => 'events'] as $url => $list) {
            foreach ([1 => [self::MONDAY], 7 => [self::SUNDAY], 3 => []] as $day => $expected) {
                $this->as(self::SUPER);
                $this->get($url . '?season_id=' . self::NOW . '&dow=' . $day);
                $this->assertResponseOk();
                $shown = [];
                foreach ($this->viewVariable($list) as $row) {
                    $shown[] = $row->id;
                }
                $this->assertSame($expected, $shown, "$url, day $day");
            }
        }
    }

    #[WithoutErrorHandler]
    public function testSomebodyIsFoundByTheirWholeName(): void
    {
        $this->get('/admin/users?q=' . urlencode('stranger test'));
        $this->assertSame([self::STRANGER], $this->ids($this->viewVariable('users')));

        $this->as(self::SUPER);
        $this->get('/admin/users/merge?a=' . self::MEMBER . '&q=' . urlencode('Stranger Tester'));
        $this->assertSame([self::STRANGER], $this->ids($this->viewVariable('candidates')));
    }

    /** Those that still work, newest first, then the withdrawn. */
    #[WithoutErrorHandler]
    public function testWithdrawnTokensComeLast(): void
    {
        foreach (['filters-old' => null, 'filters-gone' => '2026-01-02 00:00:00', 'filters-new' => null] as $name => $revoked) {
            ConnectionManager::get('test')->insert('feedback_api_tokens', [
                'name' => $name, 'token_hash' => hash('sha256', $name), 'token_hint' => 'x', 'revoked_at' => $revoked,
                'created' => '2026-01-01 00:00:00', 'expires_at' => '2030-01-01 00:00:00',
            ]);
        }

        $this->get('/feedback/triage/tokens');

        $this->assertResponseOk();
        $names = array_map(fn($token): string => (string)$token->get('name'), $this->viewVariable('tokens'));
        $this->assertSame(['filters-new', 'filters-old', 'filters-gone'], array_values(preg_grep('/^filters-/', $names) ?: []));
    }

    /** @return list<string> */
    private function ids(iterable $users): array
    {
        $ids = [];
        foreach ($users as $user) {
            $ids[] = (string)$user->id;
        }

        return $ids;
    }
}
