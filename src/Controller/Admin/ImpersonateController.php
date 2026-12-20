<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Middleware\RoleImpersonationMiddleware;
use App\Model\Entity\User;
use Authentication\Identity;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\Log\Log;

/**
 * Impersonation, of two quite different kinds.
 *
 * **Role override** answers "what does a coach see?" without a second account. It rewrites the
 * roles on your own identity and is debug-only, because it is a development convenience.
 *
 * **Signing in as another user** answers "why does it not work for *her*?", which a role override
 * cannot: the reason is usually that person's own data, not their role. It replaces the session
 * identity outright, so the site behaves exactly as it does for them -- their language, their
 * memberships, their permissions. It is available in production, because that is the only place
 * the question ever gets asked.
 *
 * Both require the *real* account to be a superuser. While signed in as somebody else the identity
 * is theirs, so the check reads the real user id the session kept back rather than the identity in
 * front of it -- impersonating a user must never be a way to acquire their permissions and then
 * impersonate somebody else from there.
 *
 * Every start and stop is written to the log with both names. Signing in as another member is a
 * serious thing to be able to do and it should never be deniable.
 */
class ImpersonateController extends AppController
{
    /** Session key that survives impersonation so we can verify the real user is a superuser. */
    public const SUPERUSER_FLAG = 'debug.real_is_superuser';

    /** The superuser who started impersonating, and when. Absent means nobody is. */
    public const REAL_USER_KEY = 'Impersonation.real_user_id';
    public const STARTED_AT_KEY = 'Impersonation.started_at';

    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

        $action = $this->request->getParam('action');

        // The role override is a development tool and stays behind debug. Signing in as a user is
        // not: it exists for production support, where the awkward accounts actually live.
        if (in_array($action, ['apply'], true) && !Configure::read('debug')) {
            throw new NotFoundException();
        }

        // clear() and stop() are exempt — they only end an impersonation, which whoever is
        // currently inside one must always be able to do.
        if (in_array($action, ['clear', 'stop'], true)) {
            return;
        }

        // When actively impersonating, is_superuser on the identity is zeroed out.
        // Fall back to the session flag written by apply() to identify the real superuser.
        $session  = $this->request->getSession();
        $identity = $this->request->getAttribute('identity');
        $user     = $identity instanceof Identity ? $identity->getOriginalData() : $identity;
        $isRealSuperuser = ($user?->is_superuser ?? false)
            || (bool)$session->read(self::SUPERUSER_FLAG);

        if (!$isRealSuperuser) {
            throw new ForbiddenException();
        }

        // Signing in as another person is irreversible in effect; require a recent
        // re-authentication before it (audit finding F12). It is asked for before the picker is
        // shown, not after somebody has been picked. Whoever leaves the picker open past the few
        // minutes it lasts is asked again, and comes back to the person they had chosen.
        if ($action === 'index') {
            $this->_requireStepUp($event, $this->request->getRequestTarget());
        }
        if ($action === 'user') {
            $this->_requireStepUp($event, '/admin/impersonate?' . http_build_query([
                'user_id' => (string)$this->request->getData('user_id'),
                'redirect_to' => (string)$this->request->getData('redirect_to'),
            ]));
        }
    }

    /**
     * The superuser behind the current session, whoever it currently looks like.
     *
     * Ask the identity for its id rather than testing what class it is. By the time a request
     * reaches a controller the authorization middleware has wrapped the identity in its own
     * decorator, which is neither the authentication plugin's Identity nor the User entity -- so
     * an `instanceof` against either returns null, and this method refused every superuser alive.
     * The symptom was peculiar enough to be worth remembering: beforeFilter() let you in, because
     * it reads `is_superuser` straight through the decorator's __get, and then the action threw
     * Forbidden. getIdentifier() is on the interface both wrappers implement.
     */
    private function _realUser(): ?User
    {
        $realId = $this->request->getSession()->read(self::REAL_USER_KEY)
            ?: $this->request->getAttribute('identity')?->getIdentifier();

        return $realId ? $this->fetchTable('Users')->findById($realId)->first() : null;
    }

    public function index(): void
    {
        $session = $this->request->getSession();
        $current = $session->read(RoleImpersonationMiddleware::SESSION_KEY) ?? [];

        $chosenId = (string)$this->request->getQuery('user_id');
        $chosen = $chosenId !== '' ? $this->fetchTable('Users')->findById($chosenId)->first() : null;
        $redirectTo = $this->_localPath($this->request->getQuery('redirect_to')) ?? '/';

        $this->set(compact('current', 'chosen', 'redirectTo'));
        $this->set('impersonating', $this->_impersonatedBy());
    }

    /**
     * Names matching what has been typed, for the picker.
     *
     * A select carrying every account was 350 options long and sorted by surname, which is only
     * useful if you already know how the person's name is spelled in the database -- and the
     * accounts worth signing in as are exactly the ones where that is in doubt.
     */
    public function search(): Response
    {
        $this->request->allowMethod('get');

        $q = trim((string)$this->request->getQuery('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->_json([]);
        }

        $users = $this->fetchTable('Users');
        $like = '%' . $q . '%';
        $full = $users->find()->func()->concat([
            'Users.first_name' => 'identifier', ' ', 'Users.last_name' => 'identifier',
        ]);

        $rows = $users->unhydratedFind()
            ->select(['id', 'first_name', 'last_name', 'email', 'username', 'active'])
            ->where(['OR' => [
                ['Users.first_name LIKE' => $like],
                ['Users.last_name LIKE' => $like],
                ['Users.email LIKE' => $like],
                ['Users.username LIKE' => $like],
                $users->find()->expr()->like($full, $like),
            ]])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->limit(15)
            ->all()
            ->map(fn(array $u) => [
                'id' => $u['id'],
                'name' => trim($u['first_name'] . ' ' . $u['last_name']) ?: $u['username'],
                'email' => $u['email'],
                'active' => (bool)$u['active'],
            ])
            ->toList();

        return $this->_json(array_values($rows));
    }

    /**
     * Sign in as somebody else.
     *
     * The session identity is replaced outright, which is what makes this worth having: the site
     * then behaves exactly as it does for them, including the parts that depend on their own data
     * rather than their role. The session id is renewed at the same time, because the identity
     * behind it has changed.
     */
    public function user(): Response
    {
        $this->request->allowMethod('post');
        $session = $this->request->getSession();

        if ($session->read(self::REAL_USER_KEY)) {
            $this->Flash->error(__('Stop impersonating before starting again.'));

            return $this->redirect(['action' => 'index']);
        }

        $real = $this->_realUser();
        if ($real === null || !$real->is_superuser) {
            throw new ForbiddenException();
        }

        $targetId = (string)$this->request->getData('user_id');
        $target = $targetId !== '' ? $this->fetchTable('Users')->findById($targetId)->first() : null;
        if ($target === null) {
            $this->Flash->error(__('Choose somebody to sign in as.'));

            return $this->redirect(['action' => 'index']);
        }
        if ($target->id === $real->id) {
            $this->Flash->error(__('You are already signed in as yourself.'));

            return $this->redirect(['action' => 'index']);
        }

        Log::warning(sprintf(
            '[Impersonation] %s (%s) signed in as %s (%s)',
            $real->full_name ?? $real->id,
            $real->id,
            $target->full_name ?? $target->id,
            $target->id,
        ));

        $session->renew();
        $session->write(self::REAL_USER_KEY, $real->id);
        $session->write(self::STARTED_AT_KEY, (new DateTime())->toIso8601String());
        $session->write('Auth', $target);

        $this->Flash->success(__('You are now signed in as {0}.', $target->full_name ?? $target->id));

        return $this->redirect($this->_localPath($this->request->getData('redirect_to')) ?? '/');
    }

    /** Hand the session back to the superuser who started this. */
    public function stop(): Response
    {
        $this->request->allowMethod('post');
        $session = $this->request->getSession();
        $realId = $session->read(self::REAL_USER_KEY);

        if (!$realId) {
            return $this->redirect('/');
        }

        $real = $this->fetchTable('Users')->findById($realId)->first();
        $session->delete(self::REAL_USER_KEY);
        $session->delete(self::STARTED_AT_KEY);

        if ($real === null) {
            // The account went away mid-session. There is nothing to go back to, so end the
            // session rather than leave it holding somebody else's identity.
            $session->destroy();
            $this->Flash->error(__('Your account could not be restored. Please sign in again.'));

            return $this->redirect('/');
        }

        Log::warning(sprintf(
            '[Impersonation] %s (%s) stopped impersonating',
            $real->full_name ?? $real->id,
            $real->id,
        ));

        $session->renew();
        $session->write('Auth', $real);
        $this->Flash->success(__('You are back to your own account.'));

        // Not the picker: it would ask for the password again, of somebody who has just finished.
        return $this->redirect('/admin');
    }

    /** The name of the superuser behind this session, when it is somebody else's. */
    private function _impersonatedBy(): ?string
    {
        $realId = $this->request->getSession()->read(self::REAL_USER_KEY);
        if (!$realId) {
            return null;
        }
        $real = $this->fetchTable('Users')->findById($realId)->first();

        return $real?->full_name ?? (string)$realId;
    }

    public function apply(): Response
    {
        $this->request->allowMethod('post');

        $role    = $this->request->getData('role', 'user');
        $coach   = (bool)$this->request->getData('is_coach', false);
        $exec    = (bool)$this->request->getData('is_executive', false);
        $member  = (bool)$this->request->getData('is_valid_member', false);

        $override = [
            'role'             => in_array($role, ['superuser', 'user'], true) ? $role : 'user',
            'is_coach'         => $coach,
            'is_executive'     => $exec,
            'is_valid_member'  => $member,
        ];

        $session = $this->request->getSession();
        $session->write(RoleImpersonationMiddleware::SESSION_KEY, $override);
        $session->write(self::SUPERUSER_FLAG, true);

        $this->Flash->success(__('Role override active. You are now impersonating the selected role.'));

        return $this->redirect($this->_localPath($this->request->getData('redirect_to')) ?? '/admin');
    }

    public function clear(): Response
    {
        $this->request->allowMethod('post');
        $session = $this->request->getSession();
        $session->delete(RoleImpersonationMiddleware::SESSION_KEY);
        $session->delete(self::SUPERUSER_FLAG);
        $this->Flash->success(__('Role override cleared. You are back to your real identity.'));

        return $this->redirect($this->_localPath($this->request->getData('redirect_to')) ?? '/');
    }
}
