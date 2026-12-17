<?php
declare(strict_types=1);

namespace App\Mailer;

use App\Service\Cms\Wording;
use App\Service\Email\EmailHtml;
use App\Service\Email\EmailTokenBuilder;
use App\Service\Email\EmailTokens;
use Cake\Core\Configure;
use Cake\Mailer\Mailer;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Throwable;

/**
 * Base Mailer for all transactional emails.
 *
 * Provides _sendWrapped() which:
 *  1. Loads the `system_notification` email_template from the DB.
 *  2. Injects the caller-provided inner body HTML into the {{body}} slot.
 *  3. Resolves site.* and color.* tokens from Configure / CmsTokens.
 *  4. Sends via the thin `broadcast` view with no CakePHP layout,
 *     so the full styled HTML comes entirely from the DB template.
 *
 * All other Mailer classes extend this class instead of Cake\Mailer\Mailer.
 */
abstract class AppMailer extends Mailer
{
    /**
     * The site's tokens as already read, by language.
     *
     * @var array<string, array<string, string>>
     */
    private array $siteTokens = [];

    // ── Public API ─────────────────────────────────────────────────────────────

    /**
     * Wrap inner body HTML in the system_notification shell and send.
     *
     * @param string $toEmail    Recipient email address.
     * @param string $toName     Recipient display name (used in To: header).
     * @param string $subject    Email subject line.
     * @param string $innerHtml  The message body — rendered without the outer shell.
     */
    protected function _sendWrapped(
        string $toEmail,
        string $toName,
        string $subject,
        string $innerHtml
    ): void {
        $from    = $this->_fromAddress();
        $fullHtml = $this->_wrapInSystemNotification($innerHtml);

        $this->setFrom($from['email'], $from['name'])
             ->setTo($toEmail, $toName ?: $toEmail)
             ->setSubject($subject)
             ->setEmailFormat('html')
             ->setViewVars(['emailBody' => $fullHtml]);

        $this->viewBuilder()
             ->setTemplate('broadcast')
             ->setLayout(null);
    }

    // ── Protected helpers ──────────────────────────────────────────────────────

    /**
     * Load the system_notification body_html from the email_templates table,
     * inject the inner HTML into {{body}}, then resolve all remaining tokens.
     *
     * @param string|null $locale The reader's language.
     */
    protected function _wrapInSystemNotification(string $innerHtml, ?string $locale = null): string
    {
        $shell = '{{body}}'; // fallback if DB template unavailable

        try {
            $tpl = TableRegistry::getTableLocator()
                ->get('EmailTemplates')
                ->find()
                ->where(['slug' => 'system_notification', 'is_active' => true])
                ->first();

            if ($tpl && !empty($tpl->body_html)) {
                $shell = $tpl->body_html;
            }
        } catch (\Throwable) {
            // DB unavailable — fall back to bare body
        }

        $html = EmailHtml::imageTokensToTags(str_replace('{{body}}', $innerHtml, $shell));

        return $this->_absoluteUrls($this->_resolveEmailTokens($html, [], true, $locale));
    }

    /**
     * Make the site-relative addresses in a finished email absolute.
     *
     * Run after token resolution, so the `/media/img/...` path an `{{img.name}}` token resolves
     * to is caught as well. See EmailHtml for why a mail client cannot resolve them itself.
     */
    protected function _absoluteUrls(string $html): string
    {
        return EmailHtml::absoluteUrls($html, EmailTokenBuilder::siteBaseUrl());
    }

    /**
     * Resolve {{token}} placeholders.  Caller tokens take highest priority,
     * then CmsTokens (for color.*), then site.* builtins.
     *
     * @param array<string, string> $extra Additional token map entries from the caller.
     * @param bool $html Whether the text is HTML, where a value is escaped unless it is HTML itself.
     */
    protected function _resolveEmailTokens(
        string $text,
        array $extra = [],
        bool $html = false,
        ?string $locale = null,
    ): string {
        $site = $this->_buildEmailTokenMap($locale);
        if ($html) {
            // What people and settings say is text; CMS tokens and the rest of the site's are markup.
            foreach (['site.name', 'site.email'] as $token) {
                $site[$token] = h($site[$token]);
            }
            foreach ($extra as $token => $value) {
                $extra[$token] = EmailTokens::isHtml($token) ? $value : h((string)$value);
            }
        }
        $map = array_merge($site, $extra);

        return (string)preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($map) {
            return $map[trim($m[1])] ?? $m[0];
        }, $text);
    }

    /**
     * The base token map: site.* builtins + CmsTokens (color.*, etc.), in one language. Read once for
     * each language this mailer writes in, however many messages it sends.
     *
     * @return array<string, string>
     */
    protected function _buildEmailTokenMap(?string $locale = null): array
    {
        $locale ??= Wording::mainLanguage();

        return $this->siteTokens[$locale] ??= $this->_readEmailTokenMap($locale);
    }

    /**
     * @return array<string, string>
     */
    private function _readEmailTokenMap(string $locale): array
    {
        $map = [];

        $siteSettings    = Configure::read('App.siteSettings', []);
        $map['site.name'] = $siteSettings['name'] ?? Configure::read('App.name', '');
        $map['site.url']  = Router::url('/', true);
        $map['site.year'] = date('Y');
        // The club's own address (Site Settings → Club Generic Email), so a template can say where
        // to write without hard-coding one. The old templates hard-coded one, and it stopped existing.
        $map['site.email'] = (string)($siteSettings['club_email'] ?? '');

        try {
            $tokens = TableRegistry::getTableLocator()
                ->get('CmsTokens')
                ->find('translations')
                ->all();

            $wording = new Wording($locale);
            foreach ($tokens as $token) {
                $map[$token->token_key] = $wording->of($token, 'value');
            }
        } catch (\Throwable) {
            // CmsTokens unavailable — site will render without color tokens
        }

        // {{img.name}} for every media-library image, under each language's name for it, as on
        // the website (AppController). The value is the site-relative path; _absoluteUrls()
        // completes it once the body is assembled.
        try {
            $mediaItems = TableRegistry::getTableLocator()
                ->get('CmsMediaItems')
                ->find('translations')
                ->all();

            foreach ($mediaItems as $item) {
                $names = [(string)$item->get('name')];
                foreach ($item->get('_translations') ?? [] as $translation) {
                    $names[] = (string)$translation->name;
                }
                foreach (array_filter($names) as $name) {
                    $map['img.' . $name] ??= (string)$item->get('file_path');
                }
            }
        } catch (Throwable) {
            // Media library unavailable — image tokens stay as typed
        }

        return $map;
    }

    /**
     * Returns the configured from address for outgoing mail.
     * Reads from Configure::read('App.emailFrom') set in AppController.
     *
     * @return array{email: string, name: string}
     */
    protected function _fromAddress(): array
    {
        $from = Configure::read('App.emailFrom', []);

        /*
         * `?:` and not `??`. AppController always writes both keys, falling back to an empty string
         * when the club has filled in neither an SMTP from-address nor a club email -- so the key
         * exists, `??` never fires, and setFrom('') throws "The email set for `from` is empty".
         * Every branded message on such a site failed that way, one caught exception at a time.
         */
        return [
            'email' => $from['email'] ?? '' ?: 'noreply@example.com',
            'name'  => $from['name'] ?? '',
        ];
    }
}
