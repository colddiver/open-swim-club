<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Feedback\Controller\ReportsController;
use Feedback\Service\Access;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;

/**
 * The submission rate limit bounds a stuck script; it is not a quota.
 *
 * Reported 2026-09-13 by the person who runs the club, mid-way through filing five improvements in
 * one sitting: exactly the use the limit should never have caught. Everybody with a club role is
 * outside it now, and this pins which roles those are against `config/feedback.php`.
 */
class FeedbackRateLimitTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The host's real configuration, not a stand-in: the point is that the app's own callable
        // exempts these people.
        require CONFIG . 'feedback.php';
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function identities(): array
    {
        return [
            'superuser' => [['is_superuser' => true], true],
            // The admin role was retired: an account still carrying it gets nothing from it.
            'retired admin role' => [['role' => 'admin'], false],
            'executive' => [['is_executive' => true], true],
            'coach' => [['is_coach' => true], true],
            'ordinary member' => [[], false],
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('identities')]
    public function testWhoTheLimitLeavesAlone(array $attributes, bool $exempt): void
    {
        $identity = new Entity($attributes + [
            'id' => '9b601000-0000-4000-8000-000000000001',
            'is_superuser' => false,
            'role' => 'user',
            'is_executive' => false,
            'is_coach' => false,
        ]);

        $this->assertSame($exempt, Access::isTrusted($identity));
    }

    public function testNobodyIsExemptWhenThereIsNoIdentity(): void
    {
        $this->assertFalse(Access::isTrusted(null));
    }

    public function testAHostCallableThatThrowsDoesNotExemptAnybody(): void
    {
        // Failing open would turn a broken role lookup into an unlimited endpoint.
        Configure::write('Feedback.isTrusted', function (): bool {
            throw new RuntimeException('role lookup is down');
        });

        $this->assertFalse(Access::isTrusted(new Entity(['id' => 'x'])));
    }

    /**
     * "An hour" is an hour. `created` is UTC and the window was a club-time string, which the column
     * type passed through as it stood: in Halifax the limit counted four or five hours of reports.
     */
    public function testTheWindowIsTheLastHourInUtc(): void
    {
        $member = '9b601000-0000-4000-8000-0000000000aa';
        $conn = ConnectionManager::get('test');
        $conn->delete('feedback_reports', ['user_id' => $member]);
        Configure::write('Feedback.submissionsPerHour', 2);

        $file = function (int $minutesAgo) use ($conn, $member): void {
            $at = gmdate('Y-m-d H:i:s', time() - $minutesAgo * 60);
            $conn->insert('feedback_reports', [
                'kind' => 'bug', 'source' => 'user', 'status' => 'new', 'title' => 'rate window',
                'user_id' => $member, 'created' => $at, 'modified' => $at,
            ]);
        };
        $controller = new ReportsController((new ServerRequest())->withAttribute(
            'identity',
            new Entity(['id' => $member, 'is_superuser' => false, 'role' => 'user', 'is_executive' => false, 'is_coach' => false]),
        ));
        $within = new ReflectionMethod($controller, 'withinRateLimit');

        try {
            $file(90);
            $file(150);
            $this->assertTrue($within->invoke($controller), 'two reports from earlier today are not this hour');

            $file(10);
            $file(20);
            $this->assertFalse($within->invoke($controller), 'two in the last hour reach the limit');
        } finally {
            $conn->delete('feedback_reports', ['user_id' => $member]);
            Configure::delete('Feedback.submissionsPerHour');
        }
    }
}
