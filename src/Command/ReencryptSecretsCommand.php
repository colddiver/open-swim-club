<?php
declare(strict_types=1);

namespace App\Command;

use App\Controller\Admin\SettingsController;
use App\Lib\EncryptedSetting;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Re-encrypt the stored secrets under the current key (audit finding F15).
 *
 * This is the one-time step of the no-outage switch to a dedicated `APP_ENCRYPTION_KEY`. Each secret
 * is read through {@see EncryptedSetting::decrypt()} -- which still understands values written under
 * the old salt, and a HERE key that is still in clear -- and written back through
 * {@see EncryptedSetting::encrypt()}, which uses the key now in force. After it runs, nothing in
 * `site_settings` depends on the salt, and the salt fallback can eventually be retired.
 *
 * Safe to run more than once: a value already under the current key simply decrypts and re-encrypts
 * to the same thing. `--dry-run` reports what it would touch without writing.
 */
class ReencryptSecretsCommand extends Command
{
    use LocatorAwareTrait;

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Re-encrypt the stored Stripe, SMTP and geocoding secrets under the current key.')
            ->addOption('dry-run', [
                'boolean' => true,
                'help' => 'Report what would change without writing anything.',
            ]);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $dryRun = (bool)$args->getOption('dry-run');
        $table = $this->fetchTable('SiteSettings');

        $rewritten = 0;
        $missing = 0;
        $unreadable = 0;

        foreach (SettingsController::ENCRYPTED_SETTING_KEYS as $key) {
            $row = $table->unhydratedFind()
                ->select(['setting_value'])
                ->where(['setting_key' => $key])
                ->first();

            if ($row === null || (string)$row['setting_value'] === '') {
                $io->verbose(sprintf('· %s: not set, skipping', $key));
                $missing++;
                continue;
            }

            $plain = EncryptedSetting::decrypt((string)$row['setting_value']);
            if ($plain === null) {
                $io->err(sprintf('✗ %s: could not be decrypted with any known key — left untouched', $key));
                $unreadable++;
                continue;
            }

            if ($dryRun) {
                $io->out(sprintf('~ %s: would be re-encrypted', $key));
                $rewritten++;
                continue;
            }

            // An update query rather than a save, deliberately. Re-encrypting changes the
            // ciphertext, not the setting: `modified` should keep saying when somebody last set
            // this secret, which a save's Timestamp would overwrite. Nor is it a change worth a
            // Change History entry -- and from the command line there would be none anyway.
            $table->updateQuery()
                ->set(['setting_value' => EncryptedSetting::encrypt($plain)])
                ->where(['setting_key' => $key])
                ->execute();
            $io->out(sprintf('✓ %s: re-encrypted', $key));
            $rewritten++;
        }

        $io->hr();
        $io->out(sprintf(
            '%s %d secret(s); %d not set, %d unreadable.',
            $dryRun ? 'Would re-encrypt' : 'Re-encrypted',
            $rewritten,
            $missing,
            $unreadable,
        ));

        if ($unreadable > 0) {
            $io->warning('Some secrets could not be read. Check APP_ENCRYPTION_KEY and SECURITY_SALT are both set.');

            return self::CODE_ERROR;
        }

        return self::CODE_SUCCESS;
    }
}
