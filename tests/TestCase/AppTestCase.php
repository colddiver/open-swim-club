<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Model\InstantColumns;
use App\Service\AuditTrail;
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
    protected function setUp(): void
    {
        parent::setUp();
        InstantColumns::install();
        AuditTrail::install();
    }
}
