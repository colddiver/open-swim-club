<?php
declare(strict_types=1);

namespace App\Controller\Admin\Email;

use App\Controller\AppController;
use App\Lib\LocalDate;
use App\Model\Entity\EmailTemplate;
use App\Model\Entity\SeasonPractice;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiSettings;
use App\Service\Ai\Assistant\Drafts;
use App\Service\Ai\Assistant\Prepare\EmailDraft;
use App\Service\Email\CampaignCheck;
use App\Service\Email\CampaignEvents;
use App\Service\Email\EmailHtml;
use App\Service\Email\EmailTokens;
use App\Service\Email\RecipientGroups;
use App\Service\RequestThrottle;
use App\Service\Season\PracticeChanges;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\I18n\Time;
use Cake\Log\Log;
use Cake\Mailer\MailerAwareTrait;
use Cake\Routing\Router;
use IntlDateFormatter;
use Throwable;

class CampaignsController extends AppController
{
    use MailerAwareTrait;

    /** The tokens of the newsletter's period, each with a variant for every language. */
    private const PERIOD_TOKENS = [
        'period.start_date', 'period.end_date', 'period.events', 'period.news', 'period.practice_changes',
    ];

    /**
     * Compose + send a group email.
     * GET  → render compose form
     * POST → resolve recipients, send, log, redirect
     */
    public function add(): ?Response
    {
        $templatesTable = $this->fetchTable('EmailTemplates');

        // Load active templates for the dropdown (group + newsletter categories)
        // find('translations') is required so per-locale default_body is available in the view.
        $templates = $templatesTable->find('translations')
            ->where(['is_active' => true, 'category IN' => ['group', 'newsletter']])
            ->orderBy(['category' => 'ASC', 'name' => 'ASC'])
            ->all();

        // Season and meet selectors for the recipient sub-filters
        $seasonsTable = $this->fetchTable('Seasons');
        $seasons = $seasonsTable->find()->orderBy(['start_date' => 'DESC'])->all();
        // The season the recipient filter starts on: the one in progress, else the newest.
        $currentSeasonId = $seasonsTable->find('currentSeason')->first()?->get('id')
            ?? $seasons->first()?->get('id');
        $recipientGroups = RecipientGroups::labels();
        $defaultGroups   = RecipientGroups::DEFAULT_GROUPS;
        // Meets go to a searchable picker, not a <select>: one a year per event adds up past the
        // 50 options a dropdown should hold (FB-0045). The date tells this year's from last year's.
        $meets = [];
        $dateOnly = [IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE];
        /** @var \App\Model\Entity\Meet $m */
        foreach ($this->fetchTable('Meets')->find()->orderBy(['start_datetime' => 'DESC'])->all() as $m) {
            $meets[$m->id] = $m->start_datetime !== null
                ? __('{0} — {1}', (string)$m->name, $m->start_datetime->i18nFormat($dateOnly))
                : (string)$m->name;
        }

        if ($this->request->is('post')) {
            return $this->_handleSend($templates);
        }

        // Started from a club event: written from it, to its season, and linked to it when sent.
        $prefill = null;
        $eventId = (int)$this->request->getQuery('club_event_id');
        if ($eventId > 0) {
            $locales = (array)Configure::read('App.configuredLocales', ['en']);
            $prefill = (new CampaignEvents())->prefill($eventId, $locales);
            if ($prefill !== null) {
                $currentSeasonId = $prefill['season_id'];
            }
        }

        // Written by the assistant (draft_email): its words, to choose recipients for, check and send.
        $ref = (string)$this->request->getQuery(Drafts::PARAM);
        if ($prefill === null && $ref !== '') {
            $userId = (string)$this->request->getAttribute('identity')?->get('id');
            $input = (new Drafts())->find($userId, $ref, 'draft_email');
            if ($input === null) {
                $this->Flash->warning(__('The assistant’s draft could not be found. Ask for it again.'));
            } else {
                $prefill = ['from_assistant' => true] + EmailDraft::prefill($input);
                $currentSeasonId = $prefill['season_id'] ?? $currentSeasonId;
            }
        }

        $this->set(compact(
            'templates',
            'seasons',
            'meets',
            'currentSeasonId',
            'recipientGroups',
            'defaultGroups',
            'prefill',
        ));

        return null;
    }

    /**
     * AJAX: what the email being composed announces, and what the club's calendar has for it.
     *
     * Asked when the person presses Send, before the confirmation (Docs/ai-assistance.md, 5.3).
     * Code finds the dates the email spells out; with a model connected for reading documents,
     * the model lists the activities it announces too, and code matches each to the calendar.
     * Returns JSON {dates, ai: off|ok|unavailable, activities, checkIds}.
     */
    public function checkCalendar(): Response
    {
        $this->request->allowMethod('post');
        $data = $this->request->getData();
        $subjects = (array)($data['subject_override'] ?? []);
        $email = [];
        foreach ((array)Configure::read('App.configuredLocales', ['en']) as $locale) {
            $email[$locale] = [
                'subject' => is_string($subjects[$locale] ?? null) ? $subjects[$locale] : '',
                'body' => is_string($data['body_content_' . $locale] ?? null) ? $data['body_content_' . $locale] : '',
            ];
        }
        $userId = $this->request->getAttribute('identity')?->get('id');
        if (AiSettings::load()->isEnabled('extraction') && RequestThrottle::forAi()->hit($this->request, $userId)) {
            // Over the AI budget: the code-only dates still come back, and the panel says the model did not read it.
            $codeOnly = new CampaignCheck(new AiClient(new AiSettings()));
            $result = ['ai' => 'unavailable'] + $codeOnly->check($email, Date::today());
        } else {
            $result = (new CampaignCheck())->check($email, Date::today(), $userId);
        }

        // Tokens that would reach every member as written: the panel refuses to send with them.
        $result['recipientTokens'] = $this->_recipientTokens($data, $this->_templateFor($data));
        $result['recipientTokensMessage'] = $result['recipientTokens'] === []
            ? null
            : EmailTokens::recipientTokensMessage($result['recipientTokens']);

        return $this->_json($result);
    }

    /**
     * AJAX: cancel a practice an email says is cancelled, or move it to the times the email gives.
     *
     * Offered by the check before sending; the same change as the season manager's practices tab
     * (Service\Season\PracticeChanges). Returns JSON {ok, message}.
     */
    public function practiceChange(): Response
    {
        $this->request->allowMethod('post');
        $practice = $this->fetchTable('SeasonPractices')->find()
            ->where(['SeasonPractices.id' => (int)$this->request->getData('practice_id')])
            ->first();
        if (!$practice instanceof SeasonPractice) {
            return $this->_json(['ok' => false, 'message' => __('That practice no longer exists.')], 404);
        }
        $userId = $this->request->getAttribute('identity')?->get('id');
        $changes = new PracticeChanges();
        $when = $practice->date->i18nFormat(IntlDateFormatter::MEDIUM);
        if ($this->request->getData('change') === 'cancel') {
            $ok = $changes->setCancelled($practice, true, $userId);
            $message = __('Practice on {0} is cancelled. Members will see it in the next newsletter.', $when);
        } else {
            $start = (string)$this->request->getData('start');
            $end = (string)$this->request->getData('end');
            $valid = '/^([01]\d|2[0-3]):[0-5]\d$/';
            $ok = preg_match($valid, $start) && preg_match($valid, $end)
                && $changes->retime($practice, new Time($start), new Time($end), $userId);
            $message = __('Practice on {0} now runs at the new times.', $when);
        }

        return $ok
            ? $this->_json(['ok' => true, 'message' => $message])
            : $this->_json(['ok' => false, 'message' => __('Could not change that practice.')], 422);
    }

    /**
     * AJAX endpoint — sends a test email to a single address.
     * Uses the same template/subject/body as the compose form.
     * Returns JSON {success: bool, message: string}.
     */
    public function sendTest(): void
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $data       = $this->request->getData();
        // user_email is set when a registered user is selected; test_email for free-form entry
        $testEmail  = trim($data['user_email'] ?? $data['test_email'] ?? '');
        $templateId = (int)($data['email_template_id'] ?? 0);

        if (empty($testEmail) || !filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            $this->response = $this->_json([
                'success' => false,
                'message' => __('Please enter a valid email address.'),
            ]);
            return;
        }

        if (!$templateId) {
            $this->response = $this->_json(['success' => false, 'message' => __('Please select a template first.')]);
            return;
        }

        $template = $this->fetchTable('EmailTemplates')
            ->find('translations')
            ->where(['EmailTemplates.id' => $templateId])
            ->first();

        if (!$template instanceof EmailTemplate) {
            $this->response = $this->_json(['success' => false, 'message' => __('Template not found.')]);
            return;
        }

        // Resolve recipient identity — use supplied user data or fall back to placeholders
        $configuredLocales  = \Cake\Core\Configure::read('App.configuredLocales', ['en']);
        $recipientFirstName = trim($data['user_first_name'] ?? '') ?: 'Test';
        $recipientLastName  = trim($data['user_last_name']  ?? '') ?: 'Recipient';
        $recipientLocale    = trim($data['user_locale']     ?? '');
        if (!$recipientLocale || !in_array($recipientLocale, $configuredLocales, true)) {
            $recipientLocale = $configuredLocales[0] ?? 'en';
        }

        // Per-locale subject overrides submitted as subject_override[locale]
        $subjectOverrides = is_array($data['subject_override'] ?? null) ? $data['subject_override'] : [];
        $rawSubject = $subjectOverrides[$recipientLocale]
                      ?? $subjectOverrides['en']
                      ?? (reset($subjectOverrides) ?: null)
                      ?? ($template->subjectForLocale($recipientLocale));
        $testSubject = '[TEST] ' . trim((string)$rawSubject);

        $bodyContent = $this->_mergeBodyContent($data);

        // A test would fill a recipient token, and so hide that the real send cannot.
        $recipientTokens = $this->_recipientTokens($data, $template);
        if ($recipientTokens !== []) {
            $this->response = $this->_json([
                'success' => false,
                'message' => EmailTokens::recipientTokensMessage($recipientTokens),
            ]);

            return;
        }

        $embedded = $this->_embeddedImageError($template, $bodyContent);
        if ($embedded !== null) {
            $this->response = $this->_json(['success' => false, 'message' => $embedded]);

            return;
        }

        // Use the period from the form if provided, otherwise fall back to a 30-day window.
        // Use new Date() constructor — safer than parseDate() which is locale-sensitive.
        try {
            $periodStart = !empty($data['period_start'])
                ? new Date($data['period_start'])
                : Date::now();
            $periodEnd = !empty($data['period_end'])
                ? new Date($data['period_end'])
                : Date::now()->addDays(30);
        } catch (\Throwable $e) {
            $this->response = $this->_json([
                'success' => false,
                'message' => __('Invalid period dates: {0}', $e->getMessage()),
            ]);
            return;
        }

        $periodTokens = [
            'user.first_name'            => $recipientFirstName,
            'user.last_name'             => $recipientLastName,
            'user.email'                 => $testEmail,
            'meet.name'                  => '[Meet Name]',
            'meet.start_date'            => '[Start Date]',
            'meet.end_date'              => '[End Date]',
            'meet.registration_deadline' => '[Deadline]',
            'meet.location'              => '[Location]',
            'meet.register_url'          => '#',
            'meet.volunteer_url'         => '#',
        ];
        $periodTokens += $this->_periodTokens($periodStart, $periodEnd, $recipientLocale);

        try {
            $this->getMailer('Broadcast')->send('individual', [
                $template,
                $testEmail,
                trim($recipientFirstName . ' ' . $recipientLastName),
                $recipientLocale,
                $bodyContent ?: null,
                $periodTokens,
                $testSubject,
                true,
            ]);
            $this->response = $this->_json(['success' => true, 'message' => __('Test email sent to {0}.', $testEmail)]);
        } catch (\Throwable $e) {
            $this->response = $this->_json(['success' => false, 'message' => __('Send failed: {0}', $e->getMessage())]);
        }
    }

    /**
     * AJAX endpoint — search users by name / email for the test-send autocomplete.
     * Returns JSON array of {id, first_name, last_name, name, email, preferred_language}.
     */
    public function userSearch(): void
    {
        $this->request->allowMethod('get');
        $this->disableAutoRender();

        $q = trim($this->request->getQuery('q') ?? '');
        if (mb_strlen($q) < 2) {
            $this->response = $this->_json([]);
            return;
        }

        $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);

        $users = $this->fetchTable('Users')->find()
            ->select(['id', 'first_name', 'last_name', 'email', 'preferred_language'])
            ->where(['OR' => [
                'Users.first_name LIKE' => '%' . $q . '%',
                'Users.last_name LIKE'  => '%' . $q . '%',
                'Users.email LIKE'      => '%' . $q . '%',
            ]])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->limit(10)
            ->all();

        $results = [];
        foreach ($users as $u) {
            $locale = $u->preferred_language ?? '';
            if (!$locale || !in_array($locale, $configuredLocales, true)) {
                $locale = $configuredLocales[0] ?? 'en';
            }
            $results[] = [
                'id'                 => $u->id,
                'first_name'         => $u->first_name ?? '',
                'last_name'          => $u->last_name  ?? '',
                'name'               => trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')),
                'email'              => $u->email       ?? '',
                'preferred_language' => $locale,
            ];
        }

        $this->response = $this->_json($results);
    }

    /**
     * AJAX endpoint — returns recipient count for the chosen groups + filter.
     */
    public function recipientCount(): void
    {
        $this->request->allowMethod('post');
        $groups   = $this->_requestedGroups($this->request->getData());
        $filter   = (array)$this->request->getData('recipient_filter');
        $to = new RecipientGroups();
        $this->response = $this->_json([
            'count' => count($to->resolve($groups, $filter)),
            'optedOut' => $to->optedOut($groups, $filter),
        ]);
        $this->disableAutoRender();
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    /**
     * The chosen template, with its translations, or null.
     *
     * @param array<string, mixed> $data The posted form.
     */
    private function _templateFor(array $data): ?EmailTemplate
    {
        $id = (int)($data['email_template_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $template = $this->fetchTable('EmailTemplates')->find('translations')
            ->where(['EmailTemplates.id' => $id])
            ->first();

        return $template instanceof EmailTemplate ? $template : null;
    }

    /**
     * The recipient tokens in what a group send would deliver: the subjects, the message (or the
     * template's own text where none was written) and the template's shell. A group email goes
     * out once, in BCC, so none of them can be filled (EmailTokens::recipientTokensIn()).
     *
     * @param array<string, mixed> $data The posted form.
     * @return list<string>
     */
    private function _recipientTokens(array $data, ?EmailTemplate $template): array
    {
        $subjects = array_filter((array)($data['subject_override'] ?? []), 'is_string');
        $texts = array_values($subjects);
        $body = $this->_mergeBodyContent($data);
        $texts[] = $body;
        if ($template !== null) {
            $texts[] = (string)$template->body_html;
            foreach ((array)Configure::read('App.configuredLocales', ['en']) as $locale) {
                if (trim(implode('', $subjects)) === '') {
                    $texts[] = $template->subjectForLocale((string)$locale);
                }
                if ($body === '') {
                    $texts[] = $template->defaultBodyForLocale((string)$locale);
                }
            }
        }

        return EmailTokens::recipientTokensIn(...$texts);
    }

    /**
     * @param iterable<\App\Model\Entity\EmailTemplate> $templates The active group and newsletter templates.
     * @return \Cake\Http\Response|null
     */
    private function _handleSend(iterable $templates): ?Response
    {
        $data             = $this->request->getData();
        $templateId       = (int)($data['email_template_id'] ?? 0);
        $recipientGroups  = $this->_requestedGroups($data);
        $recipientFilter  = (array)($data['recipient_filter'] ?? []);
        // subject_override is now submitted as subject_override[locale]; join non-empty values with " | "
        $subjectOverrides = is_array($data['subject_override'] ?? null) ? $data['subject_override'] : [];
        $subjectParts     = array_filter(array_map('trim', $subjectOverrides));
        $subjectOverride  = implode(' | ', $subjectParts);
        // Merge per-locale body fields into a single bilingual HTML block
        $bodyContent      = $this->_mergeBodyContent($data);
        try {
            $periodStart = !empty($data['period_start']) ? new Date($data['period_start']) : null;
            $periodEnd   = !empty($data['period_end'])   ? new Date($data['period_end'])   : null;
        } catch (\Throwable $e) {
            $periodStart = null;
            $periodEnd   = null;
        }

        $template = $this->fetchTable('EmailTemplates')
            ->find('translations')
            ->where(['EmailTemplates.id' => $templateId])
            ->first();

        if (!$template instanceof EmailTemplate) {
            $this->Flash->error(__('Please select a valid email template.'));

            return $this->redirect($this->request->getRequestTarget());
        }

        // The check before sending refuses these; this is for a send that skipped it.
        $recipientTokens = $this->_recipientTokens($data, $template);
        if ($recipientTokens !== []) {
            $this->Flash->error(EmailTokens::recipientTokensMessage($recipientTokens));

            return $this->redirect($this->request->getRequestTarget());
        }

        $embedded = $this->_embeddedImageError($template, $bodyContent);
        if ($embedded !== null) {
            $this->Flash->error($embedded);

            return $this->redirect($this->request->getRequestTarget());
        }

        $recipients = (new RecipientGroups())->resolve($recipientGroups, $recipientFilter);

        if (empty($recipients)) {
            $this->Flash->error(__('No recipients found for the selected groups and filters.'));

            return $this->redirect($this->request->getRequestTarget());
        }

        // Resolve newsletter period tokens if applicable
        $extraTokens = [];
        if ($template->category === 'newsletter' && $periodStart && $periodEnd) {
            $extraTokens = $this->_periodTokens($periodStart, $periodEnd);
        }

        // Use subject override or fall back to template default subject
        $subject = !empty($subjectOverride) ? $subjectOverride : ($template->subject ?? '');

        $identity   = $this->request->getAttribute('identity');
        $sentBy     = $identity ? $identity->get('id') : '';
        $batches    = array_chunk($recipients, \App\Mailer\BroadcastMailer::MAX_BCC_BATCH);
        $totalSent  = 0;
        $errors     = [];

        foreach ($batches as $batch) {
            try {
                $this->getMailer('Broadcast')->send('group', [
                    $template,
                    $batch,
                    $bodyContent ?: null,
                    $extraTokens,
                    $subject,
                ]);
                $totalSent += count($batch);
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        // Resolve final subject + body for the log (use en as reference)
        $resolvedSubject = $subject;
        $resolvedBody    = ''; // full resolved HTML stored via BroadcastMailer internally

        // Log the send, and the club events it announced
        $logId = $this->_logSend([
            'email_template_id'  => $template->id,
            'template_slug'      => $template->slug,
            'recipient_group'    => implode(',', $recipientGroups),
            'recipient_filter'   => json_encode($recipientFilter),
            'subject'            => $resolvedSubject,
            'body_html_sent'     => $bodyContent,
            'sent_to_count'      => $totalSent,
            'sent_at'            => new \Cake\I18n\DateTime(),
            'sent_by'            => $sentBy,
            'status'             => empty($errors) ? 'sent' : (($totalSent > 0) ? 'partial' : 'failed'),
            'error_message'      => !empty($errors) ? implode("\n", $errors) : null,
            'period_start'       => $periodStart?->format('Y-m-d'),
            'period_end'         => $periodEnd?->format('Y-m-d'),
        ]);
        if ($logId !== null && $totalSent > 0) {
            try {
                (new CampaignEvents())->link($logId, (array)($data['club_event_ids'] ?? []));
                (new CampaignCheck())->record(
                    $logId,
                    (array)($data['campaign_check_ids'] ?? []),
                    (array)($data['campaign_check'] ?? []),
                    $sentBy !== '' ? (string)$sentBy : null,
                );
            } catch (Throwable $e) {
                // The email has gone; a missing link must not turn that into an error page.
                Log::error('Could not link a campaign to its club events: ' . $e->getMessage(), ['exception' => $e]);
            }
        }

        if (empty($errors)) {
            $this->Flash->success(__('Email sent to {0} recipients.', $totalSent));
        } elseif ($totalSent > 0) {
            $this->Flash->warning(__('Email sent to {0} of {1} recipients. Some batches failed.', $totalSent, count($recipients)));
        } else {
            $this->Flash->error(__('Failed to send email. Check the email log for details.'));
        }

        return $this->redirect($this->_safeRedirect('/admin/email/logs'));
    }

    /**
     * The groups a request asks for: `recipient_groups[]` from the form, or the single
     * `recipient_group` an older client sends.
     *
     * @param array<string, mixed> $data Request data.
     * @return list<string>
     */
    private function _requestedGroups(array $data): array
    {
        return RecipientGroups::normalise($data['recipient_groups'] ?? $data['recipient_group'] ?? []);
    }

    /**
     * What the newsletter's period tokens stand for, in each language: `period.events.fr` and the rest,
     * and without a language for a template written in one.
     *
     * @param string|null $locale The language of the tokens without one: the site's first if not said.
     * @return array<string, string>
     */
    private function _periodTokens(Date $start, Date $end, ?string $locale = null): array
    {
        $locales = (array)Configure::read('App.configuredLocales', ['en']);
        $was = I18n::getLocale();
        $tokens = [];
        try {
            foreach ($locales as $one) {
                // The whole of it in that language: the names, the dates and the words around them.
                I18n::setLocale((string)$one);
                $tokens += [
                    'period.start_date.' . $one => (string)$start->i18nFormat(IntlDateFormatter::LONG),
                    'period.end_date.' . $one => (string)$end->i18nFormat(IntlDateFormatter::LONG),
                    'period.events.' . $one => $this->_renderPeriodEvents($start, $end),
                    'period.news.' . $one => $this->_renderPeriodNews($start, $end),
                    'period.practice_changes.' . $one => $this->_renderPeriodPracticeChanges($start, $end),
                ];
            }
        } finally {
            I18n::setLocale($was);
        }
        $main = in_array($locale, $locales, true) ? $locale : reset($locales);
        foreach (self::PERIOD_TOKENS as $token) {
            $tokens[$token] = $tokens[$token . '.' . $main];
        }

        return $tokens;
    }

    private function _renderPeriodEvents(Date $start, Date $end): string
    {
        $events = $this->fetchTable('ClubEvents')->find()
            ->where(['ClubEvents.date >=' => $start, 'ClubEvents.date <=' => $end])
            ->orderBy(['ClubEvents.date' => 'ASC'])
            ->all();
        if ($events->isEmpty()) {
            return self::_note(__('No events scheduled for this period ({0} – {1}).', ...self::_days($start, $end)));
        }
        $items = [];
        foreach ($events as $event) {
            $link = self::_link('/events/view/' . $event->get('id'), (string)$event->get('name'));
            $items[] = $link . ($event->get('date') ? ' — ' . h(LocalDate::parts($event->get('date'), 'MMMd')) : '');
        }

        return self::_list($items);
    }

    private function _renderPeriodNews(Date $start, Date $end): string
    {
        $articles = $this->fetchTable('ClubNewsArticles')->find()
            ->where([
                // The club's days, against a column that is UTC.
                'ClubNewsArticles.created >=' => new DateTime($start->format('Y-m-d') . ' 00:00:00'),
                'ClubNewsArticles.created <' => new DateTime($end->addDays(1)->format('Y-m-d') . ' 00:00:00'),
            ])
            ->orderBy(['ClubNewsArticles.created' => 'DESC'])
            ->all();
        if ($articles->isEmpty()) {
            $days = self::_days($start, $end);

            return self::_note(__('No news articles published during this period ({0} – {1}).', ...$days));
        }
        $items = [];
        foreach ($articles as $article) {
            $items[] = self::_link('/news/view/' . $article->get('id'), (string)$article->get('title'));
        }

        return self::_list($items);
    }

    private function _renderPeriodPracticeChanges(Date $start, Date $end): string
    {
        $practices = $this->fetchTable('SeasonPractices')->find()
            ->where([
                'SeasonPractices.date >=' => $start,
                'SeasonPractices.date <=' => $end,
                'OR' => [
                    ['SeasonPractices.is_cancelled' => true],
                    ['SeasonPractices.is_not_regular_datetime' => true],
                ],
            ])
            ->orderBy(['SeasonPractices.date' => 'ASC'])
            ->all();
        if ($practices->isEmpty()) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $note = __('All practices are scheduled at their regular hours during this period ({0} – {1}).', ...self::_days($start, $end));

            return self::_note($note, false);
        }
        $items = [];
        /** @var \App\Model\Entity\SeasonPractice $practice */
        foreach ($practices as $practice) {
            $day = LocalDate::parts($practice->date, 'MMMd');
            if ($practice->is_cancelled) {
                $items[] = h($day . ' (' . __('cancelled') . ')');
                continue;
            }
            // A different time: say which, so members know when to show up.
            $times = array_filter([$practice->start_time, $practice->end_time]);
            $when = implode('–', array_map(
                fn(Time $time): string => (string)$time->i18nFormat(IntlDateFormatter::SHORT),
                $times,
            ));
            $items[] = h(trim($day . ' ' . $when) . ' (' . __('schedule change') . ')');
        }

        return self::_list($items);
    }

    /**
     * @return array{string, string}
     */
    private static function _days(Date $start, Date $end): array
    {
        return [$start->format('Y-m-d'), $end->format('Y-m-d')];
    }

    private static function _link(string $path, string $text): string
    {
        return '<a href="' . h(Router::url($path, true)) . '" style="color:inherit;">' . h($text) . '</a>';
    }

    private static function _note(string $text, bool $soft = true): string
    {
        return $soft ? '<p><em>' . h($text) . '</em></p>' : '<p>' . h($text) . '</p>';
    }

    /**
     * @param list<string> $items HTML.
     */
    private static function _list(array $items): string
    {
        $lines = array_map(fn(string $item): string => '<li style="margin-bottom:4px;">' . $item . '</li>', $items);

        return '<ul style="margin:0;padding-left:20px;">' . implode('', $lines) . '</ul>';
    }

    /**
     * Merge per-locale body_content_{locale} fields into one bilingual HTML block.
     * Each locale's content is wrapped in a language-labelled section div so the
     * recipient can scan to their language. If only one locale is configured, the
     * wrapper is omitted.
     */
    private function _mergeBodyContent(array $postData): string
    {
        $configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);

        // Period tokens that should resolve to locale-specific content.
        // When the body author uses {{period.events}} in the EN section and FR section,
        // both would otherwise get the same value. Auto-suffix them per locale so each
        // section transparently gets the right language without requiring template edits.
        $parts = [];
        foreach ($configuredLocales as $locale) {
            $content = trim($postData['body_content_' . $locale] ?? '');
            if ($content !== '' && $content !== '<p><br></p>') {
                foreach (self::PERIOD_TOKENS as $token) {
                    $content = str_replace('{{' . $token . '}}', '{{' . $token . '.' . $locale . '}}', $content);
                }
                $parts[$locale] = $content;
            }
        }
        if (empty($parts)) {
            return '';
        }
        if (count($parts) === 1) {
            return reset($parts);
        }
        // Multi-locale: wrap each section with an <hr> separator between them
        $html = '';
        $first = true;
        foreach ($parts as $locale => $content) {
            if (!$first) {
                $html .= '<hr style="border:none;border-top:1px solid #dee2e6;margin:20px 0;">';
            }
            $html .= '<div lang="' . h($locale) . '">' . $content . '</div>';
            $first = false;
        }
        return $html;
    }

    /**
     * Why this email must not go out, when it carries a pasted image; null when it does not.
     *
     * A pasted image is stored inline as a data: URI, which Gmail and most webmail clients will not
     * display -- the recipient gets a blank or a line of alt text. The editor now uploads pasted
     * images to the media library, but a message composed before that, or one whose upload failed,
     * can still hold one, and so can a template. Refusing says so while it can still be fixed; the
     * compose page checks the body before submitting, so this is rarely the first to notice.
     */
    private function _embeddedImageError(EmailTemplate $template, string $bodyContent): ?string
    {
        if (EmailHtml::hasEmbeddedImages($bodyContent)) {
            return __(
                'The message contains a pasted image that was never uploaded, and most email programs '
                . 'will not show it. Remove it, then add it again with the image button.',
            );
        }

        $templateHtml = (string)$template->body_html;
        if ($bodyContent === '') {
            foreach (Configure::read('App.configuredLocales', ['en']) as $locale) {
                $templateHtml .= $template->defaultBodyForLocale($locale);
            }
        }
        if (EmailHtml::hasEmbeddedImages($templateHtml)) {
            return __(
                'The template "{0}" contains a pasted image, and most email programs will not show it. '
                . 'Edit the template, remove the image and add it again with the image button.',
                (string)$template->name,
            );
        }

        return null;
    }

    private function _logSend(array $data): ?int
    {
        try {
            $logsTable = $this->fetchTable('EmailLogs');
            $log = $logsTable->newEntity($data);

            return $logsTable->save($log) ? (int)$log->id : null;
        } catch (\Throwable $e) {
            // Logging failure must not interrupt the user flow
            return null;
        }
    }
}
