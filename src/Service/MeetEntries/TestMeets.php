<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Model\Entity\Meet;
use App\Service\SandboxStripe;
use App\Service\StripeService;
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
 * - end() deletes it with everything attached to it.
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

    public static function isAdmin(?object $identity): bool
    {
        if ($identity === null) {
            return false;
        }

        return in_array((string)$identity->get('role'), ['admin', 'superuser'], true)
            || (bool)$identity->get('is_superuser');
    }

    public static function isExecutive(?object $identity): bool
    {
        return $identity !== null && (bool)$identity->get('is_executive');
    }

    /** Who may open a test meet's page: the executives who register for it, and administrators. */
    public static function maySee(?object $identity): bool
    {
        return self::isExecutive($identity) || self::isAdmin($identity);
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
            $registrationIds = $this->fetchTable('MeetSwimmerRegistrations')->find()
                ->select(['MeetSwimmerRegistrations.id'])
                ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $meet->id]))
                ->all()
                ->extract('id')
                ->toList();

            if ($registrationIds !== []) {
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
                    // Only what was marked as a test: a real payment never goes with a test.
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
                    $items->deleteAll(['payment_id IN' => $paymentIds]);
                    $payments->deleteAll(['id IN' => $paymentIds]);
                }
                $this->fetchTable('StoreOrders')->deleteAll(['meet_swimmer_registration_id IN' => $registrationIds]);
            }
            $this->fetchTable('SwimTimeEntries')->deleteAll(['meet_id' => $meet->id]);
            $this->fetchTable('MeetExternalIds')->deleteAll(['meet_id' => $meet->id]);
            $this->fetchTable('CmsWidgets')->deleteAll(['meet_id' => $meet->id]);
            $meets->deleteOrFail($meet);
        });
    }
}
