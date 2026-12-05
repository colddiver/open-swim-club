<?php
declare(strict_types=1);

/**
 * ProfferPath
 * Class for building, managing and finding paths to uploaded files
 *
 * @author David Yell <neon1024@gmail.com>
 */

namespace Proffer\Lib;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\Utility\Text;
use Psr\Http\Message\UploadedFileInterface;

class ProfferPath implements ProfferPathInterface
{
    protected $root;

    protected $table;

    protected $field;

    protected $seed;

    protected $filename;

    protected $prefixes = [];

    /**
     * Construct the class and setup the defaults
     *
     * @param \Cake\ORM\Table $table Instance of the table
     * @param \Cake\Datasource\EntityInterface $entity Instance of the entity data
     * @param string $field The name of the upload field
     * @param array $settings Array of settings for the upload field
     */
    public function __construct(Table $table, EntityInterface $entity, $field, array $settings)
    {
        if (isset($settings['root'])) {
            $this->setRoot($settings['root']);
        } else {
            $this->setRoot(WWW_ROOT . 'files');
        }

        $this->setTable($table->getAlias());
        $this->setField($field);
        $this->setSeed($this->generateSeed($entity->get($settings['dir'])));

        if (isset($settings['thumbnailSizes'])) {
            $this->setPrefixes($settings['thumbnailSizes']);
        }

        if ($entity->get($field) instanceof UploadedFileInterface) {
            $this->setFilename($entity->get($field)->getClientFilename());
        } else {
            $this->setFilename($entity->get($field));
        }
    }

    /**
     * Get the root
     *
     * @return string
     */
    public function getRoot()
    {
        return $this->root;
    }

    /**
     * Set the root
     *
     * @param string $root The absolute path to the root of your upload folder, all
     * files will be uploaded under this path.
     * @return void
     */
    public function setRoot($root)
    {
        $this->root = $root;
    }

    /**
     * Get the table
     *
     * @return string
     */
    public function getTable()
    {
        return $this->table;
    }

    /**
     * Set the table
     *
     * @param string $table The name of the table the behaviour is dealing with.
     * @return void
     */
    public function setTable($table)
    {
        $this->table = strtolower($table);
    }

    /**
     * Get the field
     *
     * @return string
     */
    public function getField()
    {
        return $this->field;
    }

    /**
     * Set the field
     *
     * @param string $field The name of the upload field
     * @return void
     */
    public function setField($field)
    {
        $this->field = $field;
    }

    /**
     * Get the seed
     *
     * @return string
     */
    public function getSeed()
    {
        return $this->seed;
    }

    /**
     * Set the seed
     *
     * @param string $seed The seed string used to create a folder for the uploaded files
     * @return void
     */
    public function setSeed($seed)
    {
        $this->seed = self::isSafeSegment($seed) ? $seed : Text::uuid();
    }

    /**
     * Get the filename
     *
     * @return string
     */
    public function getFilename()
    {
        return $this->filename;
    }

    /**
     * Set the filename or pull it from the upload array
     *
     * @param string|array $filename The name of the actual file including it's extension
     * @return void
     */
    public function setFilename($filename)
    {
        if (is_array($filename) && isset($filename['name'])) {
            $filename = $filename['name'];
        }
        // Only ever a name inside the folder: a stored or posted `../x` must not climb out of it.
        if (is_string($filename) && $filename !== '') {
            $filename = basename(str_replace('\\', '/', $filename));
        }
        $this->filename = $filename;
    }

    /**
     * Whether a value may be used as one directory name under the upload root.
     *
     * The seed is stored in the record and has, in more than one host, come back from a form: a
     * `photo_dir` of `../../evil` put a member's upload, PHP and all, outside its folder and let a
     * removal empty any directory the web server could write to. Proffer generates UUIDs; anything
     * with a dot, a slash or a backslash is refused rather than cleaned.
     *
     * @param mixed $value The candidate seed
     * @return bool
     */
    public static function isSafeSegment(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $value) === 1;
    }

    /**
     * Get all the thumbnail size prefixes
     *
     * @return array
     */
    public function getPrefixes()
    {
        return $this->prefixes;
    }

    /**
     * Take the configured thumbnail sizes and store the prefixes
     *
     * @param array $thumbnailSizes The 'thumbnailSizes' dimension of the behaviour configuration array
     * @return void
     */
    public function setPrefixes(array $thumbnailSizes)
    {
        foreach ($thumbnailSizes as $prefix => $dimensions) {
            array_push($this->prefixes, $prefix);
        }
    }

    /**
     * Create a path seed value.
     *
     * @param string $seed The current seed if there is one
     * @return string
     */
    public function generateSeed($seed = null)
    {
        if ($seed && self::isSafeSegment($seed)) {
            return $seed;
        }

        return Text::uuid();
    }

    /**
     * Return the complete absolute path to an upload. If it's an image with thumbnails you can pass the prefix to
     * get the path to the prefixed thumbnail file.
     *
     * @param string $prefix Thumbnail prefix
     * @return string
     */
    public function fullPath($prefix = null)
    {
        if ($prefix) {
            return $this->getFolder() . $prefix . '_' . $this->getFilename();
        }

        return $this->getFolder() . $this->getFilename();
    }

    /**
     * Return the absolute path to the containing parent folder where all the files will be uploaded
     *
     * @return string
     */
    public function getFolder()
    {
        $table = $this->getTable();
        $table = !empty($table) ? $table . DS : null;

        $seed = $this->getSeed();
        $seed = !empty($seed) ? $seed . DS : null;

        return $this->getRoot() . DS . $table . $this->getField() . DS . $seed;
    }

    /**
     * Check if the upload folder has already been created and if not create it
     *
     * @return bool
     */
    public function createPathFolder()
    {
        if (!file_exists($this->getFolder())) {
            // Group-writable, not world-writable: the web server and the CLI share a group.
            return mkdir($this->getFolder(), 0775, true) || is_dir($this->getFolder());
        }

        return true;
    }

    /**
     * Clear out a folder and optionally delete it
     *
     * @param string $folder Absolute path to the folder
     * @param bool $rmdir If you want to remove the folder as well
     * @return bool
     */
    public function deleteFiles(string $folder, bool $rmdir = false): bool
    {
        // Only a seed folder of this table and field, never what a stored path happens to resolve to.
        $base = realpath($this->getRoot() . DS . $this->getTable() . DS . $this->getField());
        $real = realpath($folder);
        if ($base === false || $real === false || dirname($real) !== $base) {
            return false;
        }
        $folder = $real;

        $deleted = true;
        foreach (glob($folder . DS . '*') ?: [] as $file) {
            $deleted = unlink($file) && $deleted;
        }

        if ($rmdir && $deleted) {
            $deleted = rmdir($folder);
        }

        return $deleted;
    }
}
