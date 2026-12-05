<?php
declare(strict_types=1);

namespace App\Service\Email;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\Mailer\MailerAwareTrait;
use Cake\ORM\Locator\LocatorAwareTrait;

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
        $this->defaultLocale       = (string)(Configure::read('App.defaultLocale') ?: 'en');
        $this->dedupeWindowSeconds = (int)(Configure::read('App.emailTriggers.dedupeWindow') ?: 600);
        $this->recipients          = new RecipientResolver($this->defaultLocale);
        $this->tokens              = new EmailTokenBuilder();
    }

    /**
     * Fire all active triggers configured for $eventKey against $entity.
     *
     * @param array<string,mixed> $context  optional: 'actor_id' (string), 'force' (bool — bypass dedupe)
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
        } catch (\Throwable $e) {
            Log::error('[EmailTrigger] Could not load triggers for ' . $eventKey . ': ' . $e->getMessage());

            return;
        }

        foreach ($triggers as $trigger) {
            try {
                $this->runTrigger($trigger, $event, $eventKey, $entity, $context);
            } catch (\Throwable $e) {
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

        foreach ($recipients as $r) {
            if (!$force && $this->alreadySent($eventKey, $entity, $r['email'])) {
                continue;
            }
            // Builder tokens from the entity, overlaid with any explicit tokens
            // the caller passed (used for composite content like store order item
            // tables that aren't derivable from a single generic entity).
            $tokenMap = array_merge(
                $this->tokens->build($event['model'], $entity, $r['locale']),
                (array)($context['tokens'] ?? [])
            );

            $mailer = $this->getMailer('Broadcast');
            $mailer->send('individual', [
                $template, $r['email'], $r['name'], $r['locale'], null, $tokenMap,
            ]);

            // Log the subject that was actually sent, resolved through the same
            // map the mailer used. Resolving only the entity tokens here left
            // site.* and cms tokens raw, so the log recorded "Welcome to
            // {{site.name}}!" for a message that went out correctly — an audit
            // trail that misreports what was sent is worse than none.
            $rawSubject = $template->subjectForLocale($r['locale']) ?: (string)$trigger->name;
            $subject    = $mailer->resolveText($rawSubject, $tokenMap, $r['locale']);

            $this->logSend($template, $eventKey, $entity, $r, $context, $subject);
        }
    }

    /**
     * Evaluate a trigger's field-gate against the entity. Empty condition = always.
     */
    private function conditionMet(array $condition, EntityInterface $entity): bool
    {
        foreach ($condition as $field => $expected) {
            $actual = $entity->has($field) ? $entity->get($field) : null;
            // Loose compare so "1"/true/1 all match a true gate.
            if ((bool)$actual !== (bool)$expected && $actual != $expected) {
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
        } catch (\Throwable) {
            return false; // never block a send on the guard itself
        }
    }

    private function logSend($template, string $eventKey, EntityInterface $entity, array $r, array $context, string $subject): void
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
                'sent_to_count'     => 1,
                'sent_at'           => new DateTime(),
                'sent_by'           => $context['actor_id'] ?? null,
                'status'            => 'sent',
            ], ['validate' => false]);
            $logs->save($log, ['checkRules' => false]);
        } catch (\Throwable $e) {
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
