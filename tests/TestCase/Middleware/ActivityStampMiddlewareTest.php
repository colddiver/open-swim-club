<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use App\Controller\Admin\ImpersonateController;
use App\Middleware\ActivityStampMiddleware;
use App\Test\TestCase\AppTestCase;
use Authentication\Identity;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * `users.last_active_at` is written for signed-in requests, and at most once a minute per session.
 *
 * The throttle is the property worth guarding: without it every page view and every keepalive
 * ping is a write to `users`.
 */
class ActivityStampMiddlewareTest extends AppTestCase
{
    private const GROUP = 9981;
    private const MEMBER = '9bf00000-0000-4000-8000-0000000009d1';
    private const ADMIN = '9bf00000-0000-4000-8000-0000000009d2';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        $conn->insert('groups', [
            'id' => self::GROUP,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        foreach ([self::MEMBER => 'stamp-member', self::ADMIN => 'stamp-admin'] as $id => $username) {
            $conn->insert('users', [
                'id' => $id, 'username' => $username, 'email' => $username . '@example.test',
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
                'group_id' => self::GROUP, 'first_name' => 'Stamp', 'last_name' => 'Test',
                'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAnAnonymousRequestWritesNothing(): void
    {
        $session = new Session();
        $this->pass(new ServerRequest(['session' => $session]));

        $this->assertNull($session->read(ActivityStampMiddleware::SESSION_KEY));
        $this->assertNull($this->lastActive(self::MEMBER));
    }

    public function testASignedInRequestIsStampedInUtc(): void
    {
        $session = new Session();
        $this->pass($this->signedIn(self::MEMBER, $session));

        $stamped = $this->lastActive(self::MEMBER);
        $this->assertNotNull($stamped, 'the first signed-in request writes');
        // An instant column: stored UTC, whatever the application's display timezone.
        $this->assertEqualsWithDelta(time(), strtotime($stamped . ' UTC'), 5);
    }

    public function testASecondRequestInsideTheMinuteDoesNotWrite(): void
    {
        $session = new Session();
        $this->pass($this->signedIn(self::MEMBER, $session));
        $this->clear(self::MEMBER);

        $this->pass($this->signedIn(self::MEMBER, $session));

        $this->assertNull($this->lastActive(self::MEMBER), 'inside the interval the session answers, not the database');
    }

    public function testARequestAfterTheMinuteWritesAgain(): void
    {
        $session = new Session();
        $this->pass($this->signedIn(self::MEMBER, $session));
        $this->clear(self::MEMBER);

        $session->write(ActivityStampMiddleware::SESSION_KEY, time() - ActivityStampMiddleware::INTERVAL);
        $this->pass($this->signedIn(self::MEMBER, $session));

        $this->assertNotNull($this->lastActive(self::MEMBER));
    }

    public function testImpersonationStampsThePersonAtTheKeyboard(): void
    {
        $session = new Session();
        $session->write(ImpersonateController::REAL_USER_KEY, self::ADMIN);

        $this->pass($this->signedIn(self::MEMBER, $session));

        $this->assertNotNull($this->lastActive(self::ADMIN));
        $this->assertNull($this->lastActive(self::MEMBER), 'the account being looked at did nothing');
    }

    private function signedIn(string $userId, Session $session): ServerRequest
    {
        return (new ServerRequest(['session' => $session]))
            ->withAttribute('identity', new Identity(['id' => $userId]));
    }

    private function pass(ServerRequestInterface $request): ResponseInterface
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(['status' => 204]);
            }
        };

        $response = (new ActivityStampMiddleware())->process($request, $handler);
        $this->assertSame(204, $response->getStatusCode(), 'the request always goes through');

        return $response;
    }

    private function lastActive(string $userId): ?string
    {
        $row = ConnectionManager::get('test')
            ->execute('SELECT last_active_at FROM users WHERE id = ?', [$userId])
            ->fetch('assoc');

        return $row['last_active_at'] ?? null;
    }

    private function clear(string $userId): void
    {
        ConnectionManager::get('test')->execute('UPDATE users SET last_active_at = NULL WHERE id = ?', [$userId]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM users WHERE id IN (?, ?)', [self::MEMBER, self::ADMIN]);
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
    }
}
