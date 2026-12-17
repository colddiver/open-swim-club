<?php
declare(strict_types=1);

namespace App\Service\Email;

use App\Model\Entity\EmailTemplate;
use App\Service\Cms\Wording;
use App\Service\MeetEntries\TestMeets;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\Log\Log;
use Cake\Mailer\MailerAwareTrait;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\TableRegistry;
use Closure;
use Throwable;

/**
 * Single entry point for configurable, trigger-driven emails.
 *
 * Both controllers (explicit dispatch) and the optional EmailTriggerBehavior
 * call dispatch(). It reads active email_triggers for the event, gates on each
 * trigger's condition, resolves recipients + tokens, sends via BroadcastMailer,
 * and records an email_logs row. Failures are logged, never thrown — email must
 * never break the user flow.
 *
 * Plain class: instantiate with `new EmailDispatcher()`; no registry/DI wiring.
 */
class EmailDispatcher
{
    use LocatorAwareTrait;
    use MailerAwareTrait;

    private RecipientResolver $recipients;
    private EmailTokenBuilder $tokens;
    private string $defaultLocale;
    private int $dedupeWindowSeconds;

    public function __construct()
    {
        $this->defaultLocale       = Wording::mainLanguage();
        $this->dedupeWindowSeconds = (int)(Configure::read('App.emailTriggers.dedupeWindow') ?: 600);
        $this->recipients          = new RecipientResolver($this->defaultLocale);
        $this->tokens              = new EmailTokenBuilder();
    }

    /**
     * Fire all active triggers configured for $eventKey against $entity.
     *
     * @param array<string,mixed> $context  optional: 'actor_id' (string), 'force' (bool — bypass dedupe),
     *   'subject' (email, name and locale of the person it is about), 'tokens' and 'subject_tokens'
     *   (arrays, or closures called in each recipient's language: see inLocale()).
     */
    public function dispatch(string $eventKey, EntityInterface $entity, array $context = []): void
    {
        // Global kill-switch for seeds/imports/CLI/tests.
        if (Configure::read('App.emailTriggers.suppress')) {
            return;
        }

        $event = EmailEventRegistry::get($eventKey);
        if ($event === null) {
            Log::warning("[EmailTrigger] Unknown event '{$eventKey}' — no dispatch.");

            return;
        }

        try {
            $triggers = $this->fetchTable('EmailTriggers')->find()
                ->where([
                    'EmailTriggers.event_key' => $eventKey,
                    'EmailTriggers.is_active' => true,
                ])
                ->contain(['EmailTemplates' => fn($q) => $q->find('translations')])
                ->all();
        } catch (Throwable $e) {
            Log::error('[EmailTrigger] Could not load triggers for ' . $eventKey . ': ' . $e->getMessage());

            return;
        }

        foreach ($triggers as $trigger) {
            try {
                $this->runTrigger($trigger, $event, $eventKey, $entity, $context);
            } catch (Throwable $e) {
                Log::error('[EmailTrigger] ' . $eventKey . ' (trigger #' . $trigger->id . '): ' . $e->getMessage());
            }
        }
    }

    private function runTrigger($trigger, array $event, string $eventKey, EntityInterface $entity, array $context): void
    {
        if (!$this->conditionMet($trigger->condition_map, $entity)) {
            return;
        }
        $template = $trigger->email_template;
        if ($template === null) {
            Log::warning('[EmailTrigger] ' . $eventKey . ' trigger #' . $trigger->id . ' has no template — skipped.');

            return;
        }

        $recipients = $this->recipients->resolve(
            $trigger->recipient_roles_list,
            $entity,
            $context,
            $trigger->recipient_emails_list
        );
        $force      = !empty($context['force']);
        // Every email about a test meet says so in its subject.
        $testPrefix = self::isAboutTestMeet($entity) ? TestMeets::SUBJECT_PREFIX : '';

        // One mailer for them all: it reads the site's tokens once for each language.
        /** @var \App\Mailer\BroadcastMailer $mailer */
        $mailer = $this->getMailer('Broadcast');
        $tokens = [];
        foreach ($recipients as $r) {
            if (!$force && $this->alreadySent($eventKey, $entity, $r['email'])) {
                continue;
            }
            $locale = $r['locale'];
            // Each by itself: an address that cannot be written to must not keep the others waiting.
            try {
                $tokens[$locale] ??= $this->tokensIn($locale, $event['model'], $entity, $context['tokens'] ?? []);
                $tokenMap = $this->isSubject($r, $context)
                    ? array_merge($tokens[$locale], $this->inLocale($locale, $context['subject_tokens'] ?? []))
                    : $tokens[$locale];
                $subject = $testPrefix . $template->subjectForLocale($locale);
                $mailer->send('individual', [
                    $template, $r['email'], $r['name'], $locale, null, $tokenMap,
                    $testPrefix !== '' ? $subject : null,
                ]);
                $this->logSend($template, $eventKey, $entity, $r, $context, $mailer->resolveText(
                    $subject !== '' ? $subject : (string)$trigger->name,
                    $tokenMap,
                    $locale,
                ));
            } catch (Throwable $e) {
                Log::error(
                    "[EmailTrigger] $eventKey (trigger #{$trigger->id}) not sent to {$r['email']}: " . $e->getMessage(),
                    ['exception' => $e],
                );
                $this->logSend($template, $eventKey, $entity, $r, $context, (string)$trigger->name, $e->getMessage());
            }
        }
    }

    /**
     * The tokens of one event in one language: those the entity gives, and over them those the caller
     * passed for what an entity does not say, such as a table of items.
     *
     * @param (\Closure(): array<string, string>)|array<string, string> $given
     * @return array<string, string>
     */
    private function tokensIn(string $locale, string $model, EntityInterface $entity, Closure|array $given): array
    {
        return array_merge(
            $this->inLocale($locale, fn(): array => $this->tokens->build($model, $entity, $locale)),
            $this->inLocale($locale, $given),
        );
    }

    /**
     * Tokens as a reader of this language gets them. Those with words, dates or amounts in them are
     * given as a closure, which is called with the site in that language.
     *
     * @param (\Closure(): array<string, string>)|array<string, string> $tokens
     * @return array<string, string>
     */
    private function inLocale(string $locale, Closure|array $tokens): array
    {
        if (is_array($tokens)) {
            return $tokens;
        }
        $was = I18n::getLocale();
        I18n::setLocale($locale);
        try {
            return $tokens();
        } finally {
            I18n::setLocale($was);
        }
    }

    /**
     * Whether this copy goes to the person the email is about. What only they may have (a link that
     * signs them in) is passed as `subject_tokens`; the other copies, which a trigger can send to
     * any address, keep what `tokens` says.
     *
     * @param array{email: string, name: string, locale: string} $recipient
     */
    private function isSubject(array $recipient, array $context): bool
    {
        $subject = trim((string)($context['subject']['email'] ?? ''));

        return $subject !== '' && strcasecmp($subject, trim($recipient['email'])) === 0;
    }

    /** Whether what an email is about belongs to a test meet: a registration, or a row with a meet. */
    private static function isAboutTestMeet(EntityInterface $entity): bool
    {
        if ($entity->getSource() === 'MeetSwimmerRegistrations' && $entity->get('id') !== null) {
            return TestMeets::registrationIsTest((string)$entity->get('id'));
        }
        // By the table's columns: asking an entity for a field it does not have is an error in debug.
        $source = $entity->getSource();
        if ($source !== '' && TableRegistry::getTableLocator()->get($source)->getSchema()->hasColumn('meet_id')) {
            return TestMeets::meetIsTest($entity->get('meet_id'));
        }

        return false;
    }

    /**
     * Evaluate a trigger's field-gate against the entity. Empty condition = always.
     */
    private function conditionMet(array $condition, EntityInterface $entity): bool
    {
        foreach ($condition as $field => $expected) {
            $actual = $entity->has($field) ? $entity->get($field) : null;
            // Yes and no are the same however they are written: true, 1 and "1". A word is only itself.
            $isFlag = is_bool($expected) || in_array($expected, [null, 0, 1, '', '0', '1'], true);
            if ($isFlag ? (bool)$actual !== (bool)$expected : (string)$actual !== (string)$expected) {
                return false;
            }
        }

        return true;
    }

    private function alreadySent(string $eventKey, EntityInterface $entity, string $email): bool
    {
        try {
            $since = (new DateTime())->subSeconds($this->dedupeWindowSeconds);

            return $this->fetchTable('EmailLogs')->exists([
                'recipient_filter' => $this->dedupeKey($eventKey, $entity, $email),
                'status'           => 'sent',
                'sent_at >='       => $since,
            ]);
        } catch (Throwable) {
            return false; // never block a send on the guard itself
        }
    }

    /**
     * @param array{email: string, name: string, locale: string} $r
     * @param array<string, mixed> $context
     * @param string|null $error Why it did not go, when it did not.
     */
    private function logSend(
        EmailTemplate $template,
        string $eventKey,
        EntityInterface $entity,
        array $r,
        array $context,
        string $subject,
        ?string $error = null,
    ): void
    {
        try {
            $logs = $this->fetchTable('EmailLogs');
            $log  = $logs->newEntity([
                'email_template_id' => $template->id,
                'template_slug'     => $template->slug,
                'recipient_group'   => 'trigger:' . $eventKey,
                'recipient_filter'  => $this->dedupeKey($eventKey, $entity, $r['email']),
                'subject'           => $subject,
                'body_html_sent'    => '',
                'sent_to_count'     => $error === null ? 1 : 0,
                'sent_at'           => new DateTime(),
                'sent_by'           => $context['actor_id'] ?? null,
                'status'            => $error === null ? 'sent' : 'failed',
                'error_message'     => $error,
            ], ['validate' => false]);
            $logs->save($log, ['checkRules' => false]);
        } catch (Throwable $e) {
            Log::error('[EmailTrigger] log write failed for ' . $eventKey . ': ' . $e->getMessage());
        }
    }

    private function dedupeKey(string $eventKey, EntityInterface $entity, string $email): string
    {
        return json_encode([
            'event'  => $eventKey,
            'entity' => (string)$entity->get('id'),
            'email'  => strtolower($email),
        ]);
    }
}
