<?php
declare(strict_types=1);

namespace App\Mailer;

use App\Model\Entity\User;
use App\Service\Cms\Wording;
use App\Service\Email\EmailHtml;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakeDC\Users\Utility\UsersUrl;

/**
 * Drop-in replacement for CakeDC/Users' UsersMailer, wired via the
 * `Users.Email.mailerClass` config. Every CakeDC auth email — one-time login
 * link, password reset, email validation, social-account validation — is
 * rendered with the SITE's branded shell (the `system_notification` email
 * template: logo, colours, footer) instead of the plugin's plain templates.
 *
 * The message copy is admin-editable: each email looks for a matching
 * `email_templates` row by slug and falls back to built-in branded content when
 * the row is missing, so branding works on every install even before seeding.
 *
 * Tokens available in the copy: {{user.first_name}}, {{action.url}},
 * {{site.name}}, {{site.url}}, {{site.email}}, and any {{color.*}} CMS tokens.
 */
class BrandedUsersMailer extends AppMailer
{
    /**
     * One-time (magic) login link.
     */
    public function sendToken(EntityInterface $user, string $token): void
    {
        $url = Router::url(UsersUrl::actionUrl('singleTokenLogin', ['?' => ['token' => $token], '_full' => true]));
        $this->_deliverBranded(
            $user,
            'auth_one_time_login',
            $url,
            __('Your sign-in link for {0}', '{{site.name}}'),
            $this->_loginContent()
        );
    }

    /**
     * Password reset link.
     */
    protected function resetPassword(EntityInterface $user, array $options = []): void
    {
        $url = $this->_tokenUrl($options, $user, 'resetPassword');
        $this->_deliverBranded(
            $user,
            'auth_password_reset',
            $url,
            __('Reset your {0} password', '{{site.name}}'),
            $this->_resetContent()
        );
    }

    /**
     * Email-address validation link.
     */
    protected function validation(EntityInterface $user, array $options = []): void
    {
        $url = $this->_tokenUrl($options, $user, 'validateEmail');
        $this->_deliverBranded(
            $user,
            'auth_email_validation',
            $url,
            __('Confirm your email for {0}', '{{site.name}}'),
            $this->_validationContent()
        );
    }

    /**
     * Social-account validation link.
     */
    protected function socialAccountValidation(EntityInterface $user, EntityInterface $socialAccount): void
    {
        $url = Router::url([
            '_full'      => true,
            'prefix'     => false,
            'plugin'     => 'CakeDC/Users',
            'controller' => 'SocialAccounts',
            'action'     => 'validateAccount',
            $socialAccount['provider'] ?? null,
            $socialAccount['reference'] ?? null,
            $socialAccount['token'] ?? null,
        ], true);
        $this->_deliverBranded(
            $user,
            'auth_social_validation',
            $url,
            __('Confirm your account for {0}', '{{site.name}}'),
            $this->_validationContent()
        );
    }

    /**
     * The link to the page where an address's newsletters are stopped, or started again.
     */
    public function emailPreferences(string $email, string $url, string $locale): void
    {
        // phpcs:disable Generic.Files.LineLength.TooLong -- translatable sentences, not to be split
        $lead = __('Somebody, probably you, asked to choose which emails {0} sends to this address. Open the page below to stop its newsletters and announcements, or to get them again.', '{{site.name}}');
        $note = __('If you did not ask for this, you can ignore this message — nothing changes until you choose.');
        // phpcs:enable Generic.Files.LineLength.TooLong
        $this->_deliverBranded(
            new User(['email' => $email, 'preferred_language' => $locale], ['guard' => false]),
            'email_preferences',
            $url,
            __('Which emails you get from {0}', '{{site.name}}'),
            '<p>' . $lead . '</p><p>' . $note . '</p>' . $this->_button(__('Choose')),
        );
    }

    // ── Rendering ───────────────────────────────────────────────────────────────

    /**
     * Resolve the action link, honouring CakeDC's optional linkGenerator option.
     */
    private function _tokenUrl(array $options, EntityInterface $user, string $action): string
    {
        if (isset($options['linkGenerator']) && is_callable($options['linkGenerator'])) {
            return (string)$options['linkGenerator']($user['token']);
        }

        return Router::url(UsersUrl::actionUrl($action, ['_full' => true, $user['token']]));
    }

    /**
     * Confirm a requested email-address change (audit finding F9), sent to the NEW address. The
     * change does not take effect until this link is followed, so a borrowed session cannot
     * quietly repoint the account's mail to somewhere the attacker controls.
     */
    public function emailChangeConfirmation(EntityInterface $user, string $newEmail, string $url): void
    {
        // phpcs:disable Generic.Files.LineLength.TooLong -- translatable sentences, not to be split
        $lead = __('You asked to change the email address on your {0} account to this one. Confirm it below and it becomes the address we use to reach you and to sign you in.', '{{site.name}}');
        $note = __('If you did not ask for this, you can ignore this message — nothing changes until the link is followed.');
        // phpcs:enable Generic.Files.LineLength.TooLong
        $this->_deliverBranded(
            $user,
            'auth_email_change',
            $url,
            __('Confirm your new email address for {0}', '{{site.name}}'),
            '<p>' . __('Hi {0}!', '{{user.first_name}}') . '</p>'
                . '<p>' . $lead . '</p>'
                . '<p>' . $note . '</p>'
                . $this->_button(__('Confirm new email')),
            $newEmail,
        );
    }

    /**
     * Tell the OLD address that a change was requested (audit finding F9), so the real owner of a
     * borrowed account sees it happen and can act. No link — this address is on its way out.
     */
    public function emailChangeNotice(EntityInterface $user, string $oldEmail, string $newEmail): void
    {
        // phpcs:disable Generic.Files.LineLength.TooLong -- translatable sentences, not to be split
        $lead = __('Someone asked to change the email address on your {0} account from this one to {1}. It will not change until that new address is confirmed.', '{{site.name}}', $newEmail);
        $warn = __('If this was not you, change your password now and contact the club — your account may have been accessed.');
        // phpcs:enable Generic.Files.LineLength.TooLong
        $this->_deliverBranded(
            $user,
            'auth_email_change_notice',
            '',
            __('Your {0} email address is being changed', '{{site.name}}'),
            '<p>' . __('Hi {0}!', '{{user.first_name}}') . '</p>'
                . '<p>' . $lead . '</p>'
                . '<p>' . $warn . '</p>',
            $oldEmail,
        );
    }

    /**
     * Ask a member to check their details, because something the club needs is missing.
     *
     * Sent when a registrar clears the confirmation stamp on an account: the next time that member
     * signs in they are held on their account page until they have looked. The mail is what makes
     * that humane rather than baffling -- it says which club wants what, and why, before the screen
     * does the asking.
     *
     * Deliberately vague about the field. What is missing is usually an address or a date of birth,
     * and naming it in an email invites a reply with the answer in it rather than a visit to the
     * form, which is where it has to be typed for the account to be usable.
     */
    public function confirmYourDetails(EntityInterface $user, string $url): void
    {
        // phpcs:disable Generic.Files.LineLength.TooLong -- translatable sentences, not to be split
        $lead = __('The club needs to check the details on your {0} account. Something it has to send on to the governing body is missing or out of date, and only you can put it right.', '{{site.name}}');
        $what = __('It takes a minute: open your account, look over what is there, fill in anything blank, and save. You will be asked for this the next time you sign in anyway, so it is worth doing now.');
        // phpcs:enable Generic.Files.LineLength.TooLong
        $this->_deliverBranded(
            $user,
            'auth_confirm_details',
            $url,
            __('Please check your details for {0}', '{{site.name}}'),
            '<p>' . __('Hi {0}!', '{{user.first_name}}') . '</p>'
                . '<p>' . $lead . '</p>'
                . '<p>' . $what . '</p>'
                . $this->_button(__('Check my details')),
        );
    }

    /**
     * Render a branded email: message copy (DB template or fallback) → the
     * `system_notification` shell, with tokens resolved.
     */
    private function _deliverBranded(
        EntityInterface $user,
        string $slug,
        string $url,
        string $fallbackSubject,
        string $fallbackContent,
        ?string $recipient = null,
    ): void {
        // Usually the user's own address; the email-change flow overrides it to reach the new
        // address (for the confirm link) or the old one (for the "this is changing" notice).
        $email     = $recipient ?? (string)$user['email'];
        // The first name only, never the username. At sign-up there is no first name yet, and the
        // username is whatever a stranger typed: bots register with an advert as the username and
        // somebody else's address as the email, so that this message carries the advert to that
        // inbox from the club's server (December 2026). Nothing a visitor typed goes out to an
        // address that has not been confirmed.
        $firstName = trim((string)($user['first_name'] ?? ''));
        $locale    = (string)($user['preferred_language'] ?? '') ?: Wording::mainLanguage();
        $extra     = ['action.url' => $url, 'user.first_name' => $firstName];

        $subjectRaw = $fallbackSubject;
        $content    = $fallbackContent;
        $tpl        = $this->_loadTemplate($slug);
        if ($tpl !== null) {
            $subjectRaw = $tpl->subjectForLocale($locale) ?: $fallbackSubject;
            $content    = $tpl->defaultBodyForLocale($locale) ?: $fallbackContent;
        }
        if ($firstName === '') {
            // "Hi {{user.first_name}}!" becomes "Hi!", in the built-in copy and in a stored one.
            $subjectRaw = self::withoutFirstName($subjectRaw);
            $content    = self::withoutFirstName($content);
        }

        // Resolve caller + site/colour tokens in the copy, then wrap in the site
        // shell (which resolves the shell's own site/colour tokens).
        $subject = $this->_resolveEmailTokens($subjectRaw, $extra, false, $locale);
        $body    = $this->_wrapInSystemNotification(
            $this->_resolveEmailTokens(EmailHtml::imageTokensToTags($content), $extra, true, $locale),
            $locale,
        );

        $from = $this->_fromAddress();
        $this->setFrom($from['email'], $from['name'])
             ->setTo($email, $firstName !== '' ? $firstName : null)
             ->setSubject($subject)
             ->setEmailFormat('html')
             ->setViewVars(['emailBody' => $body]);

        $this->viewBuilder()->setTemplate('broadcast')->setLayout(null);
    }

    /** The copy with the first-name token, and the space before it, taken out. */
    private static function withoutFirstName(string $copy): string
    {
        return (string)preg_replace('/(?:\s|&nbsp;)*\{\{\s*user\.first_name\s*\}\}/u', '', $copy);
    }

    private function _loadTemplate(string $slug): ?EntityInterface
    {
        try {
            return TableRegistry::getTableLocator()->get('EmailTemplates')
                ->find('translations')
                ->where(['slug' => $slug, 'is_active' => true])
                ->first();
        } catch (\Throwable) {
            return null;
        }
    }

    private function _button(string $label): string
    {
        return '<p style="text-align:center;margin:32px 0;">'
            . '<a href="{{action.url}}" style="background:{{color.primary}};color:{{color.primary.text}};'
            . 'padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">'
            . h($label) . '</a></p>';
    }

    private function _loginContent(): string
    {
        return '<p>' . __('Hi {0}!', '{{user.first_name}}') . '</p>'
            . '<p>' . __('Here is your secure one-time sign-in link for {0}.', '{{site.name}}') . '</p>'
            . $this->_button(__('Sign In'))
            . '<p style="font-size:13px;color:#666;">' . __('This link is valid for a short time. If you did not request it, you can ignore this email.') . '</p>';
    }

    private function _resetContent(): string
    {
        return '<p>' . __('Hi {0}!', '{{user.first_name}}') . '</p>'
            . '<p>' . __('We received a request to reset your password for {0}. Click below to choose a new one.', '{{site.name}}') . '</p>'
            . $this->_button(__('Reset Password'))
            . '<p style="font-size:13px;color:#666;">' . __('If you did not request this, you can safely ignore this email.') . '</p>';
    }

    private function _validationContent(): string
    {
        return '<p>' . __('Hi {0}!', '{{user.first_name}}') . '</p>'
            . '<p>' . __('Please confirm your email address to activate your account on {0}.', '{{site.name}}') . '</p>'
            . $this->_button(__('Confirm Email'));
    }
}
