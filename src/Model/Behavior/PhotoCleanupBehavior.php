<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior;
use Proffer\Lib\ProfferPath;
use Psr\Http\Message\UploadedFileInterface;
use WeakMap;

/**
 * Deletes a record's old Proffer photo files once a new photo has replaced them, or once the user
 * asked for the photo to go (the `remove_photo` form field).
 *
 * The files go after the save has committed, never before. They used to be deleted in beforeSave,
 * so a save that then failed -- a validation rule, a decode Proffer could not finish -- left the
 * member with a row naming a photo that no longer existed. Proffer writes a replacement into the
 * same seed folder, so what is deleted is every file there that the saved row does not name.
 *
 * Add to a table:
 *   $this->addBehavior('PhotoCleanup', ['priority' => 5]);
 *   $this->addBehavior('Proffer.Proffer', ['photo' => [...]]);
 *
 * The entity must have 'remove_photo' in its _accessible array.
 */
class PhotoCleanupBehavior extends Behavior
{
    protected array $_defaultConfig = [
        'field'    => 'photo',
        'dirField' => 'photo_dir',
        'root'     => null,
    ];

    /**
     * Seed folders to tidy once each entity's save commits. Weak, so an entity whose save failed
     * and was dropped takes its entry with it, rather than leaving one an unrelated entity that
     * later gets the same object id could inherit.
     *
     * @var \WeakMap<\Cake\Datasource\EntityInterface, string>
     */
    private WeakMap $pending;

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->pending = new WeakMap();
    }

    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $field    = $this->getConfig('field');
        $dirField = $this->getConfig('dirField');

        $existingDir = $entity->getOriginal($dirField);
        $newFile     = $entity->get($field);
        $isNewUpload = $newFile instanceof UploadedFileInterface && $newFile->getError() === UPLOAD_ERR_OK;
        $removePhoto = !empty($entity->get('remove_photo'));

        if ($removePhoto && !$isNewUpload) {
            // "Remove Photo": the row stops naming one now, the files go once that is saved.
            $entity->set($field, null);
            $entity->set($dirField, null);
        }
        if (($removePhoto || $isNewUpload) && ProfferPath::isSafeSegment($existingDir)) {
            $this->pending[$entity] = (string)$existingDir;
        }

        // Always scrub the virtual field so it is never written to the DB.
        $entity->set('remove_photo', null);
    }

    public function afterSaveCommit(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $seed = $this->pending[$entity] ?? null;
        unset($this->pending[$entity]);
        if ($seed === null) {
            return;
        }

        $field = $this->getConfig('field');
        $folder = $this->folder() . DS . $seed;
        if (!is_dir($folder)) {
            return;
        }

        // What the saved row names stays: the new photo and its thumbnails, when Proffer put them in
        // the same folder. Everything else in it is what was replaced.
        $keep = [];
        $current = $entity->get($field);
        if (is_string($current) && $current !== '' && $entity->get($this->getConfig('dirField')) === $seed) {
            $keep[] = $current;
            foreach ($this->thumbnailPrefixes() as $prefix) {
                $keep[] = $prefix . '_' . $current;
            }
        }
        foreach (glob($folder . DS . '*') ?: [] as $file) {
            if (is_file($file) && !in_array(basename($file), $keep, true)) {
                unlink($file);
            }
        }
        if ($keep === [] && (glob($folder . DS . '*') ?: []) === []) {
            rmdir($folder);
        }
    }

    /**
     * The thumbnail prefixes Proffer writes for this field, read from its own configuration.
     *
     * @return list<string>
     */
    private function thumbnailPrefixes(): array
    {
        if (!$this->_table->hasBehavior('Proffer')) {
            return [];
        }
        $settings = $this->_table->behaviors()->get('Proffer')->getConfig($this->getConfig('field'));

        return is_array($settings) ? array_map('strval', array_keys($settings['thumbnailSizes'] ?? [])) : [];
    }

    private function folder(): string
    {
        $root = $this->getConfig('root') ?? WWW_ROOT . 'files';

        return rtrim($root, DS) . DS . strtolower($this->_table->getAlias()) . DS . $this->getConfig('field');
    }
}
