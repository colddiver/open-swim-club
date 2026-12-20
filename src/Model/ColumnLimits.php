<?php
declare(strict_types=1);

namespace App\Model;

use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use Cake\Event\EventManager;
use Cake\ORM\Table;

/**
 * A value its column cannot hold is an error on the field, not a crash.
 *
 * MariaDB refuses text that is too long and a number that is too big, and a table whose validator had
 * not said so first answered with a 500 (FB-0052 was one). This asks the schema before every save that
 * checks its rules, so no table has to repeat its own column sizes. It refuses only what the database
 * would. A value missing from a column that needs one is not looked at here: behaviours fill some of
 * those in later, and a table says itself what must be given ({@see Rule\Given}).
 */
final class ColumnLimits implements EventListenerInterface
{
    /** Largest value by type: signed, then unsigned. */
    private const INTEGERS = [
        'tinyinteger' => [127, 255],
        'smallinteger' => [32767, 65535],
        'integer' => [2147483647, 4294967295],
    ];

    /** Listen on the current global EventManager, once (see InstantColumns for why it is asked again). */
    public static function install(): void
    {
        $manager = EventManager::instance();
        foreach ($manager->listeners('Model.beforeRules') as $listener) {
            if (is_array($listener['callable']) && $listener['callable'][0] instanceof self) {
                return;
            }
        }
        $manager->on(new self());
    }

    /**
     * @return array<string, mixed>
     */
    public function implementedEvents(): array
    {
        return ['Model.beforeRules' => 'check'];
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     */
    public function check(EventInterface $event, EntityInterface $entity): void
    {
        $table = $event->getSubject();
        if (!$table instanceof Table) {
            return;
        }
        $schema = $table->getSchema();
        $refused = false;
        foreach ($schema->columns() as $column) {
            if (!$entity->isDirty($column)) {
                continue;
            }
            $why = $this->tooBig($entity->get($column), (array)$schema->getColumn($column));
            if ($why !== null) {
                $entity->setError($column, ['columnLimit' => $why]);
                $refused = true;
            }
        }
        if ($refused) {
            $event->setResult(false);
            $event->stopPropagation();
        }
    }

    /**
     * @param array<string, mixed> $column As the schema describes it.
     */
    private function tooBig(mixed $value, array $column): ?string
    {
        $type = (string)$column['type'];
        $length = (int)($column['length'] ?? 0);
        if (in_array($type, ['string', 'char'], true)) {
            return is_string($value) && $length > 0 && mb_strlen($value) > $length
                ? __d('cake', 'The provided value must be at most `{0}` characters long', $length)
                : null;
        }
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return null;
        }
        $unsigned = (bool)($column['unsigned'] ?? false);
        if (isset(self::INTEGERS[$type])) {
            $most = self::INTEGERS[$type][(int)$unsigned];
            $least = $unsigned ? 0 : -$most - 1;

            return match (true) {
                $value > $most => __d('cake', 'The provided value must be less than or equal to `{0}`', $most),
                $value < $least => __d('cake', 'The provided value must be greater than or equal to `{0}`', $least),
                default => null,
            };
        }
        if ($type === 'decimal' && $length > 0) {
            $most = 10 ** ($length - (int)($column['precision'] ?? 0));

            return abs((float)$value) >= $most
                ? __d('cake', 'The provided value must be less than `{0}`', $most)
                : null;
        }

        return null;
    }
}
