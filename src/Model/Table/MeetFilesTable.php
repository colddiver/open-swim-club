<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\MeetFile;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * The host's files for each meet (App\Service\MeetEntries\MeetFiles has the rules).
 *
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @property \App\Model\Table\MeetFilesTable&\Cake\ORM\Association\BelongsTo $SuggestsReplacing
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Creators
 * @method \App\Model\Entity\MeetFile newEntity(array<mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\MeetFile get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetFile saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class MeetFilesTable extends Table
{
    public const EVENTS = 'events';
    public const DOCUMENT = 'document';

    public const CURRENT = 'current';
    public const REPLACED = 'replaced';
    public const REMOVED = 'removed';

    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_files');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('Meets', ['foreignKey' => 'meet_id', 'joinType' => 'INNER']);
        $this->belongsTo('SuggestsReplacing', [
            'className' => 'MeetFiles',
            'foreignKey' => 'suggests_replacing_id',
            'propertyName' => 'suggests_replacing',
            'joinType' => 'LEFT',
        ]);
        $this->belongsTo('Creators', [
            'className' => 'Users',
            'foreignKey' => 'created_by',
            'propertyName' => 'creator',
            'joinType' => 'LEFT',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->integer('meet_id')
            ->requirePresence('meet_id', 'create')
            ->inList('kind', [self::EVENTS, self::DOCUMENT])
            ->scalar('name')->maxLength('name', 255)->notEmptyString('name')
            ->scalar('sha256')->lengthBetween('sha256', [64, 64])
            ->inList('status', [self::CURRENT, self::REPLACED, self::REMOVED]);
    }

    /**
     * A deleted row takes its folder with it (a meet's deletion cascades here): the files are
     * stored only for the meet.
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity): void
    {
        if ($entity instanceof MeetFile) {
            self::deleteFromDisk($entity);
        }
    }

    /** Remove a file's folder, which holds that file alone. */
    public static function deleteFromDisk(MeetFile $file): void
    {
        $dir = (string)$file->dir;
        if (preg_match('/^[0-9a-f-]{36}$/', $dir) !== 1) {
            return;
        }
        $path = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $dir;
        foreach (glob($path . DS . '*') ?: [] as $f) {
            if (is_file($f)) {
                unlink($f);
            }
        }
        if (is_dir($path)) {
            rmdir($path);
        }
    }
}
