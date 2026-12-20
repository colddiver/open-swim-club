<?php
declare(strict_types=1);

namespace App\Model\Rule;

use Cake\Datasource\EntityInterface;

/**
 * A column that cannot be empty has a value by the time the row is saved, whoever set it: the form, the
 * code, or the record it hangs off. existsIn() does not ask: it passes a field nobody touched.
 */
final class Given
{
    public function __construct(private readonly string $field)
    {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(EntityInterface $entity, array $options): bool
    {
        return $entity->get($this->field) !== null && $entity->get($this->field) !== '';
    }
}
