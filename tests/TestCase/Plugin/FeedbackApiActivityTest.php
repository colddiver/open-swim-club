<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Model\Table\FeedbackApiTokensTable;
use Feedback\Service\ApiScopes;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RuntimeException;

/**
 * `GET /feedback/api/activity`: how many signed-in people were active recently, for a deployment
 * deciding whether now is the moment.
 *
 * Three properties matter. It has its own scope, so the token that asks can do nothing else and a
 * token for reports cannot ask. It answers a number and never who. And when it cannot count, it
 * says so: a missing or failing counter must never come back as a zero, because a zero reads as
 * "nobody is here, go ahead".
 */
class FeedbackApiActivityTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const GROUP = 9982;
    private const JUST_NOW = '9bf00000-0000-4000-8000-0000000009e1';
    private const FIVE_MINUTES = '9bf00000-0000-4000-8000-0000000009e2';
    private const HALF_HOUR = '9bf00000-0000-4000-8000-0000000009e3';
    private const NEVER = '9bf00000-0000-4000-8000-0000000009e4';

    private string $activitySecret;
    private string $readSecret;
    private mixed $counter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->counter = Configure::read('Feedback.activeUsers');

        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('groups', [
            'id' => self::GROUP,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        // Whatever other tests left behind must not be counted here.
        $conn->execute('UPDATE users SET last_active_at = NULL WHERE last_active_at IS NOT NULL');

        $ago = [self::JUST_NOW => 30, self::FIVE_MINUTES => 300, self::HALF_HOUR => 1800, self::NEVER => null];
        foreach ($ago as $id => $seconds) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'activity-' . substr($id, -3), 'email' => 'activity-' . substr($id, -3) . '@example.test',
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
                'group_id' => self::GROUP, 'first_name' => 'Act', 'last_name' => 'Ivity',
                'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
                // Stored UTC, as the middleware writes it.
                'last_active_at' => $seconds === null ? null : gmdate('Y-m-d H:i:s', time() - $seconds),
            ]);
        }

        [$token, $secret] = $this->tokens()->mint('activity (test)', [ApiScopes::ACTIVITY_READ]);
        $this->tokens()->saveOrFail($token);
        $this->activitySecret = $secret;

        [$token, $secret] = $this->tokens()->mint('activity reports (test)', [ApiScopes::REPORTS_READ]);
        $this->tokens()->saveOrFail($token);
        $this->readSecret = $secret;
    }

    protected function tearDown(): void
    {
        Configure::write('Feedback.activeUsers', $this->counter);
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testItCountsTheLastTenMinutesByDefault(): void
    {
        $activity = $this->activity();

        $this->assertSame(10, $activity['window_minutes']);
        $this->assertSame(2, $activity['authenticated']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $activity['as_of']);
    }

    #[WithoutErrorHandler]
    public function testTheWindowIsTheCallersButHeldBetweenOneAndSixty(): void
    {
        $this->assertSame(3, $this->activity('?minutes=60')['authenticated']);

        $wide = $this->activity('?minutes=999');
        $this->assertSame(60, $wide['window_minutes']);
        $this->assertSame(3, $wide['authenticated']);

        $narrow = $this->activity('?minutes=0');
        $this->assertSame(1, $narrow['window_minutes']);
        $this->assertSame(1, $narrow['authenticated']);
    }

    #[WithoutErrorHandler]
    public function testItAnswersANumberAndNeverWho(): void
    {
        $this->ask($this->activitySecret, '?minutes=60');
        $this->assertResponseOk();
        $json = (string)$this->_getBodyAsString();

        $this->assertStringNotContainsString('@', $json);
        $this->assertStringNotContainsString('activity-', $json);
        foreach ([self::JUST_NOW, self::FIVE_MINUTES, self::HALF_HOUR] as $id) {
            $this->assertStringNotContainsString($id, $json);
        }
    }

    #[WithoutErrorHandler]
    public function testNoTokenIsRefused(): void
    {
        $this->ask('');
        $this->assertResponseCode(401);
    }

    #[WithoutErrorHandler]
    public function testAReportsTokenCannotAsk(): void
    {
        $this->ask($this->readSecret);
        $this->assertResponseCode(403);
        $this->assertSame('out_of_scope', $this->body()['error']);
    }

    #[WithoutErrorHandler]
    public function testAHostWithNoCounterSaysSoRatherThanAnsweringZero(): void
    {
        Configure::delete('Feedback.activeUsers');

        $this->ask($this->activitySecret);
        $this->assertResponseCode(404);
        $this->assertSame('not_configured', $this->body()['error']);
    }

    #[WithoutErrorHandler]
    public function testACounterThatFailsIsAnErrorAndNotAZero(): void
    {
        Configure::write('Feedback.activeUsers', function (int $minutes): int {
            throw new RuntimeException('database has gone away');
        });

        $this->ask($this->activitySecret);
        $this->assertResponseCode(500);
        $body = $this->body();
        $this->assertSame('count_failed', $body['error']);
        $this->assertArrayNotHasKey('activity', $body);
        $this->assertStringNotContainsString('gone away', (string)$this->_getBodyAsString());
    }

    /** @return array<string, mixed> */
    private function activity(string $query = ''): array
    {
        $this->ask($this->activitySecret, $query);
        $this->assertResponseOk();

        return (array)$this->body()['activity'];
    }

    /** `$secret` empty means no Authorization header at all. */
    private function ask(string $secret, string $query = ''): void
    {
        $headers = ['Accept' => 'application/json'];
        if ($secret !== '') {
            $headers['Authorization'] = 'Bearer ' . $secret;
        }
        $this->configRequest(['headers' => $headers]);
        $this->get('/feedback/api/activity' . $query);
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        return (array)json_decode((string)$this->_getBodyAsString(), true);
    }

    private function tokens(): FeedbackApiTokensTable
    {
        /** @var \Feedback\Model\Table\FeedbackApiTokensTable $table */
        $table = TableRegistry::getTableLocator()->get('Feedback.FeedbackApiTokens');

        return $table;
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM feedback_api_tokens WHERE name LIKE 'activity%'");
        $conn->execute(
            'DELETE FROM users WHERE id IN (?, ?, ?, ?)',
            [self::JUST_NOW, self::FIVE_MINUTES, self::HALF_HOUR, self::NEVER],
        );
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
