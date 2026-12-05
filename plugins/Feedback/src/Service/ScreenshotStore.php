<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Core\Configure;
use RuntimeException;
use Throwable;

/**
 * Where screenshots live, and how they get there safely.
 *
 * ## Never under webroot
 *
 * This application's rewrite rule passes any file that exists on disk straight to the web server —
 * `RewriteCond %{REQUEST_FILENAME} !-f` — so a file under `webroot` is served without a session,
 * without authentication, and without the application ever being involved. That is fine for the
 * building photographs already stored there. A screenshot is different in kind: it is a picture of
 * whatever the reporter had on screen, which may be a costing sheet, a client's financials, or
 * somebody's personal data.
 *
 * So the store refuses a path under webroot outright rather than accepting one and warning. A
 * silently-public screenshot directory is the sort of mistake that gets discovered from outside.
 *
 * ## Uploads are re-encoded, not validated
 *
 * The file is decoded and written back out through GD. An "image" that is really a PHP script does
 * not survive that, without anybody having to detect it — and it strips EXIF as a side effect,
 * which matters because a phone photograph of a screen carries GPS.
 */
class ScreenshotStore
{
    private const ALLOWED = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    /** Forty megapixels: past every real screen, short of what a decode can afford. */
    private const MAX_PIXELS = 40_000_000;

    /** Whether screenshots are switched on at all. One flag removes the whole feature. */
    public static function enabled(): bool
    {
        return (bool)Configure::read('Feedback.screenshots', true) && self::configuredPath() !== null;
    }

    /**
     * Store one image and return what belongs in `feedback_screenshots`.
     *
     * @param string $bytes Raw image data — from a paste or an upload; both arrive the same way.
     * @return array{filename: string, mime_type: string, byte_size: int, width: int, height: int}
     */
    public static function put(string $bytes, string $method): array
    {
        $max = (int)Configure::read('Feedback.maxScreenshotBytes', 5 * 1024 * 1024);
        if ($bytes === '' || strlen($bytes) > $max) {
            throw new RuntimeException('Image is empty or larger than the limit.');
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || !isset(self::ALLOWED[$info['mime']])) {
            throw new RuntimeException('Not a PNG, JPEG or WebP image.');
        }

        // Decoding costs about four bytes a pixel, and running out is a fatal error no catch can see:
        // a 74-byte PNG declaring 15,000 x 15,000 ended the request after the report was saved, and
        // a retry filed it twice. No screen is anywhere near this.
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RuntimeException('The image is too large to read.');
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new RuntimeException('The image could not be read.');
        }

        // Names are generated, never taken from the upload: two people pasting a screenshot must
        // not be able to collide, and an uploader must not be able to choose a path.
        $extension = self::ALLOWED[$info['mime']];
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $directory = self::directoryFor($name);

        // No imagedestroy(): since PHP 8.0 a GD handle is an object and is freed when the last
        // reference goes, and calling it is deprecated. The try/finally it used to need went with it.
        $written = match ($extension) {
            'png' => imagepng($image, $directory . $name, 6),
            'jpg' => imagejpeg($image, $directory . $name, 85),
            default => imagewebp($image, $directory . $name),
        };

        if (!$written) {
            throw new RuntimeException('The image could not be written.');
        }

        return [
            'filename' => self::relative($directory) . $name,
            'mime_type' => $info['mime'],
            'byte_size' => (int)filesize($directory . $name),
            'width' => (int)$info[0],
            'height' => (int)$info[1],
        ];
    }

    /** The bytes of a stored screenshot, or null if it has gone. */
    public static function get(string $filename): ?string
    {
        $path = self::resolve($filename);
        if ($path === null || !is_readable($path)) {
            return null;
        }

        return (string)file_get_contents($path);
    }

    public static function delete(string $filename): void
    {
        $path = self::resolve($filename);
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Full path for a stored name, or null when the name tries to leave the store.
     *
     * Names are generated, so a name that does not look generated did not come from here.
     */
    private static function resolve(string $filename): ?string
    {
        if (!preg_match('~^\d{4}-\d{2}/[0-9a-f]{32}\.(png|jpg|webp)$~', $filename)) {
            return null;
        }

        $root = self::configuredPath();

        return $root === null ? null : $root . str_replace('/', DIRECTORY_SEPARATOR, $filename);
    }

    /**
     * The configured root, or null when it is missing or unsafe.
     *
     * @throws \RuntimeException when a host points this under webroot
     */
    private static function configuredPath(): ?string
    {
        $path = Configure::read('Feedback.screenshotPath');
        if (!is_string($path) || $path === '') {
            return null;
        }

        $path = rtrim($path, '/\\') . DIRECTORY_SEPARATOR;

        if (defined('WWW_ROOT') && str_starts_with($path, rtrim(WWW_ROOT, '/\\'))) {
            throw new RuntimeException(
                'Feedback.screenshotPath is under webroot, where files are served without '
                    . 'authentication. Point it somewhere outside webroot.',
            );
        }

        return $path;
    }

    /** A directory per month, so the folder stays listable after a year of reports. */
    private static function directoryFor(string $name): string
    {
        $root = self::configuredPath();
        if ($root === null) {
            throw new RuntimeException('Feedback.screenshotPath is not configured.');
        }

        $directory = $root . date('Y-m') . DIRECTORY_SEPARATOR;
        if (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('The screenshot directory could not be created.');
        }

        return $directory;
    }

    private static function relative(string $directory): string
    {
        $root = self::configuredPath() ?? '';

        return str_replace(DIRECTORY_SEPARATOR, '/', substr($directory, strlen($root)));
    }

    /** True when the store is usable — used to fail quietly rather than break a form. */
    public static function healthy(): bool
    {
        try {
            $path = self::configuredPath();
            if ($path === null) {
                return false;
            }

            /*
             * Configured is not the same as usable. The directory is normally gitignored, so a fresh
             * deployment does not have it, and the host's application root is rarely writable by the
             * web user — in which case the paste target would be offered, the image accepted, and
             * the store would throw only at save time. Asking now means the field is simply absent
             * when it cannot work, which is honest, rather than present and lossy.
             */
            if (is_dir($path)) {
                return is_writable($path);
            }

            return @mkdir($path, 0770, true) || is_dir($path);
        } catch (Throwable) {
            return false;
        }
    }
}
