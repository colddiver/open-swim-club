<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Who belongs on the stalled-registrations card, and — just as much — who does not.
 *
 * Registration is two steps and only the first announces itself. Somebody can confirm their address
 * and then stop on the form that follows, leaving an account that signs in, has no name, and is
 * reported by nothing. That is how one member was lost on 18 September 2026 and found a fortnight
 * later by reading the audit log.
 *
 * The boundary is the part worth pinning. Two cards sit side by side on three screens, and an
 * account that never confirmed its address *also* still carries `needs_profile` — so the obvious
 * predicate puts the same person on both, chased twice for two unrelated reasons, with the wrong
 * remedy offered on one of them. `active` is what separates them, and nothing else does.
 */
class StalledProfileFinderTest extends AppTestCase
{
    use LocatorAwareTrait;

    /** A block of ids of this class's own, because fixture ids collide across test classes. */
    private const STALLED = '9c700000-0000-4000-8000-000000000001';
    private const UNCONFIRMED = '9c700000-0000-4000-8000-000000000002';
    private const FINISHED = '9c700000-0000-4000-8000-000000000003';
    private const FRESH = '9c700000-0000-4000-8000-000000000004';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();

        $old = (new DateTime('-5 days'))->format('Y-m-d H:i:s');
        $now = (new DateTime('now'))->format('Y-m-d H:i:s');

        // Confirmed their address, never finished the form. The one the card is for.
        $this->insertUser(self::STALLED, 'stalled-probe', 1, '{"needs_profile":true}', $old);
        // Never confirmed their address. Belongs to findWaitingToConfirm(), not here.
        $this->insertUser(self::UNCONFIRMED, 'unconfirmed-probe', 0, '{"needs_profile":true}', $old);
        // Finished: the flag is gone, so there is nothing to chase.
        $this->insertUser(self::FINISHED, 'finished-probe', 1, null, $old);
        // Registered minutes ago and may well be filling the form in right now.
        $this->insertUser(self::FRESH, 'fresh-probe', 1, '{"needs_profile":true}', $now);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testItListsSomebodyWhoConfirmedTheirAddressAndStopped(): void
    {
        $this->assertSame([self::STALLED], $this->ids());
    }

    public function testSomebodyWhoNeverConfirmedTheirAddressIsLeftToTheOtherCard(): void
    {
        // The whole reason the two cards do not overlap. Reintroducing the bug means dropping
        // `'Users.active' => true` from the finder, and this is what catches it.
        $this->assertNotContains(self::UNCONFIRMED, $this->ids());

        $waiting = $this->fetchTable('Users')->find('waitingToConfirm')->all()
            ->extract('id')->toList();
        $this->assertContains(self::UNCONFIRMED, $waiting);
        $this->assertSame([], array_intersect($this->ids(), $waiting));
    }

    public function testAFinishedProfileIsNotChased(): void
    {
        $this->assertNotContains(self::FINISHED, $this->ids());
    }

    public function testSomebodyWhoRegisteredMinutesAgoIsLeftAlone(): void
    {
        // A list that flags the person still typing teaches a registrar to ignore it.
        $this->assertNotContains(self::FRESH, $this->ids());
    }

    public function testTheGracePeriodCanBeWidened(): void
    {
        // Ten days back from now excludes the five-day-old account, which proves the argument is
        // actually applied rather than the default silently winning.
        $ids = $this->fetchTable('Users')->find('stalledProfile', graceHours: 240)->all()
            ->extract('id')->toList();
        $this->assertNotContains(self::STALLED, $ids);
    }

    /** @return list<string> */
    private function ids(): array
    {
        return $this->fetchTable('Users')->find('stalledProfile')->all()->extract('id')->toList();
    }

    private function insertUser(string $id, string $name, int $active, ?string $additional, string $created): void
    {
        ConnectionManager::get('test')->insert('users', [
            'id' => $id,
            'username' => $name,
            'email' => $name . '@example.test',
            'password' => 'x',
            'role' => 'user',
            'is_superuser' => 0,
            'active' => $active,
            'additional_data' => $additional,
            'created' => $created,
            'modified' => $created,
        ]);
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->deleteQuery('users')
            ->where(['id IN' => [self::STALLED, self::UNCONFIRMED, self::FINISHED, self::FRESH]])
            ->execute();
    }
}
