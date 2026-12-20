<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * `place_types.created_by` and `modified_by` hold an account's id, which is a UUID.
 *
 * They were the only two made as integers, so adding or changing a type of place failed for everybody.
 * Nothing could ever be written there; a number left by anything else names nobody.
 */
class PlaceTypesKnowTheirAuthor extends BaseMigration
{
    public function up(): void
    {
        $this->emptied();
        $this->table('place_types')
            ->changeColumn('created_by', 'uuid', ['null' => true, 'default' => null])
            ->changeColumn('modified_by', 'uuid', ['null' => true, 'default' => null])
            ->update();
    }

    public function down(): void
    {
        $this->emptied();
        $this->table('place_types')
            ->changeColumn('created_by', 'integer', ['null' => true, 'default' => null])
            ->changeColumn('modified_by', 'integer', ['null' => true, 'default' => null])
            ->update();
    }

    private function emptied(): void
    {
        $this->getQueryBuilder('update')
            ->update('place_types')
            ->set(['created_by' => null, 'modified_by' => null])
            ->execute();
    }
}
