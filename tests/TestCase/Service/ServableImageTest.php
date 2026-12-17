<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\ServableImage;
use App\Test\TestCase\AppTestCase;

/**
 * What a picture keeps when the place it was taken is taken out of it.
 */
class ServableImageTest extends AppTestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = TMP . 'servable-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->path . '*') ?: [] as $file) {
            unlink($file);
        }
        parent::tearDown();
    }

    public function testAPictureThatIsSeenThroughStaysSo(): void
    {
        $picture = imagecreatetruecolor(4, 4);
        imagesavealpha($picture, true);
        imagefill($picture, 0, 0, (int)imagecolorallocatealpha($picture, 0, 0, 0, 127));
        imagepng($picture, $this->path . '.png');

        $this->assertTrue(ServableImage::withoutMetadata($this->path . '.png'));

        $after = imagecreatefrompng($this->path . '.png');
        $this->assertNotFalse($after);
        $this->assertSame(127, imagecolorat($after, 1, 1) >> 24 & 0x7F);
    }

    /** It may be animated, and no camera writes one. */
    public function testAGifIsLeftAsItIs(): void
    {
        imagegif(imagecreatetruecolor(4, 4), $this->path . '.gif');
        $before = file_get_contents($this->path . '.gif');

        $this->assertTrue(ServableImage::withoutMetadata($this->path . '.gif'));
        $this->assertSame($before, file_get_contents($this->path . '.gif'));
    }

    /** The server's image library may not read one, so it is kept as it is, or not at all. */
    public function testAnAvifThatSaysWhereItWasTakenIsRefused(): void
    {
        $avif = "\0\0\0\x20ftypavif\0\0\0\0mif1";
        file_put_contents($this->path . '.avif', $avif . 'meta pixels');
        $this->assertTrue(ServableImage::withoutMetadata($this->path . '.avif'));

        file_put_contents($this->path . '.avif', $avif . 'infe Exif pixels');
        $this->assertFalse(ServableImage::withoutMetadata($this->path . '.avif'));
    }

    public function testWhatIsNotAPictureIsRefused(): void
    {
        file_put_contents($this->path . '.jpg', 'not a picture');

        $this->assertFalse(ServableImage::withoutMetadata($this->path . '.jpg'));
    }
}
