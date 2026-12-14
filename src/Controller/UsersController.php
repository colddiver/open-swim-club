<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\RoleDirectory;
use App\Lib\SwimmerStats;
use App\Service\ProfileSectionLoader;
use App\Service\Swim\SwimServiceRegistry;
use App\Service\Email\EmailDispatcher;
use App\Service\Swim\Dto\ParsedMeet;
use App\Service\Swim\TimeEntryImporter;
use App\Service\UserMergeService;
use App\Model\Entity\User;
use App\Service\OngoingPractice;
use App\Service\FormTimer;
use App\Service\RequestThrottle;
use App\Service\AuditTrail;
use App\Service\PasswordPolicy;
use HereGeocoding\Service\HereGeocoderService;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use CakeDC\Users\UsersPlugin;
use CakeDC\Users\Utility\UsersUrl;
use Cake\Log\Log;
use Cake\Routing\Router;
use Throwable;
use Cake\Datasource\ConnectionManager;
use DateTimeImmutable;
use DateTimeInterface;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Mailer\MailerAwareTrait;
use CakeDC\Users\Controller\Traits\CustomUsersTableTrait;
use CakeDC\Users\Controller\Traits\LinkSocialTrait;
use CakeDC\Users\Controller\Traits\LoginTrait;
use CakeDC\Users\Controller\Traits\OneTimePasswordVerifyTrait;
use CakeDC\Users\Controller\Traits\OneTimeTokenTrait;
use CakeDC\Users\Controller\Traits\PasswordManagementTrait;
use CakeDC\Users\Controller\Traits\ReCaptchaTrait;
use CakeDC\Users\Controller\Traits\SocialTrait;
use CakeDC\Users\Controller\Traits\Webauthn2faTrait;

/**
 * Users Controller
 *
 * Extends the app's AppController directly and pulls in only the CakeDC traits
 * we need, allowing us to define profile(), register(), and CRUD methods without
 * signature conflicts.
 *
 * @property \App\Model\Table\UsersTable $Users
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 * @property \Authorization\Controller\Component\AuthorizationComponent $Authorization
 * @property \CakeDC\Auth\Controller\Component\OneTimePasswordAuthenticatorComponent $OneTimePasswordAuthenticator
 */
class UsersController extends AppController
{
    use MailerAwareTrait;
    use CustomUsersTableTrait;
    use LinkSocialTrait;
    use LoginTrait;
    use OneTimePasswordVerifyTrait;
    use OneTimeTokenTrait;
    use PasswordManagementTrait;
    use ReCaptchaTrait;
    use SocialTrait;
    use Webauthn2faTrait;

    /**
     * Honeypot on the registration form: hidden from people by CSS, so any value at all is a
     * script. Named off the beaten track on purpose -- a field called `website` or `url` matches
     * the browsers' address-autofill schema and would eventually be filled in for a real visitor.
     */
    public const REGISTRATION_HONEYPOT = 'account_reference';

    public function initialize(): void
    {
        parent::initialize();

        $this->loadComponent('FormProtection');
        $this->loadComponent('CakeDC/Users.Setup');

        if ($this->components()->has('FormProtection')) {
            $this->FormProtection->setConfig('unlockedActions', [
                'login',
                'keepalive',
                'webauthn2faRegister',
                'webauthn2faRegisterOptions',
                'webauthn2faAuthenticate',
                'webauthn2faAuthenticateOptions',
                // Admin/user forms use raw HTML inputs (not Form helper) for
                // Bootstrap styling — unlock these actions so FormProtection
                // does not reject the unregistered field names.
                'add',
                'edit',
                'merge',
                'updateAccount',
                'completeProfile',
                'register',
                // Password-reset and magic-link requests render a second-step
                // "which account?" form (extra username / send-all fields) when
                // several accounts share one email — unlock so FormProtection
                // does not reject the dynamically-added field names.
                'requestResetPassword',
                'requestLoginLink',
                // Posted from the admin dashboard, which is a different controller and so renders
                // no FormProtection token -- and the action carries no fields for tampering to
                // reach anyway: the account is named in the URL. CSRF still applies, and the
                // action is POST-only, admin-only and throttled per address.
                'resendInvite',
                // Same shape and the same reason: the reminder is posted from the stalled-
                // registrations card, which renders on the admin dashboard, the season overview and
                // the users list -- three controllers, none of which is this one, so none of them
                // emits a FormProtection token. The account is named in the URL and the form
                // carries no other field, so there is nothing for tampering to reach. CSRF still
                // applies, and the action is POST-only, admin-only and throttled per address.
                'sendProfileNudge',
                'swimmerSearch',
                'updateServiceLink',
                'removeServiceLink',
                'fetchServiceTimes',
            ]);
        }

        if ($this->isAdmin) {
            $this->viewBuilder()->setTemplatePath('Admin/Users');
        } else {
            $this->viewBuilder()->setTemplatePath('Users');
        }

        // A password change signs out the account's other sessions (audit finding F18). The plugin
        // fires this after both an account-page change and a reset-link, so hooking it here covers
        // both without overriding either action.
        $this->getEventManager()->on(
            UsersPlugin::EVENT_AFTER_CHANGE_PASSWORD,
            function ($event): void {
                $user = $event->getData('user');
                if ($user !== null) {
                    $this->_invalidateOtherSessions((string)$user->id);
                }
            },
        );
    }

    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        if ($event->isStopped()) {
            return;
        }
        $this->Authentication->allowUnauthenticated(
            ['login', 'register', 'logout', 'validateEmail', 'keepalive', 'confirmEmailChange'],
        );

        // Password guessing. Failures are counted in afterLoginFailure() and forgotten in
        // afterLogin(); the refusal has to happen here, before the plugin's login runs. By this
        // point the Authentication middleware has already checked the password, and it persists
        // a correct one *after* the action -- logout() clears the result it would persist, so a
        // lucky guess during a lockout signs nobody in.
        if ($this->request->getParam('action') === 'login' && $this->request->is('post')) {
            $username = (string)$this->request->getData('username');
            if (RequestThrottle::forLogin()->blocked($this->request, $username)) {
                if ($this->request->getAttribute('identity') !== null) {
                    $this->Authentication->logout();
                }
                $this->_throttled('sign-in refused', $username);
                $this->Flash->error(
                    __('Too many sign-in attempts. Please wait fifteen minutes, or reset your password.'),
                    ['key' => 'auth'],
                );
                $event->setResult($this->redirect(UsersUrl::actionUrl('login')));
                $event->stopPropagation();
            }
        }
    }

    /**
     * One line in the log for every refusal, with the address the throttle actually keyed on:
     * behind Nginx Proxy Manager REMOTE_ADDR is the proxy for everyone.
     */
    private function _throttled(string $what, string $target): void
    {
        Log::warning(sprintf(
            '[Throttle] %s | ip=%s | target=%s',
            $what,
            RequestThrottle::resolveClientIp($this->request) ?? 'unknown',
            $target,
        ));
    }

    /**
     * Keep the session alive while somebody is demonstrably at the screen (audit finding F11).
     *
     * The browser's "Stay signed in" button posts here, and the practice and stopwatch pages post
     * here on their own timer while they are open. Reading-and-writing the session is what renews
     * the idle clock CakePHP keeps, so this does its work simply by being an authenticated request
     * that arrives; the 204 carries no body because there is nothing to say.
     *
     * A signed-out caller gets 401, not the usual redirect to /login: a background fetch has
     * nowhere to follow a redirect to, and the script needs to tell "still signed in" from "signed
     * out" without parsing an HTML page. bypassAuth in permissions.php lets the request reach here
     * so this can answer it, rather than the authorization layer turning it into a 302 first.
     */
    public function keepalive(): Response
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod(['post']);

        if ($this->request->getAttribute('identity') === null) {
            return $this->response
                ->withStatus(401)
                ->withType('application/json')
                ->withStringBody((string)json_encode(['authenticated' => false]));
        }

        // Written, not only read: a session store that saves on change alone would leave the
        // stamp untouched on a request that did nothing else, and the clock would not move.
        $this->request->getSession()->write('keptAliveAt', time());

        return $this->response->withStatus(204);
    }

    /**
     * Sign out, carrying the reason so the login page can say why.
     *
     * Two kinds of sign-out land here. An **explicit** one -- the menu, or the modal's "Sign out
     * now" -- clears everything, the remember-me cookie included, because the person wants out.
     * An **automatic** one -- the idle timer at `?reason=idle`, the absolute ceiling at
     * `?reason=expired` -- drops only this session and leaves any remember-me cookie in place, so
     * the person's own device signs itself back in silently: the prompt is about an unattended
     * screen, not about making anyone retype a password. Either way the login form should explain
     * the sign-out rather than appear, unasked, in place of the page they were on.
     */
    public function logout(): ?Response
    {
        $reason = $this->_localReason((string)$this->request->getQuery('reason'));

        // A real, full logout in every case: the session is destroyed and the Authentication
        // component clears the identity from every authenticator -- the remember-me cookie
        // included -- which also stops the auth middleware re-persisting it on the way out. An
        // idle screen after an hour, or a session open past the ceiling, is signed out properly,
        // not left half-attached. The only difference is where the person lands.
        $this->request->getSession()->destroy();
        $logoutRedirect = $this->Authentication->logout();

        return $this->redirect(
            $reason === null
                ? $logoutRedirect
                : UsersUrl::actionUrl('login', ['?' => ['reason' => $reason]]),
        );
    }

    /**
     * Only the reasons this application sets itself, so a crafted `?reason=` cannot choose the
     * message shown on the login page.
     */
    private function _localReason(string $reason): ?string
    {
        return in_array($reason, ['idle', 'expired'], true) ? $reason : null;
    }

    /**
     * Re-authenticate before a destructive tool ("sudo" mode; audit finding F12).
     *
     * A superuser is asked for their password again -- and their authenticator code, when they have
     * two-factor on -- and, once it checks out, a short window is opened during which the guarded
     * actions (run SQL, restore, reset, download the database, impersonate, grant superuser) let
     * them through without asking again. AppController::_requireStepUp() sends them here and stashes
     * where they were headed; this sends them back.
     */
    public function stepUp(): ?Response
    {
        $this->Authorization->skipAuthorization();
        $identity = $this->request->getAttribute('identity');
        if ($identity === null) {
            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $user = $this->Users->get($identity->getIdentifier());
        // A second factor is asked for only when this account actually has one enrolled and 2FA is
        // switched on for the environment; in development, where it is off, the password alone.
        $needsCode = (bool)$user->get('secret_verified')
            && Configure::read('OneTimePasswordAuthenticator.login') !== false;

        if ($this->request->is('post')) {
            $passwordOk = (new DefaultPasswordHasher())->check(
                (string)$this->request->getData('password'),
                (string)$user->get('password'),
            );
            $codeOk = !$needsCode || $this->OneTimePasswordAuthenticator->verifyCode(
                (string)$user->get('secret'),
                trim((string)$this->request->getData('code')),
            );

            if ($passwordOk && $codeOk) {
                $session = $this->request->getSession();
                $session->write('stepUpAt', time());
                $return = $this->_localPath($session->read('stepUpReturn')) ?? '/admin';
                $session->delete('stepUpReturn');

                return $this->redirect($return);
            }

            $this->_throttled('step-up refused', (string)$user->get('username'));
            $this->Flash->error(__('That was not correct. Please try again.'));
        }

        $this->set('needsCode', $needsCode);

        return null;
    }

    /**
     * Send the two halves of an email-change request (audit finding F9): a confirmation link to
     * the new address, and a notice to the old one so its owner sees the change being made.
     */
    private function _sendEmailChange(EntityInterface $user, string $oldEmail, string $newEmail, string $token): void
    {
        $url = Router::url([
            'prefix' => false, 'plugin' => false, 'controller' => 'Users',
            'action' => 'confirmEmailChange', $user->get('id'), '?' => ['token' => $token],
        ], true);
        $mailerClass = Configure::read('Users.Email.mailerClass') ?: 'CakeDC/Users.Users';
        try {
            $this->getMailer($mailerClass)->send('emailChangeConfirmation', [$user, $newEmail, $url]);
            $this->getMailer($mailerClass)->send('emailChangeNotice', [$user, $oldEmail, $newEmail]);
        } catch (Throwable $e) {
            Log::error('[Users] could not send the email-change messages: ' . $e->getMessage());
        }
    }

    /**
     * Apply an email change once the link sent to the new address is followed (audit finding F9).
     *
     * Identified by user id in the path and a token in the query, so it works whether or not the
     * person is still signed in. The address is taken up only if the token matches, has not
     * expired, and no one else has claimed the address in the meantime.
     */
    public function confirmEmailChange(?string $id = null): ?Response
    {
        $this->Authorization->skipAuthorization();
        $token = (string)$this->request->getQuery('token');
        $user = $id !== null && $token !== ''
            ? $this->Users->find()->where(['id' => $id])->first()
            : null;

        $stored = $user?->get('additional_data');
        $change = is_array($stored) ? ($stored['email_change'] ?? null) : null;
        if (
            $user === null || !is_array($change)
            || empty($change['to']) || empty($change['token'])
            || !hash_equals((string)$change['token'], $token)
            || (int)($change['expires'] ?? 0) < time()
        ) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->Flash->error(__('That confirmation link has expired or already been used. Please request the change again.'));

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $newEmail = (string)$change['to'];
        $data = $user->get('additional_data');
        unset($data['email_change']);
        $user->set('additional_data', $data ?: null);

        if ($this->Users->exists(['email' => $newEmail, 'id !=' => $user->get('id')])) {
            // Claimed since the request; drop the pending change rather than collide.
            $this->Users->save($user);
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->Flash->error(__('That email address is now in use by another account. Your address was not changed.'));

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $user->set('email', $newEmail);
        if (!$this->Users->save($user)) {
            $this->Flash->error(__('Your email address could not be changed. Please try again.'));

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $this->Flash->success(__('Your email address is now {0}.', $newEmail));

        return $this->redirect(['action' => 'profile']);
    }

    /**
     * Turn on two-factor for the signed-in member who asked for it (audit finding F10).
     *
     * The opt-in half: admins and superusers are enrolled through the login flow's verify step
     * because it is mandatory for them, but a member who wants it comes here from their profile.
     * The screen shows a QR code for their authenticator app and asks for one code to prove the
     * app and the account agree before it is switched on -- an unverified secret protects nobody,
     * and worse, would lock the member out at the next sign-in against a code they never stored.
     *
     * Written straight through an update query rather than a full entity save: `secret` is not a
     * mass-assignable field, and there is no reason to run every user validation rule to set one
     * column.
     */
    public function twoFactorSetup(): ?Response
    {
        $this->Authorization->skipAuthorization();
        if (Configure::read('OneTimePasswordAuthenticator.login') === false) {
            // 2FA is turned off for this environment (e.g. development); nothing to set up.
            return $this->redirect(['action' => 'profile']);
        }
        $identity = $this->request->getAttribute('identity');
        if ($identity === null) {
            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $user = $this->Users->find()
            ->select(['id', 'email', 'secret', 'secret_verified'])
            ->where(['id' => $identity->getIdentifier()])
            ->first();
        if ($user === null) {
            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        if ($user->get('secret_verified')) {
            $this->Flash->success(__('Two-factor authentication is already on for your account.'));

            return $this->redirect(['action' => 'profile']);
        }

        // A fresh secret the first time through; the same one on a reload, so the QR the member is
        // part-way through scanning does not change under them.
        $secret = (string)$user->get('secret');
        if ($secret === '') {
            $secret = $this->OneTimePasswordAuthenticator->createSecret();
            // Not a save (see above), so not in Change History: that is no loss here, since the
            // history never records a `secret` (AuditTrail::NEVER_RECORDED) and nothing else changes.
            $this->Users->updateQuery()
                ->set(['secret' => $secret, 'secret_verified' => false])
                ->where(['id' => $user->get('id')])
                ->execute();
        }

        if ($this->request->is('post')) {
            $code = trim((string)$this->request->getData('code'));
            if ($this->OneTimePasswordAuthenticator->verifyCode($secret, $code)) {
                // Not a save either, so turning two-factor on is not in Change History.
                $this->Users->updateQuery()
                    ->set(['secret_verified' => true])
                    ->where(['id' => $user->get('id')])
                    ->execute();
                $this->Flash->success(__(
                    'Two-factor authentication is now on. You will be asked for a code each time you sign in.',
                ));

                return $this->redirect(['action' => 'profile']);
            }
            $this->Flash->error(__('That code did not match. Check your authenticator app and try again.'));
        }

        $this->set('secretDataUri', $this->OneTimePasswordAuthenticator->getQRCodeImageAsDataUri(
            (string)$user->get('email'),
            $secret,
        ));
        $this->set('secret', $secret);

        return null;
    }

    /**
     * Clear a user's two-factor secret (audit finding F10).
     *
     * The plugin ships this action but leaves it open to any signed-in user for any id, which
     * would let one member reset another's second factor. Gated here: a **superuser** may reset
     * anyone (the recovery path for a member who lost their device), and anyone else only their
     * own account. For a member that is how they turn 2FA off; for an admin, whose 2FA is
     * mandatory, it clears the device but not the requirement -- the next sign-in enrols them
     * afresh. The command-line `reset_two_factor` is the last resort when a locked-out superuser
     * has no one above them to do it.
     *
     * @param string|null $id The account to reset.
     */
    public function resetOneTimePasswordAuthenticator(?string $id = null): ?Response
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod(['post']);

        $identity = $this->request->getAttribute('identity');
        $isSuperuser = (bool)$identity?->get('is_superuser');
        if (!$isSuperuser && (string)$id !== (string)$identity?->getIdentifier()) {
            throw new ForbiddenException();
        }

        // An update query, not a save: `secret` is not mass-assignable and there is no reason to
        // validate a whole user to clear two columns. It skips Change History too -- which would
        // record only that secret_verified went false, never the secret (AuditTrail::NEVER_RECORDED).
        $this->Users->updateQuery()
            ->set(['secret' => null, 'secret_verified' => false])
            ->where(['id' => $id])
            ->execute();
        $this->Flash->success(__('Two-factor authentication has been reset.'));

        return $this->redirect($this->referer(['action' => 'profile']));
    }

    /**
     * Override the plugin trait's singleTokenLogin so that successful magic-link
     * authentication redirects to the URL stashed in users.additional_data
     * (under the `post_login_redirect` key) — letting callers like the meet
     * registration wizard send the user back to a specific page. Token validation
     * itself is handled by CakeDC/Auth's OneTimeTokenAuthenticator earlier in the
     * middleware chain; here we just dispatch the post-auth redirect.
     */
    public function singleTokenLogin(): ?Response
    {
        if (!$this->request->is('get') || !$this->request->getQuery('token')) {
            $this->Flash->error(__('Missing token.'));

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $identity = $this->Authentication->getIdentity();
        if (!$identity) {
            $this->Flash->error(__('Invalid or expired token. Please request a new one.'));

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $user = $this->Users->get($identity->getIdentifier());
        // additional_data is declared as json on the schema, so it round-trips as an array.
        $data = is_array($user->additional_data) ? $user->additional_data : [];
        if (!empty($data['post_login_redirect'])) {
            // An explicit destination (e.g. the invitation link) wins.
            $redirectUrl = $data['post_login_redirect'];
            unset($data['post_login_redirect']);
            $user->additional_data = $data ?: null;
            $user->setDirty('additional_data', true);
            $this->Users->save($user);
        } else {
            // Otherwise guide the member to finish onboarding — this makes any
            // login (e.g. a generic one-time link) resume where the invitation
            // link would have, not just the original invitation link.
            $redirectUrl = $this->_postLoginDestination($user) ?? '/';
        }

        return $this->redirect($redirectUrl);
    }

    /**
     * Override the plugin's confirmation-resend so it answers the same way whether or not the
     * account exists, and counts against the same throttle as the other account links. The
     * plugin's version says "User x was not found" and "User x is already active" -- two
     * different ways of confirming an address to somebody who is not its owner.
     */
    public function resendTokenValidation(): ?Response
    {
        $this->set('user', $this->Users->newEntity([], ['validate' => false]));
        if (!$this->request->is('post')) {
            return null;
        }

        $reference = trim((string)$this->request->getData('reference'));
        if (RequestThrottle::forAccountLinks()->hit($this->request, $reference)) {
            $this->_throttled('confirmation resend refused', $reference);
            $this->Flash->error($this->_tooManyRequests());

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        try {
            $this->Users->getBehavior('Password')->resetToken($reference, [
                'expiration'  => self::registrationTokenLife(),
                'checkActive' => true,
                'sendEmail'   => true,
                'type'        => 'email',
            ]);
        } catch (Throwable $e) {
            // Not found, already confirmed, or the mail did not go: none of which is the
            // visitor's business, and none of which changes the answer.
            Log::info('[Users] confirmation resend for ' . $reference . ' not sent: ' . $e->getMessage());
        }

        $this->Flash->success(__(
            'If that account exists and is still waiting to be confirmed, a new confirmation email is on its way.',
        ));

        return $this->redirect(UsersUrl::actionUrl('login'));
    }

    /**
     * Override the plugin trait's requestResetPassword so it copes with several
     * accounts sharing one email address (a legacy artifact — some users were
     * only differentiated by username). CakeDC's default picks the first matching
     * row via OR(username,email)->first(); here, when an email maps to more than
     * one account we render a "which account?" step (enter a username, or send a
     * reset link to every account on file). A single match behaves exactly as the
     * plugin default.
     */
    public function requestResetPassword(): ?Response
    {
        $this->set('user', $this->Users->newEntity([], ['validate' => false]));
        if (!$this->request->is('post')) {
            return null;
        }

        $reference = (string)$this->request->getData('reference');
        if (RequestThrottle::forAccountLinks()->hit($this->request, $reference)) {
            $this->_throttled('password reset refused', $reference);
            $this->Flash->error($this->_tooManyRequests());

            return $this->redirect(['action' => 'login']);
        }

        $handled = $this->_dispatchAccountLink(
            $reference,
            fn(\Cake\Datasource\EntityInterface $user) => $this->_sendResetToken($user)
        );
        if (!$handled) {
            return null; // disambiguation step rendered — stay on this page
        }

        // Generic message either way, so we never reveal which addresses exist.
        $this->Flash->success(__d(
            'cake_d_c/users',
            'If the account is valid, the system will send an instructional email to the address on record.'
        ));

        return $this->redirect(['action' => 'login']);
    }

    /**
     * Override the plugin trait's requestLoginLink with the same multiple-accounts
     * handling as requestResetPassword — sends a one-time login link to the chosen
     * account, or to every account sharing the entered email. See [[project-meet-guest-auth]].
     */
    public function requestLoginLink(): ?Response
    {
        if (!$this->request->is('post')) {
            return null;
        }

        $email = (string)$this->request->getData('email');
        if (RequestThrottle::forAccountLinks()->hit($this->request, $email)) {
            $this->_throttled('sign-in link refused', $email);
            $this->Flash->error($this->_tooManyRequests());

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $handled = $this->_dispatchAccountLink(
            $email,
            fn(EntityInterface $user) => $this->_sendLoginLinkToUser($user),
        );
        if (!$handled) {
            return null; // disambiguation step rendered — stay on this page
        }

        $this->Flash->success(__d(
            'cake_d_c/users',
            'If your user is registered in the system you will receive an email ' .
            'with a link so you can access your user area.'
        ));
        $this->setRequest($this->request->withoutData('email'));

        return $this->redirect(UsersUrl::actionUrl('login'));
    }

    /**
     * Shared driver for the "email me a link" flows (password reset + magic login
     * link) that resolves which account(s) a request targets when an email address
     * is shared by several users.
     *
     * Steps:
     *   - 0 or 1 matching account → send to it (or nothing) and finish.
     *   - >1 matching accounts, no choice made yet → render the disambiguation step
     *     (returns false so the caller re-renders the form).
     *   - A username was chosen → send only to that account (must belong to the set).
     *   - "Send to all" was chosen → send to every matching account.
     *
     * Usernames never contain '@' (verified), so passing a username to CakeDC's
     * OR(username,email) lookup targets exactly one account — letting us reuse the
     * unchanged plugin machinery (one email per account).
     *
     * @param string $entered The username/email the visitor typed.
     * @param callable $sendForUser fn(EntityInterface $user): void — sends the link to ONE account.
     * @return bool true when the request was handled (caller should redirect);
     *              false when the disambiguation step was rendered (caller should return).
     */
    private function _dispatchAccountLink(string $entered, callable $sendForUser): bool
    {
        $entered        = trim($entered);
        $chosenUsername = trim((string)$this->request->getData('username'));
        $sendAll        = !empty($this->request->getData('send_all'));

        $matches = $this->_matchingUsers($entered);

        // Second step: a specific username was entered — send to that one account.
        if ($chosenUsername !== '') {
            $target = null;
            foreach ($matches as $user) {
                if (strcasecmp((string)$user->username, $chosenUsername) === 0) {
                    $target = $user;
                    break;
                }
            }
            if ($target === null) {
                $this->Flash->error(
                    __('That username does not match any account using this email address.'),
                    ['key' => 'auth']
                );
                $this->_setDisambiguation($entered, count($matches));

                return false;
            }
            $sendForUser($target);

            return true;
        }

        // First step with a collision, and the visitor has not chosen "send to all".
        if (count($matches) > 1 && !$sendAll) {
            $this->_setDisambiguation($entered, count($matches));

            return false;
        }

        // Single match, no match, or an explicit "send to all my accounts".
        foreach ($matches as $user) {
            $sendForUser($user);
        }

        return true;
    }

    /** Expose the disambiguation state to the request-link templates. */
    private function _setDisambiguation(string $reference, int $count): void
    {
        $this->set('duplicateReference', $reference);
        $this->set('duplicateCount', $count);
    }

    /**
     * All accounts whose username OR email equals the entered value. An email
     * shared by several legacy accounts returns them all.
     *
     * @return array<\Cake\Datasource\EntityInterface>
     */
    private function _matchingUsers(string $reference): array
    {
        $reference = trim($reference);
        if ($reference === '') {
            return [];
        }

        return $this->Users->find()
            ->where(['OR' => [
                'Users.username' => $reference,
                'Users.email'    => $reference,
            ]])
            ->all()
            ->toList();
    }

    /** Send a password-reset link to one specific account (reuses CakeDC's behavior + mailer). */
    private function _sendResetToken(\Cake\Datasource\EntityInterface $user): void
    {
        try {
            $this->Users->getBehavior('Password')->resetToken($user->username, [
                'expiration'   => Configure::read('Users.Token.expiration'),
                'checkActive'  => false,
                'sendEmail'    => true,
                'ensureActive' => Configure::read('Users.Registration.ensureActive'),
                'type'         => 'password',
            ]);
        } catch (Throwable $e) {
            // Swallow per-account failures (e.g. inactive) — the caller shows a
            // generic message regardless, so we never leak account state.
            $this->log('[Users] reset token for "' . $user->username . '" failed: ' . $e->getMessage(), 'warning');
        }
    }

    /** Send a one-time login link to one specific account (reuses CakeDC's behavior + mailer). */
    private function _sendLoginLinkToUser(\Cake\Datasource\EntityInterface $user): void
    {
        try {
            $this->Users->sendLoginLink($user->username);
        } catch (Throwable $e) {
            $this->log('[Users] login link for "' . $user->username . '" not sent: ' . $e->getMessage(), 'warning');
        }
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Public-facing user actions
    // ──────────────────────────────────────────────────────────────────────────

    public function profile(): ?Response
    {
        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            $this->Flash->error(__('You must sign in to view your profile.'));

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        // Keep initial load lightweight — heavy sections are fetched via AJAX.
        $user = $this->Users->get($identity->id, contain: [
                'Locations' => ['finder' => 'translations'],
                'SwimGenders' => ['finder' => 'translations'],
                'ClubPrivacyPolicies',
                // Newest season first. Without an explicit order this comes back
                // in whatever order the rows happen to sit in — the primary key
                // is a UUID, so that is effectively random rather than even
                // chronological by insertion.
                'SeasonMemberships' => fn($q) => $q
                    ->contain(['Seasons', 'SeasonMembershipPackages'])
                    ->orderBy([
                        'Seasons.start_date' => 'DESC',
                        'Seasons.id'         => 'DESC',
                    ]),
            ]);

        $latestPolicy = $this->fetchTable('ClubPrivacyPolicies')->find('latest')->first();
        $currentSeason = $this->fetchTable('Seasons')->find('currentSeason')->first();

        $policyOutdated = $latestPolicy && ($user->club_privacy_policy_id !== $latestPolicy->id);

        $hasMembershipThisSeason = $currentSeason && $this->fetchTable('SeasonMemberships')->exists([
            'user_id'      => $identity->id,
            'season_id'    => $currentSeason->id,
            'is_cancelled' => false,
        ]);

        // Practice attendance vs package allowance, per active (non-cancelled) membership.
        $membershipStats = [];
        foreach ($user->season_memberships ?? [] as $m) {
            if (!empty($m->is_cancelled) || empty($m->season)) {
                continue;
            }
            $pkg    = $m->season_membership_package;
            // Measured over the package's own window, so a Fall-session member is
            // not averaged across the spring months they never signed up for.
            $stats  = SwimmerStats::loadPracticeStats((string)$identity->id, $m->season, $pkg);
            $weekly = $pkg && $pkg->weekly_practice_limit !== null ? (float)$pkg->weekly_practice_limit : null;
            $total  = $pkg && $pkg->total_practice_limit  !== null ? (float)$pkg->total_practice_limit  : null;
            $membershipStats[$m->id] = [
                'avg_per_week'   => (float)$stats['avg_per_week'],
                'total_attended' => (int)$stats['total_attended'],
                'weekly_limit'   => $weekly,
                'total_limit'    => $total,
                'eval'           => SwimmerStats::evaluatePackageAttendance(
                    (float)$stats['avg_per_week'], (int)$stats['total_attended'], $weekly, $total
                ),
            ];
        }

        $avatarPlaceholder = '/img/avatar_placeholder.png';

        // Group all service links by service_identifier
        $allServiceLinks = $this->fetchTable('UserSwimServices')->find()->where([
            'user_id' => $identity->id,
        ])->orderBy(['service_identifier' => 'ASC', 'created' => 'ASC'])->all()->toList();
        $swimServiceLinks = [];
        foreach ($allServiceLinks as $link) {
            $swimServiceLinks[$link->service_identifier][] = $link;
        }
        // Only services an admin has left on, and only if members may fetch at all.
        // The card itself still renders while the member has links, so they can see
        // and detach an identity after the feature is switched off.
        $swimFetchEnabled  = SwimServiceRegistry::memberFetchEnabled();
        $availableServices = $swimFetchEnabled ? SwimServiceRegistry::enabled() : [];

        $this->set(compact(
            'user',
            'latestPolicy',
            'currentSeason',
            'policyOutdated',
            'hasMembershipThisSeason',
            'avatarPlaceholder',
            'swimServiceLinks',
            'availableServices',
            'swimFetchEnabled',
            'membershipStats'
        ));
        // Read-only here. "Why can I not see that?" is the question a member has, and the answer
        // is never anything they can change on this page.
        $this->set('heldRoles', (new RoleDirectory())->forUser($user));
        $this->set('isCurrentUser', true);

        return null;
    }

    /**
     * AJAX endpoint — returns an HTML fragment for one profile section.
     * URL: /users/profile-section/{section}
     * Sections: club-roles, store-orders, events, awards, swimmer-stats, personal-bests, meet-history
     */
    public function profileSection(string $section): \Cake\Http\Response
    {
        $this->request->allowMethod(['get']);
        $this->viewBuilder()->disableAutoLayout();

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->response->withStatus(401)->withStringBody('');
        }

        // The queries themselves live in ProfileSectionLoader so the admin's view
        // of a member can render the identical fragment; this action is just the
        // signed-in member's door to them.
        $vars = (new ProfileSectionLoader())->load($section, (string)$identity->id, $this->lang);
        if ($vars === null) {
            return $this->response->withStatus(404)->withStringBody('');
        }

        $this->set($vars);
        $this->set('section', $section);

        return $this->render('profile_section');
    }

    public function updateAccount(): ?Response
    {
        $currentPrivacyPolicy = $this->fetchTable('ClubPrivacyPolicies')->find('latest')->first();
        $maxPhotoSize = $this->return_mb(ini_get('upload_max_filesize'));

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            $this->Flash->error(__('You must be signed in to update your account.'));

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $user = $this->Users->get($identity->id, contain: ['Locations']);
        $originalEmail = (string)$user->email;

        // The same screen, in two moods. An account that has never confirmed its details
        // arrives here because everything else redirects it here, so the fields it needs for
        // governing-body registration stop being optional and it has to tick the
        // affirmation. A member who simply came to change their phone number sees none of
        // that. Guests never reach this branch — completeProfile handles them, and it also
        // sets the password they do not have yet.
        $confirming = $user->needs_info_confirmation;

        // Everyone carried over from the old site holds a SHA-1 hash that can never verify,
        // so they arrive here by reset link or login link — and a login link leaves them with
        // no password at all. Offering one here is the difference between confirming once and
        // needing a link every time they sign in.
        $needsPassword = $user->needs_password;

        if ($this->request->is(['patch', 'post', 'put'])) {
            // Self-service edit of the *caller's own* record, so the accepted
            // fields must be an explicit allow-list. Patching raw request data
            // here was a privilege escalation: `role` is mass-assignable on the
            // User entity and the Admin prefix grants access to anyone whose role
            // is 'admin' or 'superuser', so any signed-in member could POST
            // role=admin to this action and reach the admin panel — including the
            // SQL console and backup restore. is_superuser was already blocked,
            // but it is not needed for that. Anything privilege-bearing
            // (role, is_superuser, active, id, password, tokens) must stay out.
            $allowed = [
                'first_name', 'last_name', 'username', 'email', 'phone',
                'date_of_birth', 'swim_gender_id', 'club_privacy_policy_id',
                'location_id', 'address_unit', 'photo', 'preferred_language',
            ];
            $posted = array_intersect_key($this->request->getData(), array_flip($allowed));
            if (array_key_exists('location_id', $posted)) {
                $posted['location_id'] = $this->_ownLocationId($posted['location_id'], $user->location_id);
            }
            // The language reaches the mail catalogue, so it is checked against the
            // configured locales rather than taken from the field as posted.
            if (array_key_exists('preferred_language', $posted)) {
                $posted['preferred_language'] = $this->_validLocale($posted['preferred_language']);
            }

            // A change of email is confirmed at the new address before it takes effect (audit
            // finding F9): the address is what password resets and sign-in links go to, so a
            // borrowed session must not be able to repoint it and keep the account. Hold the new
            // address aside; everything else is saved now, and the current email is left in place
            // until the link in the confirmation mail is followed.
            $emailChangeTo = null;
            if (array_key_exists('email', $posted)) {
                $submitted = trim((string)$posted['email']);
                if ($submitted !== '' && mb_strtolower($submitted) !== mb_strtolower($originalEmail)) {
                    $emailChangeTo = $submitted;
                }
                unset($posted['email']);
            }

            $user = $this->Users->patchEntity($user, $posted);
            $user->modified_by = $this->request->getAttribute('identity')?->id ?? 0;

            // A date of birth that is obviously wrong is rejected in either mood: it is
            // wrong for the same reasons whichever screen it was typed on.
            $data = $this->request->getData();
            if (array_key_exists('location_id', $posted)) {
                $data['location_id'] = $posted['location_id'];
            }
            $confirmErrors = [];
            $dobError = !empty($data['date_of_birth']) ? $this->_dateOfBirthError($data['date_of_birth']) : null;
            if ($dobError !== null) {
                $confirmErrors[] = $dobError;
            }
            // A new email is checked here, not by the entity (which never sees it): a bad address
            // or one already taken is reported now rather than after a confirmation link is sent.
            if ($emailChangeTo !== null) {
                if (!filter_var($emailChangeTo, FILTER_VALIDATE_EMAIL)) {
                    $confirmErrors[] = __('Please enter a valid email address.');
                    $emailChangeTo = null;
                } elseif ($this->Users->exists(['email' => $emailChangeTo, 'id !=' => $user->id])) {
                    $confirmErrors[] = __('That email address is already in use.');
                    $emailChangeTo = null;
                }
            }
            // A password is accepted in either mood. It is required only when the account has
            // none that works, so a member who just set one through a reset link is not asked
            // to invent a second one.
            $password = (string)($data['password'] ?? '');
            $confirm  = (string)($data['password_confirm'] ?? '');
            if ($password !== '' || $confirm !== '') {
                $policyError = PasswordPolicy::errorFor($password);
                if ($policyError !== null) {
                    $confirmErrors[] = $policyError;
                }
                if ($password !== $confirm) {
                    $confirmErrors[] = __('The passwords do not match.');
                }
            } elseif ($needsPassword) {
                $confirmErrors[] = __('Please choose a password so you can sign in again later.');
            }

            if ($confirming) {
                if (empty($data['date_of_birth'])) {
                    $confirmErrors[] = __('Date of birth is required.');
                }
                if (trim((string)($data['phone'] ?? '')) === '') {
                    $confirmErrors[] = __('Phone number is required.');
                }
                if (empty($data['location_id'])) {
                    $confirmErrors[] = __('Address is required.');
                }
                if (empty($data['swim_gender_id'])) {
                    $confirmErrors[] = __('Gender is required.');
                }
                if ($currentPrivacyPolicy && empty($data['providedPrivacyConsent'])) {
                    $confirmErrors[] = __('You must accept the privacy policy.');
                }
                if (empty($data['confirmedDetails'])) {
                    $confirmErrors[] = __('Please confirm that your details are correct.');
                }
                if (!$confirmErrors) {
                    $user->info_confirmed_at = $this->fetchTable('SiteSettings')->now();
                }
            }

            if ($confirmErrors) {
                $this->Flash->error(implode(' ', $confirmErrors));
                $genders = $this->Users->SwimGenders->listForIndividuals();
                $this->set(compact(
                    'user',
                    'currentPrivacyPolicy',
                    'maxPhotoSize',
                    'genders',
                    'confirming',
                    'needsPassword',
                ));

                return null;
            }

            // Set last, and only when one was given: the entity's mutator hashes on set, so
            // assigning an empty string would replace a good hash with a hash of nothing.
            if ($password !== '') {
                $user->password = $password;
            }

            // Stamp the pending change onto the record so it is saved in the same write. The token
            // is what the confirmation link carries back; it expires in a day, like the sign-in link.
            $emailToken = null;
            if ($emailChangeTo !== null) {
                $emailToken = bin2hex(random_bytes(16));
                $extra = is_array($user->additional_data) ? $user->additional_data : [];
                $extra['email_change'] = ['to' => $emailChangeTo, 'token' => $emailToken, 'expires' => time() + 86400];
                $user->additional_data = $extra;
                $user->setDirty('additional_data', true);
            }

            try {
                if ($this->Users->save($user)) {
                    // The session still holds the identity as it was when they signed in. Left
                    // alone, info_confirmed_at stays null in that copy and the gate in
                    // AppController sends them straight back here — confirmed in the database,
                    // stuck on this page until they log out and in again.
                    $this->Authentication->setIdentity($user);
                    $this->_applyLocalePreference($user->preferred_language);

                    // A new password here signs out this account's other sessions too (audit
                    // finding F18); this current one is re-stamped so it stays signed in.
                    if ($password !== '') {
                        $this->_invalidateOtherSessions((string)$user->id);
                    }

                    if ($emailChangeTo !== null && $emailToken !== null) {
                        $this->_sendEmailChange($user, $originalEmail, $emailChangeTo, $emailToken);
                        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                        $this->Flash->success(__('Your details are saved. Check {0} for a link to confirm your new email address — it stays {1} until you do.', $emailChangeTo, $originalEmail));
                    } else {
                        $this->Flash->success($confirming
                            ? __('Thank you — your details are confirmed.')
                            : __('Your account has been updated.'));
                    }

                    return $this->redirect(['action' => 'profile']);
                }
                $this->Flash->error(__('The form could not be saved. Please check for errors.'));
            } catch (\Exception $e) {
                $this->Flash->error(__('Could not save photo: {0}', $e->getMessage()));
            }
        }

        $genders = $this->Users->SwimGenders->listForIndividuals();
        $this->set(compact('user', 'currentPrivacyPolicy', 'maxPhotoSize', 'genders', 'confirming', 'needsPassword'));

        return null;
    }

    /**
     * First-login onboarding for guest accounts (e.g. created by an admin during
     * a manual registration). The member confirms their name, supplies their
     * date of birth and chooses a password; on success the guest flag is cleared
     * and they are returned to wherever they were headed (a validated local path,
     * typically the registration they were invited to complete).
     */

    /**
     * A posted address, if the member may save it, else the one they already have.
     *
     * Locations are shared rows and the form posts only the id, so taken as posted any member could
     * save any id and read the address back on their profile. The id must be their own or one this
     * session picked in the address widget (HereGeocoderService::mayUse()).
     */
    private function _ownLocationId(mixed $posted, mixed $current): mixed
    {
        return HereGeocoderService::mayUse($this->request->getSession(), $posted, $current) ? $posted : $current;
    }

    /**
     * A posted language, or null when it is not one the site is configured for.
     *
     * The value reaches the mail catalogue, so it cannot be taken on trust from
     * a form field.
     */
    private function _validLocale(mixed $value): ?string
    {
        $locale = is_string($value) ? trim($value) : '';
        $allowed = Configure::read('App.configuredLocales', ['en']);

        return in_array($locale, $allowed, true) ? $locale : null;
    }

    /**
     * Follow a saved language preference for the rest of the session, so the
     * site changes language the moment it is chosen rather than on the next
     * request that happens to carry ?lang=.
     */
    private function _applyLocalePreference(?string $locale): void
    {
        if ($locale === null) {
            return;
        }
        $this->request->getSession()->write('App.lang', $locale);
        $this->lang = $locale;
    }

    public function completeProfile(): ?Response
    {
        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        $user        = $this->Users->get($identity->get('id'), contain: ['Locations']);
        $askedFor    = $this->request->getData('redirect') ?? $this->request->getQuery('redirect');
        $hasRedirect = is_string($askedFor) && $askedFor !== '';
        $redirect    = $hasRedirect ? $this->_safeLocalRedirect($askedFor) : '';
        $genders              = $this->Users->SwimGenders->listForIndividuals();
        $currentPrivacyPolicy = $this->fetchTable('ClubPrivacyPolicies')->find('latest')->first();

        $needsPassword = $user->needs_password;
        // Registration records acceptance of the current release at step one, so
        // asking again here asks somebody to agree twice to the same document --
        // with the box already ticked, which only teaches them to skim it. Guests,
        // and members whose acceptance predates a newer release, still see it.
        $needsPrivacyConsent = $currentPrivacyPolicy
            && (string)$user->club_privacy_policy_id !== (string)$currentPrivacyPolicy->id;

        if ($this->request->is(['post', 'put'])) {
            $data     = $this->request->getData();
            $data['location_id'] = $this->_ownLocationId($data['location_id'] ?? null, $user->location_id);
            $password = (string)($data['password'] ?? '');
            $confirm  = (string)($data['password_confirm'] ?? '');

            $errors = [];
            if (trim((string)($data['first_name'] ?? '')) === '') { $errors[] = __('First name is required.'); }
            if (trim((string)($data['last_name'] ?? '')) === '')  { $errors[] = __('Last name is required.'); }
            if (empty($data['date_of_birth'])) {
                $errors[] = __('Date of birth is required.');
            } elseif ($dobError = $this->_dateOfBirthError($data['date_of_birth'])) {
                $errors[] = $dobError;
            }
            // Required for governing-body registration.
            if (trim((string)($data['phone'] ?? '')) === '')      { $errors[] = __('Phone number is required.'); }
            if (empty($data['location_id']))                      { $errors[] = __('Address is required.'); }
            if (empty($data['swim_gender_id']))                   { $errors[] = __('Gender is required.'); }
            if ($needsPrivacyConsent && empty($data['providedPrivacyConsent'])) { $errors[] = __('You must accept the privacy policy.'); }
            // Deliberately separate from the privacy consent: the fields arrive pre-filled
            // from the old site, so the risk is not a blank form but an inherited mistake
            // waved through. Ticking this is the member saying they read what was there.
            if (empty($data['confirmedDetails'])) { $errors[] = __('Please confirm that your details are correct.'); }
            // Only guests arrive here without a password. Somebody who registered
            // themselves chose one at step one, and asking again would look like
            // the first attempt had not taken.
            if ($needsPassword) {
                if (strlen($password) < 8) { $errors[] = __('Password must be at least 8 characters.'); }
                if ($password !== $confirm) { $errors[] = __('The passwords do not match.'); }
            }

            if (!$errors) {
                // The entity's password mutator hashes on set; manual validation
                // above covers the fields, so skip the create-oriented profiles.
                // photo/photo_dir/remove_photo are handled by the Proffer behavior
                // on save (an empty upload is ignored, so the photo stays optional).
                $fields = [
                    'first_name'     => trim((string)$data['first_name']),
                    'last_name'      => trim((string)$data['last_name']),
                    'date_of_birth'  => $data['date_of_birth'],
                    'phone'          => trim((string)($data['phone'] ?? '')),
                    'location_id'    => $data['location_id'] ?? null,
                    'address_unit'   => trim((string)($data['address_unit'] ?? '')) ?: null,
                    'swim_gender_id' => $data['swim_gender_id'] ?? null,
                    // Which language the club writes to them in. Validated against
                    // the configured locales so a posted value cannot set a locale
                    // the site does not have a catalogue for.
                    'preferred_language' => $this->_validLocale($data['preferred_language'] ?? null),
                    // Record consent against the current policy version (server-side,
                    // not the posted value).
                    'club_privacy_policy_id' => $currentPrivacyPolicy?->id,
                    'photo'          => $data['photo'] ?? null,
                    'remove_photo'   => $data['remove_photo'] ?? null,
                ];

                // Only set when one is being chosen. The key is omitted rather
                // than carried over, because the entity's mutator hashes whatever
                // it is given -- passing the stored hash back in would hash the
                // hash and lock them out of the account they are signed in to.
                if ($needsPassword) {
                    $fields['password'] = $password;
                }

                $user = $this->Users->patchEntity($user, $fields, ['validate' => false]);

                // Onboarding is over, by either route: an admin-created guest or
                // an account that registered itself and deferred these fields.
                $extra = is_array($user->additional_data) ? $user->additional_data : [];
                $wasSelfRegistered = !empty($extra[User::NEEDS_PROFILE]);
                unset($extra['is_guest'], $extra[User::NEEDS_PROFILE]);
                $user->additional_data = $extra ?: null;
                $user->setDirty('additional_data', true);
                $user->modified_by = $user->id;

                // They have now been shown their details and said they are right, which is
                // what info_confirmed_at records. Without it every later request would send
                // them straight back here.
                $user->info_confirmed_at = $this->fetchTable('SiteSettings')->now();

                if ($this->Users->save($user, ['checkRules' => false])) {
                    // Same reason as updateAccount: the session copy of this identity still
                    // says is_guest, so without this they land back on this screen after
                    // completing it.
                    $this->Authentication->setIdentity($user);

                    // Welcome + notice to executives, held back from registration
                    // until there is a name to greet and an account that can
                    // actually act on the "register for the season" invitation.
                    // Only for accounts that registered themselves: a guest was
                    // created by the club and already had an invitation.
                    if ($wasSelfRegistered) {
                        try {
                            (new EmailDispatcher())->dispatch(
                                'user.registered',
                                $user,
                                ['actor_id' => $user->id],
                            );
                        } catch (Throwable $e) {
                            Log::error('[Users] welcome trigger dispatch failed: ' . $e->getMessage());
                        }
                    }
                    $this->_applyLocalePreference($user->preferred_language);

                    $this->Flash->success(__('Thank you — your details are confirmed. Welcome!'));
                    // Somebody sent here mid-task (resumeMembership, say) goes back
                    // to it. Otherwise: most people who sign up while registration
                    // is open are signing up in order to register, so take them
                    // there rather than making them find it.
                    return $this->redirect($hasRedirect ? $redirect : $this->_onboardingDestination());
                }
                $this->Flash->error(__('Your profile could not be saved. Please try again.'));
            } else {
                $this->Flash->error(implode(' ', $errors));
            }
        }

        $this->set(compact(
            'user',
            'redirect',
            'genders',
            'currentPrivacyPolicy',
            'needsPassword',
            'needsPrivacyConsent',
        ));

        return null;
    }

    /**
     * The oldest and youngest a member's date of birth may plausibly claim.
     *
     * A wide band on purpose: this is not a policy about who may join, it is a filter for
     * the kind of value that is obviously a mistake. The wrong dates that came over from
     * the old site are of that kind — a year typed as 1900, or a two-digit year that landed
     * in the wrong century.
     */
    private const DOB_MAX_AGE = 110;
    private const DOB_MIN_AGE = 3;

    /**
     * Validates a submitted date of birth, returning the error to show or null.
     *
     * Emptiness is not an error here — the callers word "required" in their own context, and
     * one of them (registration) is happy to let the entity's own rules speak. The value can
     * arrive as a string, as the date parts a select trio posts, or already cast by the ORM.
     */
    private function _dateOfBirthError(mixed $value): ?string
    {
        // Anything date-like is asked for an unambiguous format rather than cast to string.
        // Chronos dates stringify to a localised short form — "7/20/69" — which then parses
        // as 2069: the very two-digit-year confusion this check exists to catch.
        if (is_object($value) && method_exists($value, 'format')) {
            $value = $value->format('Y-m-d');
        }

        if ($value instanceof DateTimeInterface) {
            $dob = DateTimeImmutable::createFromInterface($value);
        } else {
            if (is_array($value)) {
                $value = trim(($value['year'] ?? '') . '-' . ($value['month'] ?? '') . '-' . ($value['day'] ?? ''), '-');
            }
            $value = trim((string)$value);
            if ($value === '') {
                return null;
            }
            try {
                $dob = new DateTimeImmutable($value);
            } catch (\Throwable) {
                return __('That date of birth could not be read. Please use the date picker.');
            }
        }

        $today = new DateTimeImmutable('today');
        if ($dob > $today) {
            return __('That date of birth is in the future.');
        }

        $age = (int)$dob->diff($today)->y;
        if ($age > self::DOB_MAX_AGE) {
            return __('That date of birth would make you {0} years old — please check the year.', $age);
        }
        if ($age < self::DOB_MIN_AGE) {
            return __('That date of birth is too recent — please check the year.');
        }

        return null;
    }

    /**
     * Only permit redirecting to an in-app absolute path (prevents open redirects).
     */
    private function _safeLocalRedirect(?string $url): string
    {
        if (is_string($url) && str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $url;
        }
        return '/users/profile';
    }

    /**
     * Where someone lands once their account is finally in order.
     *
     * The season wizard when registration is open -- wanting to register is why
     * most people sign up in the first place, and the alternative is a profile
     * page that says nothing about the thing they came for. The home page when
     * nothing is open.
     */
    private function _onboardingDestination(): string
    {
        $season = $this->fetchTable('Seasons')->find('currentRegistrationSeason')->first();

        return $season ? '/seasons/register/' . $season->id : '/';
    }

    /**
     * Where a member should land after signing in when no explicit destination
     * was set: finish an outstanding registration (resumeMembership routes a
     * guest through profile completion first, then back to the registration), or
     * just complete their profile. Null when nothing is pending.
     */
    private function _postLoginDestination(User $user): ?string
    {
        $pending = $user->pending_registration;
        if ($pending) {
            return '/seasons/membership/' . $pending->id;
        }
        if (!$user->is_profile_complete) {
            return '/users/complete-profile';
        }
        if ($user->needs_info_confirmation) {
            return '/users/update-account';
        }

        return null;
    }

    /**
     * Activate an account from the link in the validation email.
     *
     * CakeDC puts this in RegisterTrait, which this controller does not use —
     * it replaces `register()` wholesale. The trait was therefore never pulled
     * in, and the URL the validation email points at simply 404'd, leaving every
     * self-registered account inactive with no way to activate it. The body is
     * the trait's, verbatim: `validate()` itself is already available here
     * (PasswordManagementTrait -> UserValidationTrait) and handles the expired,
     * already-used and already-active cases.
     *
     * @param string|null $token Validation token from the emailed link.
     * @return \Cake\Http\Response|null
     */
    public function validateEmail(?string $token = null): ?Response
    {
        // Following the link only shows a button; pressing it confirms. School and company mail
        // filters open every link in a message as it arrives, so a link that activates on GET
        // confirms any address a bot typed in at one of them, no person involved -- which is how
        // the "never finished" card filled with bots at real people's work addresses
        // (December 2026). A filter fetches; it does not press buttons.
        if (!$this->request->is('post')) {
            $pending = $token === null ? null : $this->Users->find()
                ->select(['id', 'token_expires'])
                ->where(['token' => $token, 'active' => false])
                ->first();
            $this->set([
                'token' => $token,
                'state' => match (true) {
                    $pending === null => 'unknown',
                    $pending->get('token_expires') !== null && $pending->get('token_expires')->isPast() => 'expired',
                    default => 'ready',
                },
                'title' => __('Confirm your email address'),
            ]);

            return $this->render('confirm_email');
        }

        return $this->validate('email', $token);
    }

    /**
     * Route the CakeDC email-validation event: sign them in, then finish signing up.
     *
     * The plugin activates the account and sends them to the login form. For an
     * account created by our two-step registration that is a dead end -- they
     * have proved they own the address, and the half of the form we deferred is
     * still outstanding -- so they are signed in here and taken straight to it.
     * An array as the event's result is the plugin's own way of overriding the destination.
     *
     * Guests and anyone whose profile is already complete keep the plugin's
     * behaviour untouched.
     *
     * The destination goes back through `setResult()`: a listener's return value is deprecated
     * since CakePHP 5.2, and the plugin reads `getResult()` either way.
     */
    public function afterEmailTokenValidation(EventInterface $event): void
    {
        $partial = $event->getData('user');
        $id      = $partial?->get('id');
        if (!$id) {
            return;
        }

        // Re-read rather than trust what the event carries: RegisterBehavior
        // finds the account with select(['token_expires','id','active','token']),
        // so additional_data is absent and every profile looks complete. The
        // identity written to the session has to be the whole record anyway.
        $user = $this->Users->get($id);
        if ($user->is_profile_complete) {
            return;
        }

        $this->Authentication->setIdentity($user);

        $event->setResult([
            'prefix' => false, 'plugin' => null, 'controller' => 'Users', 'action' => 'completeProfile',
        ]);
    }

    /**
     * @inheritDoc
     */
    public function implementedEvents(): array
    {
        return parent::implementedEvents() + [
            UsersPlugin::EVENT_AFTER_EMAIL_TOKEN_VALIDATION => 'afterEmailTokenValidation',
            UsersPlugin::EVENT_AFTER_LOGIN => 'afterLogin',
            UsersPlugin::EVENT_AFTER_LOGIN_FAILURE => 'afterLoginFailure',
        ];
    }

    /**
     * A wrong password counts against (username, address). The refusal itself is in
     * beforeFilter(), where it can run before the plugin's login does.
     */
    public function afterLoginFailure(EventInterface $event): void
    {
        $username = (string)$this->request->getData('username');
        if (RequestThrottle::forLogin()->hit($this->request, $username)) {
            $this->_throttled('sign-in locked after repeated failures', $username);
        }
    }

    /**
     * Send somebody straight to the practice that is running as they sign in.
     *
     * A coach, an executive or a season member signing in mid-practice is nearly always there for
     * attendance, the stopwatch or a photograph of the board, none of which is on the home page.
     * Three taps saved, on a phone, at the side of a pool.
     *
     * It gives way to everything with a better claim, in this order:
     *
     * - an explicit `?redirect=`, because somebody following a link to a page and being asked to
     *   sign in first must land on the page they asked for;
     * - anything {@see self::_postLoginDestination()} returns, which is not a preference but an
     *   outstanding obligation -- a half-finished registration, a profile that has to be completed
     *   before the rest of the site will work.
     *
     * An array set as the event's result is the plugin's own way of overriding the destination;
     * leaving it unset leaves its behaviour untouched.
     */
    public function afterLogin(EventInterface $event): void
    {
        // A remembered password wipes the strikes; see RequestThrottle::forget().
        RequestThrottle::forLogin()->forget($this->request, (string)$this->request->getData('username'));

        if ((string)$this->request->getQuery('redirect') !== '') {
            return;
        }

        // The plugin hands the identified user to the event; the request attribute is not
        // necessarily set yet at this point in the login.
        $identified = $event->getData('user');
        $userId = is_array($identified)
            ? ($identified['id'] ?? null)
            : ($identified?->get('id') ?? $this->request->getAttribute('identity')?->getIdentifier());
        if ($userId === null) {
            return;
        }

        $user = $this->Users->find()->where(['Users.id' => $userId])->first();
        if (!$user instanceof User || $this->_postLoginDestination($user) !== null) {
            return;
        }

        $practice = (new OngoingPractice())->forUser($user);
        if ($practice === null) {
            return;
        }

        // Say why they are not where they expected to be. Landing somewhere unasked-for with no
        // explanation is how a helpful redirect gets reported as a bug.
        $this->Flash->success(__('A practice is on right now, so here it is.'));

        $event->setResult([
            'prefix' => false,
            'plugin' => null,
            'controller' => 'SeasonPractices',
            'action' => 'view',
            $practice->get('id'),
        ]);
    }

    /**
     * Step one of self-registration: credentials and consent, nothing else.
     *
     * The rest of the member's details -- name, date of birth, gender, phone,
     * address, photo -- are collected on completeProfile once they have clicked
     * the link in the validation email, which activates the account and signs
     * them in. Splitting it that way keeps the address geocoder, which bills the
     * club per lookup against a third-party API, behind a verified sign-in
     * instead of on a page anyone on the internet can type into.
     */
    public function register(): ?Response
    {
        if ($this->Authentication->getIdentity()) {
            $this->Flash->error(__('You already have an account on our site.'));

            return $this->redirect($this->referer());
        }

        $currentRelease = $this->fetchTable('ClubPrivacyPolicies')->find('latest')->first();
        $this->set('currentRelease', $currentRelease);

        $user = $this->Users->newEmptyEntity();
        // Set before the post is read, so every way back to the form carries a fresh one. A form
        // redrawn after a refusal is backdated: its fill time was paid on the first attempt.
        $this->set('formTimer', self::registrationTimer()->issue($this->request->is('post')));
        if ($this->request->is('post')) {
            $data  = $this->request->getData();
            $email = trim((string)($data['email'] ?? ''));

            // A filled honeypot is a script, and gets the ordinary success message and no
            // account: a bot told why it was refused simply tunes itself until it gets through.
            // The throttle is honest, because a person can hit it.
            if (trim((string)($data[self::REGISTRATION_HONEYPOT] ?? '')) !== '') {
                $this->_throttled('registration honeypot', $email);
                $this->Flash->success($this->_registeredMessage($email));

                return $this->redirect(['action' => 'login']);
            }
            // The honeypot catches the scripts that fill every field; the timer catches the ones
            // that post the instant the page loads, or replay a form fetched hours ago. Too fast is
            // as silent as the honeypot. A missing or stale form is said plainly, because a person
            // gets one by leaving the tab open overnight.
            $timing = self::registrationTimer()->check($this->request);
            if ($timing === FormTimer::TOO_FAST) {
                $this->_throttled('registration too fast', $email);
                $this->Flash->success($this->_registeredMessage($email));

                return $this->redirect(['action' => 'login']);
            }
            if ($timing !== null) {
                $this->Flash->error(__('This form had expired. Please fill it in again.'));
                $this->set('user', $user);

                return null;
            }
            if (RequestThrottle::forRegistration()->hit($this->request, $email)) {
                $this->_throttled('registration refused', $email);
                $this->Flash->error($this->_tooManyRequests());
                $this->set('user', $user);

                return null;
            }

            if ($currentRelease && empty($data['providedPrivacyConsent'])) {
                $this->Flash->error(__('You must accept the privacy policy.'));
                $this->set('user', $user);

                return null;
            }
            if ((string)($data['password'] ?? '') !== (string)($data['password_confirm'] ?? '')) {
                $this->Flash->error(__('The passwords do not match.'));
                $this->set('user', $user);

                return null;
            }

            $user = $this->Users->patchEntity($user, [
                'username' => trim((string)($data['username'] ?? '')),
                'email'    => trim((string)($data['email'] ?? '')),
                'password' => (string)($data['password'] ?? ''),
            ], ['validate' => 'signup']);

            $user->club_privacy_policy_id = $currentRelease?->id;

            // What is still owed. Until this is cleared by completeProfile every
            // signed-in request routes them back there (see _postLoginDestination).
            $user->additional_data = [User::NEEDS_PROFILE => true];

            // Email validation, the way CakeDC's own registration does it: the
            // account stays inactive and carries a token until the address is
            // confirmed by clicking the link.
            //
            // Deliberate: an address nobody can receive mail at should not end up
            // holding a working account.
            $user->set('active', false);
            $user->updateToken(self::registrationTokenLife());

            if ($this->Users->save($user)) {
                // The welcome and the notice to executives (event: user.registered)
                // are deliberately NOT sent here. At this point the account is a
                // username and an address: the welcome would greet nobody by name,
                // invite them to register for a season they cannot register for
                // while inactive, and arrive in the same breath as the mail asking
                // them to confirm the address. It is dispatched from
                // completeProfile instead, once there is a member to welcome.

                // Sent directly rather than through the trigger system: this mail
                // is what activates the account, so an administrator switching a
                // notification off must not be able to lock every new member out.
                try {
                    $mailerClass = Configure::read('Users.Email.mailerClass') ?: 'CakeDC/Users.Users';
                    $this->getMailer($mailerClass)->send('validation', [$user, []]);
                } catch (Throwable $e) {
                    Log::error('[Users] could not send the validation email: ' . $e->getMessage());
                }

                $this->Flash->success($this->_registeredMessage($user->email));

                return $this->redirect(['action' => 'login']);
            }
            // The form is hand-written fields rather than Form->control(), so nothing beside them
            // shows a rule's message: say each one here, or a refused username or a weak password
            // reads as an unexplained failure.
            $reasons = [];
            $errors = $user->getErrors();
            array_walk_recursive($errors, function ($message) use (&$reasons): void {
                $reasons[] = (string)$message;
            });
            $this->Flash->error(trim(
                __('Your account could not be created. Please, try again.')
                . ' ' . implode(' ', array_unique($reasons)),
            ));
        }

        $this->set('user', $user);

        return null;
    }

    /** The fill-time check on the registration form, signed apart from the contact form's. */
    private static function registrationTimer(): FormTimer
    {
        return new FormTimer('registration');
    }

    private function _registeredMessage(string $email): string
    {
        return __(
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one sentence, one msgid
            'Your account has been created. Check {0} for a message from us and click the link inside — it confirms your address, signs you in, and takes you to the short form that finishes your profile.',
            $email,
        );
    }

    /**
     * How long a link that confirms an address stays usable, in seconds.
     *
     * Deliberately not `Users.Token.expiration`: that one is the password reset's, where a short
     * window is the security property, and the plugin shares a single hour between the two. See
     * config/users.php.
     */
    public static function registrationTokenLife(): int
    {
        return (int)(Configure::read('Users.Token.registrationExpiration')
            ?: Configure::read('Users.Token.expiration')
            ?: 3600);
    }

    /** The one honest refusal every throttled door shows; a person can hit it, so it says so. */
    private function _tooManyRequests(): string
    {
        return __(
            'Too many requests from your connection or for this address. Please wait a little while and try again.',
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Admin CRUD actions
    // ──────────────────────────────────────────────────────────────────────────

    public function index(): void
    {
        $q = trim((string)$this->request->getQuery('q'));

        $query = $this->Users->find()->contain(['Locations']);
        if ($q !== '') {
            // Match name / email / username. Columns are qualified with Users.*
            // because the WhoDidIt behaviour self-joins CreatedBy/ModifiedBy
            // (which also carry first_name/last_name/email).
            $like = '%' . $q . '%';
            $query->where(['OR' => [
                'Users.first_name LIKE'  => $like,
                'Users.last_name LIKE'   => $like,
                'Users.email LIKE'       => $like,
                'Users.username LIKE'    => $like,
                "CONCAT(Users.first_name, ' ', Users.last_name) LIKE" => $like,
            ]]);
        }

        $users = $this->paginate($query);
        $this->set(compact('users', 'q'));
    }

    /**
     * @param string|null $id User id.
     *   Untyped because the CakeDC parent is, and the router cannot coerce a segment to `mixed`.
     * @return \Cake\Http\Response|null
     */
    public function view($id = null): ?Response // phpcs:ignore SlevomatCodingStandard.TypeHints.ParameterTypeHint
    {
        $authenticatedUser = Configure::read('GlobalAuth');

        if (empty($authenticatedUser)) {
            $this->Flash->error(__('You must sign in before attempting to access this page.'));

            return $this->redirect(UsersUrl::actionUrl('login'));
        }

        if (empty($id)) {
            $id = $authenticatedUser->id ?? $authenticatedUser['id'];
        }

        $authId = $authenticatedUser['id'] ?? ($authenticatedUser->id ?? null);
        if (!$this->isAdmin && $id != $authId) {
            throw new NotFoundException(__('Invalid {0}', __('user')));
        }

        $user = $this->Users->get($id, contain: [
                'Locations',
                'ClubAwardRecipients', 'ClubAssets', 'ClubExecutives' => ['Seasons', 'ClubExecutiveRoles'],
                'ClubCoaches', 'ClubCommitteeMembers', 'ClubEventParticipants',
                'SeasonMemberships',
            ]);

        $this->set('authenticatedUser', $authenticatedUser);
        $this->set('user', $user);

        return null;
    }

    public function add(): ?Response
    {
        $user = $this->Users->newEmptyEntity();
        if ($this->request->is('post')) {
            $user = $this->Users->patchEntity($user, $this->request->getData(), ['fields' => self::ADD_FIELDS]);
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $user->created_by = $userId;
            $user->modified_by = $userId;

            if ($this->Users->save($user)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->adminUrl('index'));
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }

        $genders = $this->Users->SwimGenders->listForIndividuals();
        $this->set(compact('user', 'genders'));

        return null;
    }

    /**
     * What the admin account forms save: the fields templates/Admin/Users/add.php and edit.php
     * show, and nothing else. Without a list, patchEntity() took every assignable field posted, so
     * a hand-made request could set what no form offers: a coach's payout account, the
     * verification tokens, the two-factor secret. Superuser is never in it; edit() sets it apart.
     */
    protected const ADD_FIELDS = [
        'username', 'email', 'password',
        'first_name', 'last_name', 'swim_gender_id', 'date_of_birth', 'phone',
        'location_id', 'address_unit', 'photo', 'remove_photo',
    ];

    /** The edit form has the add form's fields, and the switch that lets an account sign in. */
    protected const EDIT_FIELDS = [...self::ADD_FIELDS, 'active'];

    /**
     * Whether to refuse this change because the account is a superuser's and the editor is not.
     *
     * A superuser's account holds the keys to the whole site, so only another superuser may change
     * its email or password or switch it off. Otherwise any administrator or executive could take
     * it over: change the address, reset the password, and sign in as the superuser.
     */
    protected function refusesSuperuserTarget(EntityInterface $user): bool
    {
        if (!$user->get('is_superuser') || $this->_actorIsSuperuser()) {
            return false;
        }
        $this->Flash->error(__('Only a superuser can change a superuser\'s account.'));

        return true;
    }

    /** Whether the person making this request is a superuser. */
    private function _actorIsSuperuser(): bool
    {
        $identity = $this->request->getAttribute('identity');

        return (bool)$identity?->get('is_superuser') || $identity?->get('role') === 'superuser';
    }

    /** Whether the record being edited is the editor's own account. */
    private function _isSelf(\Cake\Datasource\EntityInterface $user): bool
    {
        return (string)$user->get('id')
            === (string)$this->request->getAttribute('identity')?->get('id');
    }

    /**
     * What is reachable as a URL on this controller.
     *
     * Two kinds of public method here are not endpoints and should never have been routable.
     *
     * The plugin's traits expose helpers that happen to be public because the controller calls
     * them: `getUsersTable()` hands back a table object and `validateReCaptcha()` a boolean, and
     * CakePHP rejects both as action return values — so visiting either produced a 500 rather than
     * the "no such page" it actually is. `registrationTokenLife()` is one of ours and fell into
     * exactly the same hole: public so the admin controller can read it, and an int is no more a
     * response than a table is. The smoke test caught it the day it was written.
     *
     * The passkey actions need a library this application does not ship. Routing them means every
     * one answers with a fatal about a missing class, which tells a visitor nothing and a would-be
     * attacker a little.
     *
     * Denying them turns five 500s into honest 404s. It changes nothing for any real user: no
     * screen here links to any of them.
     */
    public function isAction(string $action): bool
    {
        $helpers = ['getUsersTable', 'validateReCaptcha', 'registrationTokenLife'];
        if (in_array($action, $helpers, true)) {
            return false;
        }

        if (
            str_starts_with(strtolower($action), 'webauthn')
            && !class_exists('Webauthn\\PublicKeyCredentialRpEntity')
        ) {
            return false;
        }

        return parent::isAction($action);
    }

    public function edit(?string $id = null): ?Response
    {
        $user = $this->Users->get($id, contain: ['Locations']);
        if ($this->refusesSuperuserTarget($user)) {
            return $this->redirect($this->adminUrl('index'));
        }
        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->request->getData();
            if (empty($data['password'])) {
                unset($data['password']);
            }
            $user = $this->Users->patchEntity($user, $data, ['fields' => self::EDIT_FIELDS]);
            $user->modified_by = $this->request->getAttribute('identity')?->id ?? 0;

            // Superuser is deliberately not mass-assignable, so it is set here or
            // not at all: only a superuser may grant or revoke it, and not on
            // their own account. With one superuser on most sites, demoting
            // yourself would close the only door that can reopen it.
            if ($this->_actorIsSuperuser() && !$this->_isSelf($user)) {
                $grantingSuperuser = !empty($data['is_superuser']) && !$user->get('is_superuser');
                if ($grantingSuperuser && !$this->_hasRecentStepUp()) {
                    // Granting superuser is one of the actions that needs a fresh re-auth (F12).
                    $this->request->getSession()->write('stepUpReturn', '/admin/users/edit/' . $user->get('id'));

                    return $this->redirect([
                        'prefix' => false, 'plugin' => false, 'controller' => 'Users', 'action' => 'stepUp',
                    ]);
                }
                $user->set('is_superuser', !empty($data['is_superuser']), ['guard' => false]);
            }

            if ($this->Users->save($user)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->adminUrl('index'));
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }

        $genders = $this->Users->SwimGenders->listForIndividuals();
        $canGrantSuperuser = $this->_actorIsSuperuser() && !$this->_isSelf($user);
        $this->set(compact('user', 'genders', 'canGrantSuperuser'));

        return null;
    }

    /**
     * Delete an account, after showing exactly what that costs.
     *
     * GET renders the confirmation; POST does it. Superuser-only, enforced in
     * config/permissions.php for every admin `delete`.
     *
     * A confirmation screen rather than a browser dialog because the honest
     * warning does not fit in one: deleting a member does not tidily remove
     * their history. Three tables cascade, the swim times they appear in are
     * detached and kept, and everything else -- registrations, payments, orders,
     * roles, attendance -- keeps pointing at an id that no longer exists. The
     * screen lists what this particular account actually holds, so the decision
     * is made against the record rather than against the word "delete".
     */
    public function delete($id = null): \Cake\Http\Response|null
    {
        $this->request->allowMethod(['get', 'post', 'delete']);
        $user = $this->Users->get($id);

        if ($this->request->is(['post', 'delete'])) {
            if ($this->Users->delete($user)) {
                $this->Flash->success(__('{0} has been deleted.', $user->full_name ?: $user->username));
            } else {
                $this->Flash->error(__('The record could not be deleted. Please, try again.'));
            }

            return $this->redirect($this->adminUrl('index'));
        }

        $summary = (new UserMergeService(ConnectionManager::get('default')))->contentSummary((string)$user->id);
        $this->set(compact('user', 'summary'));
        $this->set('contentLabels', $this->contentLabels());

        return null;
    }

    /**
     * Merge a duplicate user account into another. Three GET stages driven by
     * query params (pick A → pick B → review) plus a POST that performs the
     * merge. The OLDER account always survives; field values default to the
     * more recent record where they differ.
     *
     * Admin-only (reachable at /admin/users/merge via the Admin fallback route).
     */
    public function merge(): ?Response
    {
        if (!$this->isAdmin) {
            throw new NotFoundException();
        }
        $this->request->allowMethod(['get', 'post']);

        $service = new UserMergeService(ConnectionManager::get('default'));

        // ── Perform the merge ──────────────────────────────────────────────────
        if ($this->request->is('post')) {
            return $this->performMerge($service);
        }

        // ── GET: determine which stage we're on ────────────────────────────────
        $aId = $this->request->getQuery('a');
        $bId = $this->request->getQuery('b');
        $q   = trim((string)$this->request->getQuery('q'));

        $contain = ['SwimGenders', 'Locations'];
        $userA = $aId ? $this->Users->get($aId, contain: $contain) : null;
        $userB = ($aId && $bId) ? $this->Users->get($bId, contain: $contain) : null;

        if ($userA && $userB) {
            // Review stage — older survives, newer is removed.
            [$survivor, $loser] = $this->orderByAge($userA, $userB);
            $fields = $this->buildMergeFields($survivor, $loser);
            $this->set([
                'stage'           => 'review',
                'survivor'        => $survivor,
                'loser'           => $loser,
                'fields'          => $fields,
                'survivorSummary' => $service->contentSummary($survivor->id),
                'loserSummary'    => $service->contentSummary($loser->id),
                'contentLabels'   => $this->contentLabels(),
            ]);
        } else {
            // Pick stage — search for the account to merge (candidates + suggestions).
            $suggested = $userA ? $this->findDuplicateCandidates($userA) : [];
            $candidates = $q !== '' ? $this->searchUsers($q, array_filter([$aId])) : [];
            $this->set([
                'stage'      => $userA ? 'pickB' : 'pickA',
                'userA'      => $userA,
                'q'          => $q,
                'suggested'  => $suggested,
                'candidates' => $candidates,
            ]);
        }

        $this->viewBuilder()->setTemplate('merge');

        return null;
    }

    /**
     * Execute the merge from the confirmed review form.
     */
    private function performMerge(UserMergeService $service): ?Response
    {
        $data       = $this->request->getData();
        $survivorId = (string)($data['survivor_id'] ?? '');
        $loserId    = (string)($data['loser_id'] ?? '');

        if ($survivorId === '' || $loserId === '' || $survivorId === $loserId) {
            $this->Flash->error(__('Two distinct accounts are required to merge.'));

            return $this->redirect($this->adminUrl('merge'));
        }

        $survivor = $this->Users->get($survivorId, contain: ['Locations']);
        $loser    = $this->Users->get($loserId, contain: ['Locations']);

        // Safety: never delete the account you're signed in as, or a superuser.
        $identityId = $this->request->getAttribute('identity')?->id ?? null;
        if ($loserId === (string)$identityId) {
            $this->Flash->error(__('You cannot merge away your own signed-in account. Sign in as another admin.'));

            return $this->redirect($this->adminUrl('merge') . '?a=' . $survivorId . '&b=' . $loserId);
        }
        if (!empty($loser->is_superuser)) {
            $this->Flash->error(__('The account to be removed is a superuser. Resolve this manually to avoid losing administrator access.'));

            return $this->redirect($this->adminUrl('merge') . '?a=' . $survivorId . '&b=' . $loserId);
        }

        $columnValues = $this->resolveFieldValues($survivor, $loser, (array)($data['field'] ?? []));

        try {
            $moved = $service->merge($survivorId, $loserId, $columnValues);
            $total = array_sum($moved);
            $this->Flash->success(__(
                'Accounts merged: “{0}” was merged into “{1}”. {2} related record(s) were re-associated.',
                trim(($loser->first_name ?? '') . ' ' . ($loser->last_name ?? '')) ?: $loser->username,
                trim(($survivor->first_name ?? '') . ' ' . ($survivor->last_name ?? '')) ?: $survivor->username,
                $total,
            ));

            return $this->redirect($this->adminUrl('view', $survivorId));
        } catch (Throwable $e) {
            $this->log('User merge failed: ' . $e->getMessage(), 'error');
            $this->Flash->error(__('The merge could not be completed: {0}', $e->getMessage()));

            return $this->redirect($this->adminUrl('merge') . '?a=' . $survivorId . '&b=' . $loserId);
        }
    }

    /**
     * Order two users so the OLDER (by created, then modified) is the survivor.
     *
     * @return array{0:\App\Model\Entity\User,1:\App\Model\Entity\User} [survivor, loser]
     */
    private function orderByAge($userA, $userB): array
    {
        $ts = fn($u) => ($u->created ?? $u->modified)?->getTimestamp() ?? PHP_INT_MAX;

        return $ts($userA) <= $ts($userB) ? [$userA, $userB] : [$userB, $userA];
    }

    /**
     * Field descriptors for the side-by-side review. Each row carries display
     * values for both accounts, whether they differ, and the default choice
     * (the more recent account's value when it differs and is non-empty).
     *
     * @return array<int,array<string,mixed>>
     */
    private function buildMergeFields($survivor, $loser): array
    {
        // key => [label, raw-extractor, display-extractor]
        $raw = fn(string $col) => fn($u) => $u->get($col);
        $specs = [
            'first_name'         => [__('First name'), $raw('first_name'), $raw('first_name')],
            'last_name'          => [__('Last name'), $raw('last_name'), $raw('last_name')],
            'email'              => [__('Email'), $raw('email'), $raw('email')],
            'username'           => [__('Username'), $raw('username'), $raw('username')],
            'phone'              => [__('Phone'), $raw('phone'), $raw('phone')],
            'date_of_birth'      => [__('Date of birth'),
                fn($u) => $u->date_of_birth?->format('Y-m-d'),
                fn($u) => $u->date_of_birth?->format('Y-m-d')],
            'swim_gender_id'     => [__('Gender'), $raw('swim_gender_id'),
                fn($u) => $u->swim_gender->name ?? ($u->swim_gender_id ? '#' . $u->swim_gender_id : null)],
            'preferred_language' => [__('Preferred language'), $raw('preferred_language'), $raw('preferred_language')],
            'address'            => [__('Address'),
                fn($u) => ($u->location_id ?? '') . '|' . ($u->address_unit ?? ''),
                fn($u) => $u->address_line],
            'photo'              => [__('Photo'),
                fn($u) => ($u->photo ?? '') . '|' . ($u->photo_dir ?? ''),
                fn($u) => $u->photo ? ($u->photoUrl ?? $u->photo) : null],
        ];

        $rows = [];
        foreach ($specs as $key => [$label, $rawFn, $dispFn]) {
            $rawS = $rawFn($survivor);
            $rawL = $rawFn($loser);
            $differ = (string)$rawS !== (string)$rawL;
            // Default to the newer record (loser) when it differs and is non-empty;
            // otherwise keep the survivor's value so we never blank real data.
            $default = ($differ && $rawL !== null && $rawL !== '' && $rawL !== '|') ? 'loser' : 'survivor';
            $rows[] = [
                'key'             => $key,
                'label'           => $label,
                'survivorDisplay' => $dispFn($survivor),
                'loserDisplay'    => $dispFn($loser),
                'differ'          => $differ,
                'default'         => $default,
            ];
        }

        return $rows;
    }

    /**
     * Map the posted per-field choices to concrete users column => value pairs.
     *
     * @param array<string,string> $choices key => 'survivor'|'loser'
     * @return array<string,mixed>
     */
    private function resolveFieldValues($survivor, $loser, array $choices): array
    {
        // key => the users columns it writes.
        $columns = [
            'first_name'         => ['first_name'],
            'last_name'          => ['last_name'],
            'email'              => ['email'],
            'username'           => ['username'],
            'phone'              => ['phone'],
            'date_of_birth'      => ['date_of_birth'],
            'swim_gender_id'     => ['swim_gender_id'],
            'preferred_language' => ['preferred_language'],
            'address'            => ['location_id', 'address_unit'],
            'photo'              => ['photo', 'photo_dir'],
        ];

        $values = [];
        foreach ($columns as $key => $cols) {
            $source = ($choices[$key] ?? 'survivor') === 'loser' ? $loser : $survivor;
            foreach ($cols as $col) {
                $val = $source->get($col);
                if ($col === 'date_of_birth' && $val !== null) {
                    $val = $val->format('Y-m-d');
                }
                $values[$col] = $val;
            }
        }

        return $values;
    }

    /**
     * Suggest likely duplicates of $user: shared birthdate, phone, or exact name.
     *
     * @return \App\Model\Entity\User[]
     */
    private function findDuplicateCandidates($user): array
    {
        $or = [];
        if (!empty($user->date_of_birth)) {
            $or['Users.date_of_birth'] = $user->date_of_birth->format('Y-m-d');
        }
        if (!empty($user->phone)) {
            $or['Users.phone'] = $user->phone;
        }
        if (!empty($user->first_name) && !empty($user->last_name)) {
            $or[] = ['Users.first_name' => $user->first_name, 'Users.last_name' => $user->last_name];
        }
        if (!$or) {
            return [];
        }

        return $this->Users->find()
            ->contain(['Locations'])
            ->where(['Users.id !=' => $user->id, 'OR' => $or])
            ->orderBy(['Users.created' => 'DESC'])
            ->limit(25)
            ->all()
            ->toList();
    }

    /**
     * Name/email/username search for the merge picker.
     *
     * @param string[] $excludeIds
     * @return \App\Model\Entity\User[]
     */
    private function searchUsers(string $q, array $excludeIds = []): array
    {
        $like = '%' . $q . '%';
        $query = $this->Users->find()
            ->contain(['Locations'])
            ->where(['OR' => [
                'Users.first_name LIKE' => $like,
                'Users.last_name LIKE'  => $like,
                'Users.email LIKE'      => $like,
                'Users.username LIKE'   => $like,
                "CONCAT(Users.first_name, ' ', Users.last_name) LIKE" => $like,
            ]]);
        if ($excludeIds) {
            $query->where(['Users.id NOT IN' => $excludeIds]);
        }

        return $query->orderBy(['Users.last_name' => 'ASC'])->limit(25)->all()->toList();
    }

    /**
     * Human labels for the content-summary tables shown on the review page.
     *
     * @return array<string,string>
     */
    protected function contentLabels(): array
    {
        return [
            'season_memberships'                => __('Memberships'),
            'store_orders'                      => __('Store orders'),
            'payments'                          => __('Payments'),
            'club_coaches'                      => __('Coaching records'),
            'club_executives'                   => __('Executive roles'),
            'club_committee_members'            => __('Committee memberships'),
            'club_event_participants'           => __('Event participations'),
            'club_award_recipients'             => __('Awards'),
            'club_assets'                       => __('Club assets'),
            'meet_participants'                 => __('Meet participations'),
            'meet_swimmers'                     => __('Meet swimmer entries'),
            'meet_volunteers'                   => __('Meet volunteer entries'),
            'social_accounts'                   => __('Linked social logins'),
            'club_governing_body_registrations' => __('Governing-body registrations'),
            'user_swim_services'                => __('Swim-service links'),
        ];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // External swim service actions
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Refuses the member-facing swim-service endpoints when an admin has switched
     * them off — either the whole "fetch my times" feature, or that one service.
     *
     * Returns the JSON response to send back, or null to carry on. All four callers
     * are AJAX, so this answers in their shape rather than redirecting.
     */
    private function _swimFetchBlocked(string $serviceId): ?Response
    {
        if (!SwimServiceRegistry::memberFetchEnabled()) {
            return $this->response->withStatus(403)->withType('application/json')
                ->withStringBody(json_encode([
                    'error' => __('Fetching times from an external service is turned off.'),
                ]));
        }

        if ($serviceId !== '' && !SwimServiceRegistry::isEnabled($serviceId)) {
            return $this->response->withStatus(403)->withType('application/json')
                ->withStringBody(json_encode([
                    'error' => __('That swim-time service is turned off.'),
                ]));
        }

        return null;
    }

    /**
     * AJAX: proxy swim service swimmer autosuggest.
     * GET /users/swimmer-search?service=<identifier>&q=<query>
     */
    public function swimmerSearch(): \Cake\Http\Response
    {
        $this->request->allowMethod(['get']);
        $this->viewBuilder()->disableAutoLayout();

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->response->withStatus(401)->withType('application/json')->withStringBody('[]');
        }

        $query      = trim((string)$this->request->getQuery('q'));
        $serviceId  = trim((string)$this->request->getQuery('service'));
        if ($blocked = $this->_swimFetchBlocked($serviceId)) {
            return $blocked;
        }
        $service    = SwimServiceRegistry::getEnabled($serviceId);
        if ($service === null || strlen($query) < 2) {
            return $this->response->withType('application/json')->withStringBody('[]');
        }

        try {
            $swimmers = $service->searchSwimmers($query);
            $result = array_map(fn($s) => [
                'id'          => $s->externalId,
                'display_name' => $s->displayName,
                'club_code'   => $s->clubCode,
            ], $swimmers);

            return $this->response->withType('application/json')->withStringBody(json_encode($result));
        } catch (Throwable $e) {
            return $this->response->withStatus(502)->withType('application/json')
                ->withStringBody(json_encode(['error' => $e->getMessage()]));
        }
    }

    /**
     * POST /users/update-service-link
     * Save or update the user's external ID for a swim service.
     */
    public function updateServiceLink(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->response->withStatus(401)->withType('application/json')->withStringBody('{}');
        }

        $serviceId  = (string)$this->request->getData('service_identifier');
        if ($blocked = $this->_swimFetchBlocked($serviceId)) {
            return $blocked;
        }
        $externalId = trim((string)$this->request->getData('external_id'));
        $displayName = trim((string)$this->request->getData('display_name'));

        if ($serviceId === '' || $externalId === '') {
            return $this->response->withStatus(400)->withType('application/json')
                ->withStringBody(json_encode(['error' => 'Missing service_identifier or external_id']));
        }

        $table = $this->fetchTable('UserSwimServices');
        $existing = $table->find()->where([
            'user_id'            => $identity->id,
            'service_identifier' => $serviceId,
            'external_id'        => $externalId,
        ])->first();

        if ($existing === null) {
            $existing = $table->newEntity([
                'user_id'            => $identity->id,
                'service_identifier' => $serviceId,
                'external_id'        => $externalId,
            ]);
        }

        $existing->display_name = $displayName ?: null;
        $table->saveOrFail($existing);

        return $this->response->withType('application/json')
            ->withStringBody(json_encode(['success' => true]));
    }

    /**
     * POST /users/remove-service-link
     * Remove the user's link to an external swim service and delete all imported entries.
     *
     * Gated by the same switches as linking. Removing makes no external request, so an
     * earlier version left it open on the reasoning that a member should always be able to
     * detach an identity — but that reads the switch too narrowly: turning member fetching
     * off means members do not manage their service identities at all, and removing one
     * deletes every time imported under it. While it is off, an admin does that from
     * /admin/swim/swimmers.
     */
    public function removeServiceLink(): Response
    {
        $this->request->allowMethod(['post']);

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->response->withStatus(401)->withType('application/json')->withStringBody('{}');
        }

        $serviceId = (string)$this->request->getData('service_identifier');
        if ($serviceId === '') {
            return $this->response->withStatus(400)->withType('application/json')
                ->withStringBody(json_encode(['error' => 'Missing service_identifier']));
        }
        if ($blocked = $this->_swimFetchBlocked($serviceId)) {
            return $blocked;
        }

        $externalId = trim((string)$this->request->getData('external_id'));
        if ($externalId === '') {
            return $this->response->withStatus(400)->withType('application/json')
                ->withStringBody(json_encode(['error' => 'Missing external_id']));
        }

        $userId = (string)$identity->id;
        $this->_deleteServiceEntries($userId, $serviceId, $externalId);

        $this->fetchTable('UserSwimServices')->deleteAll([
            'user_id'            => $userId,
            'service_identifier' => $serviceId,
            'external_id'        => $externalId,
        ]);

        return $this->response->withType('application/json')->withStringBody(json_encode(['success' => true]));
    }

    /**
     * POST /users/fetch-service-times
     * Fetch swim times from an external service.
     * Non-admin: stages for review. Admin: imports directly.
     */
    public function fetchServiceTimes(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->response->withStatus(401)->withType('application/json')->withStringBody('{}');
        }

        $serviceId  = (string)$this->request->getData('service_identifier');
        if ($blocked = $this->_swimFetchBlocked($serviceId)) {
            return $blocked;
        }
        $externalId = trim((string)$this->request->getData('external_id'));

        if ($serviceId === '' || $externalId === '') {
            return $this->response->withStatus(400)->withType('application/json')
                ->withStringBody(json_encode(['error' => 'Missing required fields']));
        }

        $service = SwimServiceRegistry::getEnabled($serviceId);
        if ($service === null) {
            return $this->response->withStatus(400)->withType('application/json')
                ->withStringBody(json_encode(['error' => 'Unknown service']));
        }

        try {
            set_time_limit(300); // 23 meets × ~5 s each needs headroom

            $meetStubs = $service->fetchMeets($externalId);

            // Skip meets this user already has entries for
            $alreadyFetched = empty($meetStubs) ? [] : $this->fetchTable('MeetExternalIds')
                ->fetchedExternalIdsForUser((string)$identity->id, $serviceId);

            $meets = [];
            foreach ($meetStubs as $stub) {
                if (in_array($stub->externalId, $alreadyFetched, true)) {
                    continue;
                }
                try {
                    $fetched = $service->fetchMeet($externalId, $stub->externalId);
                    $meets[] = new ParsedMeet(
                        externalId: $stub->externalId,
                        name: $stub->name ?: $fetched->name,
                        startDate: $stub->startDate ?? $fetched->startDate,
                        location: $stub->location ?? $fetched->location,
                        entries: $fetched->entries,
                        clubCode: $stub->clubCode,
                    );
                } catch (\Throwable) {
                    // Skip meets that fail to load rather than aborting everything.
                }
            }

            $importer = new TimeEntryImporter();

            if ($this->isAdmin) {
                $result = AuditTrail::silenced(fn() => $importer->importDirect($identity->id, $serviceId, $meets));

                return $this->response->withType('application/json')->withStringBody(json_encode([
                    'success' => true,
                    'mode'    => 'direct',
                    'created' => $result['created'],
                    'skipped' => $result['skipped'],
                ]));
            } else {
                $result = AuditTrail::silenced(
                    fn() => $importer->importAndStageUnmatched($identity->id, $serviceId, $externalId, $meets),
                );
                return $this->response->withType('application/json')->withStringBody(json_encode([
                    'success'        => true,
                    'mode'           => $result['session_id'] !== null ? 'mixed' : 'direct',
                    'direct_meets'   => $result['direct_meets'],
                    'direct_created' => $result['direct_created'],
                    'direct_skipped' => $result['direct_skipped'],
                    'staged_meets'   => $result['staged_meets'],
                    'staged_entries' => $result['staged_entries'],
                    'session_id'     => $result['session_id'],
                ]));
            }
        } catch (Throwable $e) {
            return $this->response->withStatus(502)->withType('application/json')
                ->withStringBody(json_encode(['error' => $e->getMessage()]));
        }
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Private helpers
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Delete all swim_time_entries for $userId from $serviceId meets,
     * but only when $externalId is the user's last identity on that service.
     * If other identities remain, entries are kept (we can't attribute them per-identity).
     */
    private function _deleteServiceEntries(string $userId, string $serviceId, string $externalId): void
    {
        $remainingLinks = $this->fetchTable('UserSwimServices')->find()->where([
            'user_id'            => $userId,
            'service_identifier' => $serviceId,
            'external_id !='     => $externalId,
        ])->count();

        if ($remainingLinks > 0) {
            return;
        }

        $this->fetchTable('SwimTimeEntries')->deleteForUserAndService($userId, $serviceId);
    }

    private function adminUrl(string $action, mixed ...$params): string
    {
        $base = $this->isAdmin ? '/admin/users' : '/users';
        $path = $action === 'index' ? $base : $base . '/' . $action;
        foreach ($params as $p) {
            $path .= '/' . $p;
        }
        return $path;
    }

    private function formatUser(array $user): array
    {
        if (isset($user['phone'])) {
            $user['phone'] = preg_replace('~.*(\d{3})[^\d]*(\d{3})[^\d]*(\d{4}).*~', '($1) $2-$3', $user['phone']);
        }
        return $user;
    }

    private function return_mb(string $val): float
    {
        $lastChar = strtolower($val[strlen($val) - 1]);
        if (!is_numeric($lastChar)) {
            $val = substr(trim($val), 0, -1);
            return match ($lastChar) {
                'g' => (float)$val * 1024,
                'm' => (float)$val,
                'k' => (float)$val / 1024,
                default => (float)$val / 1024 / 1024,
            };
        }
        return (float)$val / 1024 / 1024;
    }
}
