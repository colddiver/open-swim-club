<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Service\SeasonFinanceService;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\QueryLogTrait;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\I18n\Date;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The season manager acts on this season's own people, and says what really happened.
 */
class SeasonManagerChecksTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;
    use QueryLogTrait;

    private const URL = '/admin/season/season-manager/';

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

    #[WithoutErrorHandler]
    public function testOnlyTheSeasonsPeopleAreAskedForTheirDetails(): void
    {
        $this->post(self::URL . 'ask-to-confirm-details/' . self::NOW, [
            'user_ids' => [self::MEMBER, self::COACH, self::STRANGER, self::SUPER],
        ]);
        $asked = fn(string $id): bool => $this->value("SELECT info_confirmed_at FROM users WHERE id = '$id'") === null;
        $this->assertSame(
            [true, true, false, false],
            [$asked(self::MEMBER), $asked(self::COACH), $asked(self::STRANGER), $asked(self::SUPER)],
        );
    }

    #[WithoutErrorHandler]
    public function testACoachOfAnotherSeasonIsNotAssigned(): void
    {
        $this->practice(99401, 3);
        $this->post(self::URL . 'assign-coach/' . self::NOW, ['practice_id' => 99401, 'coach_id' => 99402]);
        $this->assertSame([], $this->assigned());
        $this->as(self::EXEC);
        $this->post(self::URL . 'assign-coach/' . self::NOW, ['practice_id' => 99401, 'coach_id' => 99401]);
        $this->assertSame([99401], $this->assigned());
    }

    /** Past practices became money owed to a coach who was not there. */
    #[WithoutErrorHandler]
    public function testAssigningADayIsForPracticesStillToCome(): void
    {
        $this->practice(99401, -14);
        $this->practice(99402, 7);
        $this->practice(99403, 14, cancelled: true);
        $this->practice(99404, 21);
        $this->practice(99405, 0);
        $dow = (int)Date::now()->format('w') + 1;

        $this->post(self::URL . 'bulk-assign-coach/' . self::NOW, [
            'coach_id' => 99401, 'mode' => 'weekday', 'weekday' => $dow . '|06:00',
        ]);

        $this->assertSame([99402, 99404, 99405], $this->assigned());
    }

    #[WithoutErrorHandler]
    public function testTheGoverningBodyListIsForTheSeasonsPeople(): void
    {
        $this->post(self::URL . 'mark-governing-body-registration/' . self::NOW, ['reg' => [
            self::MEMBER => ['registered' => '1', 'number' => '123'],
            self::STRANGER => ['registered' => '1', 'number' => '456'],
        ]]);
        $this->assertSame([self::MEMBER => '123'], $this->filed());
        $this->assertSame(1, (int)$this->value("SELECT is_registered_with_governing_body FROM season_memberships WHERE id = '" . self::M_NOW . "'"));
    }

    /** A colleague filed the coach after this page was opened; its empty box said "no", and undid it. */
    #[WithoutErrorHandler]
    public function testABoxNobodyTouchedUndoesNothing(): void
    {
        $this->get(self::URL . 'roles/' . self::NOW);
        $this->assertResponseContains('name="reg[' . self::COACH . '][was]" value="0"');
        $this->file(self::COACH, '777');

        $this->as(self::EXEC);
        $this->post(self::URL . 'mark-governing-body-registration/' . self::NOW, ['reg' => [
            self::COACH => ['registered' => '0', 'was' => '0'],
        ]]);
        $this->assertSame([self::COACH => '777'], $this->filed());
    }

    /** The coaches' list has no field for the number, and saving it emptied every one. */
    #[WithoutErrorHandler]
    public function testTheCoachesListLeavesTheirNumbers(): void
    {
        $this->file(self::COACH, '777');
        $this->post(self::URL . 'mark-governing-body-registration/' . self::NOW, ['reg' => [
            self::COACH => ['registered' => '1', 'was' => '1'],
        ]]);
        $this->assertSame([self::COACH => '777'], $this->filed());

        $this->as(self::EXEC);
        $this->post(self::URL . 'mark-governing-body-registration/' . self::NOW, ['reg' => [
            self::COACH => ['registered' => '0', 'was' => '1'],
        ]]);
        $this->assertSame([], $this->filed());
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('roles')]
    #[WithoutErrorHandler]
    public function testARoleIsGivenOnce(string $action, array $fields, string $table): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('club_committees', ['id' => 99401]);
        $c->insert('club_coach_roles', ['id' => 99401]);
        foreach ([1, 2] as $press) {
            $this->as(self::SUPER);
            $url = $action === 'add-coach' ? '/admin/club/coaches/add' : self::URL . $action . '/' . self::NOW;
            $this->post($url, $fields + ['user_id' => self::STRANGER, 'season_id' => self::NOW]);
        }
        $c->execute('DELETE FROM club_coach_roles WHERE id = 99401');

        $this->assertSame(1, (int)$this->value("SELECT COUNT(*) FROM $table WHERE user_id = '" . self::STRANGER . "'"));
        $this->assertTrue(
            str_contains((string)json_encode($_SESSION['Flash'] ?? []) . $this->_response->getBody(), 'This person'),
            'the second press is told why',
        );
    }

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function roles(): array
    {
        return [
            'coach' => ['add-coach', ['club_coach_role_id' => 99401, 'fee' => '10'], 'club_coaches'],
            'executive' => ['add-executive', ['club_executive_role_id' => 99401], 'club_executives'],
            'committee' => ['add-committee-member', ['club_committee_id' => 99401], 'club_committee_members'],
        ];
    }

    /** The warning count and the governing-body tab went missing on this one tab. */
    #[WithoutErrorHandler]
    public function testTheMeetsTabHasTheSameTabs(): void
    {
        ConnectionManager::get('test')->insert('content_translations', [
            'model' => 'ClubGoverningBodies', 'foreign_key' => self::GB_YEAR, 'field' => 'name',
            'locale' => 'en', 'content' => 'Swim Riverbend',
        ]);
        $tabs = [];
        foreach (['events', 'meets'] as $page) {
            $this->as(self::EXEC);
            $this->get(self::URL . $page . '/' . self::NOW);
            $this->assertResponseOk();
            $tabs[$page] = str_contains((string)$this->_response->getBody(), '/season-manager/governing-body/' . self::NOW);
        }
        ConnectionManager::get('test')->execute(
            "DELETE FROM content_translations WHERE model = 'ClubGoverningBodies' AND foreign_key = " . self::GB_YEAR,
        );
        $this->assertSame(['events' => true, 'meets' => true], $tabs);
    }

    /**
     * Said removed whether it was or not.
     */
    #[DataProvider('removals')]
    #[WithoutErrorHandler]
    public function testARemovalThatFailedSaysSo(string $action, string $alias, string $table): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('club_committee_members', [
            'id' => 99401, 'season_id' => self::NOW, 'club_committee_id' => 99401, 'user_id' => self::MEMBER,
        ]);
        $c->insert('club_news_articles', ['id' => 99401, 'season_id' => self::NOW]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        $id = (int)$this->value("SELECT MIN(id) FROM $table WHERE season_id = " . self::NOW);
        $refuse = function (EventInterface $event): void {
            $event->stopPropagation();
            $event->setResult(false);
        };
        $model = $this->getTableLocator()->get($alias);
        $model->getEventManager()->on('Model.beforeDelete', $refuse);

        $this->as(self::SUPER);
        $this->post(self::URL . $action . '/' . self::NOW . '/' . $id);

        $model->getEventManager()->off('Model.beforeDelete', $refuse);
        $c->execute('DELETE FROM club_news_articles WHERE id = 99401');
        $this->assertFlashElement('flash/error');
        $this->assertFlashMessageContains('could not be');
    }

    /** Every swimmer's attendance was its own query. */
    #[WithoutErrorHandler]
    public function testTheAttendanceTabReadsTheSeasonOnce(): void
    {
        $c = ConnectionManager::get('test');
        $second = '9cb95400-0000-4000-8000-0000000000a3';
        $c->insert('season_memberships', [
            'id' => $second, 'user_id' => self::STRANGER, 'season_id' => self::NOW,
            'season_membership_package_id' => self::NOW, 'is_cancelled' => 0,
        ]);
        $this->practice(99461, -10);
        $this->practice(99462, -5);
        $this->practice(99463, -4, true);
        foreach ([[99461, self::M_NOW], [99462, self::M_NOW], [99463, self::M_NOW], [99462, $second]] as [$practice, $who]) {
            $c->insert('season_practices_season_memberships', [
                'season_practice_id' => $practice, 'season_membership_id' => $who,
            ]);
        }
        $this->as(self::EXEC);

        $queries = $this->queriesDuring(fn() => $this->get('/admin/season/season-manager/attendance/' . self::NOW));
        $c->execute('DELETE FROM season_practices_season_memberships WHERE season_practice_id BETWEEN 99461 AND 99463');

        $this->assertResponseOk();
        $this->assertSame(
            ['Member Tester' => 2, 'Stranger Tester' => 1],
            array_column((array)$this->viewVariable('rows'), 'total_attended', 'name'),
        );
        $reads = preg_grep('/SeasonPracticesSeasonMemberships/', $this->readsOf('season_practices_season_memberships', $queries));
        $this->assertCount(1, (array)$reads, implode("\n", (array)$reads));
    }

    #[WithoutErrorHandler]
    public function testAssigningADayLooksOnceForWhatIsAssigned(): void
    {
        foreach ([99461, 99462, 99463] as $i => $id) {
            $this->practice($id, 7 * ($i + 1));
        }
        ConnectionManager::get('test')->insert('club_coaches_season_practices', [
            'club_coach_id' => 99401, 'season_practice_id' => 99462,
        ]);
        $day = (int)Date::now()->addDays(7)->format('w') + 1;
        $this->as(self::EXEC);

        $queries = $this->queriesDuring(
            fn() => $this->post('/admin/season/season-manager/bulk-assign-coach/' . self::NOW, [
                'coach_id' => 99401, 'mode' => 'weekday', 'weekday' => $day . '|06:00',
            ]),
        );

        $this->assertSame([99461, 99462, 99463], $this->assigned());
        $counts = preg_grep('/COUNT\(/', $this->readsOf('club_coaches_season_practices', $queries));
        $this->assertSame([], array_values((array)$counts));
    }

    /** The checks behind the warnings ran for the badge, again for the list, and the guests a third time. */
    #[WithoutErrorHandler]
    public function testTheOverviewWorksItsWarningsOutOnce(): void
    {
        $this->as(self::EXEC);

        $queries = $this->queriesDuring(fn() => $this->get('/admin/season/season-manager/manage/' . self::NOW));

        $this->assertResponseOk();
        $this->assertCount(1, $this->readsOf('season_practice_guests', $queries));
    }

    /** Bug: the overview had a surplus of its own, counting every membership ticked paid at its full price. */
    #[WithoutErrorHandler]
    public function testTheOverviewsSurplusIsTheFinancesTabs(): void
    {
        ConnectionManager::get('test')->update('season_memberships', ['is_paid' => 1, 'total_cost' => 500], [
            'season_id' => self::NOW,
        ]);
        $this->as(self::EXEC);
        $this->get('/admin/season/season-manager/manage/' . self::NOW);

        $this->assertResponseOk();
        $books = (new SeasonFinanceService())->summary(self::NOW);
        $stats = $this->viewVariable('stats');
        $this->assertSame($books['surplusActual'], $stats['surplus']);
        $this->assertSame($books['revenueActual'], $stats['revenueTotal']);
        $this->assertSame($books['expenseWithFees'], $stats['expenseTotal']);
    }

    /** The season's page read the store's orders and the books, and showed none of it. */
    #[WithoutErrorHandler]
    public function testTheSeasonsPageReadsWhatItShows(): void
    {
        $this->as(self::EXEC);

        $queries = $this->queriesDuring(fn() => $this->get('/admin/season/seasons/view/' . self::NOW));

        $this->assertResponseOk();
        $this->assertResponseContains('Tester');
        foreach (['store_orders', 'club_expenses', 'club_revenues', 'club_news_articles', 'club_award_recipients'] as $table) {
            $this->assertSame([], $this->readsOf($table, $queries), $table);
        }
    }

    /** Everybody's whole account was read to offer their names. */
    #[WithoutErrorHandler]
    public function testChoosingAPersonReadsOnlyNames(): void
    {
        $this->as(self::EXEC);
        $queries = $this->queriesDuring(fn() => $this->get('/admin/season/season-manager/roles/' . self::NOW));
        $this->assertResponseOk();
        $this->assertContains('Member Tester', $this->viewVariable('users'));
        $this->assertSame([], $this->wholeAccounts($queries));

        $this->as(self::EXEC);
        $queries = $this->queriesDuring(fn() => $this->get('/admin/season/seasons/wizard/1'));
        $this->assertResponseOk();
        $this->assertSame([], (array)$this->viewVariable('users'), 'the first step chooses nobody');
        $this->assertSame([], $this->wholeAccounts($queries));
    }

    /** @return array<string, array{string, string, string}> */
    public static function removals(): array
    {
        return [
            'coach' => ['delete-coach', 'ClubCoaches', 'club_coaches'],
            'executive' => ['delete-executive', 'ClubExecutives', 'club_executives'],
            'committee' => ['delete-committee-member', 'ClubCommitteeMembers', 'club_committee_members'],
            'news' => ['delete-news', 'ClubNewsArticles', 'club_news_articles'],
        ];
    }

    /**
     * Reads of everybody's account, columns and all.
     *
     * @param list<string> $queries
     * @return list<string>
     */
    private function wholeAccounts(array $queries): array
    {
        return array_values(array_filter(
            (array)preg_grep('/^SELECT .*Users__email.* FROM `?users`?/s', $queries),
            fn(string $query): bool => !str_contains($query, 'WHERE'),
        ));
    }

    private function practice(int $id, int $days, bool $cancelled = false): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('season_practices', [
            'id' => $id, 'season_id' => self::NOW, 'date' => Date::now()->addDays($days)->format('Y-m-d'),
            'start_time' => '06:00:00', 'end_time' => '07:00:00', 'is_cancelled' => $cancelled ? 1 : 0,
        ]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }

    /** @return list<int> */
    private function assigned(): array
    {
        return array_map(intval(...), array_column(ConnectionManager::get('test')->execute(
            'SELECT season_practice_id FROM club_coaches_season_practices WHERE club_coach_id BETWEEN 99401 AND 99499 ORDER BY 1',
        )->fetchAll(), 0));
    }

    private function file(string $userId, string $number): void
    {
        ConnectionManager::get('test')->insert('club_governing_body_registrations', [
            'user_id' => $userId, 'club_governing_body_year_id' => self::GB_YEAR,
            'registered_on' => date('Y-m-d'), 'registration_number' => $number,
        ]);
    }

    /** @return array<string, string|null> */
    private function filed(): array
    {
        return array_column(ConnectionManager::get('test')->execute(
            'SELECT user_id, registration_number FROM club_governing_body_registrations WHERE club_governing_body_year_id = '
            . self::GB_YEAR . ' ORDER BY user_id',
        )->fetchAll(), 1, 0);
    }
}
