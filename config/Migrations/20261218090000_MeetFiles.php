<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The host's files for a meet: every events file (.ev3, .hyv) and document (the PDF or Word meet
 * package) uploaded for it, current or not.
 *
 * A host publishes the events file and the package as separate downloads, a multi-day meet can
 * have one of each per day, and a host corrects them and publishes again. So a meet holds any
 * number of each, and keeps a row for every file it was ever given: an identical file is refused
 * by its fingerprint, even once the copy it matches has been replaced and deleted.
 *
 * - `status`: current, replaced (by a newer version, `replaced_by_id`) or removed. Only a current
 *   file is on disk.
 * - `suggests_replacing_id`: a file that looks like a newer version of a current one, until the
 *   person says whether it replaces it. Until then both are current: nothing is lost by waiting.
 * - `meets.meet_package_dir/file` stays, as the newest current document, for what reads one.
 *
 * Each meet's document as it is now becomes its first row.
 */
class MeetFiles extends BaseMigration
{
    public function up(): void
    {
        $this->table('meet_files', ['id' => false, 'primary_key' => ['id']])
            ->addColumn('id', 'integer', ['autoIncrement' => true, 'null' => false, 'signed' => false])
            ->addColumn('meet_id', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('kind', 'string', ['limit' => 10, 'null' => false, 'comment' => 'events or document'])
            ->addColumn('name', 'string', ['limit' => 255, 'null' => false, 'comment' => 'As uploaded'])
            ->addColumn('dir', 'string', ['limit' => 64, 'null' => true, 'comment' => 'Folder under files/meets/meet_package_file'])
            ->addColumn('file', 'string', ['limit' => 255, 'null' => true, 'comment' => 'Name on disk'])
            ->addColumn('sha256', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('size', 'integer', ['null' => false, 'signed' => false, 'default' => 0])
            ->addColumn('status', 'string', ['limit' => 10, 'null' => false, 'default' => 'current'])
            ->addColumn('suggests_replacing_id', 'integer', ['null' => true, 'signed' => false])
            ->addColumn('replaced_by_id', 'integer', ['null' => true, 'signed' => false])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addColumn('created_by', 'uuid', ['null' => true])
            ->addColumn('modified', 'datetime', ['null' => true])
            ->addColumn('modified_by', 'uuid', ['null' => true])
            ->addIndex(['meet_id', 'sha256'], ['name' => 'meet_files_fingerprint'])
            ->addForeignKey('meet_id', 'meets', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
            ->create();

        $root = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'webroot' . DIRECTORY_SEPARATOR . 'files'
            . DIRECTORY_SEPARATOR . 'meets' . DIRECTORY_SEPARATOR . 'meet_package_file' . DIRECTORY_SEPARATOR;
        $meets = $this->getSelectBuilder()
            ->select(['id', 'meet_package_dir', 'meet_package_file', 'created'])
            ->from('meets')
            ->where(['meet_package_file IS NOT' => null, 'meet_package_file !=' => ''])
            ->execute()
            ->fetchAll('assoc');
        foreach ($meets as $meet) {
            $path = $root . $meet['meet_package_dir'] . DIRECTORY_SEPARATOR . $meet['meet_package_file'];
            if (!is_file($path)) {
                continue;
            }
            $this->getInsertBuilder()
                ->insert(['meet_id', 'kind', 'name', 'dir', 'file', 'sha256', 'size', 'status', 'created', 'modified'])
                ->into('meet_files')
                ->values([
                    'meet_id' => (int)$meet['id'],
                    'kind' => 'document',
                    'name' => (string)$meet['meet_package_file'],
                    'dir' => (string)$meet['meet_package_dir'],
                    'file' => (string)$meet['meet_package_file'],
                    'sha256' => (string)hash_file('sha256', $path),
                    'size' => (int)filesize($path),
                    'status' => 'current',
                    'created' => $meet['created'],
                    'modified' => $meet['created'],
                ])
                ->execute();
        }
    }

    public function down(): void
    {
        $this->table('meet_files')->drop()->save();
    }
}
