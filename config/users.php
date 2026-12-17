<?php

use App\Auth\StaffAwareCookieAuthenticator;
use App\Auth\TwoFactorRequirement;

return [
    // Use our extended controller/table instead of the plugin's defaults.
    'Users.controller' => 'Users',
    'Users.table'      => 'App.Users',

    // Render ALL CakeDC auth emails (magic-link, password reset, validation)
    // through the site's branded shell instead of the plugin's plain templates.
    'Users.Email.mailerClass' => \App\Mailer\BrandedUsersMailer::class,

    // One-time (magic) login links are valid for 24h (default is 10 min). Admin-
    // created invitation links are opened long after they're sent — a self-
    // requested login link is used promptly, but an emailed invite is not.
    'OneTimeLogin.tokenLifeTime' => 86400,

    /*
     * How long the link in an email stays usable.
     *
     * CakePHP's plugin keeps one number for two very different errands, and its default is one
     * hour. That is defensible for a password reset, where a short window is the point, and hostile
     * for the link that confirms a new address: somebody registers in the evening, opens their mail
     * the next morning, and the link is dead -- with an account they cannot sign into and no
     * obvious way to ask for another. Several members arrived at exactly that.
     *
     * So the two are separated. `Token.expiration` still governs the password reset and stays at
     * the plugin's hour. `Token.registrationExpiration` governs confirming an address and an
     * invitation sent by a registrar, and runs for a week -- long enough to survive a holiday,
     * and it confirms an address rather than granting a password.
     */
    'Users.Token.expiration' => 3600,
    'Users.Token.registrationExpiration' => 604800,

    // After logout, go home. (Plugin default routes back to /login via
    // UsersUrl::setupConfigUrls — override only because we want '/' instead.)
    'Auth.AuthenticationComponent.logoutRedirect' => '/',

    // The plugin defaults this on, which put a required "Accept TOS conditions?"
    // checkbox on the registration form -- linking to nothing, because the club
    // publishes a privacy policy and no separate terms document. It recorded
    // nothing either: one of 342 accounts has a tos_date, and that one came from
    // the first-run wizard. Consent is captured by the privacy-policy checkbox,
    // which does link to the document it names.
    'Users.Tos.required' => false,

    // The remember-me cookie lives a month and signs somebody in by itself, past the 60-minute idle
    // sign-out. So it is opt-in -- the plugin ticks the box by default, and most people never
    // untick it -- and never for an account that reaches the admin area: see
    // App\Auth\StaffAwareCookieAuthenticator, which also refuses such a cookie issued earlier.
    'Users.RememberMe.checked' => false,
    'Auth.Authenticators.Cookie.className' => StaffAwareCookieAuthenticator::class,

    // A one-time sign-in link proves that somebody can read the mailbox, and nothing more. The plugin
    // lets it stand in for the second factor as well; here whoever needs a code is asked for it
    // (App\Auth\TwoFactorRequirement), so nobody reaches the admin area on an email alone.
    'Auth.Authenticators.OneTimeToken.skipTwoFactorVerify' => false,

    // The plugin marks the cookie HttpOnly and nothing else. Same production-only Secure as the
    // session cookie in app.php.
    'Users.RememberMe.Cookie.Config.secure' => env('APP_ENV') === 'prod',
    'Users.RememberMe.Cookie.Config.samesite' => 'Lax',
    'Auth.Authenticators.Cookie.cookie.secure' => env('APP_ENV') === 'prod',
    'Auth.Authenticators.Cookie.cookie.samesite' => 'Lax',

    // ── Two-factor authentication (audit finding F10) ─────────────────────────
    // TOTP (an authenticator app), mandatory for admin and superuser and opt-in for members --
    // App\Auth\TwoFactorRequirement decides who is challenged among them. The plugin ships the
    // enrolment (QR code) and verify screens; the issuer is what the authenticator app labels the
    // entry.
    //
    // On in production, OFF everywhere else. Development regularly loads a dump of the production
    // database, which carries the real admins' verified secrets -- with 2FA on, dev would then
    // demand a code from an authenticator app the developer does not have. The test suite forces
    // it on (tests/bootstrap.php sets TWO_FACTOR_AUTH) so the flow is still covered, and a
    // developer who wants to try 2FA locally can set TWO_FACTOR_AUTH=1 in their environment.
    'OneTimePasswordAuthenticator.login' => filter_var(
        env('TWO_FACTOR_AUTH', env('APP_ENV') === 'prod'),
        FILTER_VALIDATE_BOOLEAN,
    ),
    'OneTimePasswordAuthenticator.checker' => TwoFactorRequirement::class,
    'OneTimePasswordAuthenticator.issuer' => 'Open Swim Club',

    // The only role an account can be given. Superuser is a flag on the account (is_superuser), and
    // everything else -- coach, executive, member -- follows from club data (config/permissions.php).
    // There was an 'admin' role; it duplicated the executives' access without ever ending.
    'Users.roles' => [
        'user',
    ],
];
