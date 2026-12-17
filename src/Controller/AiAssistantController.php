<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\AiConversation;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Assistant\Assistant;
use App\Service\Ai\Assistant\AssistantContext;
use App\Service\Help\HelpTopics;
use App\Service\RequestThrottle;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\I18n;

/**
 * The assistant (Docs/ai-assistance.md, section 9): the panel's questions and answers, and the
 * person's own earlier conversations. Superusers, coaches and executives only (config/permissions.php).
 *
 * Outside /admin, because coaches use it and whoever reaches /admin must use two-factor.
 */
class AiAssistantController extends AppController
{
    /**
     * Somebody who runs the club from the admin panel keeps its sidebar here. A coach is not in it:
     * their conversations open on the club site, without a menu of screens they cannot reach.
     */
    public function beforeRender(EventInterface $event): void
    {
        if ($this->viewBuilder()->getVar('canAccessAdmin')) {
            $this->viewBuilder()->setLayout('settings');
            $this->set([
                'adminController' => $this->request->getParam('controller'),
                'adminAction' => $this->request->getParam('action'),
            ]);
        }
        // Last: it reads what the layout chosen above shows.
        parent::beforeRender($event);
    }

    /** The person's conversations, newest first. */
    public function index(): void
    {
        $this->set([
            'conversations' => $this->fetchTable('AiConversations')->find()
                ->where(['user_id' => $this->userId()])
                ->orderBy(['modified' => 'DESC'])
                ->limit(200)
                ->all(),
            'enabled' => AiClient::fromSettings()->isEnabled('assistant'),
            'title' => __('Assistant'),
        ]);
    }

    /** One conversation, to read and go on with. */
    public function view(int $id): void
    {
        $conversation = $this->own($id);
        $this->set([
            'conversation' => $conversation,
            'turns' => $this->turns($conversation),
            'enabled' => AiClient::fromSettings()->isEnabled('assistant'),
            'title' => $conversation->title,
        ]);
    }

    /**
     * Ask a question, in a conversation or a new one.
     *
     * POST {question, conversation_id?} → {ok, conversation_id, html, notes} or {ok: false, error}.
     */
    public function ask(): Response
    {
        $this->request->allowMethod('post');
        if (!AiClient::fromSettings()->isEnabled('assistant')) {
            return $this->error(__('The assistant is not connected on this site.'), 503);
        }
        $userId = $this->userId();
        if (RequestThrottle::forAi()->hit($this->request, $userId)) {
            return $this->error(__('Too many requests in a short time. Wait a few minutes, then try again.'), 429);
        }
        $question = trim(mb_substr((string)$this->request->getData('question'), 0, 4000));
        if ($question === '') {
            return $this->error(__('Write a question first.'), 422);
        }
        $assistant = Assistant::create();
        $id = (int)$this->request->getData('conversation_id');
        $conversation = $id > 0 ? $this->own($id) : $assistant->start($userId, $question);
        $context = new AssistantContext(
            $this->request->getAttribute('identity'),
            $userId,
            substr(I18n::getLocale(), 0, 2),
        );
        try {
            $answer = $assistant->ask($conversation, $question, $context);
        } catch (AiRefusedException) {
            return $this->error(__('The model declined to answer that. Ask it another way.'), 422, $conversation);
        } catch (AiUnavailableException) {
            return $this->error(__('The assistant did not answer. Try again in a moment.'), 503, $conversation);
        }

        return $this->_json([
            'ok' => true,
            'conversation_id' => $conversation->id,
            'html' => $answer['text'] !== '' ? HelpTopics::safeHtml($answer['text']) : '',
            'notes' => $answer['notes'],
        ]);
    }

    /** A conversation's turns, for the panel to show again. GET → {ok, conversation_id, title, turns}. */
    public function history(int $id): Response
    {
        $conversation = $this->own($id);

        return $this->_json([
            'ok' => true,
            'conversation_id' => $conversation->id,
            'title' => $conversation->title,
            'turns' => $this->turns($conversation),
        ]);
    }

    /** Delete one of the person's conversations. */
    public function delete(int $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $conversations = $this->fetchTable('AiConversations');
        $conversations->delete($this->own($id));
        $this->Flash->success(__('The conversation is deleted.'));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * What the person asked and what they were answered, without the lookups in between.
     *
     * @return list<array{role: string, html: string}>
     */
    private function turns(AiConversation $conversation): array
    {
        $turns = [];
        $messages = $this->fetchTable('AiMessages')->find()
            ->where(['ai_conversation_id' => $conversation->id, 'role IN' => ['user', 'assistant']])
            ->orderBy(['id' => 'ASC'])
            ->all();
        foreach ($messages as $message) {
            $text = trim((string)($message->get('content')['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $turns[] = $message->get('role') === 'user'
                ? ['role' => 'user', 'html' => nl2br(h($text))]
                : ['role' => 'assistant', 'html' => HelpTopics::safeHtml($text)];
        }

        return $turns;
    }

    /** One of the person's own conversations; anybody else's is not found. */
    private function own(int $id): AiConversation
    {
        $conversation = $this->fetchTable('AiConversations')->find()
            ->where(['id' => $id, 'user_id' => $this->userId()])
            ->first();
        if (!$conversation instanceof AiConversation) {
            throw new NotFoundException();
        }

        return $conversation;
    }

    private function userId(): string
    {
        return (string)$this->request->getAttribute('identity')?->get('id');
    }

    private function error(string $message, int $status, ?AiConversation $conversation = null): Response
    {
        return $this->_json(['ok' => false, 'error' => $message, 'conversation_id' => $conversation?->id], $status);
    }
}
