<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\UsersController as AppUsersController;
use App\Lib\SwimmerStats;
use App\Model\Entity\User;
use App\Service\AbandonedSignups;
use App\Service\DuplicateAccountFinder;
use App\Service\OrphanedUserReferences;
use App\Service\Email\EmailDispatcher;
use App\Service\ProfileSectionLoader;
use App\Service\RequestThrottle;
use App\Service\RoleDirectory;
use App\Service\StalledRegistrations;
use App\Service\UnconfirmedAccounts;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\Routing\Router;
use Throwable;

/**
 * Admin Users Controller
 *
 * Thin wrapper around the main UsersController so that CakePHP's prefix
 * routing can resolve /admin/users/* to App\Controller\Admin\UsersController
 * while all logic stays in App\Controller\UsersController.
 */
class UsersController extends \App\Controller\UsersController
{
    public function initialize(): void
    {
        parent::initialize();

        // Pass the configured roles list to every admin/users view.
        $this->set('roles', Configure::read('Users.roles', []));
    }

    /**
     * One member's record, as an administrator needs to see it.
     *
     * The inherited view() contained a scattering of associations the template
     * then looked for under the wrong names -- `memberships` and `coaches`
     * rather than `season_memberships` and `club_coaches` -- so its tables were
     * permanently empty, and SwimGenders was never contained at all, which is
     * why the gender showed as a bare id. This loads what the page actually
     * renders, and adds the same three tabs the member sees on their own
     * profile.
     *
     * @param string|null $id User id; the signed-in user's own when omitted.
     *   Untyped because the CakeDC parent is, and the router cannot coerce a segment to `mixed`.
     * @return \Cake\Http\Response|null
     */
    public function view($id = null): ?Response // phpcs:ignore SlevomatCodingStandard.TypeHints.ParameterTypeHint
    {
        if (empty($id)) {
            $id = $this->request->getAttribute('identity')?->get('id');
        }

        $user = $this->Users->get($id, contain: [
            'SwimGenders' => ['finder' => 'translations'],
            'Locations'   => ['finder' => 'translations'],
            'ClubPrivacyPolicies',
            // Newest season first, for the same reason as the member's own
            // profile: the primary key is a UUID, so unordered rows come back
            // in an order that is neither chronological nor stable.
            'SeasonMemberships' => fn($q) => $q
                ->contain(['Seasons', 'SeasonMembershipPackages'])
                ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC']),
        ]);

        /** @var \App\Model\Table\EmailOptOutsTable $optOuts */
        $optOuts = $this->fetchTable('EmailOptOuts');
        $this->set('getsNewsletters', !$optOuts->isOut((string)$user->email));

        // Attendance against each package's allowance, exactly as the member sees
        // it on their own profile -- the tabs element renders from this.
        $membershipStats = [];
        foreach ($user->season_memberships ?? [] as $m) {
            if (!empty($m->is_cancelled) || empty($m->season)) {
                continue;
            }
            $pkg    = $m->season_membership_package;
            $stats  = SwimmerStats::loadPracticeStats((string)$user->id, $m->season, $pkg);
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

        // What this person can actually do, and which screen decides it. Three of the five
        // roles are consequences of club data rather than anything on the account, so the answer
        // is rarely on this page.
        $this->set('heldRoles', (new RoleDirectory())->forUser($user));
        $this->set(compact('user', 'membershipStats'));

        return null;
    }

    /**
     * Accounts that look like the same person twice.
     *
     * Paginating 353 members and hoping to notice a repeat is not a method, which is why the
     * duplicates that exist have gone unmerged. The finder does the noticing; a person still does
     * the deciding, and says so once, so the same pair is not offered again next week.
     */
    public function duplicates(): void
    {
        $finder = new DuplicateAccountFinder();
        $this->set('candidates', $finder->candidates());
        $this->set('dismissedPairs', $finder->dismissed());
    }

    /** Record that two accounts are two different people. */
    public function dismissDuplicate(): Response
    {
        $this->request->allowMethod('post');

        $a = (string)$this->request->getData('a');
        $b = (string)$this->request->getData('b');
        if ($a === '' || $b === '' || $a === $b) {
            $this->Flash->error(__('That is not a pair of accounts.'));

            return $this->redirect(['action' => 'duplicates']);
        }

        (new DuplicateAccountFinder())->dismiss(
            $a,
            $b,
            trim((string)$this->request->getData('note')) ?: null,
            $this->request->getAttribute('identity')?->getIdentifier(),
        );
        $this->Flash->success(__('Noted — these two will not be suggested again.'));

        return $this->redirect(['action' => 'duplicates']);
    }

    /** Put a dismissed pair back among the suggestions. */
    public function restoreDuplicate(): Response
    {
        $this->request->allowMethod('post');
        (new DuplicateAccountFinder())->restore((int)$this->request->getData('id'));
        $this->Flash->success(__('That pair is back among the suggestions.'));

        return $this->redirect(['action' => 'duplicates']);
    }

    /**
     * One lazily-fetched profile section for the member being viewed.
     *
     * Deliberately not an override of the parent's profileSection(): that one
     * answers for the signed-in identity and takes only a section name, and
     * widening the signature here would break the inherited contract. Same data,
     * same fragment, addressed by user id.
     */
    public function memberSection(string $userId, string $section): Response
    {
        $this->request->allowMethod(['get']);
        $this->viewBuilder()->disableAutoLayout();

        // 404 rather than a blank fragment for an id that does not exist, so a
        // mistyped URL is distinguishable from a member with nothing to show.
        if (!$this->Users->exists(['id' => $userId])) {
            return $this->response->withStatus(404)->withStringBody('');
        }

        $vars = (new ProfileSectionLoader())->load($section, $userId, $this->lang);
        if ($vars === null) {
            return $this->response->withStatus(404)->withStringBody('');
        }

        $this->set($vars);
        $this->set('section', $section);
        $this->viewBuilder()->setTemplatePath('Users');

        return $this->render('profile_section');
    }

    /**
     * The users list, plus the people on it who cannot sign in.
     *
     * The same card the dashboard carries. This is the screen somebody is on when they are already
     * thinking about accounts, so it is the screen where the answer is most likely to be acted on
     * rather than noted and forgotten.
     */
    public function index(): void
    {
        parent::index();
        $this->set((new UnconfirmedAccounts())->forCard());
        $this->set((new StalledRegistrations())->forCard());
    }

    /**
     * Delete, in one go, the sign-ups that never became members.
     *
     * The bulk version of the single *Delete* on the two cards above the users list, for the
     * hundreds that have left the cards and still sit in the database. Superuser-only, like every
     * delete (config/permissions.php). What qualifies, and why it is safe, is
     * {@see \App\Service\AbandonedSignups}; the service decides again on POST, so only what this
     * page would offer can be deleted, whatever the form says.
     *
     * Self-registered accounts with no history are not records anybody needs back, but an account
     * that confirmed its address may be a person, so the page ticks the unconfirmed ones and leaves
     * the stalled ones for somebody to choose.
     */
    public function pruneSignups(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $service = new AbandonedSignups();

        $raw = $this->request->is('post')
            ? $this->request->getData('days')
            : $this->request->getQuery('days');
        $days = is_numeric($raw) ? (int)$raw : AbandonedSignups::DEFAULT_DAYS;
        $days = max(AbandonedSignups::MIN_DAYS, $days);

        if ($this->request->is('post')) {
            $ids = array_values(array_filter(
                (array)$this->request->getData('ids'),
                fn($id) => is_string($id) && $id !== '',
            ));
            if (!$ids) {
                $this->Flash->error(__('Tick the accounts to delete first.'));

                return $this->redirect(['action' => 'pruneSignups', '?' => ['days' => $days]]);
            }

            $done = $service->delete($ids, $days);
            $message = __n('Deleted {0} account.', 'Deleted {0} accounts.', $done['accounts'], $done['accounts']);
            if ($done['drafts'] > 0) {
                $message .= ' ' . __n(
                    'One unfinished registration went with them.',
                    '{0} unfinished registrations went with them.',
                    $done['drafts'],
                    $done['drafts'],
                );
            }
            $this->Flash->success($message);
            if ($done['skipped'] > 0) {
                $this->Flash->warning(__n(
                    'One ticked account was left alone: it no longer qualifies.',
                    '{0} ticked accounts were left alone: they no longer qualify.',
                    $done['skipped'],
                    $done['skipped'],
                ));
            }
            if ($done['failed'] > 0) {
                $this->Flash->error(__n(
                    'One account could not be deleted. The error log says why.',
                    '{0} accounts could not be deleted. The error log says why.',
                    $done['failed'],
                    $done['failed'],
                ));
            }

            return $this->redirect(['action' => 'pruneSignups', '?' => ['days' => $days]]);
        }

        $this->set('groups', $service->candidates($days));
        $this->set('days', $days);
        $this->set('minDays', AbandonedSignups::MIN_DAYS);
        $this->set('contentLabels', $this->contentLabels());

        return null;
    }

    /**
     * Find the rows that still name a deleted account, and clean up the ones that may be.
     *
     * Deleting a member from their record leaves almost everything they touched pointing at an id
     * that no longer exists. This lists each column that does, says what cleaning it would do --
     * clear the reference, delete the row, or keep it because it is money or history -- and does
     * it for the ones ticked. Superuser-only, like every delete (config/permissions.php). What is
     * done to which column is {@see \App\Service\OrphanedUserReferences}; the POST re-scans
     * rather than trusting the page, and a kept column cannot be cleaned whatever is posted.
     */
    public function orphans(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $service = new OrphanedUserReferences();

        if ($this->request->is('post')) {
            $keys = array_values(array_filter(
                (array)$this->request->getData('columns'),
                fn($key) => is_string($key) && $key !== '',
            ));
            if (!$keys) {
                $this->Flash->error(__('Tick what to clean up first.'));

                return $this->redirect(['action' => 'orphans']);
            }

            $done = $service->clean($keys);
            $this->Flash->success(__n(
                'Cleaned up {0} record.',
                'Cleaned up {0} records.',
                $done['changed'],
                $done['changed'],
            ));
            if ($done['failed']) {
                $this->Flash->error(__(
                    'These could not be cleaned up, and the error log says why: {0}',
                    implode(', ', $done['failed']),
                ));
            }

            return $this->redirect(['action' => 'orphans']);
        }

        $this->set('found', $service->scan());
        $this->set('contentLabels', $this->contentLabels());

        return null;
    }

    /**
     * Send the confirmation email again, with a fresh link.
     *
     * The link that confirms a new address used to last an hour, so a member who registered in the
     * evening and read their mail the next morning was stranded: the account cannot sign in, the
     * link is dead, and the only remedy a registrar had was to switch the account on by hand --
     * which confirms nothing and leaves the address unverified. This mints a new token and sends
     * the same mail registration sends, so the member finishes the journey they started.
     *
     * Throttled per address on the same allowance as the member-facing resend: an administrator
     * clicking twice is fine, a script walking the roster is not. The audit trail records it like
     * any other change, and `invite_sent_at` is stamped so the screen can say when it last went.
     */
    public function resendInvite(string $id): Response
    {
        $this->request->allowMethod(['post']);

        $user = $this->Users->get($id);
        $back = $this->referer(['action' => 'index']);

        if ($user->active) {
            // Nothing to confirm. Saying so plainly beats sending a link that dies on arrival.
            $this->Flash->error(__('{0} can already sign in, so there is nothing to confirm.', $user->email));

            return $this->redirect($back);
        }

        if (RequestThrottle::forAccountLinks()->hit($this->request, (string)$user->email)) {
            $this->Flash->error(__('That address has been sent several links already. Please wait a little while.'));

            return $this->redirect($back);
        }

        $user->updateToken(AppUsersController::registrationTokenLife());
        $additional = (array)$user->get('additional_data');
        $additional['invite_sent_at'] = (new DateTime())->format(DATE_ATOM);
        $user->set('additional_data', $additional);
        $user->set('modified_by', $this->request->getAttribute('identity')?->get('id'), ['guard' => false]);

        if (!$this->Users->save($user, ['checkRules' => false])) {
            $this->Flash->error(__('Could not prepare a new link for {0}.', $user->email));

            return $this->redirect($back);
        }

        try {
            $mailerClass = Configure::read('Users.Email.mailerClass') ?: 'CakeDC/Users.Users';
            $this->getMailer($mailerClass)->send('validation', [$user, []]);
            $this->Flash->success(__('A new confirmation email is on its way to {0}.', $user->email));
        } catch (Throwable $e) {
            // The token is already saved, so a retry costs nothing. Say what happened rather than
            // claiming a delivery that did not happen -- this whole feature exists because mail
            // going missing was invisible.
            Log::error('[Users] could not resend the confirmation email: ' . $e->getMessage());
            $this->Flash->error(
                __('The email could not be sent to {0}. Check the email settings and try again.', $user->email),
            );
        }

        return $this->redirect($back);
    }

    /**
     * Send a member who never finished their profile the way back to it.
     *
     * The other half of the card on the users list and the season overview. The account works --
     * they confirmed their address -- they simply stopped on the form that follows, and nothing in
     * the application would ever have told anyone. This is a registrar deciding a particular person
     * is worth a reminder, and the deciding is the point: a timer chasing everybody would reach the
     * abandoned signups and the bots alongside the one real family, which is how a club teaches its
     * own members to ignore its mail.
     *
     * Throttled on the same allowance as the confirmation resend, for the same reason: clicking
     * twice is human, walking the list with a script is not.
     *
     * The dispatch is explicit rather than a behaviour, because nothing about the member's row has
     * changed -- the event is somebody at the club deciding to send it, which no save can observe.
     * `force` bypasses the dispatcher's dedupe so a second, later nudge is possible; the stamp
     * below is what stops it being an accident, by showing on the card when the last one went.
     */
    public function sendProfileNudge(string $id): Response
    {
        $this->request->allowMethod(['post']);

        $user = $this->Users->get($id);
        $back = $this->referer(['action' => 'index']);

        if (!$user->active) {
            // They are on the other card, and their problem is the email rather than the form.
            // Sending them back to a form they cannot reach would be a dead link.
            $this->Flash->error(__(
                '{0} has not confirmed their address yet, so send them the confirmation email instead.',
                $user->email,
            ));

            return $this->redirect($back);
        }

        $additional = (array)$user->get('additional_data');
        if (empty($additional[User::NEEDS_PROFILE])) {
            $this->Flash->error(__('{0} has already completed their profile.', $user->email));

            return $this->redirect($back);
        }

        if ($user->profileNudgesSent() >= User::PROFILE_NUDGE_LIMIT) {
            // The card hides the button by now; this is for a stale page or a second tab.
            $this->Flash->error(__(
                '{0} has already been reminded twice. If you know who they are, contact them yourself.',
                $user->email,
            ));

            return $this->redirect($back);
        }

        if (RequestThrottle::forAccountLinks()->hit($this->request, (string)$user->email)) {
            $this->Flash->error(__('That address has been sent several messages already. Please wait a little while.'));

            return $this->redirect($back);
        }

        try {
            (new EmailDispatcher())->dispatch('user.profile_stalled', $user, [
                'actor_id' => $this->request->getAttribute('identity')?->get('id'),
                'force'    => true,
                'tokens'   => [
                    // Array form, not a string path: Router::url() only prepends the full base for
                    // a routed array, and a relative link in an email is a dead link.
                    'profile.url' => Router::url([
                        'prefix'     => false,
                        'plugin'     => null,
                        'controller' => 'Users',
                        'action'     => 'completeProfile',
                    ], true),
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('[Admin\\Users] profile nudge dispatch failed: ' . $e->getMessage());
            $this->Flash->error(__('Could not send that reminder to {0}.', $user->email));

            return $this->redirect($back);
        }

        // Stamped so the card can say when the last one went. Beside invite_sent_at, which records
        // the same thing for the other card, in the same place and the same format.
        $additional['profile_nudge_count'] = $user->profileNudgesSent() + 1;
        $additional['profile_nudge_sent_at'] = (new DateTime())->format(DATE_ATOM);
        $user->set('additional_data', $additional);
        $user->set('modified_by', $this->request->getAttribute('identity')?->get('id'), ['guard' => false]);
        $this->Users->save($user, ['checkRules' => false]);

        $this->Flash->success(__('A reminder is on its way to {0}.', $user->email));

        return $this->redirect($back);
    }

    /**
     * Activate or deactivate an account from the users list.
     *
     * Self-registration leaves an account inactive until the member clicks the
     * link in their validation email, so an address that bounces — or a member
     * who never finds the message — leaves someone stranded with no way in. This
     * is how a registrar lets them through.
     *
     * Activating clears the outstanding validation token: it has served its
     * purpose, and leaving a live token on an active account is a loose end.
     */
    public function toggleActive(string $id): Response
    {
        $this->request->allowMethod(['post']);

        $user   = $this->Users->get($id);
        if ($this->refusesSuperuserTarget($user)) {
            return $this->redirect($this->referer(['action' => 'index']));
        }
        $active = !$user->active;

        $user->set('active', $active);
        if ($active) {
            // activation_date is the column that records this; there is no
            // "validated" column despite CakeDC reading one, so setting it would
            // be dropped on save and only look like it did something.
            $user->set('token', null);
            $user->set('token_expires', null);
            $user->set('activation_date', new \Cake\I18n\DateTime());
        }
        $user->set('modified_by', $this->request->getAttribute('identity')?->get('id'), ['guard' => false]);

        if ($this->Users->save($user, ['checkRules' => false])) {
            $this->Flash->success($active
                ? __('{0} can now sign in.', $user->full_name ?? $user->email)
                : __('{0} can no longer sign in.', $user->full_name ?? $user->email));
        } else {
            $this->Flash->error(__('Could not change that account.'));
        }

        return $this->redirect($this->referer(['action' => 'index']));
    }
}
