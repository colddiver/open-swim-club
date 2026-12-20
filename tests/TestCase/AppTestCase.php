<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Model\ColumnLimits;
use App\Model\InstantColumns;
use App\Service\AuditTrail;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/**
 * Every test in the suite extends this rather than Cake's TestCase.
 *
 * Cake's TestCase::setUp() replaces the global EventManager, and config/bootstrap.php runs once per
 * process, so whatever the bootstrap hung on the EventManager is gone by the first test. Two things
 * live there:
 *
 * - the instant columns: without them `created` and `modified` read back as wall-clock values, and
 *   no test could catch a UTC instant compared with the club's day;
 * - the audit trail: Application::bootstrap() installs it for each dispatched request, but a test
 *   that drives a service or a table directly never dispatches one, so its writes went unrecorded
 *   and nothing checked what Change History would show.
 *
 * The suite runs in America/Halifax (config/bootstrap.php, under the test runner), not UTC, so both
 * kinds of mistake show.
 */
abstract class AppTestCase extends TestCase
{
    /**
     * The season seatOnCommittee() sits people on: years ahead, so it is the latest season with a
     * committee, and closed for registration, so it is never taken for the one open to register.
     */
    protected const COMMITTEE_SEASON = 99901;

    private bool $committeeSeated = false;

    protected function setUp(): void
    {
        parent::setUp();
        InstantColumns::install();
        ColumnLimits::install();
        AuditTrail::install();
    }

    protected function tearDown(): void
    {
        if ($this->committeeSeated) {
            $this->clearCommittee();
            $this->committeeSeated = false;
        }
        parent::tearDown();
    }

    /**
     * Make these accounts club executives, which is what opens the admin area to anybody who is
     * not a superuser (config/permissions.php). Undone after the test.
     */
    protected function seatOnCommittee(string ...$userIds): void
    {
        $c = ConnectionManager::get('test');
        if (!$this->committeeSeated) {
            $this->clearCommittee();
            $c->insert('seasons', [
                'id' => self::COMMITTEE_SEASON,
                'start_date' => date('Y-m-d', strtotime('+4000 days')),
                'end_date' => date('Y-m-d', strtotime('+4300 days')),
                'is_closed_for_registration' => 1,
            ]);
            $this->committeeSeated = true;
        }
        foreach ($userIds as $userId) {
            $c->insert('club_executives', [
                'user_id' => $userId, 'season_id' => self::COMMITTEE_SEASON, 'club_executive_role_id' => 1,
            ]);
        }
    }

    private function clearCommittee(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('club_executives')->where(['season_id' => self::COMMITTEE_SEASON])->execute();
        $c->deleteQuery('seasons')->where(['id' => self::COMMITTEE_SEASON])->execute();
    }
}
