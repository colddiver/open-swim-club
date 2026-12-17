<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;

/**
 * The rich editor's image upload: a picture pasted or dropped into a page or a workout goes to the
 * media library. Superusers, executives and coaches (config/permissions.php).
 *
 * Outside /admin, because coaches write workouts and whoever reaches /admin must use two-factor.
 * The rest of the media library stays there.
 */
class MediaUploadsController extends AppController
{
    use MediaUploadTrait {
        uploadMedia as private storeUpload;
    }

    /** POST, from the editor's script → {success, item} or {success: false, error}. */
    public function add(): ?Response
    {
        $this->request->allowMethod('ajax');

        return $this->storeUpload();
    }
}
