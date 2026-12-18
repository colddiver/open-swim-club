<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Auth\Staff;
use App\Model\Entity\Meet;
use App\Service\Checkout\MeetPurchase;
use App\Service\SandboxStripe;
use App\Service\StripeService;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\TableRegistry;
use InvalidArgumentException;

/**
 * A test meet (`meets.is_test`): the club's whole entry workflow tried end to end before a real meet
 * depends on it. Made from a real meet package, entered by the club's executives online and by an
 * administrator by hand, paid on the card processor's sandbox, and exported as an entry file.
 *
 * - Seen on the home page by executives only, the people who register for it; opened by them and by
 *   administrators. Everything else members and the public see leaves it out.
 * - Registered for by executives only, with no paid membership asked.
 * - Its payments are recorded as real ones are and marked (`payments.is_test`), and every money
 *   figure leaves them out. Its card payments go through SandboxStripe, never the live keys.
 * - Its emails go as usual, with "[TEST]" before the subject.
 * - end() deletes it with everything attached to it; goLive() makes it the real meet, without what
 *   the rehearsal made.
 */
final class TestMeets
{
    use LocatorAwareTrait;

    /** Put before a test meet's name, so it cannot be mistaken for the real meet in any list. */
    public const NAME_PREFIX = 'TEST – ';

    /** Put before the subject of every email about a test meet. */
    public const SUBJECT_PREFIX = '[TEST] ';

    /** Put before the name of a test meet's entry file. */
    public const FILE_PREFIX = 'TEST-';

    public static function isExecutive(?object $identity): bool
    {
        return $identity !== null && (bool)$identity->get('is_executive');
    }

    /** Who may open a test meet's page: the executives who register for it, and superusers. */
    public static function maySee(?object $identity): bool
    {
        return Staff::is($identity);
    }

    /** Who may register for one: executives, members or not. */
    public static function mayRegister(?object $identity): bool
    {
        return self::isExecutive($identity);
    }

    /** Whose home page lists test meets: the executives', so they can find what they are to test. */
    public static function onHomePage(?object $identity): bool
    {
        return self::isExecutive($identity);
    }

    public static function meetIsTest(int|string|null $meetId): bool
    {
        if ($meetId === null || $meetId === '') {
            return false;
        }

        return TableRegistry::getTableLocator()->get('Meets')
            ->exists(['Meets.id' => (int)$meetId, 'Meets.is_test' => true]);
    }

    /** Whether a meet registration belongs to a test meet. */
    public static function registrationIsTest(string $registrationId): bool
    {
        $swimmer = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->find()
            ->select(['meet_id' => 'MeetSwimmers.meet_id'])
            ->innerJoinWith('MeetSwimmers')
            ->where(['MeetSwimmerRegistrations.id' => $registrationId])
            ->disableAutoFields()
            ->enableHydration(false)
            ->first();

        return is_array($swimmer) && self::meetIsTest($swimmer['meet_id'] ?? null);
    }

    /**
     * Whether a payment about to be written is for a test meet: an item pays a test meet's
     * registration, or it refunds a payment that was.
     *
     * @param array<array-key, mixed> $items as PaymentLedgerService takes them
     */
    public static function paymentIsTest(array $items, ?string $refundedPaymentId = null): bool
    {
        if ($refundedPaymentId !== null && $refundedPaymentId !== '') {
            return TableRegistry::getTableLocator()->get('Payments')
                ->exists(['Payments.id' => $refundedPaymentId, 'Payments.is_test' => true]);
        }
        foreach ($items as $item) {
            if (
                is_array($item) && ($item['model'] ?? null) === 'MeetSwimmerRegistrations'
                && self::registrationIsTest((string)($item['foreign_key'] ?? ''))
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where a meet's card payments go: the sandbox for a test meet, the club's account otherwise.
     */
    public static function stripe(bool $isTest): StripeService|SandboxStripe
    {
        return $isTest ? new SandboxStripe() : new StripeService();
    }

    /**
     * End a test: the meet, and everything attached to it -- its swimmers, entries, payments and
     * their refunds, volunteers, results, links and banners. Refuses a meet that is not a test.
     */
    public function end(Meet $meet): void
    {
        if (!$meet->is_test) {
            throw new InvalidArgumentException('Only a test meet can be ended this way.');
        }
        $meets = $this->fetchTable('Meets');
        $meets->getConnection()->transactional(function () use ($meet, $meets): void {
            $this->forgetPayments($meet);
            // A test leaves nothing behind. Change History says the meet was deleted.
            $this->fetchTable('SwimTimeEntries')->deleteAll(['meet_id' => $meet->id]);
            $this->fetchTable('MeetExternalIds')->deleteAll(['meet_id' => $meet->id]);
            $this->fetchTable('CmsWidgets')->deleteAll(['meet_id' => $meet->id]);
            $meets->deleteOrFail($meet);
        });
    }

    /**
     * Make a test meet the real one: what the rehearsal made goes, what was set up for it stays.
     *
     * Gone: its swimmers and their entries, the payments and refunds made for them, their orders,
     * the card payments still being made, its relay teams, volunteers and participants, and the
     * results brought in. Kept: the meet itself with its sessions, events, fees, rules, files, links
     * and banners. Its name loses "TEST – ", and it is unpublished, so the club opens it to members
     * when it is ready rather than the moment the rehearsal ends. Refuses a meet that is not a test.
     */
    public function goLive(Meet $meet): void
    {
        if (!$meet->is_test) {
            throw new InvalidArgumentException('Only a test meet can be made the real one.');
        }
        $meets = $this->fetchTable('Meets');
        $meets->getConnection()->transactional(function () use ($meet, $meets): void {
            $registrationIds = $this->forgetPayments($meet);
            if ($registrationIds !== []) {
                // Not an association of the registration's that cascades: the group order stays.
                $userItems = $this->fetchTable('StoreGroupOrderUserItems');
                $userItems->deleteManyOrFail(
                    $userItems->find()->where(['meet_swimmer_registration_id IN' => $registrationIds])->all(),
                );
            }
            $sessionIds = $this->fetchTable('MeetSessions')->find()
                ->select(['id'])->where(['meet_id' => $meet->id])->all()->extract('id')->toList();
            if ($sessionIds !== []) {
                // Two steps, not a join through MeetSessions: it is translated (CONTRIBUTING, Gotchas).
                $eventIds = $this->fetchTable('MeetSessionEvents')->find()
                    ->select(['id'])->where(['meet_session_id IN' => $sessionIds])->all()->extract('id')->toList();
                if ($eventIds !== []) {
                    $teams = $this->fetchTable('MeetRelayTeams');
                    $teams->deleteManyOrFail($teams->find()->where(['meet_session_event_id IN' => $eventIds])->all());
                }
            }
            // Row by row, with their own dependents: entries, assignments and Change History.
            foreach (['MeetSwimmers', 'MeetVolunteers', 'MeetParticipants'] as $tableName) {
                $table = $this->fetchTable($tableName);
                $table->deleteManyOrFail($table->find()->where(['meet_id' => $meet->id])->all());
            }
            // Results brought in for swimmers who were never entered. Change History has the meet going live.
            $this->fetchTable('SwimTimeEntries')->deleteAll(['meet_id' => $meet->id]);

            $this->dropTestName((int)$meet->id);
            $live = $meets->get($meet->id);
            $live->set('is_test', false, ['guard' => false]);
            $live->set('is_published', false);
            $meets->saveOrFail($live);
        });
    }

    /**
     * Delete the payments made for a test meet's entries, with their refunds and orders, and the card
     * payments still being made for them: none of it was real, and a late word from the processor
     * about one must find nothing to deliver. Only what is marked as a test: a real payment never
     * goes with a test.
     *
     * @return list<string> The meet's registrations.
     */
    private function forgetPayments(Meet $meet): array
    {
        $registrationIds = $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->select(['MeetSwimmerRegistrations.id'])
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $meet->id]))
            ->all()
            ->extract('id')
            ->toList();
        if ($registrationIds === []) {
            return [];
        }

        $items = $this->fetchTable('PaymentItems');
        $paymentIds = $items->find()
            ->select(['payment_id'])
            ->where([
                'PaymentItems.model' => 'MeetSwimmerRegistrations',
                'PaymentItems.foreign_key IN' => $registrationIds,
            ])
            ->all()
            ->extract('payment_id')
            ->toList();
        $payments = $this->fetchTable('Payments');
        if ($paymentIds !== []) {
            $paymentIds = $payments->find()
                ->select(['id'])
                ->where(['OR' => [
                    'Payments.id IN' => $paymentIds,
                    'Payments.refunded_payment_id IN' => $paymentIds,
                ], 'Payments.is_test' => true])
                ->all()
                ->extract('id')
                ->toList();
        }
        if ($paymentIds !== []) {
            // Test payments, out of every figure: Change History has the meet ended or gone live.
            $items->deleteAll(['payment_id IN' => $paymentIds]);
            $payments->deleteAll(['id IN' => $paymentIds]);
        }
        // As above: Change History has the meet.
        $this->fetchTable('StoreOrders')->deleteAll(['meet_swimmer_registration_id IN' => $registrationIds]);
        // Checkouts are not in Change History: what they deliver is.
        $this->fetchTable('CardCheckouts')->deleteAll([
            'kind' => MeetPurchase::KIND,
            'foreign_key IN' => $registrationIds,
        ]);

        return array_map('strval', $registrationIds);
    }

    /**
     * Take "TEST – " off the meet's name, in every language that has it. The current language goes
     * through the field and the others through their translations, as MeetDetailsFromFile::rename()
     * explains.
     */
    private function dropTestName(int $meetId): void
    {
        $meets = $this->fetchTable('Meets');
        $plain = fn(mixed $name): ?string => is_string($name) && str_starts_with($name, self::NAME_PREFIX)
            ? substr($name, strlen(self::NAME_PREFIX))
            : null;

        $meet = $meets->get($meetId);
        $current = (string)$meet->get('_locale');
        $name = $plain($meet->get('name'));
        if ($name !== null) {
            $meet->set('name', $name);
            $meets->saveOrFail($meet);
        }

        $withAll = $meets->find('translations')->where(['Meets.id' => $meetId])->firstOrFail();
        $others = [];
        foreach ((array)$withAll->get('_translations') as $locale => $translation) {
            $name = $plain($translation instanceof EntityInterface ? $translation->get('name') : null);
            if ($locale !== $current && $name !== null) {
                $others[$locale] = ['name' => $name];
            }
        }
        if ($others !== []) {
            $meets->saveOrFail($meets->patchEntity($withAll, ['_translations' => $others]));
        }
    }
}
