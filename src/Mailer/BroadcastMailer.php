<?php
declare(strict_types=1);

namespace App\Mailer;

use App\Model\Entity\EmailTemplate;
use App\Service\Cms\Wording;
use App\Service\Email\EmailHtml;
use App\Service\Email\EmailPreferences;

/**
 * BroadcastMailer
 *
 * Sends template-based emails for both individual (transactional) and group
 * (broadcast) use cases.
 *
 * Token resolution pipeline (applied to both subject and body):
 *  1. Global cms_tokens for the active locale
 *  2. site.* tokens from site settings (site.name, site.url, site.year, site.email)
 *  3. Caller-supplied $extraTokens (user.*, meet.*, period.*, etc.)
 *  4. {{body}} ← the per-send rich-text body content
 *
 * Usage — individual send:
 *   $this->getMailer('Broadcast')->send('individual', [
 *       $template,            // EmailTemplate entity (loaded with find('translations'))
 *       'user@example.com',   // recipient email
 *       'First Name',         // recipient display name (used in To: header)
 *       'en',                 // preferred locale for subject (body is always bilingual)
 *       '<p>Message HTML</p>',// body content to inject into {{body}} (overrides default_body)
 *       ['user.first_name' => 'Alice', 'meet.name' => 'Spring Meet'], // extra tokens
 *   ]);
 *
 * Usage — group (BCC) send:
 *   $this->getMailer('Broadcast')->send('group', [
 *       $template,
 *       [['email' => '...', 'name' => '...'], ...],  // recipients array
 *       '<p>Message HTML</p>',
 *       ['period.events' => '<ul>...</ul>'],
 *       $subjectOverride,    // optional string; null = use template subject
 *   ]);
 */
class BroadcastMailer extends AppMailer
{
    public const MAX_BCC_BATCH = 490;

    /**
     * Send to a single recipient.
     *
     * @param EmailTemplate $template
     * @param string $toEmail
     * @param string $toName
     * @param string $locale  Locale key for subject selection ('en', 'fr', …)
     * @param string|null $bodyContent  HTML body to inject; null = use template default_body
     * @param array $extraTokens  Additional token replacements
     * @param bool $asGroup A test of a group email, which ends as one does.
     */
    public function individual(
        EmailTemplate $template,
        string $toEmail,
        string $toName,
        string $locale = 'en',
        ?string $bodyContent = null,
        array $extraTokens = [],
        ?string $subjectOverride = null,
        bool $asGroup = false,
    ): self {
        $from = $this->_fromAddress();
        $rawSubject = $subjectOverride ?? $template->subjectForLocale($locale);
        $subject = $this->_resolveTokens($rawSubject, $extraTokens, $locale);
        $body    = $this->_buildBody($template, $bodyContent, $extraTokens, $locale);
        if ($asGroup) {
            $body = self::withPreferences($body);
        }

        $this->setFrom($from['email'], $from['name'])
             ->setTo($toEmail, $toName ?: $toEmail)
             ->setSubject($subject)
             ->setEmailFormat('html')
             ->setViewVars(['emailBody' => $body]);

        $this->viewBuilder()
             ->setTemplate('broadcast')
             ->setLayout(null);

        return $this;
    }

    /**
     * Send to a group via BCC.
     * For large lists, call this method once per batch (split externally).
     *
     * @param EmailTemplate $template
     * @param array $recipients  [['email' => '...', 'name' => '...'], ...]
     * @param string|null $bodyContent  HTML body to inject; null = use template default_body
     * @param array $extraTokens  Additional token replacements
     * @param string|null $subjectOverride  Override the template subject (bilingual already merged by caller)
     */
    public function group(
        EmailTemplate $template,
        array $recipients,
        ?string $bodyContent = null,
        array $extraTokens = [],
        ?string $subjectOverride = null
    ): self {
        if (empty($recipients)) {
            return $this;
        }

        $from   = $this->_fromAddress();
        $locale = Wording::mainLanguage();
        $subject = $subjectOverride ?? $template->subject ?? '';
        $subject = $this->_resolveTokens($subject, $extraTokens, $locale);
        $body    = self::withPreferences($this->_buildBody($template, $bodyContent, $extraTokens, $locale));

        // To: the sending address itself (BCC keeps recipients private)
        $this->setFrom($from['email'], $from['name'])
             ->setTo($from['email'], $from['name'])
             ->setSubject($subject)
             ->setEmailFormat('html')
             ->addHeaders(['List-Unsubscribe' => '<' . EmailPreferences::page() . '>'])
             ->setViewVars(['emailBody' => $body]);

        $this->viewBuilder()
             ->setTemplate('broadcast')
             ->setLayout(null);

        foreach ($recipients as $r) {
            $this->addBcc($r['email'], $r['name'] ?? $r['email']);
        }

        return $this;
    }

    /**
     * Resolve a string exactly as this mailer resolves a subject.
     *
     * Public so the audit log can record the subject that was actually sent.
     * EmailDispatcher previously resolved only the entity tokens for the log and
     * left site.* and cms tokens as-is, on the grounds they were rare in
     * subjects — they are not: the welcome mail and every branded auth mail put
     * {{site.name}} in the subject line, so the log read "Welcome to
     * {{site.name}}!" for a message that arrived correctly addressed.
     *
     * @param array<string, string> $callerTokens
     */
    public function resolveText(string $text, array $callerTokens, string $locale): string
    {
        return $this->_resolveTokens($text, $callerTokens, $locale);
    }

    /**
     * A group email with the way to stop getting them: in its last line, unless the template has its
     * own link to the page.
     */
    public static function withPreferences(string $html): string
    {
        if (str_contains($html, EmailPreferences::page())) {
            return $html;
        }
        $end = strripos($html, '</body>');

        return $end === false
            ? $html . EmailPreferences::footer()
            : substr_replace($html, EmailPreferences::footer(), $end, 0);
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    /**
     * Resolve all {{token}} placeholders in a string.
     * Token map priority: caller tokens > cms_tokens > site.* builtins.
     * Locale-aware: prefers the requested locale's translation when available.
     */
    private function _resolveTokens(
        string $text,
        array $callerTokens,
        string $locale,
        bool $html = false,
    ): string
    {
        return $this->_resolveEmailTokens($text, $callerTokens, $html, $locale);
    }

    /**
     * Build the full HTML email: inject body content into {{body}}, turn bare
     * image tokens into images, resolve all remaining tokens, then make
     * site-relative addresses absolute.
     */
    private function _buildBody(
        EmailTemplate $template,
        ?string $bodyContent,
        array $extraTokens,
        string $locale
    ): string {
        $content = $bodyContent ?? $template->defaultBodyForLocale($locale) ?? '';
        $html    = str_replace('{{body}}', $content, $template->body_html ?? '');
        $html    = EmailHtml::imageTokensToTags($html);

        return $this->_absoluteUrls($this->_resolveTokens($html, $extraTokens, $locale, true));
    }
}
