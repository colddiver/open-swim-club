<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth\Staff;
use App\Model\Entity\CmsMediaItem;
use App\Service\ServableImage;
use App\Service\SvgSanitizer;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Utility\Text;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/**
 * Adding to the media library: from its own screens (Admin/Settings), and from the rich editor,
 * which coaches use as well (MediaUploads).
 */
trait MediaUploadTrait
{
    /** Allowed image extensions for the media library. */
    private const MEDIA_ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'avif'];

    /**
     * Whether the current user may upload an SVG. Only a superuser: an SVG is script-capable, so
     * the surface is kept to the one role that already holds the keys to everything (finding F7).
     */
    private function _mayUploadSvg(): bool
    {
        return Staff::isSuperuser($this->request->getAttribute('identity'));
    }

    /**
     * Returns disk path and web URL base for a given cms_media_item_type_id.
     * type 1 = image → webroot/media/img/
     * type 2 = file  → webroot/media/files/
     */
    private function _mediaDirForType(int $typeId): array
    {
        if ($typeId === 2) {
            return ['disk' => WWW_ROOT . 'media' . DS . 'files' . DS, 'url' => '/media/files/'];
        }

        return ['disk' => WWW_ROOT . 'media' . DS . 'img' . DS, 'url' => '/media/img/'];
    }

    /** Infers cms_media_item_type_id (1=image, 2=file) from a MIME type string. */
    private function _mediaTypeFromMime(string $mimeType): int
    {
        return str_starts_with($mimeType, 'image/') ? 1 : 2;
    }

    /**
     * Returns $base, or $base-2 / $base-3 / … when the name is already taken.
     * Media names double as token keys ({{img.name}}), so duplicates would
     * silently shadow each other. Only used for auto-derived names (drop wells).
     */
    private function _uniqueMediaName(string $base): string
    {
        $taken = [];
        foreach ($this->fetchTable('CmsMediaItems')->find('translations')->all() as $m) {
            foreach (($m->get('_translations') ?? []) as $translation) {
                if (!empty($translation->name)) {
                    $taken[$translation->name] = true;
                }
            }
            if (!empty($m->name)) {
                $taken[$m->name] = true;
            }
        }

        if (!isset($taken[$base])) {
            return $base;
        }
        $suffix = 2;
        while (isset($taken[$base . '-' . $suffix])) {
            $suffix++;
        }

        return $base . '-' . $suffix;
    }

    /**
     * Check an uploaded file and keep it under webroot/media. Every way into the library comes
     * through here, so that they all have the same rules.
     *
     * @param int|null $typeId The item's type when its file is replaced; worked out from the file otherwise.
     * @param list<string> $allowed
     * @return array{cms_media_item_type_id: int, file_name: string, file_path: string, mime_type: string, file_size: int}|string
     *   What to record on the item (CmsMediaItem::FILE_FIELDS), or why the file was refused.
     */
    private function _storeMediaFile(
        ?UploadedFileInterface $file,
        ?int $typeId = null,
        array $allowed = self::MEDIA_ALLOWED_EXT,
    ): array|string {
        if ($file === null || $file->getError() !== UPLOAD_ERR_OK) {
            return __('No file uploaded or upload error occurred.');
        }
        $ext = strtolower(pathinfo((string)$file->getClientFilename(), PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            return __('File type not allowed. Permitted: {0}', implode(', ', $allowed));
        }
        if ($ext === 'svg' && !$this->_mayUploadSvg()) {
            // SVG is script-capable; only a superuser may add one (audit finding F7).
            return __('SVG images can only be uploaded by a superuser. Please use PNG, WebP or AVIF.');
        }

        $mime = (string)$file->getClientMediaType();
        $typeId ??= $this->_mediaTypeFromMime($mime);
        $dir = $this->_mediaDirForType($typeId);
        $fileName = Text::uuid() . '.' . $ext;
        $fullPath = $dir['disk'] . $fileName;
        try {
            $file->moveTo($fullPath);
            chmod($fullPath, 0644);
        } catch (Throwable $e) {
            return __('Could not write file: {0}', $e->getMessage());
        }
        // Strip anything executable from the SVG; reject it if it is not a real SVG.
        if ($ext === 'svg' && !SvgSanitizer::cleanFile($fullPath)) {
            $this->_deleteMediaFile($dir['url'] . $fileName);

            return __('That SVG could not be read as an image and was not saved.');
        }
        // A phone writes where the picture was taken into it, and the library is public.
        if ($ext !== 'svg' && !ServableImage::withoutMetadata($fullPath)) {
            $this->_deleteMediaFile($dir['url'] . $fileName);

            return ServableImage::uncleanMessage();
        }

        return [
            'cms_media_item_type_id' => $typeId,
            'file_name' => $fileName,
            'file_path' => $dir['url'] . $fileName,
            'mime_type' => $mime,
            'file_size' => (int)filesize($fullPath),
        ];
    }

    /**
     * Delete an item's file, if it is one of the library's. An item can name a file that is not: the
     * logo and icon the site is shipped with are under /img, and stay there to be gone back to.
     */
    private function _deleteMediaFile(string $webPath): void
    {
        $library = realpath(WWW_ROOT . 'media');
        $file = realpath(WWW_ROOT . ltrim($webPath, '/'));
        if ($library !== false && $file !== false && is_file($file) && str_starts_with($file, $library . DS)) {
            unlink($file);
        }
    }

    /**
     * Upload a new media item. Supports both regular POST (redirects) and
     * AJAX POST with X-Requested-With header (returns JSON).
     */
    public function uploadMedia(): ?Response
    {
        $this->request->allowMethod('post');

        $added = $this->_addToLibrary();

        if ($this->request->is('ajax')) {
            $this->disableAutoRender();
            $body = is_array($added)
                ? ['success' => true, 'item' => $added]
                : ['success' => false, 'error' => $added];
            $this->response = $this->_json($body);

            return null;
        }

        if (is_array($added)) {
            $this->Flash->success(__('"{0}" has been added to the media library.', $added['name']));
        } else {
            $this->Flash->error($added);
        }

        return $this->redirect(['action' => 'media']);
    }

    /**
     * Check the posted file, put it on disk and record it.
     *
     * @return array<string, mixed>|string What was added, or why nothing was.
     */
    private function _addToLibrary(): array|string
    {
        $name = trim($this->request->getData('name', ''));
        if ($name === '') {
            return __('Name is required.');
        }
        if ($this->request->getData('auto_unique')) {
            // Name was derived from the file name (drop well) — de-duplicate
            // instead of creating a second item that shadows the same token.
            $name = $this->_uniqueMediaName($name);
        }

        $stored = $this->_storeMediaFile($this->request->getUploadedFile('media_file'));
        if (is_string($stored)) {
            return $stored;
        }

        $table = $this->fetchTable('CmsMediaItems');
        $description = $this->request->getData('description', '');
        $translations = [];
        foreach (Configure::read('App.configuredLocales', ['en']) as $locale) {
            $translations[$locale] = ['name' => $name, 'description' => $description];
        }
        $item = $table->newEntity(
            ['_translations' => $translations] + $stored,
            ['accessibleFields' => CmsMediaItem::FILE_FIELDS],
        );
        if (!$table->save($item)) {
            $this->_deleteMediaFile($stored['file_path']);

            // 'uniqueName' is the rule declared in CmsMediaItemsTable::buildRules().
            // This previously looked for 'isUnique', a rule that never existed,
            // so a duplicate name always reported the generic message.
            return $item->getErrors()['name']['uniqueName']
                ?? __('Media item could not be saved. Please try again.');
        }

        return [
            'id' => $item->get('id'),
            // The entity is saved through _translations only, so the
            // name/description properties are never populated on it —
            // report the values that were actually written.
            'name' => $name,
            'description' => $description,
            'file_path' => $item->get('file_path'),
            'mime_type' => $item->get('mime_type'),
        ];
    }
}
