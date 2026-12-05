<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Photographs attached to anything.
 *
 * Added for a coach photographing the workout off the whiteboard at the side of a pool, which is
 * the only record of the session once it is wiped. But a meet wants its podium shots, an event its
 * photographs and a club asset its condition on the day it was bought, and three more tables of
 * four columns each is three more upload controllers to keep in step.
 *
 * So it is `model` + `foreign_key`, the shape this schema already uses for anything that attaches
 * to more than one thing -- content_translations, payment_items, club_expenses, club_revenues.
 * `foreign_key` is a varchar because the ids it points at are not all of one type: a practice is an
 * integer and a membership is a UUID.
 *
 * Not `cms_media_items`: a media item's name is the site-wide `{{img.<name>}}` token key, unique
 * and translated, and a season of whiteboard snapshots does not belong in the namespace the CMS
 * picks images from.
 */
class AddContentPhotos extends BaseMigration
{
    public function up(): void
    {
        $this->table('content_photos')
            ->addColumn('model', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('foreign_key', 'string', ['limit' => 36, 'null' => false])
            ->addColumn('file_path', 'string', ['limit' => 500, 'null' => false])
            ->addColumn('caption', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('display_order', 'integer', [
                'null' => false, 'default' => 0, 'signed' => false,
            ])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addColumn('created_by', 'char', ['limit' => 36, 'null' => true])
            ->addColumn('modified', 'datetime', ['null' => true])
            ->addColumn('modified_by', 'char', ['limit' => 36, 'null' => true])
            ->addIndex(['model', 'foreign_key', 'display_order'], ['name' => 'idx_content_photo_owner'])
            ->create();
    }

    public function down(): void
    {
        $this->table('content_photos')->drop()->save();
    }
}
