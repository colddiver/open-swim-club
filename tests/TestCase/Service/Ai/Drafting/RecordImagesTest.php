<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Drafting;

use App\Service\Ai\Drafting\RecordImages;
use App\Test\TestCase\AppTestCase;

/**
 * The picture sent for alt text: read on the server, re-encoded, scaled, and never anything that is
 * not a raster image inside webroot.
 */
class RecordImagesTest extends AppTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = WWW_ROOT . 'files' . DS . 'record-images-test';
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . DS . '*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    public function testALargePngIsSentAsAScaledJpegOnWhite(): void
    {
        $big = imagecreatetruecolor(3000, 1500);
        imagesavealpha($big, true);
        imagefill($big, 0, 0, (int)imagecolorallocatealpha($big, 0, 0, 0, 127));
        imagepng($big, $this->dir . DS . 'big.png');

        $picture = RecordImages::picture($this->dir . DS . 'big.png');

        $this->assertNotNull($picture);
        $this->assertSame('image/jpeg', $picture['media_type']);
        $info = getimagesizefromstring((string)base64_decode($picture['data']));
        $this->assertSame([RecordImages::MAX_SIDE, 784, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);
        $sent = imagecreatefromstring((string)base64_decode($picture['data']));
        $this->assertGreaterThan(240, imagecolorat($sent, 10, 10) & 0xFF, 'transparency becomes white, as on a page');
    }

    public function testAnythingButARasterImageInsideWebrootIsRefused(): void
    {
        file_put_contents($this->dir . DS . 'logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        file_put_contents($this->dir . DS . 'notes.jpg', 'not a picture');

        $this->assertNull(RecordImages::picture($this->dir . DS . 'logo.svg'));
        $this->assertNull(RecordImages::picture($this->dir . DS . 'notes.jpg'));
        $this->assertNull(RecordImages::picture($this->dir . DS . 'missing.png'));
        $this->assertNull(RecordImages::picture(WWW_ROOT . '..' . DS . 'config' . DS . 'app.php'), 'outside webroot');
    }
}
