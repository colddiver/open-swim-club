<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Behavior;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\ORM\TableRegistry;

/**
 * A member's old photo goes when the change that replaces it is saved, not before (plugin audit).
 *
 * It was deleted in beforeSave, so a save that failed afterwards left a row naming a photo that no
 * longer existed.
 */
class PhotoCleanupBehaviorTest extends AppTestCase
{
    private const MEMBER = '9b9a0000-0000-4000-8000-000000000001';
    private const SEED = '9b9a0000-0000-4000-8000-0000000000dd';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = WWW_ROOT . 'files' . DS . 'users' . DS . 'photo' . DS . self::SEED;
        $this->wipe();
        ConnectionManager::get('test')->insert('users', [
            'id' => self::MEMBER, 'username' => 'photo-cleanup', 'email' => 'photo-cleanup@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Photo', 'last_name' => 'Cleanup', 'date_of_birth' => '1990-01-01',
            'photo' => 'old.png', 'photo_dir' => self::SEED,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        mkdir($this->folder, 0777, true);
        foreach (['old.png', 'square_old.png'] as $file) {
            file_put_contents($this->folder . DS . $file, 'x');
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testRemovingThePhotoDeletesItsFilesOnceSaved(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        $user = $users->get(self::MEMBER);
        $user->set('remove_photo', '1');

        $this->assertNotFalse($users->save($user, ['checkRules' => false]));

        $this->assertNull($users->get(self::MEMBER)->photo);
        $this->assertDirectoryDoesNotExist($this->folder);
    }

    public function testASaveThatFailsKeepsThePhotoItStillNames(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        // Something after PhotoCleanup refuses the save, as a failed upload or a listener would.
        $users->getEventManager()->on('Model.beforeSave', ['priority' => 100], function (EventInterface $event): void {
            $event->stopPropagation();
            $event->setResult(false);
        });
        $user = $users->get(self::MEMBER);
        $user->set('remove_photo', '1');

        $this->assertFalse($users->save($user, ['checkRules' => false]));

        $this->assertFileExists($this->folder . DS . 'old.png');
        $this->assertSame('old.png', $users->get(self::MEMBER)->photo);
    }

    private function wipe(): void
    {
        TableRegistry::getTableLocator()->clear();
        TableRegistry::getTableLocator()->get('Users')->deleteAll(['id' => self::MEMBER]);
        foreach (glob($this->folder . DS . '*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
    }
}
