<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Email;

use App\Model\Table\EmailOptOutsTable;
use App\Service\Email\RecipientGroups;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Who a newsletter goes to.
 */
class RecipientGroupsTest extends AppTestCase
{
    use EmailFixtureTrait;

    private const SEASON = ['season_id' => self::NOW];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEmail();
    }

    protected function tearDown(): void
    {
        $this->unseedEmail();
        parent::tearDown();
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function membershipProvider(): array
    {
        return [
            'left the wizard half way' => [['is_complete' => 0], false],
            'finished' => [['is_complete' => 1], true],
            'finished, the cheque not here yet' => [['offline_payment_requested_at' => '2026-12-01 10:00:00'], true],
            'cancelled' => [['is_complete' => 1, 'is_cancelled' => 1], false],
        ];
    }

    /**
     * @param array<string, mixed> $membership
     */
    #[DataProvider('membershipProvider')]
    public function testSeasonMembersAreThoseWhoFinishedRegistering(array $membership, bool $gets): void
    {
        ConnectionManager::get('test')->update('season_memberships', $membership, ['id' => self::M_NOW]);

        $this->assertSame($gets ? ['sc-member@example.test'] : [], $this->emails(['season_members']));
    }

    public function testAnAccountThatIsSwitchedOffIsNotWrittenTo(): void
    {
        $c = ConnectionManager::get('test');
        $c->update('season_memberships', ['is_complete' => 1], ['id' => self::M_NOW]);
        $this->assertCount(3, $this->emails(['season_members', 'coaches', 'club_executives']));

        foreach ([self::MEMBER, self::COACH, self::EXEC] as $id) {
            $c->update('users', ['active' => 0], ['id' => $id]);
        }
        $this->assertSame([], $this->emails(['season_members', 'coaches', 'club_executives']));
    }

    public function testWhoAskedNotToGetThemIsLeftOutAndCounted(): void
    {
        $this->optOuts()->setOut('SC-Coach@example.test', true);
        $this->optOuts()->setOut('sc-coach@example.test', true);

        $groups = ['coaches', 'club_executives'];
        $this->assertSame(['sc-exec@example.test'], $this->emails($groups));
        $this->assertSame(1, (new RecipientGroups())->optedOut($groups, self::SEASON));

        $this->optOuts()->setOut('sc-coach@example.test', false);
        $this->assertCount(2, $this->emails($groups));
    }

    /** It is the person who asked; a new address does not start the newsletters again. */
    public function testItFollowsAnAccountToItsNewAddress(): void
    {
        $this->optOuts()->setOut('sc-coach@example.test', true);
        $users = TableRegistry::getTableLocator()->get('Users');
        $coach = $users->get(self::COACH);
        $coach->set('email', 'sc-coach-new@example.test', ['guard' => false]);
        $users->saveOrFail($coach, ['checkRules' => false]);

        $this->assertTrue($this->optOuts()->isOut('sc-coach-new@example.test'));
        $this->assertFalse($this->optOuts()->isOut('sc-coach@example.test'));
    }

    /**
     * @param list<string> $groups
     * @return list<string>
     */
    private function emails(array $groups): array
    {
        return array_column((new RecipientGroups())->resolve($groups, self::SEASON), 'email');
    }

    private function optOuts(): EmailOptOutsTable
    {
        $table = TableRegistry::getTableLocator()->get('EmailOptOuts');
        assert($table instanceof EmailOptOutsTable);

        return $table;
    }
}
