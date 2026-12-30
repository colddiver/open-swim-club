<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant;

use App\Auth\Staff;
use App\Model\Entity\AiConversation;
use App\Model\Table\AiConversationsTable;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiRequest;
use Authentication\IdentityInterface;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use IntlDateFormatter;
use Locale;
use Throwable;

/**
 * The admin assistant (Docs/ai-assistance.md, section 9): a conversation in which the model reads
 * through tools and answers. It never changes anything.
 *
 * One question is answered in a loop: the model is asked, the tools it calls are run, their
 * answers go back to it, until it answers in words. Every model call is a run in the AI run log.
 * The loop is bounded per question (model calls, tool calls, seconds) and the conversation in
 * tokens; a limit reached is said, never silent. A conversation is only appended to: each turn is
 * sent back as it was, the model's own included, since its reasoning travels with them.
 */
final class Assistant
{
    use LocatorAwareTrait;

    /** Model calls for one question. */
    public const MAX_MODEL_CALLS = 6;

    /** Tool calls for one question. */
    public const MAX_TOOL_CALLS = 12;

    /** Seconds for one question: no new model call starts after this. */
    public const MAX_SECONDS = 150;

    /** Tokens for one conversation, all its questions: a new one starts afresh. */
    public const MAX_TOKENS = 400000;

    /**
     * @var array<string, \App\Service\Ai\Assistant\Tool>
     */
    private array $tools = [];

    /**
     * @param list<\App\Service\Ai\Assistant\Tool> $tools
     */
    public function __construct(private readonly AiClient $client, array $tools)
    {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    /**
     * May this person use the assistant? Superusers, coaches and the club's executives, and
     * nobody else (the admin role alone does not qualify): `$mayUseAssistant` in
     * config/permissions.php, which guards its controller.
     */
    public static function mayUse(mixed $identity): bool
    {
        // The request's identity wraps the user entity; both answer get().
        if (!$identity instanceof EntityInterface && !$identity instanceof IdentityInterface) {
            return false;
        }

        return Staff::leads($identity);
    }

    /** The assistant with every tool there is: the help topics, and the club's data read-only. */
    public static function create(): self
    {
        return new self(
            AiClient::fromSettings(),
            [...HelpTools::all(), ...self::dataTools(), ...self::preparingTools()],
        );
    }

    /**
     * The tools that prepare a screen for the person to check and save themselves (section 9, 6c).
     *
     * @return list<\App\Service\Ai\Assistant\Tool>
     */
    public static function preparingTools(): array
    {
        return [
            new Prepare\SeasonFromDescription(),
            new Prepare\MeetFromDocument(),
            new Prepare\EmailDraft(),
            new Prepare\PageDraft(),
            new Prepare\WidgetDraft(),
        ];
    }

    /**
     * The tools that read the club's data, each as one screen shows it (section 9, 6b).
     *
     * @return list<\App\Service\Ai\Assistant\Tool>
     */
    public static function dataTools(): array
    {
        return [
            new Data\Seasons(),
            new Data\SeasonPackages(),
            new Data\SeasonFinances(),
            new Data\AttendanceVsPackages(),
            new Data\PracticeAttendance(),
            new Data\Meets(),
            new Data\MeetFinances(),
            new Data\EntryPaymentsOwing(),
            new Data\StalledRegistrations(),
            new Data\PaymentProblems(),
            new Data\UpcomingEvents(),
        ];
    }

    /** A new conversation, after deleting those no one has added to for KEEP_DAYS. */
    public function start(string $userId, string $question): AiConversation
    {
        self::prune();
        $conversations = $this->fetchTable('AiConversations');
        $conversation = $conversations->newEntity([
            'user_id' => $userId,
            'title' => mb_substr(trim((string)preg_replace('/\s+/u', ' ', $question)), 0, 120),
            'tokens' => 0,
        ]);
        $conversations->saveOrFail($conversation);
        assert($conversation instanceof AiConversation);

        return $conversation;
    }

    /** Delete the conversations whose last message is older than the keeping period. */
    public static function prune(): int
    {
        $conversations = (new self(AiClient::fromSettings(), []))->fetchTable('AiConversations');
        $before = DateTime::now('UTC')->subDays(AiConversationsTable::KEEP_DAYS);

        // Messages go with them: the foreign key cascades.
        // Old conversations expire: not a change anybody made, so not in Change History.
        return $conversations->deleteAll(['modified <' => $before]);
    }

    /**
     * Answer a question in a conversation.
     *
     * @return array{text: string, notes: list<string>} The answer (Markdown), and the limits reached
     * @throws \App\Service\Ai\AiUnavailableException When no model can be reached; the question is kept
     */
    public function ask(AiConversation $conversation, string $question, AssistantContext $context): array
    {
        $notes = [];
        $full = __('This conversation has reached its length limit. Start a new one to ask more.');
        if ($conversation->tokens >= self::MAX_TOKENS) {
            return ['text' => '', 'notes' => [$full]];
        }
        $messages = $this->messages($conversation);
        $asked = ['role' => 'user', 'text' => $question, 'context' => $this->today($context)];
        $messages[] = $this->save($conversation, $asked);

        $started = time();
        $toolCalls = 0;
        $text = '';
        for ($call = 1; $call <= self::MAX_MODEL_CALLS; $call++) {
            if (time() - $started > self::MAX_SECONDS) {
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $notes[] = __('I stopped: one question may take {0} seconds, and this one took longer.', self::MAX_SECONDS);
                break;
            }
            try {
                $response = $this->client->run(new AiRequest(
                    'assistant',
                    'assistant',
                    $question,
                    system: $this->system($context),
                    recordSource: 'ai_conversations',
                    recordId: $conversation->id,
                    userId: $context->userId,
                    messages: $messages,
                    tools: $this->definitions($context),
                ));
            } catch (AiRefusedException $e) {
                if (str_contains($e->getMessage(), 'Input too large')) {
                    $notes[] = $full;
                    break;
                }
                $this->setAside($conversation);
                throw $e;
            }
            $conversation->tokens += (int)$response->inputTokens + (int)$response->outputTokens;
            $this->fetchTable('AiConversations')->saveOrFail($conversation);
            $text = $response->text;
            $messages[] = $this->save($conversation, [
                'role' => 'assistant',
                'text' => $response->text,
                'calls' => $response->toolCalls,
                'raw' => $response->raw,
            ], $response->runId);
            if ($response->toolCalls === []) {
                return ['text' => $text, 'notes' => $notes];
            }

            // Every call is answered, run or not: the next request must answer each one.
            $results = [];
            foreach ($response->toolCalls as $toolCall) {
                $toolCalls++;
                $results[] = [
                    'id' => $toolCall['id'],
                    'name' => $toolCall['name'],
                    'content' => $toolCalls > self::MAX_TOOL_CALLS || $call === self::MAX_MODEL_CALLS
                        ? 'Not run: the limit of lookups for one question is reached. Answer with what you have.'
                        : $this->runTool(
                            $toolCall['name'],
                            $toolCall['input'],
                            $context->withCall((int)$conversation->id, (string)$toolCall['id']),
                        ),
                ];
            }
            $messages[] = $this->save($conversation, ['role' => 'tool', 'results' => $results]);
            if ($toolCalls > self::MAX_TOOL_CALLS) {
                $notes[] = __('I stopped looking things up: one question may use {0} lookups.', self::MAX_TOOL_CALLS);
            }
        }
        if ($call > self::MAX_MODEL_CALLS) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $notes[] = __('I stopped before finishing: one question may take {0} steps. Ask again, more narrowly, to go on.', self::MAX_MODEL_CALLS);
        }

        return ['text' => $text, 'notes' => array_values(array_unique($notes))];
    }

    /**
     * What the model is told: who it is talking to, and what it may do.
     *
     * Nothing here may change from one question to the next: the model's reasoning, sent back with each
     * turn, holds only for the instructions it was given with. What does change is in today().
     */
    public function system(AssistantContext $context): string
    {
        $club = $this->fetchTable('SwimServiceClubs')->find()
            ->where(['is_own_club' => true, 'club_name IS NOT' => null])
            ->first()?->get('club_name');
        $name = trim((string)$context->identity?->get('first_name'));

        return implode("\n", [
            'You are the assistant in the administration of ' . ($club ? $club . ', ' : '') . 'a swim club, which runs '
                . 'Open Swim Club: memberships, seasons, practices, meets and their entry files, a store, '
                . 'payments, email, pages and help, in English and French.',
            'You are talking with ' . ($name !== '' ? $name . ', ' : '') . 'one of the people who run it.',
            'Each question comes with the day it is asked and the language to answer in. Answer briefly and '
                . 'practically, in Markdown.',
            'For any question on how to do something in the application, call search_help, read the best topics with '
                . 'read_help, and answer from what they say, with a link to each topic you used, '
                . 'as [its title](/help/slug).',
            'Never invent screens, menus, buttons or features the help does not describe. When the help does not cover '
                . 'something, say so plainly.',
            'For questions about the club itself (seasons, packages and prices, schedules, finances, meets, '
                . 'attendance, registrations, payments, events), use the data tools. Give their figures as they '
                . 'are, with the link to the screen each one names ("screen"), and never estimate a figure a tool '
                . 'did not give. A tool that refuses means this person may not see that: say so. Names of members '
                . 'are sent only when the club allows it; otherwise work with the counts and do not ask for names.',
            'You cannot change, send, publish or delete anything, and you say so if asked to. What you can do is '
                . 'prepare a screen (prepare_season, draft_email, draft_page, draft_widget, open_meet_wizard): '
                . 'give the person its link as [a short label](link), and say plainly that nothing is created or '
                . 'sent until they check it and press the button themselves. Never say that something was created, '
                . 'saved or sent.',
        ]);
    }

    /** What goes with a question: the day, and the language of the answer. */
    private function today(AssistantContext $context): string
    {
        return sprintf(
            '[Today is %s. Answer in %s.]',
            Date::today()->i18nFormat(IntlDateFormatter::FULL, 'en'),
            Locale::getDisplayLanguage($context->locale, 'en') ?: 'English',
        );
    }

    /**
     * Leave the last question, which the model refused, out of what is sent from now on: sent again with
     * every later one, it would be refused each time. The person still sees what they asked.
     */
    private function setAside(AiConversation $conversation): void
    {
        $messages = $this->fetchTable('AiMessages');
        $ofThis = ['ai_conversation_id' => $conversation->id];
        $question = $messages->find()->where($ofThis + ['role' => 'user'])->orderBy(['id' => 'DESC'])->firstOrFail();
        // Change History does not keep what was said.
        $messages->deleteAll($ofThis + ['id >' => $question->get('id')]);
        $question->set('content', ['refused' => true] + (array)$question->get('content'));
        $messages->saveOrFail($question);
    }

    /**
     * The conversation so far, as it was sent, without the questions the model refused.
     *
     * @return list<array<string, mixed>>
     */
    private function messages(AiConversation $conversation): array
    {
        $messages = [];
        $rows = $this->fetchTable('AiMessages')->find()
            ->where(['ai_conversation_id' => $conversation->id])
            ->orderBy(['id' => 'ASC'])
            ->all();
        foreach ($rows as $row) {
            $message = (array)$row->get('content');
            if ($message['role'] !== 'tool') {
                $messages = self::answered($messages);
            }
            if (empty($message['refused'])) {
                $messages[] = $message;
            }
        }

        return self::answered($messages);
    }

    /**
     * The same, with an answer to the lookups of its last turn when they have none: the request that made
     * them was cut off, and a call without an answer is refused.
     *
     * @param list<array<string, mixed>> $messages
     * @return list<array<string, mixed>>
     */
    private static function answered(array $messages): array
    {
        $calls = (array)($messages[array_key_last($messages) ?? 0]['calls'] ?? []);
        if ($calls !== []) {
            $messages[] = ['role' => 'tool', 'results' => array_map(fn(array $call): array => [
                'id' => $call['id'],
                'name' => $call['name'],
                'content' => 'Interrupted before it was looked up.',
            ], $calls)];
        }

        return $messages;
    }

    /**
     * Keep one turn, and return it.
     *
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    private function save(AiConversation $conversation, array $content, ?int $runId = null): array
    {
        $messages = $this->fetchTable('AiMessages');
        $messages->saveOrFail($messages->newEntity([
            'ai_conversation_id' => $conversation->id,
            'role' => $content['role'],
            'content' => $content,
            'ai_run_id' => $runId,
        ]));

        return $content;
    }

    /**
     * The tools this person is offered, always in the same order: a conversation sends them again
     * with every question, and a list that shifted would be a different request each time.
     *
     * @return list<array{name: string, description: string, schema: array<string, mixed>}>
     */
    private function definitions(AssistantContext $context): array
    {
        $offered = [];
        foreach ($this->tools as $tool) {
            if ($tool->available($context)) {
                $offered[] = [
                    'name' => $tool->name(),
                    'description' => $tool->description(),
                    'schema' => $tool->schema(),
                ];
            }
        }

        return $offered;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function runTool(string $name, array $input, AssistantContext $context): string
    {
        $tool = $this->tools[$name] ?? null;
        if ($tool === null) {
            return 'There is no tool "' . $name . '".';
        }
        try {
            return $tool->run($input, $context);
        } catch (Throwable $e) {
            Log::error('Assistant tool ' . $name . ' failed.', ['exception' => $e]);

            return 'The tool failed. Say that this could not be looked up.';
        }
    }
}
