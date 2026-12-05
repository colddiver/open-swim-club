<?php
declare(strict_types=1);

namespace App\Test\TestCase\Lib;

use App\Lib\BackupManifest;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;

/**
 * A backup says `open-swim-club`, or a former name the installation was configured with
 * (`Legacy.backupAppNames`). Those are ours; anything else is not.
 */
class BackupManifestTest extends AppTestCase
{
    public function testANewBackupIsOurs(): void
    {
        $this->assertTrue(BackupManifest::isOurs(['version' => '1', 'app' => BackupManifest::APP]));
    }

    public function testABackupUnderAConfiguredFormerNameIsStillOurs(): void
    {
        Configure::write('Legacy.backupAppNames', ['oldclub']);

        $this->assertTrue(BackupManifest::isOurs(['version' => '1', 'app' => 'oldclub']));
    }

    public function testAFormerNameIsNotOursUnlessConfigured(): void
    {
        Configure::write('Legacy.backupAppNames', []);

        $this->assertFalse(BackupManifest::isOurs(['version' => '1', 'app' => 'oldclub']));
    }

    public function testAnythingElseIsNot(): void
    {
        Configure::write('Legacy.backupAppNames', ['oldclub']);

        $this->assertFalse(BackupManifest::isOurs(['app' => 'wordpress']));
        $this->assertFalse(BackupManifest::isOurs(['version' => '1']));
        $this->assertFalse(BackupManifest::isOurs(null));
        $this->assertFalse(BackupManifest::isOurs('oldclub'));
    }
}
