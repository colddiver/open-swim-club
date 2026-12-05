<?php
declare(strict_types=1);

namespace App\Lib;

use Cake\Core\Configure;

/**
 * What a backup archive's `backup.json` says about where it came from.
 *
 * Both writers (Admin → Backup and the pre-reset backup) stamp {@see self::APP}; a restore accepts
 * an archive only if its stamp is one this application wrote. An installation that ran under
 * another name before keeps that name readable through `Legacy.backupAppNames`
 * (LEGACY_BACKUP_APP_NAMES): a club restoring last year's archive must not be told it is foreign.
 */
final class BackupManifest
{
    /** The stamp written into new archives. */
    public const APP = 'open-swim-club';

    /**
     * Every stamp this installation has written: the current one and its configured former names.
     *
     * @return list<string>
     */
    public static function readable(): array
    {
        $legacy = Configure::read('Legacy.backupAppNames');

        return [self::APP, ...array_values(array_filter((array)$legacy, 'is_string'))];
    }

    /**
     * Whether a decoded `backup.json` comes from this application.
     *
     * @param mixed $meta The decoded manifest, or whatever json_decode() returned.
     */
    public static function isOurs(mixed $meta): bool
    {
        return is_array($meta) && in_array($meta['app'] ?? null, self::readable(), true);
    }
}
