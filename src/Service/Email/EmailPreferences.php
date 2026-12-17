<?php
declare(strict_types=1);

namespace App\Service\Email;

use Cake\Core\Configure;
use Cake\I18n\I18n;
use Cake\Routing\Router;
use Cake\Utility\Security;

/**
 * The page where somebody stops the newsletters, and the link that proves which address is theirs.
 *
 * A group email goes out once, in BCC, so its link is the same for everybody and says nothing of who
 * followed it. The page knows an account that is signed in; anybody else types an address, and is
 * sent the link made here, which only that inbox gets.
 */
final class EmailPreferences
{
    private const PATH = '/email-preferences';

    /** The page itself, for every group email. */
    public static function page(): string
    {
        return Router::url(self::PATH, true);
    }

    /** The page for one address, to send to that address only. */
    public static function urlFor(string $email): string
    {
        $email = mb_strtolower(trim($email));

        return self::page() . '?' . http_build_query(['address' => $email, 'key' => self::key($email)]);
    }

    /** The address a link was made for, or null when it was not made here. */
    public static function addressFrom(mixed $email, mixed $key): ?string
    {
        if (!is_string($email) || !is_string($key) || $email === '') {
            return null;
        }
        $email = mb_strtolower(trim($email));

        return hash_equals(self::key($email), $key) ? $email : null;
    }

    /**
     * The line that ends a group email, in every language of the site.
     */
    public static function footer(): string
    {
        $was = I18n::getLocale();
        $lines = [];
        try {
            foreach ((array)Configure::read('App.configuredLocales', ['en']) as $locale) {
                I18n::setLocale((string)$locale);
                $lines[] = '<a href="' . h(self::page()) . '" style="color:#6c757d;">'
                    . h(__('Stop receiving the club’s newsletters and announcements')) . '</a>';
            }
        } finally {
            I18n::setLocale($was);
        }

        return '<p style="margin:24px 0;text-align:center;font-size:12px;color:#6c757d;">'
            . implode('<br>', array_unique($lines)) . '</p>';
    }

    private static function key(string $email): string
    {
        return hash_hmac('sha256', 'email-preferences:' . $email, Security::getSalt());
    }
}
