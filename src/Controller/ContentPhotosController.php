<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Table\ContentPhotosTable;
use App\Service\PhotoOwners;
use App\Service\ServableImage;
use Cake\Http\Response;
use Cake\Log\Log;
use Proffer\Exception\UncleanImageException;
use Proffer\Lib\ImageTransform;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/**
 * Upload, delete and reorder photographs attached to anything.
 *
 * One endpoint for every model that accepts photographs, which is the point of `content_photos` --
 * and the reason every action asks {@see \App\Service\PhotoOwners} whether this person may touch
 * this owner before it does anything at all. Hiding the widget is not the control; this is.
 *
 * Outside /admin deliberately: a coach photographs the whiteboard from the pool deck on their own
 * phone, and they are not administrators.
 *
 * Routes:
 *   POST /content-photos/upload/{model}/{foreignKey}    multipart field "photo"
 *   POST /content-photos/delete/{id}
 *   POST /content-photos/reorder/{model}/{foreignKey}   body: ids[]
 */
class ContentPhotosController extends AppController
{
    /**
     * Held as a property so the actions read `$this->ContentPhotos` rather than fetching each time.
     */
    protected ContentPhotosTable $ContentPhotos;

    /** A phone photograph is a few megabytes; twenty is room to spare and a bound on abuse. */
    private const MAX_BYTES = 20 * 1024 * 1024;

    /**
     * What a stored photograph and the directory holding it have to be, for nginx to serve them.
     *
     * The same two numbers `docker/entrypoint.sh` applies to everything under `webroot/files` at
     * every container start -- "Dirs: 775 (nginx needs execute to traverse), files: 664 (nginx
     * needs read to serve)". They are here as well because a file uploaded at ten in the morning
     * should not have to wait for the next restart to become readable. FB-0038.
     */
    private const FILE_MODE = 0664;
    private const DIR_MODE = 0775;

    public function initialize(): void
    {
        parent::initialize();
        $this->ContentPhotos = $this->fetchTable('ContentPhotos');
    }

    public function upload(string $model, string $foreignKey): Response
    {
        $this->request->allowMethod('post');
        $denied = $this->_deny($model, $foreignKey);
        if ($denied) {
            return $denied;
        }

        $upload = $this->_uploadedPhoto();
        if (!$upload) {
            return $this->_json(['success' => false, 'error' => __('No photo was received.')], 400);
        }
        /*
         * "Too large" said as "too large".
         *
         * These two errors are precisely the case the message below describes, and PHP raises them
         * before the body ever reaches this action -- so testing the error code first, as this did,
         * answered a file that was too big with the one message that says nothing arrived. The
         * limit is advertised on the drop zone; refusing against it and then denying it was the
         * reason is the sort of thing FB-0036 was full of.
         */
        $tooLarge = in_array($upload->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || ($upload->getSize() !== null && $upload->getSize() > self::MAX_BYTES);
        if ($tooLarge) {
            return $this->_json([
                'success' => false,
                'error' => __('That photo is larger than 20 MB.'),
            ], 400);
        }
        if ($upload->getError() !== UPLOAD_ERR_OK) {
            return $this->_json(['success' => false, 'error' => __('No photo was received.')], 400);
        }

        $relativeDir = PhotoOwners::directory($model) . '/' . $this->_safeSegment($foreignKey);
        $absoluteDir = WWW_ROOT . 'files' . DS . str_replace('/', DS, $relativeDir);
        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
            return $this->_json([
                'success' => false,
                'error' => __('The photo could not be stored.'),
            ], 500);
        }
        // The mode asked for above is only a request: `mkdir()` takes the umask off it, and php-fpm
        // inherits whatever umask started it. See _openToTheServer() for why that matters here.
        $this->_openToTheServer($absoluteDir, self::DIR_MODE);

        /*
         * Landed first, then identified from its own header.
         *
         * The name a browser sends is not evidence: a photograph off a phone is called `IMG_0042`
         * or `image` as often as `board.jpg`, and this used to refuse those outright while
         * accepting anything at all that ended in `.jpg`. What it is decides both whether it is
         * kept and what it is stored as, so the name it arrives under stops mattering -- which is
         * also why it is never part of the stored name.
         */
        $stem = uniqid('', true);
        $landed = $absoluteDir . DS . $stem . '.upload';
        try {
            $upload->moveTo($landed);
        } catch (Throwable $e) {
            // A failure here is the disk's, not the caller's, and an uncaught one would hand the
            // widget an HTML error page to parse as JSON -- reported to the coach as a network
            // error, which it is not.
            Log::error('Could not store an uploaded photo', ['exception' => $e]);

            return $this->_json([
                'success' => false,
                'error' => __('The photo could not be stored.'),
            ], 500);
        }

        $extension = ServableImage::extensionOfFile($landed);
        if ($extension === null) {
            $this->_removeFile($landed);

            return $this->_json([
                'success' => false,
                'error' => __('That is not an image file.'),
            ], 400);
        }

        $fileName = $stem . '.' . $extension;
        $stored = $absoluteDir . DS . $fileName;
        if (!rename($landed, $stored)) {
            $this->_removeFile($landed);

            return $this->_json([
                'success' => false,
                'error' => __('The photo could not be stored.'),
            ], 500);
        }
        try {
            // A phone writes where the picture was taken into it.
            ImageTransform::cleanOrRemove($stored);
        } catch (UncleanImageException $e) {
            Log::warning($e->getMessage(), ['exception' => $e]);

            return $this->_json(['success' => false, 'error' => ServableImage::uncleanMessage()], 400);
        }
        $this->_openToTheServer($stored, self::FILE_MODE);
        $filePath = '/files/' . $relativeDir . '/' . $fileName;

        /*
         * One past the last position, not the number of rows.
         *
         * This counted, and `delete()` does not renumber what is left, so the two disagreed as soon
         * as anybody removed a photograph. Three at positions 0, 1, 2; delete the first two; one row
         * survives at 2, `count()` says 1, and the new photograph is numbered 1 -- which
         * {@see \App\Model\Table\ContentPhotosTable::forOwner()} sorts in *front* of the one already
         * there, while the widget had just appended its thumbnail at the end. Put a photograph
         * somewhere, reload, find it somewhere else: the same complaint as the reorder bug in
         * FB-0036, from a different direction. A hole left in the numbering is harmless; a position
         * handed out twice is not. FB-0038.
         */
        $query = $this->ContentPhotos->unhydratedFind();
        $top = $query
            ->select(['top' => $query->func()->max('display_order')])
            ->where(['model' => $model, 'foreign_key' => $foreignKey])
            ->first()['top'] ?? null;
        // MAX over no rows is one row of NULL, which is the first photograph rather than position 1.
        $order = $top === null ? 0 : (int)$top + 1;

        $photo = $this->ContentPhotos->newEntity([
            'model' => $model,
            'foreign_key' => $foreignKey,
            'file_path' => $filePath,
            'display_order' => $order,
        ]);

        if (!$this->ContentPhotos->save($photo)) {
            // The row is the record; a file on disk with nothing pointing at it is litter.
            $this->_removeFile($absoluteDir . DS . $fileName);

            return $this->_json([
                'success' => false,
                'error' => __('The photo could not be stored.'),
            ], 500);
        }

        return $this->_json([
            'success' => true,
            'error' => null,
            'photo' => [
                'id' => $photo->get('id'),
                'url' => sprintf('/image/content/%s', $photo->get('id')),
                'display_order' => $order,
            ],
        ]);
    }

    public function delete(int $id): Response
    {
        $this->request->allowMethod('post');

        $photo = $this->ContentPhotos->find()->where(['id' => $id])->first();
        if ($photo === null) {
            return $this->_json(['success' => false, 'error' => __('Not found.')], 404);
        }
        $denied = $this->_deny((string)$photo->get('model'), (string)$photo->get('foreign_key'));
        if ($denied) {
            return $denied;
        }

        /*
         * The row first, and the file only once the row is gone.
         *
         * This removed the file, discarded what `delete()` returned and answered `success: true`
         * either way. A refused delete therefore left a row pointing at a file that no longer
         * existed: the thumbnail vanished from the gallery, and on the next page load it was back
         * as a broken image for ever, because MediaController finds the row and then cannot find
         * the file. Nothing can refuse a delete here today -- the table has no rules and no
         * `beforeDelete` -- so this is a hole rather than a live fault, and it is the shape of
         * every fault in FB-0036: it failed by saying it had worked. The store's copy of this
         * action checks; this one was written beside it and did not. FB-0038.
         */
        $absolute = WWW_ROOT . ltrim(str_replace('/', DS, (string)$photo->get('file_path')), DS);
        if (!$this->ContentPhotos->delete($photo)) {
            return $this->_json([
                'success' => false,
                'error' => __('The photo could not be deleted.'),
            ], 500);
        }
        $this->_removeFile($absolute);

        return $this->_json(['success' => true, 'error' => null]);
    }

    public function reorder(string $model, string $foreignKey): Response
    {
        $this->request->allowMethod('post');
        $denied = $this->_deny($model, $foreignKey);
        if ($denied) {
            return $denied;
        }

        /*
         * `ids`, which is what the gallery posts.
         *
         * This read `order` -- a key nothing has ever sent. `(array)null` is an empty array, the
         * loop below ran nought times, and the endpoint answered `success: true` to every reorder
         * without moving anything. Drag a photograph, watch it settle where you put it, reload the
         * page and find it back where it was, with no error anywhere to explain it. The store's
         * copy of the same widget talks to a different controller, which reads `ids`, and that is
         * the one that was right.
         */
        $order = (array)$this->request->getData('ids');
        foreach (array_values($order) as $position => $photoId) {
            // Scoped to this owner: an id from somewhere else must not be reordered into it.
            // The order of the pictures is not one for Change History.
            $this->ContentPhotos->updateAll(
                ['display_order' => $position],
                ['id' => (int)$photoId, 'model' => $model, 'foreign_key' => $foreignKey],
            );
        }

        return $this->_json(['success' => true, 'error' => null]);
    }

    /**
     * The file, from wherever this request carried it.
     *
     * A browser upload arrives in the uploaded-files array; CakePHP also merges it into the parsed
     * body, and that is the only one of the two an integration test can populate. Reading both
     * means the tests exercise this action rather than a stand-in for it.
     */
    private function _uploadedPhoto(): ?UploadedFileInterface
    {
        $upload = $this->request->getUploadedFile('photo');
        if ($upload instanceof UploadedFileInterface) {
            return $upload;
        }

        $fromBody = $this->request->getData('photo');

        return $fromBody instanceof UploadedFileInterface ? $fromBody : null;
    }

    private function _deny(string $model, string $foreignKey): ?Response
    {
        if (!PhotoOwners::isKnown($model)) {
            return $this->_json(['success' => false, 'error' => __('Not found.')], 404);
        }

        $identity = $this->request->getAttribute('identity');
        if (!PhotoOwners::mayManage($model, $foreignKey, $identity)) {
            return $this->_json([
                'success' => false,
                'error' => __('You are not able to change these photos.'),
            ], $identity === null ? 401 : 403);
        }

        return null;
    }

    /**
     * Remove a file, and do not make a fuss if it is already gone.
     *
     * The row is what the application reads; a file left behind is litter and a file missing is
     * harmless. Neither is worth failing a request that has otherwise done what was asked.
     */
    private function _removeFile(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        set_error_handler(static fn(): bool => true);
        unlink($path);
        restore_error_handler();
    }

    /**
     * Let the web server read what PHP has just written.
     *
     * The bytes of a members-only photograph are streamed by nginx, not by PHP: MediaController
     * checks the sign-in and then answers `X-Accel-Redirect: /files/practice_photos/...`, and
     * nginx opens the file itself. nginx does not run as the user php-fpm runs as -- which is the
     * whole reason `docker/entrypoint.sh` sets 775 on the directories and 664 on the files under
     * `webroot/files` at every container start -- so a file only php-fpm can read is a file nginx
     * opens and fails to, and a failed open is a **403**, not a 404.
     *
     * Nothing in this action set a mode. `move_uploaded_file()` leaves one derived from the umask
     * php-fpm happens to have been started with, `rename()` carries it across unchanged, and a
     * umask of 077 makes every photograph private to php-fpm the moment it is stored. The upload
     * answers `success`, the row is written, the thumbnail is requested, and nginx refuses it.
     *
     * That is FB-0038 exactly: `GET /image/content/2 403 (Forbidden)` on a photograph that had
     * just uploaded cleanly, beside an older one that rendered -- the older one having been
     * through a container restart, and the entrypoint's `chmod 664`, in between. It is also the
     * best reading of FB-0036's "I reloaded the page some time later and the photo was there".
     *
     * Asked for explicitly here, then, rather than inherited: the mode a photograph is stored
     * under should not depend on how the process that stored it was launched. A failure is logged
     * and not fatal -- the file is on disk and the row is worth writing either way, and on a
     * filesystem that does not carry modes at all there is nothing to fix.
     */
    private function _openToTheServer(string $path, int $mode): void
    {
        set_error_handler(static fn(): bool => true);
        $ok = chmod($path, $mode);
        restore_error_handler();

        if (!$ok) {
            Log::error(sprintf(
                'Could not set mode %o on %s; nginx may not be able to serve it.',
                $mode,
                $path,
            ));
        }
    }

    /** A path segment built from an id, with nothing in it that could climb out of the directory. */
    private function _safeSegment(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9-]/', '', $value) ?: '0';
    }
}
