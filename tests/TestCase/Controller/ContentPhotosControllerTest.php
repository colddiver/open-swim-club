<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Photographs attached to anything, through one endpoint for every model.
 *
 * That is what makes `content_photos` worth having and also what makes it dangerous: without a
 * whitelist, a signed-in member could post a file against any row in the database by changing two
 * words in a form. These pin the refusals, not the happy path.
 */
class ContentPhotosControllerTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9701;
    private const PRACTICE = 9701;
    private const PLACE = 9701;
    private const COACH = '9b701000-0000-4000-8000-000000000001';
    private const MEMBER = '9b701000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('places', [
            'id' => self::PLACE,
            'is_used_for_season_practices' => 1,
            'is_used_for_club_events' => 0,
        ]);
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => Date::now()->subDays(60)->format('Y-m-d'),
            'end_date' => Date::now()->addDays(60)->format('Y-m-d'),
        ]);
        $conn->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => '2026-09-10', 'start_time' => '07:10:00', 'end_time' => '08:10:00',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);

        $this->person(self::COACH, 'Coach');
        $this->person(self::MEMBER, 'Member');
        $conn->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON]);

        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testACoachCanAttachAPhotoToAPractice(): void
    {
        $this->signIn(self::COACH);
        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => $this->image(),
        ]);

        $this->assertResponseOk();
        $rows = ConnectionManager::get('test')->execute(
            "SELECT file_path FROM content_photos WHERE model = 'SeasonPractices' AND foreign_key = ?",
            [(string)self::PRACTICE],
        )->fetchAll('assoc');
        $this->assertCount(1, $rows);

        // Stored under the model's own directory, not wherever the id said.
        $this->assertStringStartsWith('/files/practice_photos/', $rows[0]['file_path']);
        $written = WWW_ROOT . ltrim($rows[0]['file_path'], '/');
        if (is_file($written)) {
            unlink($written);
        }
    }

    #[WithoutErrorHandler]
    public function testAnOrdinaryMemberCannot(): void
    {
        $this->signIn(self::MEMBER);
        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => $this->image(),
        ]);

        // Hiding the widget is not the control.
        $this->assertResponseCode(403);
        $this->assertSame(0, $this->photoCount());
    }

    #[WithoutErrorHandler]
    public function testAModelNobodyWhitelistedIsRefused(): void
    {
        $this->signIn(self::COACH);
        // The whole risk of one endpoint for every model: without the whitelist this would hang a
        // file off a row in the users table.
        $this->post('/content-photos/upload/Users/' . self::MEMBER, [
            'photo' => $this->image(),
        ]);

        $this->assertResponseCode(404);
        $this->assertSame(0, $this->photoCount());
    }

    #[WithoutErrorHandler]
    public function testSomethingThatIsNotAnImageIsRefused(): void
    {
        $this->signIn(self::COACH);
        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => new UploadedFile(
                fopen('php://temp', 'r+'),
                10,
                UPLOAD_ERR_OK,
                'workout.php',
                'application/x-php',
            ),
        ]);

        $this->assertResponseCode(400);
        $this->assertSame(0, $this->photoCount());
    }

    #[WithoutErrorHandler]
    public function testReorderingOnlyTouchesThisOwnersPhotos(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('content_photos', [
            'model' => 'SeasonPractices', 'foreign_key' => (string)self::PRACTICE,
            'file_path' => '/files/practice_photos/9701/a.jpg', 'display_order' => 0,
        ]);
        $mine = (int)$conn->execute('SELECT LAST_INSERT_ID() AS id')->fetch('assoc')['id'];
        // A distinctive order, so "left alone" and "reordered to the front" are different answers.
        $conn->insert('content_photos', [
            'model' => 'SeasonPractices', 'foreign_key' => '9999',
            'file_path' => '/files/practice_photos/9999/b.jpg', 'display_order' => 7,
        ]);
        $theirs = (int)$conn->execute('SELECT LAST_INSERT_ID() AS id')->fetch('assoc')['id'];

        $this->signIn(self::COACH);
        // `ids`, the key the gallery posts. It used to read `order`, which nothing sends.
        $this->post('/content-photos/reorder/SeasonPractices/' . self::PRACTICE, [
            'ids' => [$theirs, $mine],
        ]);

        $this->assertResponseOk();
        $orders = $conn->execute(
            'SELECT id, display_order FROM content_photos ORDER BY id',
        )->fetchAll('assoc');
        $byId = array_column($orders, 'display_order', 'id');

        // An id from another owner must not be reordered into this one: it keeps the position it
        // had, and only this practice's photo moves.
        $this->assertSame(7, (int)$byId[$theirs]);
        $this->assertSame(1, (int)$byId[$mine]);
    }

    /**
     * Dragging a photograph into place actually puts it there.
     *
     * The gallery posts `ids`; this endpoint read `order`, a key nothing has ever sent. `(array)
     * null` is an empty array, so every reorder answered `success: true` having moved nothing --
     * the photographs settled where they were dropped, and came back in the old order on the next
     * page load with no error anywhere. FB-0036.
     */
    #[WithoutErrorHandler]
    public function testTheOrderTheGalleryPostsIsTheOrderThatIsKept(): void
    {
        $first = $this->existingPhoto(0, 'a.jpg');
        $second = $this->existingPhoto(1, 'b.jpg');

        $this->signIn(self::COACH);
        $this->post('/content-photos/reorder/SeasonPractices/' . self::PRACTICE, [
            'ids' => [$second, $first],
        ]);

        $this->assertResponseOk();
        $order = $this->displayOrders();
        $this->assertSame(0, $order[$second], 'the one dragged to the front is at the front');
        $this->assertSame(1, $order[$first], 'and the one it passed has moved down');
    }

    /**
     * A photograph is judged by its bytes, not by what the file happens to be called.
     *
     * A phone hands over `IMG_0042` or `image` as often as `board.jpg`, and this refused every one
     * of them as "not an image file" while accepting anything at all whose name ended in `.jpg`.
     * The name is not evidence in either direction, and it no longer decides anything: the stored
     * file is named for what the header says it is.
     */
    #[WithoutErrorHandler]
    public function testAPhotographWithNoUsefulNameIsStillAPhotograph(): void
    {
        $this->signIn(self::COACH);
        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => $this->png('IMG_0042'),
        ]);

        $this->assertResponseOk();
        $path = $this->onlyStoredPath();
        $this->assertStringEndsWith('.png', $path, 'stored as what it is, not as what it was called');
        $this->assertFileExists(WWW_ROOT . ltrim($path, '/'));
        $this->forget($path);
    }

    /**
     * What cannot be shown is not accepted in the first place.
     *
     * The upload took `heic` and `avif` -- the formats a phone camera writes -- and MediaController,
     * the only thing that ever serves these files, knew four types and 404ed the rest. So an upload
     * said "success", the row was saved, and every thumbnail of it was broken for ever with nothing
     * anywhere to say why. This is the half of FB-0036 that reads as "seems buggy".
     */
    #[WithoutErrorHandler]
    public function testAFormatTheSiteCouldNeverShowIsRefused(): void
    {
        $handle = fopen('php://temp', 'r+');
        // The header of a real HEIC file, which is all `getimagesize()` needs to fail on it.
        fwrite($handle, "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic");
        rewind($handle);

        $this->signIn(self::COACH);
        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => new UploadedFile($handle, 24, UPLOAD_ERR_OK, 'IMG_0042.heic', 'image/heic'),
        ]);

        $this->assertResponseCode(400);
        $this->assertSame(0, $this->photoCount(), 'nothing is stored that nothing could serve');
    }

    /**
     * And nothing is left behind on disk when it is refused.
     */
    #[WithoutErrorHandler]
    public function testARefusedUploadLeavesNoFileBehind(): void
    {
        $dir = WWW_ROOT . 'files' . DS . 'practice_photos' . DS . self::PRACTICE;
        $before = is_dir($dir) ? count((array)scandir($dir)) : 0;

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, 'this is not a photograph');
        rewind($handle);
        $this->signIn(self::COACH);
        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => new UploadedFile($handle, 24, UPLOAD_ERR_OK, 'board.jpg', 'image/jpeg'),
        ]);

        $this->assertResponseCode(400);
        $after = is_dir($dir) ? count((array)scandir($dir)) : 0;
        $this->assertSame($before, $after, 'the file it landed as is cleaned up again');
    }

    /**
     * A new photograph comes back where the widget put it: at the end.
     *
     * `upload()` numbered a new row with the current `count()`, and `delete()` does not renumber
     * what is left, so the two disagreed the moment anybody removed a photograph. Three at 0, 1, 2;
     * delete the first two; one row survives at 2, `count()` says 1, and the new photograph is
     * numbered 1 -- which `forOwner()` sorts in *front* of the one already there, while the gallery
     * had just appended its thumbnail at the end. Put a photograph somewhere, reload the page, find
     * it somewhere else: the FB-0036 complaint over again. FB-0038.
     */
    #[WithoutErrorHandler]
    public function testANewPhotographLandsAtTheEndAfterSomethingWasDeleted(): void
    {
        $first = $this->existingPhoto(0, 'a.jpg');
        $second = $this->existingPhoto(1, 'b.jpg');
        $this->existingPhoto(2, 'c.jpg');

        $this->signIn(self::COACH);
        $this->post('/content-photos/delete/' . $first, []);
        $this->assertResponseOk();
        $this->post('/content-photos/delete/' . $second, []);
        $this->assertResponseOk();

        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => $this->image(),
        ]);
        $this->assertResponseOk();

        $photos = TableRegistry::getTableLocator()->get('ContentPhotos')
            ->forOwner('SeasonPractices', (string)self::PRACTICE);

        $this->assertCount(2, $photos);
        $this->assertStringEndsWith('c.jpg', (string)$photos[0]->get('file_path'), 'the survivor is still first');
        $newest = (string)$photos[1]->get('file_path');
        $this->assertStringNotContainsString('c.jpg', $newest, 'and the new one is behind it');
        $this->assertGreaterThan(2, (int)$photos[1]->get('display_order'), 'one past the last position');

        $this->forget($newest);
    }

    /**
     * A delete that did not happen is not reported as one that did.
     *
     * This removed the file, discarded what `delete()` returned and answered `success: true` either
     * way -- leaving a row pointing at a file that no longer exists, which is a thumbnail that
     * vanishes from the gallery and comes back broken for ever on the next page load. Nothing can
     * refuse a delete here today, so the listener below is what a delete rule would be. FB-0038.
     */
    #[WithoutErrorHandler]
    public function testADeleteThatIsRefusedSaysSoAndKeepsTheFile(): void
    {
        $id = $this->existingPhoto(0, 'a.jpg');
        $onDisk = WWW_ROOT . 'files' . DS . 'practice_photos' . DS . self::PRACTICE . DS . 'a.jpg';
        if (!is_dir(dirname($onDisk))) {
            mkdir(dirname($onDisk), 0755, true);
        }
        file_put_contents($onDisk, 'pretend this is a photograph');

        TableRegistry::getTableLocator()->get('ContentPhotos')->getEventManager()
            ->on('Model.beforeDelete', function (EventInterface $event): void {
                // setResult() rather than a return: CakePHP 5.2 deprecates returning from a
                // listener, and the gate fails on a deprecation of ours.
                $event->stopPropagation();
                $event->setResult(false);
            });

        $this->signIn(self::COACH);
        $this->post('/content-photos/delete/' . $id, []);

        $this->assertResponseCode(500);
        $this->assertResponseContains('could not be deleted');
        $this->assertSame(1, $this->photoCount(), 'the row is still there');
        $this->assertFileExists($onDisk, 'and so is the file it names');

        unlink($onDisk);
    }

    /**
     * A photograph PHP refused for its size is refused for its size.
     *
     * The error code was tested before the size was, so `UPLOAD_ERR_INI_SIZE` -- which is precisely
     * "too large" -- produced the one message that says nothing arrived at all. The drop zone
     * advertises the limit; denying it was the reason is its own small lie. FB-0038.
     */
    #[WithoutErrorHandler]
    public function testAPhotographTooLargeForPhpIsCalledTooLarge(): void
    {
        $this->signIn(self::COACH);
        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => new UploadedFile(
                fopen('php://temp', 'r+'),
                null,
                UPLOAD_ERR_INI_SIZE,
                'board.jpg',
                'image/jpeg',
            ),
        ]);

        $this->assertResponseCode(400);
        $this->assertResponseContains('larger than 20 MB');
        $this->assertSame(0, $this->photoCount());
    }

    /**
     * The web server can read what was just stored, without waiting for a restart.
     *
     * The bytes are streamed by nginx, not by PHP: MediaController checks the sign-in and answers
     * `X-Accel-Redirect`, and nginx opens the file itself as a different user -- which is why
     * `docker/entrypoint.sh` sets 664 on everything under `webroot/files` at every container
     * start. Nothing in the upload set a mode, so a stored photograph carried whatever umask
     * php-fpm was launched with, and a private one is a file nginx opens, fails to, and answers
     * **403** for.
     *
     * That is FB-0038's console line exactly: `GET /image/content/2 403 (Forbidden)` on a
     * photograph that had just uploaded cleanly, beside an older one that rendered -- the older
     * one having been through a restart, and the entrypoint's chmod, in between.
     *
     * Asserted as "group and other may read" rather than as an exact mode, because the umask this
     * test runs under is not the one production runs under and the point is the floor, not the
     * number.
     */
    #[WithoutErrorHandler]
    public function testAStoredPhotographIsReadableByTheWebServer(): void
    {
        $this->signIn(self::COACH);
        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => $this->image(),
        ]);

        $this->assertResponseOk();
        $path = $this->onlyStoredPath();
        $written = WWW_ROOT . ltrim($path, '/');
        $this->assertFileExists($written);

        clearstatcache(true, $written);
        $mode = fileperms($written) & 0777;
        $this->assertSame(
            0044,
            $mode & 0044,
            sprintf('stored %o; nginx does not run as php-fpm and needs to read it', $mode),
        );

        clearstatcache(true, dirname($written));
        $dirMode = fileperms(dirname($written)) & 0777;
        $this->assertSame(
            0055,
            $dirMode & 0055,
            sprintf('directory stored %o; nginx has to traverse it as well', $dirMode),
        );

        $this->forget($path);
    }

    /** A 1x1 PNG under whatever name, which is the point. */
    private function png(string $name): UploadedFile
    {
        $bytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        );
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $bytes);
        rewind($handle);

        return new UploadedFile($handle, strlen($bytes), UPLOAD_ERR_OK, $name, 'application/octet-stream');
    }

    /** Where a practice's picture was taken is where the children swim. */
    #[WithoutErrorHandler]
    public function testAPhotoLosesWhereItWasTaken(): void
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(8, 8));
        $jpeg = (string)ob_get_clean();
        $exif = "Exif\0\0MM" . str_repeat("\0", 20) . 'GPS-position-of-the-pool';
        $handle = fopen('php://temp', 'r+');
        $bytes = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
        fwrite($handle, $bytes);
        rewind($handle);
        $this->signIn(self::COACH);

        $this->post('/content-photos/upload/SeasonPractices/' . self::PRACTICE, [
            'photo' => new UploadedFile($handle, strlen($bytes), UPLOAD_ERR_OK, 'board.jpg', 'image/jpeg'),
        ]);

        $this->assertResponseOk();
        $path = $this->onlyStoredPath();
        $kept = (string)file_get_contents(WWW_ROOT . ltrim($path, '/'));
        $this->forget($path);
        $this->assertStringNotContainsString('GPS-position', $kept);
    }

    /** A row for a photo already attached to this practice, at a given position. */
    private function existingPhoto(int $order, string $name): int
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('content_photos', [
            'model' => 'SeasonPractices', 'foreign_key' => (string)self::PRACTICE,
            'file_path' => '/files/practice_photos/' . self::PRACTICE . '/' . $name,
            'display_order' => $order,
        ]);

        return (int)$conn->execute('SELECT LAST_INSERT_ID() AS id')->fetch('assoc')['id'];
    }

    /** @return array<int, int> photo id => display_order */
    private function displayOrders(): array
    {
        $rows = ConnectionManager::get('test')
            ->execute('SELECT id, display_order FROM content_photos')->fetchAll('assoc');

        return array_map('intval', array_column($rows, 'display_order', 'id'));
    }

    private function onlyStoredPath(): string
    {
        $rows = ConnectionManager::get('test')
            ->execute('SELECT file_path FROM content_photos')->fetchAll('assoc');
        $this->assertCount(1, $rows);

        return (string)$rows[0]['file_path'];
    }

    private function forget(string $filePath): void
    {
        $written = WWW_ROOT . ltrim($filePath, '/');
        if (is_file($written)) {
            unlink($written);
        }
    }

    private function photoCount(): int
    {
        return (int)ConnectionManager::get('test')
            ->execute('SELECT COUNT(*) AS n FROM content_photos')->fetch('assoc')['n'];
    }

    private function image(): UploadedFile
    {
        $handle = fopen('php://temp', 'r+');
        // A one-pixel GIF: enough to be a real upload without carrying a fixture file around.
        fwrite($handle, base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
        rewind($handle);

        return new UploadedFile($handle, 43, UPLOAD_ERR_OK, 'board.gif', 'image/gif');
    }

    private function signIn(string $userId): void
    {
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId),
        ]);
    }

    private function person(string $id, string $first): void
    {
        ConnectionManager::get('test')->insert('users', [
            'id' => $id, 'username' => strtolower($first) . '-photo-test',
            'email' => strtolower($first) . '@example.test', 'password' => 'x', 'role' => 'user',
            'is_superuser' => 0, 'active' => 1,
            'first_name' => $first, 'last_name' => 'Person',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM content_photos');
        $conn->execute('DELETE FROM club_coaches WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id LIKE '9b701000-%'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
