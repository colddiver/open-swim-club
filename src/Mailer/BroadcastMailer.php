<?php
declare(strict_types=1);

namespace App\Mailer;

use App\Model\Entity\EmailTemplate;
use App\Service\Email\EmailHtml;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;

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
     */
    public function individual(
        EmailTemplate $template,
        string $toEmail,
        string $toName,
        string $locale = 'en',
        ?string $bodyContent = null,
        array $extraTokens = [],
        ?string $subjectOverride = null
    ): self {
        $from = $this->_fromAddress();
        $rawSubject = $subjectOverride ?? $template->subjectForLocale($locale);
        $subject = $this->_resolveTokens($rawSubject, $extraTokens, $locale);
        $body    = $this->_buildBody($template, $bodyContent, $extraTokens, $locale);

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
        $locale = 'bilingual'; // sentinel — subjectForLocale falls back to default
        $subject = $subjectOverride ?? $template->subject ?? '';
        $subject = $this->_resolveTokens($subject, $extraTokens, 'en');
        $body    = $this->_buildBody($template, $bodyContent, $extraTokens, 'en');

        // To: the sending address itself (BCC keeps recipients private)
        $this->setFrom($from['email'], $from['name'])
             ->setTo($from['email'], $from['name'])
             ->setSubject($subject)
             ->setEmailFormat('html')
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

    // ── Private helpers ────────────────────────────────────────────────────────

    /**
     * Resolve all {{token}} placeholders in a string.
     * Token map priority: caller tokens > cms_tokens > site.* builtins.
     * Locale-aware: prefers the requested locale's translation when available.
     */
    private function _resolveTokens(string $text, array $callerTokens, string $locale): string
    {
        $tokenMap = $this->_buildTokenMap($locale);
        $tokenMap = array_merge($tokenMap, $callerTokens);

        return (string)preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($tokenMap) {
            return $tokenMap[trim($m[1])] ?? $m[0];
        }, $text);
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

        return $this->_absoluteUrls($this->_resolveTokens($html, $extraTokens, $locale));
    }

    /**
     * Build base token map from cms_tokens + site.* builtins.
     * Locale-aware version used by BroadcastMailer for multi-locale sends.
     */
    private function _buildTokenMap(string $locale): array
    {
        // Start from parent's base map (site.*, color.* etc.)
        $map = $this->_buildEmailTokenMap();

        // Re-resolve CmsTokens with the requested locale (parent uses 'en' only)
        try {
            $tokens = TableRegistry::getTableLocator()
                ->get('CmsTokens')
                ->find('translations')
                ->all();

            foreach ($tokens as $token) {
                $translations = $token->get('_translations') ?? [];
                $map[$token->token_key] =
                    $translations[$locale]->value
                    ?? $translations['en']->value
                    ?? $token->value
                    ?? '';
            }
        } catch (\Throwable) {
            // CMS tokens unavailable — continue without them
        }

        return $map;
    }
}
