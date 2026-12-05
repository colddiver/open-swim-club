<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\ServableImage;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\ORM\TableRegistry;

/**
 * Uploaded files that are not for everyone.
 *
 * The photographs under `webroot/files/` are of identifiable people, many of them children, and
 * nginx used to hand any of them to anyone who knew — or guessed — the path (audit finding F3).
 * The sensitive folders (`users/`, `practice_photos/`, `clubassets/`) are now `internal` in nginx:
 * a direct request for one gets a 404, and the only way in is through an action here, which checks
 * for a signed-in identity first and then hands the file back to nginx with `X-Accel-Redirect` so
 * the bytes never pass through PHP.
 *
 * What stays public is served the old way, straight from nginx: store product photos (meant to be
 * seen) and meet documents (attached to public meet pages). A coach's photograph is the one member
 * photo shown on a public page — the coaches list — so it has its own action here that serves it
 * without a sign-in, but only for someone who is actually a coach.
 *
 * The feedback plugin's screenshot action is the same idea done first; this generalises it to the
 * three photo folders and adds the X-Accel handoff.
 *
 * @property \Authorization\Controller\Component\AuthorizationComponent $Authorization
 */
class MediaController extends AppController
{
    /**
     * A member's photograph. Any signed-in member may see it; the roster and the profile pages are
     * where it is shown, and both are behind a sign-in already.
     */
    public function member(string $userId): Response
    {
        $this->_requireIdentity();

        $user = TableRegistry::getTableLocator()->get('Users')
            ->unhydratedFind()
            ->select(['photo', 'photo_dir'])
            ->where(['Users.id' => $userId])
            ->first();

        if (!$user || empty($user['photo']) || empty($user['photo_dir'])) {
            throw new NotFoundException();
        }

        return $this->_serve('files/users/photo/' . $user['photo_dir'] . '/' . $user['photo'], 'files/users/photo');
    }

    /**
     * A coach's photograph, for the public coaches list -- the one place a member photo is shown to
     * the whole internet, and only ever for a coach, who is listed there by name in any case. No
     * sign-in, but the person must actually coach this or a past season, so this is not a way to
     * read any member's photo without signing in.
     */
    public function coach(string $userId): Response
    {
        $this->Authorization->skipAuthorization();

        $isCoach = TableRegistry::getTableLocator()->get('ClubCoaches')
            ->exists(['user_id' => $userId]);
        if (!$isCoach) {
            throw new NotFoundException();
        }

        $user = TableRegistry::getTableLocator()->get('Users')
            ->unhydratedFind()
            ->select(['photo', 'photo_dir'])
            ->where(['Users.id' => $userId])
            ->first();

        if (!$user || empty($user['photo']) || empty($user['photo_dir'])) {
            throw new NotFoundException();
        }

        return $this->_serve('files/users/photo/' . $user['photo_dir'] . '/' . $user['photo'], 'files/users/photo');
    }

    /**
     * A content photo (today, a coach's photograph of the practice board). Members-only, matching
     * the practice pages the photos hang off.
     */
    public function content(int $id): Response
    {
        $this->_requireIdentity();

        $photo = TableRegistry::getTableLocator()->get('ContentPhotos')
            ->unhydratedFind()
            ->select(['file_path'])
            ->where(['ContentPhotos.id' => $id])
            ->first();

        if (!$photo) {
            throw new NotFoundException();
        }

        return $this->_serve(ltrim((string)$photo['file_path'], '/'), 'files/practice_photos');
    }

    /**
     * A club-asset photograph. Not personal data, but admin-facing content that has no reason to be
     * on the open web, so it is behind a sign-in like the rest.
     */
    public function clubAsset(int $id): Response
    {
        $this->_requireIdentity();

        $asset = TableRegistry::getTableLocator()->get('ClubAssets')
            ->unhydratedFind()
            ->select(['photo', 'photo_dir'])
            ->where(['ClubAssets.id' => $id])
            ->first();

        if (!$asset || empty($asset['photo']) || empty($asset['photo_dir'])) {
            throw new NotFoundException();
        }

        return $this->_serve(
            'files/clubassets/photo/' . $asset['photo_dir'] . '/' . $asset['photo'],
            'files/clubassets/photo',
        );
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    private function _requireIdentity(): void
    {
        $this->Authorization->skipAuthorization();
        if ($this->request->getAttribute('identity') === null) {
            throw new NotFoundException();
        }
    }

    /**
     * Hand one file under `webroot/files/` back to the caller.
     *
     * Behind nginx (production and the dev container) the file is streamed by nginx itself through
     * `X-Accel-Redirect`, so a large image never occupies a PHP worker. Where there is no nginx --
     * the built-in server, the test runner -- `Media.xAccel` is turned off and PHP streams the
     * bytes, which is how the tests can read the body back.
     *
     * @param string $relativePath Path under the web root, e.g. `files/users/photo/ab/cd.jpg`.
     *   The segments come from the database, never from the request, but the file is still resolved
     *   and confirmed to sit inside `$within` before anything is served.
     * @param string $within The folder this kind of file lives in. Confining to `webroot/files` was
     *   not enough: a member's `photo_dir` of `../../practice_photos/7` once made the public coach
     *   action serve a members-only practice photo.
     */
    private function _serve(string $relativePath, string $within): Response
    {
        /*
         * What may be served is what may be stored, from one list.
         *
         * This was a private constant here, and the upload endpoint kept its own -- a longer
         * one, with `heic` and `avif` on it. Those were accepted, written to disk, and then
         * 404ed here every time anybody looked at them. Two lists that had to agree, with
         * nothing to notice they had stopped. FB-0036.
         */
        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
        $type = ServableImage::mimeForExtension($extension);
        if ($type === null) {
            throw new NotFoundException();
        }

        $filesRoot = realpath(WWW_ROOT . str_replace('/', DIRECTORY_SEPARATOR, $within));
        $absolute = realpath(WWW_ROOT . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if (
            $absolute === false
            || $filesRoot === false
            || !str_starts_with($absolute, $filesRoot . DIRECTORY_SEPARATOR)
        ) {
            throw new NotFoundException();
        }

        $response = $this->response
            ->withType($type)
            ->withHeader('Cache-Control', 'private, max-age=3600')
            ->withHeader('X-Content-Type-Options', 'nosniff');

        // The bytes stay off PHP's hands wherever an nginx sits in front: the action has done the
        // one thing PHP is needed for -- the identity check -- and the internal location streams
        // the file. `/` + the same relative path is what nginx's `internal` block matches.
        if (Configure::read('Media.xAccel', true)) {
            return $response->withHeader('X-Accel-Redirect', '/' . $relativePath);
        }

        return $response->withFile($absolute);
    }
}
