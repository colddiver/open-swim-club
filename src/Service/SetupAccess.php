<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\TableRegistry;
use RuntimeException;
use Throwable;

/**
 * Who may open the first-run wizard, which ends by making a superuser.
 *
 * Only a site with no account has it. After a reset the site is empty again while its address is
 * known to everybody, so it also asks for a code: the superuser who reset it carries it in their
 * session, and it is in a file on the server for whoever has to take over.
 */
final class SetupAccess
{
    /** Where the session keeps the code. */
    public const SESSION = 'setupCode';

    /** Whether the site has no account yet. */
    public static function isOpen(): bool
    {
        try {
            return !TableRegistry::getTableLocator()->get('Users')->exists([]);
        } catch (Throwable) {
            return true; // The tables are not there yet.
        }
    }

    /**
     * Ask for a code until the wizard is finished.
     *
     * @return string The code.
     */
    public static function requireCode(): string
    {
        $code = bin2hex(random_bytes(16));
        if (file_put_contents(self::path(), $code . "\n") === false) {
            throw new RuntimeException('Could not write ' . self::path());
        }
        chmod(self::path(), 0600);

        return $code;
    }

    public static function accepts(mixed $code): bool
    {
        if (!is_file(self::path())) {
            return true;
        }
        $expected = trim((string)file_get_contents(self::path()));

        return $expected !== '' && is_string($code) && hash_equals($expected, trim($code));
    }

    public static function finish(): void
    {
        if (is_file(self::path())) {
            unlink(self::path());
        }
    }

    /** Beside the backups, so on the same volume: a new container still asks. */
    private static function path(): string
    {
        return TMP . 'setup-code';
    }
}
