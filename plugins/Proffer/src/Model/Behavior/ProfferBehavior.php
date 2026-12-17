<?php
declare(strict_types=1);

/**
 * Proffer
 * An upload behavior plugin for CakePHP 3
 *
 * @author David Yell <neon1024@gmail.com>
 */

namespace Proffer\Model\Behavior;

use ArrayObject;
use Cake\Database\TypeFactory;
use Cake\Datasource\EntityInterface;
use Cake\Event\Event;
use Cake\Event\EventInterface;
use Cake\Log\Log;
use Cake\ORM\Behavior;
use Cake\Utility\Text;
use Proffer\Exception\CannotUploadFileException;
use Proffer\Exception\InvalidClassException;
use Proffer\Exception\UncleanImageException;
use Proffer\Lib\ImageTransform;
use Proffer\Lib\ImageTransformInterface;
use Proffer\Lib\ProfferPath;
use Proffer\Lib\ProfferPathInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/**
 * Proffer behavior
 */
class ProfferBehavior extends Behavior
{
    /**
     * Build the behaviour
     *
     * @param array $config Passed configuration
     *
     * @return void
     */
    public function initialize(array $config): void
    {
        TypeFactory::map('proffer.file', \Proffer\Database\Type\FileType::class);

        $schema = $this->_table->getSchema();
        foreach (array_keys($this->getConfig()) as $field) {
            if ($schema->hasColumn($field)) {
                $schema->setColumnType($field, 'proffer.file');
            }
        }

        $this->_table->setSchema($schema);
    }

    /**
     * beforeMarshal event
     *
     * If a field is allowed to be empty as defined in the validation it should be unset to prevent processing
     *
     * @param \Cake\Event\EventInterface $event Event instance
     * @param \ArrayObject $data Data to process
     * @param \ArrayObject $options Array of options for event
     *
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options)
    {
        foreach ($this->getConfig() as $field => $settings) {
            if (!is_array($settings)) {
                continue;
            }

            // Where a file lives is Proffer's to decide, never the request's. The folder field and a
            // filename posted as text both arrived from forms (a hidden `photo_dir`, a `photo` string)
            // and named paths outside the upload root: a member's PHP file written under webroot, a
            // removal that emptied any folder the web server could write to. Only an upload may
            // change the field; code that must set either value does so on the entity, after marshal.
            if (!empty($settings['dir'])) {
                unset($data[$settings['dir']]);
            }
            if (isset($data[$field]) && !$data[$field] instanceof UploadedFileInterface) {
                unset($data[$field]);
            }

            if (!isset($data[$field])) {
                continue;
            }
            /** @var \Laminas\Diactoros\UploadedFile $upload */
            $upload = $data[$field];
            if (
                $this->_table->getValidator()->isEmptyAllowed($field, false) &&
                $upload instanceof UploadedFileInterface &&
                $upload->getError() === UPLOAD_ERR_NO_FILE
            ) {
                unset($data[$field]);
            }
        }
    }

    /**
     * beforeSave method
     *
     * Hook the beforeSave to process the request data
     *
     * @param \Cake\Event\EventInterface $event The event
     * @param \Cake\Datasource\EntityInterface $entity The entity
     * @param \ArrayObject $options Array of options
     * @param \Proffer\Lib\ProfferPathInterface|null $path Inject an instance of ProfferPath
     *
     * @return void
     * @throws \Exception
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options, ?ProfferPathInterface $path = null): void
    {
        foreach ($this->getConfig() as $field => $settings) {
            // Each upload field is configured with an array; other keys (CakePHP's `className`)
            // name no field.
            if (!is_array($settings)) {
                continue;
            }
            if ($entity->has($field) && $entity->get($field) instanceof UploadedFileInterface) {
                if ($entity->get($field)->getError() === UPLOAD_ERR_OK) {
                    try {
                        $this->process($field, $settings, $entity, $path);
                    } catch (UncleanImageException $e) {
                        Log::warning($e->getMessage(), ['exception' => $e]);
                        $message = $settings['uncleanMessage'] ?? fn(): string => 'This picture could not be read.';
                        $entity->setError($field, $message());
                        $event->setResult(false);
                        $event->stopPropagation();

                        return;
                    }
                } else {
                    if (empty($settings['skipEmpty'])) {
                        throw new \Exception("Cannot find anything to process for the field `$field`");
                    }
                }
            }
        }
    }

    /**
     * Process any uploaded files, generate paths, move the files and kick off thumbnail generation if it's an image
     *
     * @param string $field The upload field name
     * @param array $settings Array of upload settings for the field
     * @param \Cake\Datasource\EntityInterface $entity The current entity to process
     * @param \Proffer\Lib\ProfferPathInterface|null $path Inject an instance of ProfferPath
     *
     * @return void
     * @throws \Exception If the file cannot be renamed / moved to the correct path
     */
    protected function process($field, array $settings, EntityInterface $entity, ?ProfferPathInterface $path = null)
    {
        $path = $this->createPath($entity, $field, $settings, $path);

        if ($entity->get($field) instanceof UploadedFileInterface && !\is_array($entity->get($field))) {
            $uploadList = [$entity->get($field)];
        } else {
            $uploadList = $entity->get($field);
        }

        foreach ($uploadList as $upload) {
            /** @var \Laminas\Diactoros\UploadedFile $upload */
            try {
                // `accept` decides from the bytes what the file is, and the name it is stored under
                // follows from that, never from the client's filename: a `photo.php` is refused, and
                // a JPEG called `IMG_0042` is stored as a .jpg.
                if (isset($settings['accept'])) {
                    $tmp = (string)$upload->getStream()->getMetadata('uri');
                    $extension = $tmp !== '' ? ($settings['accept'])($tmp) : null;
                    if ($extension === null || preg_match('/^[a-z0-9]{1,8}$/', $extension) !== 1) {
                        throw new CannotUploadFileException(
                            "The upload for `$field` is not a type this field accepts.",
                        );
                    }
                    $path->setFilename(Text::uuid() . '.' . $extension);
                }

                $upload->moveTo($path->fullPath());

                if (!empty($settings['stripMetadata'])) {
                    // A picture that still says where it was taken is not kept: it is refused, and whoever
                    // sent it can save it again.
                    ImageTransform::cleanOrRemove($path->fullPath(), $settings['thumbnailMethod'] ?? 'gd');
                }

                $entity->set($field, $path->getFilename());
                $entity->set($settings['dir'], $path->getSeed());

                $this->createThumbnails($entity, $settings, $path);
            } catch (\Exception $e) {
                throw $e;
            }
        }

        unset($path);
    }

    /**
     * Load a path class instance and create the path for the uploads to be moved into
     *
     * @param \Cake\Datasource\EntityInterface $entity Instance of the entity
     * @param string $field The upload field name
     * @param array $settings Array of upload settings for the field
     * @param \Proffer\Lib\ProfferPathInterface|null $path Inject an instance of ProfferPath
     *
     * @return \Proffer\Lib\ProfferPathInterface
     * @throws \Proffer\Exception\InvalidClassException If the custom class doesn't implement the interface
     */
    protected function createPath(EntityInterface $entity, $field, array $settings, ?ProfferPathInterface $path = null)
    {
        if (!empty($settings['pathClass'])) {
            $path = new $settings['pathClass']($this->_table, $entity, $field, $settings);
            if (!$path instanceof ProfferPathInterface) {
                throw new InvalidClassException("Class {$settings['pathClass']} does not implement the ProfferPathInterface.");
            }
        } elseif (!isset($path)) {
            $path = new ProfferPath($this->_table, $entity, $field, $settings);
        }

        $event = new Event('Proffer.afterPath', $entity, ['path' => $path]);
        $this->_table->getEventManager()->dispatch($event);
        if (!empty($event->getResult())) {
            $path = $event->getResult();
        }

        if (!$path->createPathFolder()) {
            throw new CannotUploadFileException("The folder for `$field` could not be created.");
        }

        return $path;
    }

    /**
     * Create a new image transform instance, and create any configured thumbnails; if the upload is an image and there
     * are thumbnails configured.
     *
     * @param \Cake\Datasource\EntityInterface $entity Instance of the entity
     * @param array $settings Array of upload field settings
     * @param \Proffer\Lib\ProfferPathInterface $path Instance of the path class
     *
     * @return void
     * @throws \Proffer\Exception\InvalidClassException If the transform class doesn't implement the interface
     */
    protected function createThumbnails(EntityInterface $entity, array $settings, ProfferPathInterface $path): void
    {
        // ImageTransform also refuses an image past its pixel ceiling, for the command's sake.
        if (!isset($settings['thumbnailSizes']) || getimagesize($path->fullPath()) === false) {
            return;
        }

        $imagePaths = [$path->fullPath()];

        if (!empty($settings['transformClass'])) {
            $imageTransform = new $settings['transformClass']($this->_table, $path);
            if (!$imageTransform instanceof ImageTransformInterface) {
                throw new InvalidClassException(
                    "Class {$settings['transformClass']} does not implement the ImageTransformInterface.",
                );
            }
        } else {
            $imageTransform = new ImageTransform($this->_table, $path);
        }

        $thumbnailPaths = $imageTransform->processThumbnails($settings);
        $imagePaths = array_merge($imagePaths, $thumbnailPaths);

        $eventData = ['path' => $path, 'images' => $imagePaths];
        $event = new Event('Proffer.afterCreateImage', $entity, $eventData);
        $this->_table->getEventManager()->dispatch($event);
    }

    /**
     * afterDelete method
     *
     * Remove images from records which have been deleted, if they exist
     *
     * @param \Cake\Event\EventInterface $event The passed event
     * @param \Cake\Datasource\EntityInterface $entity The entity
     * @param \ArrayObject $options Array of options
     * @param \Proffer\Lib\ProfferPathInterface $path Inject an instance of ProfferPath
     * @return void
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options, ?ProfferPathInterface $path = null)
    {
        foreach ($this->getConfig() as $field => $settings) {
            // getConfig() carries CakePHP's own 'className' => 'Proffer.Proffer'
            // alongside the configured upload fields, and this is the one loop in
            // the behaviour that reaches into $settings before checking anything
            // about $field -- so deleting any record of a table with this
            // behaviour died on "Cannot access offset of type string on string".
            if (!is_array($settings)) {
                continue;
            }

            $dir = $entity->get($settings['dir']);

            if (!empty($dir)) {
                if (!empty($settings['pathClass'])) {
                    $path = new $settings['pathClass']($this->_table, $entity, $field, $settings);
                } elseif (!isset($path)) {
                    $path = new ProfferPath($this->_table, $entity, $field, $settings);
                }

                $event = new Event('Proffer.beforeDeleteFolder', $entity, ['path' => $path]);
                $this->_table->getEventManager()->dispatch($event);
                $path->deleteFiles($path->getFolder(), true);
            }

            $path = null;
        }
    }
}
