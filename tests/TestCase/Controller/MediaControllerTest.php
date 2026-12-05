<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Member, practice and club-asset photographs are members-only (audit finding F3).
 *
 * Before this, nginx handed any file under webroot/files to anyone who knew the path, and the
 * paths were in the public roster JSON. These prove the door is shut: an anonymous request gets
 * nothing, a signed-in one gets the image, and a coach's photo — the one public exception, for
 * the public coaches list — is served only for an actual coach.
 */
class MediaControllerTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEMBER = '9b950000-0000-4000-8000-000000000001';
    private const COACH = '9b950000-0000-4000-8000-000000000002';
    private const DIR = 'testmedia';

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        Configure::write('Media.xAccel', false);
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);

        foreach ([[self::MEMBER, 'media-member'], [self::COACH, 'media-coach']] as [$id, $username]) {
            $conn->insert('users', [
                'id' => $id, 'username' => $username, 'email' => $username . '@example.test',
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
                'first_name' => 'Media', 'last_name' => ucfirst($username),
                'photo' => 'face.png', 'photo_dir' => self::DIR,
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $conn->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => 1]);

        // A real 1x1 PNG on disk, where MediaController resolves and streams it from.
        $this->files[] = $this->writePhoto('users/photo/' . self::DIR . '/face.png');
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $dir = WWW_ROOT . 'files/users/photo/' . self::DIR;
        if (is_dir($dir)) {
            rmdir($dir);
        }
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAMemberPhotoIsNotForAnonymousVisitors(): void
    {
        // The controller is the authority: a signed-out visitor gets a flat 404, not the image
        // and not a redirect to an HTML login page an <img> could not use anyway.
        $this->get('/image/member/' . self::MEMBER);
        $this->assertResponseCode(404);
    }

    #[WithoutErrorHandler]
    public function testASignedInMemberGetsTheImage(): void
    {
        $this->signInAs(self::MEMBER);
        $this->get('/image/member/' . self::COACH);
        $this->assertResponseOk();
        $this->assertContentType('image/png');
        $this->assertStringStartsWith("\x89PNG", (string)$this->_getBodyAsString());
    }

    #[WithoutErrorHandler]
    public function testAMissingPhotoIsAPlainNotFoundNotAServerError(): void
    {
        $this->signInAs(self::MEMBER);
        $this->get('/image/member/9b950000-0000-4000-8000-0000000000ff');
        $this->assertResponseCode(404);
    }

    #[WithoutErrorHandler]
    public function testACoachPhotoIsPublicButOnlyForACoach(): void
    {
        // The public coaches list shows it, so no sign-in — but only because this person coaches.
        $this->get('/image/coach/' . self::COACH);
        $this->assertResponseOk();
        $this->assertContentType('image/png');

        // A member who is not a coach has no public photo, even though the file exists.
        $this->get('/image/coach/' . self::MEMBER);
        $this->assertResponseCode(404);
    }

    #[WithoutErrorHandler]
    public function testTheClubAssetAndContentQueriesRunForASignedInMember(): void
    {
        // ClubAssets carries a Translate behaviour that joins content_translations, so an
        // unqualified `id` in the lookup was ambiguous and 500'd -- the smoke test caught it.
        // A missing record is a clean 404, which is proof the query ran at all.
        $this->signInAs(self::MEMBER);
        $this->get('/image/club-asset/1');
        $this->assertResponseCode(404);
        $this->get('/image/content/1');
        $this->assertResponseCode(404);
    }

    #[WithoutErrorHandler]
    public function testXAccelHandsTheFileToNginxWithoutStreamingItThroughPhp(): void
    {
        Configure::write('Media.xAccel', true);
        $this->signInAs(self::MEMBER);
        $this->get('/image/member/' . self::MEMBER);
        $this->assertResponseOk();
        $this->assertHeader('X-Accel-Redirect', '/files/users/photo/' . self::DIR . '/face.png');
        $this->assertResponseEmpty();
    }

    private function writePhoto(string $relative): string
    {
        $path = WWW_ROOT . 'files/' . $relative;
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        // The smallest valid PNG: an 8-byte signature is all the test reads back.
        file_put_contents($path, "\x89PNG\r\n\x1a\n" . str_repeat("\0", 16));

        return $path;
    }

    private function signInAs(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM club_coaches WHERE user_id = '" . self::COACH . "'");
        $conn->execute("DELETE FROM users WHERE id IN ('" . self::MEMBER . "', '" . self::COACH . "')");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
