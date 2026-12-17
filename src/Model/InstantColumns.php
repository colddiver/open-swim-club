<?php
declare(strict_types=1);

namespace App\Model;

use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\ORM\Table;

/**
 * The datetime columns that hold an instant, stored in UTC and read back in the club's timezone.
 *
 * Every other datetime column is a wall-clock value, read and written exactly as typed (see
 * config/bootstrap.php). The conversion is applied as each table is first used, because there is no
 * base Table class to put it on and naming the columns once is better than repeating it in two
 * hundred initialize() methods.
 *
 * Installed by config/bootstrap.php for the site, and again by AppTestCase before every test:
 * Cake's TestCase replaces the global EventManager in setUp(), and the bootstrap runs once per
 * process, so without that the test suite would read every instant as if it were wall-clock.
 */
final class InstantColumns
{
    /**
     * Written by the Timestamp behaviour at the moment a row changes, and the handful written by
     * hand that mean the same thing. They are named rather than detected because no rule
     * distinguishes them from a wall-clock column: `occurred_at` is an instant and
     * `start_datetime` is not, and only their purpose says so.
     *
     * @var list<string>
     */
    public const COLUMNS = [
        'created', 'modified',
        'first_seen_at', 'last_seen_at', 'occurred_at', 'sent_at', 'notified_at', 'last_active_at',
        // Feedback's API tokens, converted by its migration 20261019120000.
        'expires_at', 'revoked_at', 'last_used_at',
        // When the club last emailed a member the link to pay for the entries it made for them.
        'payment_requested_at',
        // When the club switched an account off (users).
        'deactivated_at',
        // When someone decided what to do with something a model found (ai_suggestions).
        'decided_at',
        // Until when a checkout holds its goods, and when it was paid for (card_checkouts).
        'held_until', 'settled_at',
    ];

    /**
     * @var array{0: class-string, 1: string}
     */
    private const LISTENER = [self::class, 'apply'];

    /**
     * Listen for tables as they are built, on the current global EventManager, once.
     */
    public static function install(): void
    {
        $manager = EventManager::instance();
        $manager->off('Model.initialize', self::LISTENER);
        $manager->on('Model.initialize', self::LISTENER);
    }

    /**
     * Type this table's instant columns as `datetimeutc`.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Model.initialize
     */
    public static function apply(EventInterface $event): void
    {
        $table = $event->getSubject();
        if (!$table instanceof Table) {
            return;
        }
        $schema = $table->getSchema();
        foreach (self::COLUMNS as $column) {
            if (
                $schema->hasColumn($column)
                && in_array($schema->getColumnType($column), ['datetime', 'timestamp'], true)
            ) {
                $schema->setColumnType($column, 'datetimeutc');
            }
        }
    }
}
