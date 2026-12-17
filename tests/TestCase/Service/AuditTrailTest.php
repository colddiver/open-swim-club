<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\AuditTrail;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

/**
 * The change history records what people do, credits the right person, and keeps secrets out.
 *
 * Exercised through site_settings, which is both the simplest table to write and the one whose
 * values must sometimes be hidden.
 */
class AuditTrailTest extends AppTestCase
{
    private const PREFIX = 'audit_probe_';

    private const GROUP = 96291;
    private const SEASON = 96292;
    private const PRACTICE = 96293;
    private const PEOPLE = '9b930000-0000-4000-8000-0000000000a';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        // The application has not bootstrapped -- nothing was dispatched -- so the trail is put
        // in place here, and a table built before it was is built again.
        AuditTrail::install();
        TableRegistry::getTableLocator()->clear();
        AuditTrail::actor([
            'user_id' => '9b930000-0000-4000-8000-000000000001',
            'user_name' => 'Probe Person',
            'ip' => '203.0.113.7',
            'url' => '/probe',
        ]);
    }

    protected function tearDown(): void
    {
        AuditTrail::actor([]);
        $this->wipe();
        parent::tearDown();
    }

    public function testASaveAnUpdateAndADeleteEachLeaveARow(): void
    {
        $settings = TableRegistry::getTableLocator()->get('SiteSettings');
        $this->assertTrue($settings->hasBehavior('AuditLog'), 'attached as the table is built');

        $row = $settings->newEntity(['setting_key' => self::PREFIX . 'colour', 'setting_value' => 'blue']);
        $settings->saveOrFail($row);
        $row->setting_value = 'green';
        $settings->saveOrFail($row);
        $settings->deleteOrFail($row);

        $entries = $this->entriesFor((string)$row->id);
        $this->assertSame(['create', 'update', 'delete'], array_column($entries, 'type'));

        $create = json_decode($entries[0]['changed'], true);
        $this->assertSame('blue', $create['setting_value']);
        $this->assertArrayNotHasKey('created', $create, 'timestamps are never recorded');

        $update = $entries[1];
        $this->assertSame('blue', json_decode($update['original'], true)['setting_value']);
        $this->assertSame('green', json_decode($update['changed'], true)['setting_value']);
        $this->assertArrayNotHasKey('setting_key', json_decode($update['changed'], true), 'only what changed');

        $this->assertEmpty(json_decode((string)$entries[2]['original'], true), 'a deletion keeps no copy of the row');
        $this->assertSame(self::PREFIX . 'colour', $entries[2]['display_value'], 'but says which row it was');

        foreach ($entries as $entry) {
            $this->assertSame('Probe Person', $entry['user_name']);
            $this->assertSame('9b930000-0000-4000-8000-000000000001', $entry['user_id'], 'what the screen filters on');
            $this->assertSame('203.0.113.7', $entry['ip']);
            $this->assertSame('/probe', json_decode($entry['meta'], true)['url']);
        }
    }

    /**
     * What has to be saved together is saved in a transaction, and none of it was in the history: the
     * rows were written once a save was committed, which a save inside a larger transaction never is.
     */
    public function testASaveInsideATransactionLeavesItsRowToo(): void
    {
        $settings = TableRegistry::getTableLocator()->get('SiteSettings');
        $connection = $settings->getConnection();

        $row = $connection->transactional(fn() => $settings->saveOrFail(
            $settings->newEntity(['setting_key' => self::PREFIX . 'together', 'setting_value' => '1']),
        ));
        $connection->transactional(fn() => $settings->deleteOrFail($row));

        $this->assertSame(['create', 'delete'], array_column($this->entriesFor((string)$row->id), 'type'));
    }

    public function testWhatIsUndoneLeavesNoRow(): void
    {
        $settings = TableRegistry::getTableLocator()->get('SiteSettings');
        $id = null;

        $settings->getConnection()->transactional(function () use ($settings, &$id): bool {
            $id = $settings->saveOrFail(
                $settings->newEntity(['setting_key' => self::PREFIX . 'undone', 'setting_value' => '1']),
            )->id;

            return false;
        });

        $this->assertSame([], $this->entriesFor((string)$id));
    }

    public function testASecretSettingIsRecordedAsChangedAndNothingMore(): void
    {
        $settings = TableRegistry::getTableLocator()->get('SiteSettings');
        $row = $settings->newEntity(['setting_key' => self::PREFIX . 'secret_key', 'setting_value' => 'sk_live_abc']);
        $settings->saveOrFail($row);
        $row->setting_value = 'sk_live_def';
        $settings->saveOrFail($row);

        $entries = $this->entriesFor((string)$row->id);
        $this->assertCount(2, $entries);
        foreach ($entries as $entry) {
            $this->assertStringNotContainsString('sk_live', (string)$entry['changed']);
            $this->assertStringNotContainsString('sk_live', (string)$entry['original']);
        }
        $this->assertSame(self::PREFIX . 'secret_key', json_decode($entries[0]['changed'], true)['setting_key']);
        $this->assertSame('••••••', json_decode($entries[1]['changed'], true)['setting_value']);
    }

    public function testABulkProcessCanRunUnrecorded(): void
    {
        $settings = TableRegistry::getTableLocator()->get('SiteSettings');
        $row = AuditTrail::silenced(
            fn() => $settings->saveOrFail($settings->newEntity(['setting_key' => self::PREFIX . 'quiet', 'setting_value' => '1'])),
        );
        $this->assertSame([], $this->entriesFor((string)$row->id));
        $this->assertTrue(AuditTrail::recording(), 'and the silence ends with the work');
    }

    /**
     * lorenzo/audit-stash 4.2.2 called SplObjectStorage::attach() and TypeFactory::getMap($type),
     * both deprecated, and the app had to step around them; the successor does not. Kept so that
     * stays true. Collected by hand rather than left to PHPUnit, which records a deprecation and
     * moves on without failing anything.
     */
    public function testAnAuditedWriteRaisesNoDeprecation(): void
    {
        $raised = [];
        set_error_handler(
            function (int $code, string $message, string $file = '', int $line = 0) use (&$raised): bool {
                $raised[] = "$message ($file:$line)";

                return true;
            },
            E_DEPRECATED | E_USER_DEPRECATED,
        );
        try {
            $settings = TableRegistry::getTableLocator()->get('SiteSettings');
            $row = $settings->newEntity(['setting_key' => self::PREFIX . 'quiet_deprecations', 'setting_value' => 'a']);
            $settings->saveOrFail($row);
            $row->setting_value = 'b';
            $settings->saveOrFail($row);
            $settings->deleteOrFail($row);
        } finally {
            restore_error_handler();
        }

        $this->assertCount(3, $this->entriesFor((string)$row->id), 'the writes were audited');
        $this->assertSame([], $raised);
    }

    /**
     * A link table's key is two columns, recorded as JSON naming both. It once did not fit the
     * column, and MariaDB refused every save into such a table: the season wizard's practice
     * groups among them.
     */
    public function testARowWithATwoColumnKeyIsRecorded(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('club_practice_groups', ['id' => self::GROUP, 'sort_order' => 1]);
        $conn->insert('seasons', ['id' => self::SEASON, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $conn->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::SEASON, 'date' => '2026-05-05',
            'start_time' => '06:00:00', 'end_time' => '07:00:00', 'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $links = TableRegistry::getTableLocator()->get('ClubPracticeGroupsSeasonPractices');

        $links->saveOrFail($links->newEntity(['club_practice_group_id' => self::GROUP, 'season_practice_id' => self::PRACTICE]));

        $keys = $conn->execute(
            "SELECT primary_key FROM audit_logs WHERE source = 'club_practice_groups_season_practices' AND primary_key LIKE ?",
            ['%' . self::PRACTICE . '%'],
        )->fetchAll('assoc');
        $this->assertSame(
            [['primary_key' => '{"club_practice_group_id":' . self::GROUP . ',"season_practice_id":' . self::PRACTICE . '}']],
            $keys,
        );
    }

    /** The rows written while the account was lost get it back, unless two accounts share the name. */
    public function testARowWithOnlyANameIsGivenItsAccount(): void
    {
        $conn = ConnectionManager::get('test');
        $people = ['a' => ['Odile', 'Probe-Seule'], 'b' => ['Deux', 'Probe-Pareils'], 'c' => ['Deux', 'Probe-Pareils']];
        foreach ($people as $n => [$first, $last]) {
            $conn->insert('users', [
                'id' => self::PEOPLE . $n, 'username' => 'audit-probe-' . $n, 'email' => "audit-probe-$n@example.test",
                'password' => 'x', 'role' => 'user', 'active' => 1, 'first_name' => $first, 'last_name' => $last,
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        foreach (['Odile Probe-Seule', 'Deux Probe-Pareils', 'Parti Probe'] as $i => $name) {
            $conn->insert('audit_logs', [
                'transaction_key' => 'audit-probe', 'type' => 'update', 'source' => 'site_settings',
                'primary_key' => 'probe-' . $i, 'user_name' => $name, 'created' => '2026-11-01 00:00:00',
            ]);
        }

        $this->assertSame(1, TableRegistry::getTableLocator()->get('AuditLogs')->nameTheirAccounts());

        $this->assertSame(
            [self::PEOPLE . 'a', null, null],
            array_column($conn->execute("SELECT user_id FROM audit_logs WHERE primary_key LIKE 'probe-%' ORDER BY primary_key")->fetchAll(), 0),
        );
    }

    public function testTheTrailDoesNotRecordItself(): void
    {
        $this->assertFalse(TableRegistry::getTableLocator()->get('AuditLogs')->hasBehavior('AuditLog'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function entriesFor(string $id): array
    {
        return ConnectionManager::get('test')
            ->execute(
                'SELECT type, display_value, original, changed, meta, user_id, user_name, ip FROM audit_logs '
                . "WHERE source = 'site_settings' AND primary_key = ? ORDER BY id",
                [$id],
            )
            ->fetchAll('assoc');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = $conn->execute("SELECT id FROM site_settings WHERE setting_key LIKE '" . self::PREFIX . "%'")->fetchAll('assoc');
        foreach ($ids as $row) {
            $conn->execute("DELETE FROM audit_logs WHERE source = 'site_settings' AND primary_key = ?", [(string)$row['id']]);
        }
        $conn->execute("DELETE FROM site_settings WHERE setting_key LIKE '" . self::PREFIX . "%'");
        $conn->execute(
            "DELETE FROM audit_logs WHERE source IN ('club_practice_groups_season_practices', 'season_practices', 'seasons', 'club_practice_groups') AND primary_key LIKE ?",
            ['%' . self::PRACTICE . '%'],
        );
        $conn->execute('DELETE FROM club_practice_groups_season_practices WHERE club_practice_group_id = ' . self::GROUP);
        $conn->execute('DELETE FROM season_practices WHERE id = ' . self::PRACTICE);
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id LIKE '" . self::PEOPLE . "%'");
        $conn->execute("DELETE FROM audit_logs WHERE primary_key LIKE 'probe-%'");
        $conn->execute('DELETE FROM club_practice_groups WHERE id = ' . self::GROUP);
    }
}
