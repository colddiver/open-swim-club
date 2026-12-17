<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\DatabaseDumpService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use RuntimeException;

/**
 * The SQL export: which tables it knows about, and what one table's dump looks like.
 */
class DatabaseDumpServiceTest extends AppTestCase
{
    private const A = '9b981000-0000-4000-8000-0000000000d1';
    private const B = '9b981000-0000-4000-8000-0000000000d2';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testItListsEveryTableInOrder(): void
    {
        $expected = array_column(
            ConnectionManager::get('test')->execute(
                'SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()',
            )->fetchAll('assoc'),
            't',
        );
        sort($expected);

        $this->assertSame($expected, (new DatabaseDumpService())->getTables());
    }

    public function testATableIsDumpedWithItsDefinitionAndItsRows(): void
    {
        ConnectionManager::get('test')->insert('user_duplicate_dismissals', [
            'id' => 99811, 'user_a_id' => self::A, 'user_b_id' => self::B, 'note' => "Mother's day",
            'created' => '2026-01-01 12:00:00', 'created_by' => null,
        ]);

        $sql = $this->dump(
            ['user_duplicate_dismissals', 'users'],
            ['user_duplicate_dismissals' => 'full', 'users' => 'schema'],
        );

        $this->assertStringContainsString('-- Tables: user_duplicate_dismissals, users', $sql);
        $this->assertStringContainsString('CREATE TABLE `user_duplicate_dismissals`', $sql);
        $this->assertStringContainsString(
            "INSERT INTO `user_duplicate_dismissals` (`id`, `user_a_id`, `user_b_id`, `note`, `created`, `created_by`) VALUES\n"
            . "('99811', '" . self::A . "', '" . self::B . "', 'Mother\\'s day', '2026-01-01 12:00:00', NULL);",
            $sql,
        );
        $this->assertStringContainsString('CREATE TABLE `users`', $sql);
        $this->assertStringNotContainsString('INSERT INTO `users`', $sql);
    }

    /** A full disk must not leave the connection unusable: the failure is still to be reported. */
    public function testADumpThatStopsPartwayLetsGoOfTheConnection(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('CREATE TABLE zz_dump_stops (id INT PRIMARY KEY, body LONGTEXT)');
        // Takes the header and then not a whole megabyte: nobody reads the other end.
        [$stream, $unread] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_blocking($stream, false);
        $message = '';
        try {
            for ($id = 0; $id < 6; $id++) {
                $c->insert('zz_dump_stops', ['id' => $id, 'body' => str_repeat('x', 900000)]);
            }
            try {
                (new DatabaseDumpService())->writePartialDump($stream, ['zz_dump_stops'], []);
            } catch (RuntimeException $e) {
                $message = $e->getMessage();
            }
            $this->assertStringContainsString('Is the disk full?', $message);
            $this->assertSame(6, (int)$c->execute('SELECT COUNT(*) FROM zz_dump_stops')->fetchColumn(0));
        } finally {
            fclose($unread);
            $c->execute('DROP TABLE zz_dump_stops');
        }
    }

    public function testATableNameThatIsNotATableIsIgnored(): void
    {
        $injected = 'users` WHERE 1; DROP TABLE `user_duplicate_dismissals';

        $sql = $this->dump(
            ['no_such_table_9981', $injected, 'user_duplicate_dismissals'],
            ['user_duplicate_dismissals' => 'schema', $injected => 'full'],
        );

        $this->assertStringContainsString('-- Tables: user_duplicate_dismissals' . "\n", $sql);
        $this->assertStringContainsString('CREATE TABLE `user_duplicate_dismissals`', $sql);
        $this->assertStringNotContainsString('no_such_table_9981', $sql);
        $this->assertStringNotContainsString('DROP TABLE `user_duplicate_dismissals`;', str_replace(
            'DROP TABLE IF EXISTS `user_duplicate_dismissals`;',
            '',
            $sql,
        ));
        $this->assertStringNotContainsString('WHERE 1', $sql);
    }

    /**
     * @param array<int, string> $tables
     * @param array<string, string> $modes
     */
    private function dump(array $tables, array $modes): string
    {
        $stream = fopen('php://temp', 'w+b');
        (new DatabaseDumpService())->writePartialDump($stream, $tables, $modes);

        return (string)stream_get_contents($stream, null, 0);
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->execute('DELETE FROM user_duplicate_dismissals WHERE id = 99811');
    }
}
