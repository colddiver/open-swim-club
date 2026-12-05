<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ExpenseTypes Model
 *
 * @property \App\Model\Table\ClubExpensesTable&\Cake\ORM\Association\HasMany $ClubExpenses
 * @method \App\Model\Entity\ClubExpenseType newEmptyEntity()
 * @method \App\Model\Entity\ClubExpenseType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubExpenseType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubExpenseType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubExpenseType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubExpenseType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubExpenseType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubExpenseType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubExpenseType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExpenseType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExpenseType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExpenseType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExpenseType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExpenseType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExpenseType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExpenseType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExpenseType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubExpenseTypesTable extends Table
{
    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('club_expense_types');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['name', 'description'],
        ]);

        $this->hasMany('ClubExpenses', [
            'foreignKey' => 'club_expense_type_id',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): \Cake\Validation\Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }

    /**
     * Resolve a type's id from its stable code. Cached per request.
     *
     * The application files a few expenses itself -- the meet sanction fee, for
     * one -- and needs to name the type without reading a translated label.
     */
    public function idForCode(string $code): ?int
    {
        static $cache = [];
        if (array_key_exists($code, $cache)) {
            return $cache[$code];
        }
        $row = $this->find()
            ->select(['ClubExpenseTypes.id'])
            ->where(['ClubExpenseTypes.code' => $code])
            ->first();

        return $cache[$code] = $row?->id;
    }
}
