<?php
declare(strict_types=1);

namespace Feedback\Controller;

use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Exception;
use Feedback\Service\Access;
use Feedback\Service\ApiScopes;

/**
 * Handing out, and taking back, the credentials machines use.
 *
 * Gated on the same permission as triage. Issuing a credential that can close somebody's bug report
 * is at least as consequential as closing one by hand, so it is not a wider audience — and a second
 * permission nobody has thought about is how an area ends up reachable by people who were never
 * meant to see it.
 *
 * ## The secret appears once
 *
 * `add()` puts the new token in the session flash and redirects. It is not held in a property, not
 * written to the row, and not recoverable afterwards; losing it means issuing another and revoking
 * this one, which is the correct cost. See the migration for why the store holds only a hash.
 *
 * The flash rather than a rendered page is deliberate too: a page that displays a secret is a page
 * that can be reloaded, bookmarked, or found in browser history with the secret still in it.
 */
class ApiTokensController extends FeedbackAppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

        // Checked here as well as in config/permissions.php, for the same reason TriageController
        // does it: the permission rule stops the URL being routed, this stops the controller doing
        // anything if the host ever wires the two differently.
        if (!Access::canTriage($this->request->getAttribute('identity'))) {
            throw new ForbiddenException(__d('feedback', 'You do not have access to feedback triage.'));
        }

        // Same reasoning as TriageController: these routes carry no prefix, so the host cannot
        // pick the administration layout from one and the controller says so itself.
        $this->viewBuilder()->setLayout('settings');

        $this->set('canTriage', true);
    }

    /**
     * The tokens, and the form that makes another.
     */
    public function index(): void
    {
        $query = $this->fetchTable('Feedback.FeedbackApiTokens')->find();
        $tokens = $query
            // Live ones first, then the withdrawn, each newest first. A revoked token is kept
            // rather than deleted because the trail on a report names it.
            ->orderByAsc($query->expr()->isNotNull('revoked_at'))
            ->orderByDesc('id')
            ->all()
            ->toList();

        $this->set([
            'tokens' => $tokens,
            'scopeLabels' => ApiScopes::labels(),
            'newToken' => $this->request->getSession()->consume('Feedback.newToken'),
        ]);

        $this->set('title', __d('feedback', 'API tokens'));
        $this->crumbs([
            $this->triageCrumb(),
            ['title' => __d('feedback', 'API tokens')],
        ]);
    }

    /**
     * Mint one.
     */
    public function add(): Response
    {
        $this->request->allowMethod('post');

        /** @var \Feedback\Model\Table\FeedbackApiTokensTable $tokensTable */
        $tokensTable = $this->fetchTable('Feedback.FeedbackApiTokens');
        $actor = Access::userId($this->request->getAttribute('identity'));

        $expiresRaw = trim((string)$this->request->getData('expires_at', ''));
        $expires = null;
        if ($expiresRaw !== '') {
            try {
                // End of that day, not the start of it: somebody typing today's date means "good
                // for today", and a token that expired at midnight this morning is a support call.
                $expires = new DateTime($expiresRaw . ' 23:59:59');
            } catch (Exception) {
                $this->Flash->error(__d('feedback', 'That expiry date could not be read.'));

                return $this->redirect(['action' => 'index']);
            }
        }

        [$token, $secret] = $tokensTable->mint(
            trim((string)$this->request->getData('name', '')),
            (array)($this->request->getData('scopes') ?? []),
            $expires,
            $actor,
        );

        if (!$tokensTable->save($token)) {
            $this->Flash->error(self::firstError($token->getErrors()));

            return $this->redirect(['action' => 'index']);
        }

        // Through the session and consumed on the next render, so a reload does not show it again.
        $this->request->getSession()->write('Feedback.newToken', [
            'name' => $token->name,
            'secret' => $secret,
        ]);

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Withdraw one.
     */
    public function revoke(int $id): Response
    {
        $this->request->allowMethod('post');

        /** @var \Feedback\Model\Table\FeedbackApiTokensTable $tokensTable */
        $tokensTable = $this->fetchTable('Feedback.FeedbackApiTokens');
        $token = $tokensTable->get($id);
        $actor = Access::userId($this->request->getAttribute('identity'));

        if ($tokensTable->revoke($token, $actor)) {
            $this->Flash->success(__d('feedback', 'That token will not be accepted again.'));
        } else {
            $this->Flash->error(__d('feedback', 'That token could not be withdrawn.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * The first validation message, or a general one.
     *
     * Validation errors arrive as field => rule => message, and the flash has room for one
     * sentence. The first is the right one to show: the form asks for three things, they are
     * checked in the order the form asks them, and fixing the first often clears the rest.
     *
     * @param array<string, mixed> $errors As `Entity::getErrors()` returns them.
     */
    private static function firstError(array $errors): string
    {
        $found = null;
        array_walk_recursive($errors, function (mixed $message) use (&$found): void {
            if ($found === null && is_string($message) && $message !== '') {
                $found = $message;
            }
        });

        return $found ?? __d('feedback', 'That token could not be created.');
    }
}
