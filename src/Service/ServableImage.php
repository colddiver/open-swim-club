<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Log\Log;
use Proffer\Lib\ImageTransform;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/**
 * The image formats this application can both store and hand back.
 *
 * Two lists used to decide that, in different files, and they disagreed. The upload endpoint
 * accepted `heic` and `avif` -- the formats a phone camera writes -- while the one action that
 * serves those files, {@see \App\Controller\MediaController::content()}, knew four types and threw
 * a 404 for anything else. So an upload answered "success", wrote the file, saved the row, and
 * every thumbnail of it was a broken image for ever. Nothing in the interface said so, which is
 * how it reached a feedback report as "seems buggy". FB-0036.
 *
 * One list, then, and the question asked of the bytes rather than the file name: a photograph off a
 * phone arrives called `IMG_0042` or `image` as often as `something.jpg`, and a name is not
 * evidence of anything in either direction.
 *
 * Bounded by what the image stack can actually do: GD is built here `--with-jpeg --with-webp`
 * (see the Dockerfile), nginx serves what this says, and nothing in the application can read HEIC
 * or AVIF. Adding one means adding it in all three places, which is the point of it being here.
 */
final class ServableImage
{
    /**
     * PHP's own image-type constant => the extension it is stored under, and the type it is served
     * as. `IMAGETYPE_*` rather than a MIME string because that is what `getimagesize()` reports,
     * and it comes from the file's own header.
     *
     * @var array<int, array{string, string}>
     */
    private const BY_IMAGE_TYPE = [
        IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
        IMAGETYPE_PNG => ['png', 'image/png'],
        IMAGETYPE_GIF => ['gif', 'image/gif'],
        IMAGETYPE_WEBP => ['webp', 'image/webp'],
    ];

    /**
     * What this file really is, or null if it is not an image this application can show.
     *
     * `getimagesize()` reads the header rather than trusting anything the client said. It returns
     * false for a file that is not an image at all, and for one it cannot parse -- HEIC, AVIF, a
     * PHP script renamed to `.jpg` -- which are the same answer as far as this is concerned:
     * nothing here could ever render it.
     *
     * @param string $path An absolute path to the file as it was received.
     * @return string|null The extension to store it under, e.g. `jpg`.
     */
    public static function extensionOfFile(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }

        // Quiet because a file that is not an image is an expected answer here, not a warning: the
        // point of asking is that the caller does not know yet. Handled rather than silenced with
        // `@`, which the coding standard objects to and which would hide a genuine read error.
        set_error_handler(static fn(): bool => true);
        $info = getimagesize($path);
        restore_error_handler();

        if ($info === false) {
            return null;
        }

        return self::BY_IMAGE_TYPE[$info[2]][0] ?? null;
    }

    /**
     * Take out what the camera wrote in a picture, the place it was taken included. A GIF is left as
     * it is: no camera writes one, and it may be animated. An AVIF cannot be rewritten here, so one
     * that carries any of it is refused.
     *
     * @return bool False when the picture may not be kept. The file is the caller's to remove.
     */
    public static function withoutMetadata(string $path): bool
    {
        if (self::isAvif($path)) {
            $bytes = (string)file_get_contents($path);

            return !str_contains($bytes, 'Exif') && !str_contains($bytes, 'rdf+xml');
        }
        $type = self::extensionOfFile($path);
        if ($type === null || $type === 'gif') {
            return $type === 'gif';
        }
        try {
            return ImageTransform::rewriteWithoutMetadata($path);
        } catch (Throwable $e) {
            Log::warning('[Upload] A picture could not be rewritten: ' . $e->getMessage(), ['exception' => $e]);

            return false;
        }
    }

    /** Whether this is an AVIF, which PHP may know the type of and GD here does not. */
    public static function isAvif(string $path): bool
    {
        return preg_match('/^.{4}ftyp(avif|avis)/s', (string)file_get_contents($path, length: 12)) === 1;
    }

    /** Why a picture was refused when what its camera wrote in it could not be taken out. */
    public static function uncleanMessage(): string
    {
        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        $message = __('This picture is too large or damaged to be made safe to share. Save a smaller copy of it as a JPEG and try again.');

        return $message;
    }

    /**
     * Whether a form value is anything but an upload that failed on the way in: too large for PHP's
     * limit, cut off, or not written to disk. Left on the entity those reached the database as an
     * object and ended in a 500; as a rule they are a sentence on the form.
     */
    public static function wasReceived(mixed $value): bool
    {
        return !$value instanceof UploadedFileInterface
            || in_array($value->getError(), [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true);
    }

    /**
     * Whether a form value may go on to be stored as a photograph: anything that is not an upload,
     * or an upload that did not happen, is no concern of this; an upload must be an image here.
     *
     * The validation rule for a Proffer photo field, so that a member who picks a PDF is told so on
     * the form, rather than the save failing on Proffer's own check (its `accept` setting, which
     * asks {@see extensionOfFile()} the same question of the same bytes).
     */
    public static function isAcceptableUpload(mixed $value): bool
    {
        if (!$value instanceof UploadedFileInterface || $value->getError() === UPLOAD_ERR_NO_FILE) {
            return true;
        }
        if ($value->getError() !== UPLOAD_ERR_OK) {
            return false;
        }

        return self::extensionOfFile((string)$value->getStream()->getMetadata('uri')) !== null;
    }

    /**
     * What to serve a stored file as, by the extension it was stored under.
     *
     * `jpeg` is here and not above on purpose: nothing is written under that name any more, and
     * files that already are -- uploaded before this, or by Proffer from a member's own profile --
     * still have to be served.
     */
    public static function mimeForExtension(string $extension): ?string
    {
        $known = ['jpeg' => 'image/jpeg'];
        foreach (self::BY_IMAGE_TYPE as [$ext, $mime]) {
            $known[$ext] = $mime;
        }

        return $known[strtolower($extension)] ?? null;
    }
}
