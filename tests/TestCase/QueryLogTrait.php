<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use Cake\Datasource\ConnectionManager;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * The queries something runs, for a test that says how many it may.
 */
trait QueryLogTrait
{
    /**
     * @return list<string>
     */
    protected function queriesDuring(callable $doing): array
    {
        $logger = new class extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $queries = [];

            public function log($level, Stringable|string $message, array $context = []): void
            {
                $this->queries[] = (string)($context['query'] ?? $message);
            }
        };
        $driver = ConnectionManager::get('test')->getDriver();
        $before = $driver->getLogger();
        $driver->setLogger($logger);
        try {
            $doing();
        } finally {
            $before === null ? $driver->disableQueryLogging() : $driver->setLogger($before);
        }

        return $logger->queries;
    }

    /**
     * Those that read a table, as the main one or joined.
     *
     * @param list<string> $queries
     * @return list<string>
     */
    protected function readsOf(string $table, array $queries): array
    {
        return array_values((array)preg_grep('/^SELECT .*(FROM|JOIN) `?' . $table . '`?\b/s', $queries));
    }
}
