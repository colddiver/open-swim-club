<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Log\Log;
use Cake\Validation\Validator;
use Throwable;

/**
 * What a password has to clear to be set (audit finding F17).
 *
 * Two rules, one place, so every door that sets a password -- self-registration, the
 * complete-profile screen, a reset link, a change from the account page, the first-run superuser --
 * enforces the same thing instead of each carrying its own "eight characters" check:
 *
 *  - **At least twelve characters.** Length is the one rule that reliably buys strength; a
 *    composition rule ("one capital, one digit") mostly buys `Password1!`.
 *  - **Not a known-breached password.** Checked against Have I Been Pwned's range API by
 *    k-anonymity: only the first five characters of the SHA-1 leave the server, never the password
 *    or its full hash, and the reply is a list of suffixes to match locally. A password that has
 *    appeared in a breach is exactly the one a credential-stuffing list already holds, however long
 *    it is.
 *
 * The breach check is best-effort: if the API is unreachable it does not block the save (a member
 * must not be locked out of setting a password because a third party is down), and it can be turned
 * off entirely with `Users.breachCheck` (off in the test suite, which must not call the network).
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;

    private const RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    /**
     * Add the policy to a validator's password field, alongside whatever else it already checks.
     */
    public static function apply(Validator $validator, string $field = 'password'): Validator
    {
        $validator
            // 'last': too short is enough to refuse it, so nobody asks the breach API about it.
            ->add($field, 'minLength', [
                'rule' => ['minLength', self::MIN_LENGTH],
                'message' => self::tooShortMessage(),
                'last' => true,
            ])
            ->add($field, 'notBreached', [
                'rule' => fn($value): bool => !self::isBreached((string)$value),
                'message' => self::breachedMessage(),
            ]);

        return $validator;
    }

    /**
     * The first thing wrong with a password, for the controllers that check raw posted data by
     * hand rather than through a validator, or null when it passes.
     */
    public static function errorFor(?string $plain): ?string
    {
        $plain = (string)$plain;
        if (mb_strlen($plain) < self::MIN_LENGTH) {
            return self::tooShortMessage();
        }
        if (self::isBreached($plain)) {
            return self::breachedMessage();
        }

        return null;
    }

    /**
     * What to tell somebody before they choose, rather than after they have chosen badly.
     *
     * One sentence, one place. The rules were written into three forms by hand and said different
     * things -- two mentioned the length and none mentioned the breach check, which is the rule
     * people are most surprised by and least able to guess.
     */
    public static function hint(): string
    {
        return __(
            'At least {0} characters, and not one that has appeared in a known data breach.',
            self::MIN_LENGTH,
        );
    }

    private static function tooShortMessage(): string
    {
        return __('Use at least {0} characters — a phrase you remember beats a short jumble.', self::MIN_LENGTH);
    }

    private static function breachedMessage(): string
    {
        return __('That password has appeared in a data breach. Please choose a different one.');
    }

    /**
     * Whether this password appears in Have I Been Pwned's breach corpus.
     *
     * Sends only the first five hex characters of the SHA-1 and matches the rest locally, so the
     * password never leaves in a form anyone downstream could use. Any failure -- disabled, network
     * error, a bad response -- is treated as "not breached" so a save is never blocked by it.
     */
    public static function isBreached(string $plain): bool
    {
        if ($plain === '' || !Configure::read('Users.breachCheck', true)) {
            return false;
        }

        $sha1 = strtoupper(sha1($plain));
        $prefix = substr($sha1, 0, 5);
        $suffix = substr($sha1, 5);

        try {
            $response = (new Client(['timeout' => 4]))->get(
                self::RANGE_URL . $prefix,
                [],
                // Padding hides the real result size from anyone watching the response length.
                ['headers' => ['Add-Padding' => 'true']],
            );
            if (!$response->isOk()) {
                return false;
            }
            foreach (explode("\n", $response->getStringBody()) as $line) {
                [$hashSuffix, $count] = array_pad(explode(':', trim($line), 2), 2, '0');
                if (strcasecmp($hashSuffix, $suffix) === 0) {
                    return (int)$count > 0;
                }
            }
        } catch (Throwable $e) {
            Log::warning('[PasswordPolicy] breach check unavailable: ' . $e->getMessage());
        }

        return false;
    }
}
