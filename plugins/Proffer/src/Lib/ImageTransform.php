<?php
declare(strict_types=1);

/**
 * ImageTransform class
 * This class deals with creating thumbnails for image uploads using the a library
 *
 * @author David Yell <neon1024@gmail.com>
 */

namespace Proffer\Lib;

use Cake\ORM\Table;
use Intervention\Image\Alignment;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Proffer\Exception\UncleanImageException;
use Throwable;

class ImageTransform implements ImageTransformInterface
{
    /**
     * @var \Cake\ORM\Table $table Instance of the table being used
     */
    protected $Table;

    /**
     * @var \Proffer\Lib\ProfferPathInterface $Path Instance of the path class
     */
    protected $Path;

    /**
     * @var \Intervention\Image\Interfaces\ImageManagerInterface Intervention image manager instance
     */
    protected $ImageManager;

    /**
     * Intervention driver names, as the upload configuration spells them, mapped to the classes
     * version 4 wants. Version 2 took `['driver' => 'gd']`; version 4 takes the driver itself.
     *
     * @var array<string, class-string>
     */
    protected const DRIVERS = [
        'gd' => GdDriver::class,
        'imagick' => ImagickDriver::class,
    ];

    /** Forty megapixels: past every camera a member owns, short of what a decode can afford. */
    public const MAX_PIXELS = 40_000_000;

    /**
     * Construct the transformation class
     *
     * @param \Cake\ORM\Table $table The table instance
     * @param \Proffer\Lib\ProfferPathInterface $path Instance of the path class
     */
    public function __construct(Table $table, ProfferPathInterface $path)
    {
        $this->Table = $table;
        $this->Path = $path;
    }

    /**
     * Take an upload fields configuration and create all the thumbnails
     *
     * @param array $config The upload fields configuration
     * @return array
     */
    public function processThumbnails(array $config)
    {
        $thumbnailPaths = [];
        if (!isset($config['thumbnailSizes'])) {
            return $thumbnailPaths;
        }

        // Decoding costs about four bytes a pixel and running out is a fatal error, not an exception:
        // a one-megabyte PNG declaring 30,000 x 30,000 ended the request after the file was moved and
        // before its row was written. Past the ceiling the original is kept, without thumbnails.
        $size = getimagesize($this->Path->fullPath());
        if ($size === false || $size[0] * $size[1] > ($config['maxPixels'] ?? self::MAX_PIXELS)) {
            return $thumbnailPaths;
        }

        foreach ($config['thumbnailSizes'] as $prefix => $thumbnailConfig) {
            $method = 'gd';
            if (!empty($config['thumbnailMethod'])) {
                $method = $config['thumbnailMethod'];
            }

            $this->ImageManager = ImageManager::usingDriver(
                self::DRIVERS[$method] ?? GdDriver::class,
            );

            $thumbnailPaths[] = $this->makeThumbnail($prefix, $thumbnailConfig);
        }

        return $thumbnailPaths;
    }

    /**
     * Rewrite an image in place without its metadata, turned the way its camera said to hold it.
     *
     * A photograph keeps its EXIF block through an upload, GPS position included, and these are
     * often pictures of children: the cropper in the browser re-encodes what it sends, but a file
     * posted any other way arrived with its location intact. Decoding applies the orientation the
     * camera recorded (or the picture would turn sideways once that note is gone), and `strip`
     * leaves every metadata block out of what is written back.
     *
     * Past the pixel ceiling nothing is decoded and the file is left as it is: see cleanOrRemove().
     *
     * @return bool Whether the file was rewritten.
     */
    public static function rewriteWithoutMetadata(string $path, string $method = 'gd', int $quality = 90): bool
    {
        $size = getimagesize($path);
        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            return false;
        }

        ImageManager::usingDriver(self::DRIVERS[$method] ?? GdDriver::class, autoOrientation: true, strip: true)
            ->decodePath($path)
            ->save($path, quality: $quality);

        return true;
    }

    /**
     * {@see self::rewriteWithoutMetadata()}, or the file is deleted and an exception thrown: whoever calls
     * this keeps no picture that may still carry the place it was taken.
     *
     * @throws \Proffer\Exception\UncleanImageException
     */
    public static function cleanOrRemove(string $path, string $method = 'gd'): void
    {
        $previous = null;
        try {
            if (self::rewriteWithoutMetadata($path, $method)) {
                return;
            }
        } catch (Throwable $e) {
            $previous = $e;
        }
        if (is_file($path)) {
            unlink($path);
        }
        if (glob(dirname($path) . DS . '*') === []) {
            rmdir(dirname($path)); // Made for this picture alone.
        }

        throw new UncleanImageException(
            'The metadata could not be taken out of a picture, so it was not kept: ' . $path,
            0,
            $previous,
        );
    }

    /**
     * Generate and save the thumbnail
     *
     * @param string $prefix The thumbnail prefix
     * @param array $config Array of thumbnail config
     * @return string
     */
    public function makeThumbnail($prefix, array $config)
    {
        $defaultConfig = [
            // 100 is the largest file JPEG can write for no difference anybody sees at thumbnail size.
            'jpeg_quality' => 90,
            'upsize' => true,
        ];
        $config = array_merge($defaultConfig, $config);

        $width = !empty($config['w']) ? $config['w'] : null;
        $height = !empty($config['h']) ? $config['h'] : null;

        $image = $this->ImageManager->decodePath($this->Path->fullPath());

        if (!empty($config['orientate'])) {
            $image = $this->orientate($image);
        }

        if (!empty($config['crop'])) {
            $image = $this->thumbnailCrop($image, $width, $height);
        } elseif (!empty($config['fit'])) {
            $image = $this->thumbnailFit($image, $width, $height);
        } elseif (!empty($config['custom'])) {
            $image = $this->thumbnailCustom($image, $config['custom'], $config['params']);
        } else {
            $image = $this->thumbnailResize($image, $width, $height, $config['upsize']);
        }

        unset($config['crop'], $config['w'], $config['h'], $config['custom'], $config['params'], $config['orientate']);

        $image->save($this->Path->fullPath($prefix), quality: $config['jpeg_quality']);

        return $this->Path->fullPath($prefix);
    }

    /**
     * Crop an image to a certain size from the centre of the image
     *
     * @see https://image.intervention.io/v3/modifying/resizing#cropping-images
     *
     * @param \Intervention\Image\Interfaces\ImageInterface $image Image instance
     * @param int $width Desired width in pixels
     * @param int $height Desired height in pixels
     *
     * @return \Intervention\Image\Interfaces\ImageInterface
     */
    protected function thumbnailCrop(ImageInterface $image, $width, $height)
    {
        // Version 2 cropped from the centre when given no coordinates; version 4 defaults to the
        // top-left corner, so the old behaviour has to be asked for.
        return $image->crop($width, $height, alignment: Alignment::CENTER);
    }

    /**
     * Resize and crop to find the best fitting aspect ratio
     *
     * @see https://image.intervention.io/v3/modifying/resizing#fitted-resizing
     *
     * @param \Intervention\Image\Interfaces\ImageInterface $image Image instance
     * @param int $width Desired width in pixels
     * @param int $height Desired height in pixels
     *
     * @return \Intervention\Image\Interfaces\ImageInterface
     */
    protected function thumbnailFit(ImageInterface $image, $width, $height)
    {
        // `fit()` in version 2; `cover()` in version 4. Same thing: fill the box, crop the excess.
        return $image->cover($width, $height);
    }

    /**
     * Resize current image
     *
     * @see http://image.intervention.io/api/resize
     *
     * @param \Intervention\Image\Interfaces\ImageInterface $image Image instance
     * @param int $width Desired width in pixels
     * @param int $height Desired height in pixels
     * @param bool $upsize if false the image will not be upsized
     *
     * @return \Intervention\Image\Interfaces\ImageInterface
     */
    protected function thumbnailResize(ImageInterface $image, $width, $height, $upsize)
    {
        /*
         * Version 2 said "resize, and constrain the aspect ratio", with a second constraint to
         * forbid growing a small image. Version 4 names both outright: `scale()` keeps the ratio,
         * `scaleDown()` keeps it and never enlarges. `resize()` still exists in version 4 and
         * means something else entirely -- it stretches to the exact box -- so this is the one
         * rename where reading the old name across would have silently distorted every thumbnail.
         */
        return $upsize
            ? $image->scale($width, $height)
            : $image->scaleDown($width, $height);
    }

    /**
     * Call any method from the intervention library
     *
     * @see http://image.intervention.io/
     *
     * @param \Intervention\Image\Interfaces\ImageInterface $image Image instance
     * @param string $custom Method you want to call
     * @param array $params Array of parameters to pass to the method
     *
     * @return \Intervention\Image\Interfaces\ImageInterface
     */
    protected function thumbnailCustom(ImageInterface $image, $custom, $params)
    {
        if (method_exists($image, $custom)) {
            // Was `call_user_func_array($image->{$custom}(), $params)`, which called the method
            // with no arguments and then tried to call its *return value* with them. It can only
            // ever have worked for a method that needed nothing and returned something callable.
            return $image->{$custom}(...$params);
        }

        return $image;
    }

    /**
     * EXIF orientate the current image
     *
     * @see https://image.intervention.io/v3/modifying/effects#image-orientation
     *
     * @param \Intervention\Image\Interfaces\ImageInterface $image Image instance
     * @return \Intervention\Image\Interfaces\ImageInterface
     */
    protected function orientate(ImageInterface $image)
    {
        return $image->orient();
    }
}
