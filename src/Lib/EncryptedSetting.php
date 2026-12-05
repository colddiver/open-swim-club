<?php
declare(strict_types=1);

namespace App\Lib;

use Cake\Utility\Security;
use Exception;

/**
 * Reads and writes the site settings that are stored encrypted (audit finding F15).
 *
 * Stripe keys, the SMTP credentials and the HERE geocoding key are written with an `enc:` prefix
 * over a base64 payload. Decrypting them lived as a closure inside AppController, which meant only a
 * web request could read them -- a command could not, and any command that needed a Stripe key
 * silently behaved as though Stripe were not configured at all.
 *
 * The key is `APP_ENCRYPTION_KEY` when it is set, falling back to `SECURITY_SALT` when it is not.
 * Two reasons for a key of its own: the salt also signs cookies, so a leaked salt should not also
 * hand over every stored secret; and the two can then be rotated independently. The fallback is
 * what makes the switch a no-outage deploy -- see the re-encrypt command and the README:
 *
 *   1. Deploy this code. With no `APP_ENCRYPTION_KEY` set nothing changes: the salt is still used.
 *   2. Set `APP_ENCRYPTION_KEY` and restart. New writes use it; existing values, still encrypted
 *      with the salt, keep decrypting through the fallback below -- nothing breaks.
 *   3. Run `bin/cake reencrypt_secrets` once to rewrite every stored secret under the new key.
 *   4. (Optional, later.) The salt fallback can be dropped once nothing depends on it.
 */
final class EncryptedSetting
{
    /**
     * Encrypt a value for storage: `enc:` + base64 of the ciphertext, under the primary key.
     */
    public static function encrypt(string $value): string
    {
        return 'enc:' . base64_encode(Security::encrypt($value, self::primaryKey()));
    }

    /**
     * The plain value, or null when it is encrypted and cannot be decrypted.
     *
     * A value with no `enc:` prefix was never encrypted and comes back as-is (which is also how a
     * still-plaintext HERE key keeps working until the re-encrypt command reaches it). An encrypted
     * value is tried under the primary key first, then under the salt -- so a value written before
     * `APP_ENCRYPTION_KEY` existed still reads after the switch, with no outage.
     */
    public static function decrypt(string $raw): ?string
    {
        if (!str_starts_with($raw, 'enc:')) {
            return $raw;
        }

        $bytes = base64_decode(substr($raw, 4), strict: true);
        if ($bytes === false) {
            return null;
        }

        foreach (self::candidateKeys() as $key) {
            try {
                $decrypted = Security::decrypt($bytes, $key);
                if (is_string($decrypted)) {
                    return $decrypted;
                }
            } catch (Exception) {
                // Wrong key for this payload -- try the next candidate.
            }
        }

        return null;
    }

    /**
     * The key new values are written under: the dedicated key when configured, else the salt.
     *
     * A key shorter than the 32 bytes Security::encrypt requires is treated as absent rather than
     * allowed to throw on every write -- a misconfigured key must not take encryption down.
     */
    private static function primaryKey(): string
    {
        $key = (string)env('APP_ENCRYPTION_KEY', '');

        return strlen($key) >= 32 ? $key : (string)Security::getSalt();
    }

    /**
     * Keys to try when decrypting, primary first, without repeating the salt when it is the primary.
     *
     * @return list<string>
     */
    private static function candidateKeys(): array
    {
        $primary = self::primaryKey();
        $salt = (string)Security::getSalt();

        return $primary === $salt ? [$salt] : [$primary, $salt];
    }
}
