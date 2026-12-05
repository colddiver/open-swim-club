<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * One change to one record.
 *
 * @property int $id
 * @property string $transaction_key
 * @property string $type
 * @property string $source
 * @property string|null $primary_key
 * @property string|null $display_value
 * @property string|null $parent_source
 * @property string|null $original
 * @property string|null $changed
 * @property string|null $meta
 * @property string|null $user_id
 * @property string|null $user_name
 * @property string|null $ip
 * @property \Cake\I18n\DateTime|null $created
 */
class AuditLog extends Entity
{
    /**
     * Written only by the persister, which sets every field at once.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
    ];

    /**
     * The fields that changed, each with its value before and after.
     *
     * @return list<array{field: string, old: mixed, new: mixed}>
     */
    public function differences(): array
    {
        $original = json_decode((string)$this->original, true);
        $changed = json_decode((string)$this->changed, true);
        $original = is_array($original) ? $original : [];
        $changed = is_array($changed) ? $changed : [];

        $fields = [];
        foreach ($changed as $field => $new) {
            $fields[] = ['field' => (string)$field, 'old' => $original[$field] ?? null, 'new' => $new];
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        $meta = json_decode((string)$this->meta, true);

        return is_array($meta) ? $meta : [];
    }
}
