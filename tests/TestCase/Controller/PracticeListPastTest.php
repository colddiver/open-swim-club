<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Looking back over the season from the practices list. FB-0039.
 *
 * "In /season-practices, a member only sees upcoming practices. Past practices in the current
 * season are not reachable, preventing a member to see who was swimming with them yesterday, what
 * the workout was."
 *
 * All of that is already on the practice page -- the roster, the times, the photograph of the
 * board -- and there was no route to it once the date had passed: the list ran
 * `findUpcomingPractices()`, which is `date >= CURDATE()`, six rows, oldest first. The 1.7.4 work
 * on this report fixed the coach line on both screens and left the finder alone, with the cap
 * listed in its proposal as an option; so the reporter's actual complaint survived it untouched.
 *
 * These fail against master: the past list is empty there and the toggle is not rendered at all.
 */
class PracticeListPastTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9751;
    private const OLD_SEASON = 9752;
    private const PLACE = 9751;
    private const MEMBER = '9b751000-0000-4000-8000-000000000001';

    /**
     * Practice ids, allocated so that no one of them is a prefix of another: the assertions look
     * for the link a row carries, and `view/9751` would match four of these at once.
     *
     * A practice has no name of its own -- `SeasonPractice::_getName()` builds one out of the day
     * and the times -- so the link is what identifies a row in a rendered list.
     */
    private const FIRST_PAST = 97510;
    private const FIRST_NEXT = 97520;
    private const LAST_SEASON = 97590;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('places', [
            'id' => self::PLACE,
            'is_used_for_season_practices' => 1,
            'is_used_for_club_events' => 0,
        ]);

        /*
         * Dated around today rather than written down. `findCurrentSeason()` is start <= now <=
         * end, and a season with fixed dates stops being the current one the morning it ends --
         * silently, because the page renders perfectly well with nothing on it.
         */
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-60 days')),
            'end_date' => date('Y-m-d', strtotime('+120 days')),
        ]);
        // A season that is over, to prove the list does not wander out of the one in progress.
        $conn->insert('seasons', [
            'id' => self::OLD_SEASON,
            'start_date' => date('Y-m-d', strtotime('-400 days')),
            'end_date' => date('Y-m-d', strtotime('-200 days')),
        ]);
        // A season's name is translated rather than columned, so it is written here and not above.
        $conn->insert('content_translations', [
            'locale' => 'en', 'model' => 'Seasons', 'foreign_key' => self::SEASON,
            'field' => 'name', 'content' => 'Riverbend 2026-2027',
        ]);

        // Four behind, eight ahead. Eight because the old cap was six, and seven would prove it
        // only by one.
        foreach ([-8, -6, -4, -1] as $i => $days) {
            $this->practice(self::FIRST_PAST + $i, self::SEASON, $days);
        }
        foreach (range(0, 7) as $i) {
            $this->practice(self::FIRST_NEXT + $i, self::SEASON, $i + 1);
        }
        $this->practice(self::LAST_SEASON, self::OLD_SEASON, -300);

        $this->person(self::MEMBER, 'Ordinary', 'Member');
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAMemberCanReachThePracticesThatHaveAlreadyHappened(): void
    {
        $this->signIn(self::MEMBER);
        $this->get('/season-practices?show=past');

        $this->assertResponseOk();
        $this->assertResponseContains($this->row(self::FIRST_PAST), 'the one eight days ago');
        $this->assertResponseContains($this->row(self::FIRST_PAST + 3), 'and the one yesterday');
    }

    #[WithoutErrorHandler]
    public function testYesterdayIsAtTheTopOfThePastList(): void
    {
        // "Who was swimming with me yesterday" is the question, so yesterday is the first thing
        // read rather than the last thing scrolled to.
        $this->signIn(self::MEMBER);
        $this->get('/season-practices?show=past');

        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        $this->assertLessThan(
            strpos($body, $this->row(self::FIRST_PAST)),
            strpos($body, $this->row(self::FIRST_PAST + 3)),
            'most recent first',
        );
    }

    #[WithoutErrorHandler]
    public function testTheUpcomingListOffersTheWayBack(): void
    {
        $this->signIn(self::MEMBER);
        $this->get('/season-practices');

        $this->assertResponseOk();
        $this->assertResponseContains('show=past', 'the toggle is on the page a member lands on');
        // The count, so it is obvious there is something behind it.
        $this->assertResponseContains('(4)');
    }

    #[WithoutErrorHandler]
    public function testThePastListDoesNotShowWhatIsStillToCome(): void
    {
        $this->signIn(self::MEMBER);
        $this->get('/season-practices?show=past');

        $this->assertResponseOk();
        $this->assertResponseNotContains($this->row(self::FIRST_NEXT));
    }

    #[WithoutErrorHandler]
    public function testItDoesNotWanderIntoAnEarlierSeason(): void
    {
        /*
         * Scoped to the season a member is swimming in, deliberately. Last year's roster is a
         * different question, and answering it here would put every member the club has ever had
         * one click from a page that was made members-only for exactly that reason.
         */
        $this->signIn(self::MEMBER);
        $this->get('/season-practices?show=past');

        $this->assertResponseOk();
        $this->assertResponseNotContains($this->row(self::LAST_SEASON));
    }

    #[WithoutErrorHandler]
    public function testTheUpcomingListIsNoLongerCutOffAtSix(): void
    {
        // The cap belongs to the home page's card, which asks for six and gets six. The page whose
        // link says "all practices" was showing the same six again.
        $this->signIn(self::MEMBER);
        $this->get('/season-practices');

        $this->assertResponseOk();
        $this->assertResponseContains($this->row(self::FIRST_NEXT + 6), 'the seventh');
        $this->assertResponseContains($this->row(self::FIRST_NEXT + 7), 'and the eighth');
    }

    #[WithoutErrorHandler]
    public function testThePastListIsStillMembersOnly(): void
    {
        // The privacy fix of 2026-09-12 is not being undone by the back of it.
        $this->get('/season-practices?show=past');

        $this->assertRedirectContains('/login');
        $this->assertResponseNotContains($this->row(self::FIRST_PAST));
    }

    // ── Fixtures ─────────────────────────────────────────────────────────────

    private function practice(int $id, int $seasonId, int $daysFromToday): void
    {
        ConnectionManager::get('test')->insert('season_practices', [
            'id' => $id,
            'season_id' => $seasonId,
            'place_id' => self::PLACE,
            'date' => date('Y-m-d', strtotime($daysFromToday . ' days')),
            'start_time' => '07:10:00',
            'end_time' => '08:10:00',
            'is_cancelled' => 0,
            'is_not_regular_datetime' => 0,
        ]);
    }

    /** The link a practice's row carries, which is what identifies it in a rendered list. */
    private function row(int $practiceId): string
    {
        return '/season-practices/view/' . $practiceId . '"';
    }

    private function signIn(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
    }

    private function person(string $id, string $first, string $last): void
    {
        ConnectionManager::get('test')->insert('users', [
            'id' => $id, 'username' => strtolower($first) . '-9751',
            'email' => strtolower($first) . '-9751@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => $first, 'last_name' => $last,
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices WHERE season_id IN ('
            . self::SEASON . ', ' . self::OLD_SEASON . ')');
        $conn->execute("DELETE FROM users WHERE id = '" . self::MEMBER . "'");
        $conn->execute("DELETE FROM content_translations WHERE model = 'Seasons' AND foreign_key IN ("
            . self::SEASON . ', ' . self::OLD_SEASON . ')');
        $conn->execute('DELETE FROM seasons WHERE id IN ('
            . self::SEASON . ', ' . self::OLD_SEASON . ')');
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
