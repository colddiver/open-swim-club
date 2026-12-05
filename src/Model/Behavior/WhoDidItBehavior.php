<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use Cake\Core\Configure;
use Cake\ORM\Behavior;
use Cake\ORM\Table;

/**
 * WhoDidIt Behavior
 *
 * Automatically stamps `created_by` and `modified_by` on save.
 * Reads the current user ID from Configure::read('GlobalAuth.id'),
 * which AppController writes on each request.
 *
 * Registers BelongsTo associations to Users so that contains like
 * `contain(['CreatedBy'])` work transparently in queries.
 */
class WhoDidItBehavior extends Behavior
{
    protected array $_defaultConfig = [
        'created_by'              => 'created_by',
        'modified_by'             => 'modified_by',
        'createdByPropertyName'   => 'createdBy',
        'modifiedByPropertyName'  => 'modifiedBy',
        'userModel'               => 'Users',
        // Off by default: auto-containing meant two LEFT JOINs to `users` on
        // every find across the 56 tables carrying this behavior, and only one
        // template in the app actually reads the association — which already
        // contains it explicitly. beforeFind() below still honours an explicit
        // contain(['CreatedBy']) regardless of this flag, so the sites that want
        // the data keep working; everything else stops paying for it.
        // Set to true per-table if a table's rows are always shown with authors.
        'contain'                 => false,
        'fields'                  => ['first_name', 'last_name'],
    ];

    public function __construct(Table $table, array $config = [])
    {
        parent::__construct($table, $config);

        if ($this->getConfig('created_by')) {
            $table->belongsTo('CreatedBy', [
                'foreignKey'   => $this->getConfig('created_by'),
                'className'    => $this->getConfig('userModel'),
                'propertyName' => $this->getConfig('createdByPropertyName'),
            ]);
        }

        if ($this->getConfig('modified_by')) {
            $table->belongsTo('ModifiedBy', [
                'foreignKey'   => $this->getConfig('modified_by'),
                'className'    => $this->getConfig('userModel'),
                'propertyName' => $this->getConfig('modifiedByPropertyName'),
            ]);
        }
    }

    /**
     * Contains CreatedBy/ModifiedBy when asked for — either by a query's own
     * contain(['CreatedBy']) or by setting 'contain' => true on the behavior for
     * a given table.
     *
     * The default is off. When it was on, the two extra joins added columns the
     * caller never asked for, which produced real bugs: createdBy/modifiedBy
     * objects leaking into a JSON autocomplete response, `IN (subquery)`
     * cardinality errors, a DISTINCT that silently stopped deduplicating, and an
     * ambiguous-column error wherever the joined `users` shares a column name.
     *
     * A query can also force it off with `->applyOptions(['whoDidIt' => false])`,
     * which wins over a per-table 'contain' => true.
     */
    public function beforeFind($event, $query, $options, $primary): void
    {
        if (!$primary || ($options['whoDidIt'] ?? true) === false) {
            return;
        }
        $contain = $query->getContain();
        $fields  = $this->getConfig('fields');

        if ($this->getConfig('contain') || isset($contain['CreatedBy'])) {
            if ($this->getConfig('created_by')) {
                $f = $contain['CreatedBy']['fields'] ?? $fields;
                $query->contain(['CreatedBy' => ['fields' => $f]]);
            }
        }
        if ($this->getConfig('contain') || isset($contain['ModifiedBy'])) {
            if ($this->getConfig('modified_by')) {
                $f = $contain['ModifiedBy']['fields'] ?? $fields;
                $query->contain(['ModifiedBy' => ['fields' => $f]]);
            }
        }
    }

    public function beforeSave($event, $entity, $options): void
    {
        $userId = Configure::read('GlobalAuth.id');
        if (empty($userId)) {
            return;
        }

        if ($entity->isNew() && $this->getConfig('created_by')) {
            $entity->set($this->getConfig('created_by'), $userId);
        }

        if ($this->getConfig('modified_by')) {
            $entity->set($this->getConfig('modified_by'), $userId);
        }
    }
}
