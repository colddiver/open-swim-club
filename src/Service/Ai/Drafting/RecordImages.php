<?php
declare(strict_types=1);

namespace App\Service\Ai\Drafting;

use Cake\ORM\Locator\LocatorAwareTrait;
use GdImage;

/**
 * The picture a drafted text describes, read from the record on the server, never from the page
 * (Docs/ai-assistance.md, section 8: alt text from the image).
 *
 * Only a raster image in the site's own upload folders is sent, and always re-encoded: scaled so
 * its longer side is at most MAX_SIDE pixels and saved as a JPEG, which drops whatever the file
 * carried besides its pixels (a phone photo's location among it).
 */
final class RecordImages
{
    use LocatorAwareTrait;

    public const MAX_SIDE = 1568;

    /**
     * A media library item's image.
     *
     * @return array{media_type: string, data: string}|null
     */
    public function mediaItem(int $id): ?array
    {
        $item = $this->fetchTable('CmsMediaItems')->find()->where(['CmsMediaItems.id' => $id])->first();
        if ($item === null || !str_starts_with((string)$item->get('mime_type'), 'image/')) {
            return null;
        }

        return self::picture(WWW_ROOT . ltrim((string)$item->get('file_path'), '/'));
    }

    /**
     * A store product's photograph.
     *
     * @return array{media_type: string, data: string}|null
     */
    public function productPhoto(int $id): ?array
    {
        $photo = $this->fetchTable('StoreProductPhotos')->find()->where(['StoreProductPhotos.id' => $id])->first();
        if ($photo === null) {
            return null;
        }

        return self::picture(WWW_ROOT . ltrim((string)$photo->get('file_path'), '/'));
    }

    /**
     * A photograph attached to a practice (the board, usually), and only to that practice.
     *
     * @return array{media_type: string, data: string}|null
     */
    public function practicePhoto(int $photoId, int $practiceId): ?array
    {
        $photo = $this->fetchTable('ContentPhotos')->find()
            ->where([
                'ContentPhotos.id' => $photoId,
                'ContentPhotos.model' => 'SeasonPractices',
                'ContentPhotos.foreign_key' => (string)$practiceId,
            ])
            ->first();
        if ($photo === null) {
            return null;
        }

        return self::picture(WWW_ROOT . ltrim((string)$photo->get('file_path'), '/'));
    }

    /**
     * A file under webroot, as a JPEG no larger than MAX_SIDE, or null when it is not a picture
     * GD can read (an SVG, a PDF, a missing file) or lies outside webroot.
     *
     * @return array{media_type: string, data: string}|null
     */
    public static function picture(string $path): ?array
    {
        $real = realpath($path);
        $root = realpath(WWW_ROOT);
        $inside = $real !== false && $root !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR);
        if (!$inside || !is_file($real)) {
            return null;
        }
        $bytes = (string)file_get_contents($real);
        // Both warn on bytes that are not a picture, which is an answer here, not a fault.
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
        $info = @getimagesizefromstring($bytes);
        $raster = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
        if ($info === false || !in_array($info[2], $raster, true)) {
            return null;
        }
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }

        return ['media_type' => 'image/jpeg', 'data' => base64_encode(self::jpeg($source))];
    }

    private static function jpeg(GdImage $source): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $w = max(1, (int)round($width * $scale));
        $h = max(1, (int)round($height * $scale));
        $out = imagecreatetruecolor($w, $h);
        // A transparent PNG goes on white, as a page shows it, not on black.
        imagefill($out, 0, 0, (int)imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $source, 0, 0, 0, 0, $w, $h, $width, $height);
        ob_start();
        imagejpeg($out, null, 85);

        return (string)ob_get_clean();
    }
}
