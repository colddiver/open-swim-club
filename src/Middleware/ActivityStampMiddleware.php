<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Controller\Admin\ImpersonateController;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Records that a signed-in account is using the application, at most once a minute.
 *
 * `users.last_active_at` is what `GET /feedback/api/activity` counts, so a deployment can see who
 * it is about to interrupt. Anonymous requests are ignored: they are most of the traffic and none
 * of the question.
 *
 * ## The throttle lives in the session
 *
 * The time of the last write is kept in the session, so a request inside the minute costs a
 * session read and nothing else -- no query to find out whether a query is needed. The session is
 * already rewritten on every request (CakePHP stamps it for the idle timeout), so the extra key is
 * free. The keepalive ping counts as activity, which is the point: a coach with the practice page
 * open is exactly who a deployment should wait for.
 *
 * ## Why an update query and not a save
 *
 * A save would move `modified` and write an audit row, and Change History would fill with a line
 * per member per minute that says nothing anybody changed. `updateQuery()` goes past the
 * behaviours on purpose.
 *
 * ## Impersonation
 *
 * While a superuser is signed in as somebody else, the stamp goes on the superuser. They are the
 * one at the keyboard, and the account they are looking at has not done anything.
 */
class ActivityStampMiddleware implements MiddlewareInterface
{
    /** Session key holding the Unix time of the last stamp written for this session. */
    public const SESSION_KEY = 'Activity.stampedAt';

    /** Seconds between writes for one session. */
    public const INTERVAL = 60;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->stamp($request);

        return $handler->handle($request);
    }

    private function stamp(ServerRequestInterface $request): void
    {
        $identity = $request->getAttribute('identity');
        if ($identity === null) {
            return;
        }

        $session = $request->getAttribute('session');
        if ($session === null) {
            return;
        }

        $now = time();
        if ($now - (int)$session->read(self::SESSION_KEY) < self::INTERVAL) {
            return;
        }

        $userId = (string)($session->read(ImpersonateController::REAL_USER_KEY) ?: $identity->getIdentifier());
        if ($userId === '') {
            return;
        }

        // Written before the query, so a database that is refusing writes is asked once a minute
        // rather than on every request.
        $session->write(self::SESSION_KEY, $now);

        try {
            TableRegistry::getTableLocator()->get('Users')->updateQuery()
                ->set(['last_active_at' => DateTime::now()], ['last_active_at' => 'datetimeutc'])
                ->where(['id' => $userId])
                ->execute();
        } catch (Throwable $e) {
            // Bookkeeping must never cost somebody their page.
            Log::error('Could not record user activity: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
