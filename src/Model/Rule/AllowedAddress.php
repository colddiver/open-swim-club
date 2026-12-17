<?php
declare(strict_types=1);

namespace App\Model\Rule;

use App\Lib\WebAddress;
use Cake\Datasource\EntityInterface;

/**
 * Refuses an address that is a script rather than a place (WebAddress), in the field itself and in
 * each of its translations, which the validator does not see.
 */
final class AllowedAddress
{
    public function __construct(private readonly string $field)
    {
    }

    /** @param array<string, mixed> $options */
    public function __invoke(EntityInterface $entity, array $options): bool
    {
        $values = $entity->has($this->field) ? [$entity->get($this->field)] : [];
        foreach ($entity->has('_translations') ? (array)$entity->get('_translations') : [] as $translation) {
            if ($translation instanceof EntityInterface && $translation->has($this->field)) {
                $values[] = $translation->get($this->field);
            }
        }
        foreach ($values as $value) {
            if (is_string($value) && !WebAddress::allowed($value)) {
                return false;
            }
        }

        return true;
    }
}
