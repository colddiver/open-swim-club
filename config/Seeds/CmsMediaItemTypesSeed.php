<?php
declare(strict_types=1);

use App\Seed\AppSeed;

/**
 * Seed the two CMS media item types.
 *
 * The `cms_media_item_types` table only has an id (no name/slug) — the meaning
 * is by convention: 1 = image (webroot/media/img), 2 = file (webroot/media/files),
 * as used by SettingsController::_mediaDirForType() / _mediaTypeFromMime().
 *
 * Without these rows a fresh install cannot store media at all (the FK on
 * cms_media_items.cms_media_item_type_id fails), which also blocks the Media
 * Library and the default-branding install. The Initial migration creates the
 * table but not the rows, and no other seeder covered them.
 *
 * Idempotent: skips once any type exists.
 */
class CmsMediaItemTypesSeed extends AppSeed
{
    public function run(): void
    {
        if ($this->ormTable('CmsMediaItemTypes')->find()->count() > 0) {
            return;
        }

        // Explicit ids 1 (image) and 2 (file) — the app relies on these values.
        $this->table('cms_media_item_types')
            ->insert([['id' => 1], ['id' => 2]])
            ->saveData();
    }
}
