<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\DuplicateAccountFinder;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Which pairs of accounts are the same person, and which only look like it.
 *
 * The case worth defending is the second one. Every pair on this club's data that shares an email
 * address is a couple using one mailbox -- same house, same phone, different people -- and a
 * finder that led with "same email" would have been wrong every time it fired. Nobody would have
 * used it twice.
 */
class DuplicateAccountFinderTest extends AppTestCase
{
    private DuplicateAccountFinder $finder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->finder = new DuplicateAccountFinder();
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testItFindsTheSamePersonRegisteredTwice(): void
    {
        $this->account('dup-a', 'Margot', 'Fontaine', 'mef@example.test', '1988-07-14');
        $this->account('dup-b', 'Margot Elise', 'Fontaine', 'margot@example.test', '1988-07-14');

        $pairs = $this->finder->candidates();

        $this->assertCount(1, $pairs);
        $this->assertContains(__('Same date of birth'), $pairs[0]['reasons']);
    }

    public function testACoupleSharingAMailboxIsNotADuplicate(): void
    {
        // Accounts from the old site may share an address, and one that has some keeps a plain index.
        $c = ConnectionManager::get('test');
        $c->execute('ALTER TABLE users DROP INDEX idx_email, ADD INDEX idx_email (email)');
        try {
            $shared = 'household@example.test';
            $this->account('couple-a', 'Rowena', 'Quill', $shared, '1970-03-11', 4242, '5551234');
            $this->account('couple-b', 'Marcus', 'Elden', $shared, '1972-01-19', 4242, '5551234');
            $found = $this->finder->candidates();
        } finally {
            $this->wipe();
            $c->execute('ALTER TABLE users DROP INDEX idx_email, ADD UNIQUE INDEX idx_email (email)');
        }

        $this->assertSame(
            [],
            $found,
            'Same email, same address and same phone still describe two people when the names '
            . 'and the birthdays differ. Suggesting this pair is how the tool loses its credit.',
        );
    }

    public function testTwoPeopleWithTheSameNameAndDifferentBirthdaysAreNotADuplicate(): void
    {
        // A father and son, which is a real thing in a swim club.
        $this->account('gen-a', 'Paul', 'Arsenault', 'paul@example.test', '1962-03-11');
        $this->account('gen-b', 'Paul', 'Arsenault', 'paul.jr@example.test', '1994-07-20');

        $this->assertSame([], $this->finder->candidates());
    }

    public function testADismissedPairStopsBeingSuggestedAndCanComeBack(): void
    {
        $this->account('dup-a', 'Margot', 'Fontaine', 'mef@example.test', '1988-07-14');
        $this->account('dup-b', 'Margot Elise', 'Fontaine', 'margot@example.test', '1988-07-14');
        $this->assertCount(1, $this->finder->candidates());

        $this->finder->dismiss('dup-a', 'dup-b', 'Sisters', null);
        $this->assertSame([], $this->finder->candidates());

        $dismissed = $this->finder->dismissed();
        $this->assertCount(1, $dismissed);

        $this->finder->restore((int)$dismissed[0]['id']);
        $this->assertCount(1, $this->finder->candidates());
    }

    public function testDismissingIsRecordedOnceWhicheverWayRound(): void
    {
        $this->account('dup-a', 'Margot', 'Fontaine', 'mef@example.test', '1988-07-14');
        $this->account('dup-b', 'Margot Elise', 'Fontaine', 'margot@example.test', '1988-07-14');

        $this->finder->dismiss('dup-a', 'dup-b', null, null);
        $this->finder->dismiss('dup-b', 'dup-a', null, null);

        $this->assertCount(1, $this->finder->dismissed());
    }

    public function testADismissedPairNamesBothAccounts(): void
    {
        $this->account('dup-a', 'Margot', 'Fontaine', 'mef@example.test', '1988-07-14');
        $this->account('dup-b', 'Margot Elise', 'Fontaine', 'margot@example.test', '1988-07-14');
        $this->finder->dismiss('dup-b', 'dup-a', 'Sisters', null);

        $row = $this->finder->dismissed()[0];

        $this->assertSame('dup-a', $row['a_id']);
        $this->assertSame('Margot Fontaine', $row['a_name']);
        $this->assertSame('mef@example.test', $row['a_email']);
        $this->assertSame('dup-b', $row['b_id']);
        $this->assertSame('Margot Elise Fontaine', $row['b_name']);
        $this->assertSame('margot@example.test', $row['b_email']);
        $this->assertSame('Sisters', $row['note']);
        $this->assertNotEmpty($row['created']);
    }

    /**
     * `created` is an instant, stored in UTC; the club's clock is hours away from it.
     */
    public function testADismissalIsStampedInUtc(): void
    {
        $this->account('dup-a', 'Margot', 'Fontaine', 'mef@example.test', '1988-07-14');
        $this->account('dup-b', 'Margot Elise', 'Fontaine', 'margot@example.test', '1988-07-14');

        $zone = date_default_timezone_get();
        date_default_timezone_set('America/Halifax');
        try {
            $this->finder->dismiss('dup-a', 'dup-b', null, null);
        } finally {
            date_default_timezone_set($zone);
        }

        $stored = ConnectionManager::get('test')
            ->execute('SELECT created FROM user_duplicate_dismissals')->fetch('assoc')['created'];
        $utc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->assertLessThan(
            120,
            abs($utc->getTimestamp() - (new DateTimeImmutable($stored, new DateTimeZone('UTC')))->getTimestamp()),
            "Stored {$stored}, but it is {$utc->format('Y-m-d H:i:s')} UTC.",
        );
    }

    private function account(
        string $id,
        string $first,
        string $last,
        string $email,
        ?string $dob,
        ?int $locationId = null,
        ?string $phone = null,
    ): void {
        ConnectionManager::get('test')->insert('users', [
            'id' => $id, 'username' => $id, 'email' => $email, 'password' => 'x',
            'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => $first, 'last_name' => $last, 'date_of_birth' => $dob,
            'location_id' => $locationId, 'phone' => $phone,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM user_duplicate_dismissals');
        $conn->execute("DELETE FROM users WHERE id LIKE 'dup-%' OR id LIKE 'couple-%' OR id LIKE 'gen-%'");
    }
}
