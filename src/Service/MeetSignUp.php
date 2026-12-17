<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Meet;
use App\Service\Checkout\StoreLines;
use App\Service\Email\EmailDispatcher;
use App\Service\MeetEntries\ClubEntryPayments;
use Cake\Datasource\EntityInterface;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use DateTime;
use DateTimeInterface;
use Throwable;

/**
 * What a meet registration costs, and what it comes to once the wizard is through: the entry
 * confirmed, the merchandise chosen on the way, and the confirmation.
 *
 * The wizard calls it when there is nothing to pay, and {@see \App\Service\Checkout\MeetPurchase}
 * when a card has paid.
 */
class MeetSignUp
{
    use LocatorAwareTrait;

    /** The registration statuses the wizard may still change, and take a payment for. */
    public const IN_PROGRESS = ['draft', 'pending_payment'];

    /**
     * What an entry costs, without any merchandise.
     *
     * @param \DateTimeInterface|null $asOf The moment the price is agreed, for the late fee; now when null.
     */
    public function entryFee(int $meetId, int $events, int $combos, ?DateTimeInterface $asOf = null): float
    {
        /** @var \App\Model\Entity\Meet $meet */
        $meet = $this->fetchTable('Meets')->get($meetId);
        $fees = (float)array_sum(array_column($this->feeLines($meet, $events, $combos, $asOf), 'amount'));

        return round($fees + $this->clubCharge($meet, $fees), 2);
    }

    /**
     * The host's fees that apply to an entry, each with how many times and what it comes to. Every screen
     * that says or charges a meet's fees reads them here.
     *
     * @return list<array{fee: \App\Model\Entity\MeetFee, times: int, amount: float}>
     */
    public function feeLines(Meet $meet, int $events, int $combos, ?DateTimeInterface $asOf = null): array
    {
        $deadline = $meet->registration_deadline;
        $late = $deadline !== null && ($asOf ?? new DateTime()) > $deadline->toNative();
        $lines = [];
        /** @var \App\Model\Entity\MeetFee $fee */
        foreach ($this->fetchTable('MeetFees')->find()->where(['meet_id' => $meet->id])->all() as $fee) {
            $times = match ($fee->fee_type) {
                'base' => 1,
                'per_event' => $events,
                'per_combo' => $combos,
                'late' => $late ? 1 : 0,
                default => 0,
            };
            if ($times > 0) {
                $lines[] = ['fee' => $fee, 'times' => $times, 'amount' => round((float)$fee->amount * $times, 2)];
            }
        }

        return $lines;
    }

    /** What the entries saved on a registration cost. */
    public function savedEntryFee(int $meetId, string $registrationId, ?DateTimeInterface $asOf = null): float
    {
        $count = fn(string $table): int => $this->fetchTable($table)->find()
            ->where(['meet_swimmer_registration_id' => $registrationId])
            ->count();

        return $this->entryFee(
            $meetId,
            $count('MeetRegistrationEvents'),
            $count('MeetRegistrationEventCombos'),
            $asOf,
        );
    }

    /**
     * The club's own charge on a meet somebody else hosts, on top of the host's fees: the same one
     * ClubEntryPayments adds to the entries the club makes, so a member pays the same either way.
     * Mostly it covers what the card processor keeps.
     */
    public function clubCharge(Meet $meet, float $hostFees): float
    {
        if (empty($meet->is_externally_hosted)) {
            return 0.0;
        }

        return round(ClubEntryPayments::withCharge($meet, $hostFees) - $hostFees, 2);
    }

    /**
     * The merchandise of a wizard's store step, priced, as finish() takes it.
     *
     * @param array<string, mixed> $stepStore
     * @return array{regular: list<array<string, mixed>>, group: list<array<string, mixed>>, group_order_id: ?string}
     */
    public function lines(array $stepStore, int $meetId): array
    {
        $lines = new StoreLines();
        $groupOrder = WizardStore::forMeet($meetId, null, null)->lastGroupOrder();

        return [
            'regular' => $lines->priced((array)($stepStore['store_regular'] ?? $stepStore['store'] ?? [])),
            'group' => $groupOrder === null ? [] : $lines->priced((array)($stepStore['store_group'] ?? [])),
            'group_order_id' => $groupOrder === null ? null : (string)$groupOrder->id,
        ];
    }

    /**
     * Confirm a registration that owes nothing more, with its merchandise: all of it, or none.
     *
     * @param \Cake\Datasource\EntityInterface $registration With its meet swimmer.
     * @param array<string, mixed> $lines From lines().
     * @param string $orderStatus `paid` when a payment has just covered the store order.
     * @return \Cake\Datasource\EntityInterface|null The store order.
     */
    public function finish(
        EntityInterface $registration,
        array $lines,
        string $orderStatus = 'pending',
    ): ?EntityInterface {
        $registrations = $this->fetchTable('MeetSwimmerRegistrations');
        $swimmer = $registration->get('meet_swimmer');

        return $registrations->getConnection()->transactional(
            function () use ($registrations, $registration, $lines, $orderStatus, $swimmer): ?EntityInterface {
                $registration->patch([
                    'registration_status' => 'confirmed',
                    'payment_status' => $orderStatus === 'paid' ? 'paid' : 'not_required',
                    'wizard_step' => 99,
                ], ['guard' => false]);
                $registrations->saveOrFail($registration);
                $id = (string)$registration->get('id');

                $items = $this->fetchTable('StoreGroupOrderUserItems');
                // Change History has what replaces them.
                $items->deleteAll([
                    'meet_swimmer_registration_id' => $id,
                    'is_paid' => false,
                    'is_received' => false,
                    'status' => 'active',
                ]);
                foreach ($lines['group'] as $line) {
                    $items->saveOrFail($items->newEntity([
                        'store_group_order_id' => $lines['group_order_id'],
                        'meet_swimmer_registration_id' => $id,
                        'store_product_variant_id' => $line['variant_id'],
                        'quantity' => $line['qty'],
                        'unit_price' => $line['unit_price'],
                        'is_paid' => true,
                        'is_received' => false,
                    ]));
                }

                return (new StoreLines())->orderOf(
                    ['meet_swimmer_registration_id' => $id],
                    ['season_id' => $this->seasonOf((int)$swimmer?->meet_id), 'user_id' => $swimmer?->user_id],
                    $lines['regular'],
                    $orderStatus,
                    $swimmer?->user_id,
                );
            },
        );
    }

    /** The confirmation email. The swimmer's address is on their own row, or is the one they registered with. */
    public function confirm(EntityInterface $registration, string $email = ''): void
    {
        $swimmer = $registration->get('meet_swimmer');
        try {
            (new EmailDispatcher())->dispatch('meet_registration.confirmed', $registration, [
                'actor_id' => $swimmer?->user_id,
                'subject' => [
                    'email' => $email !== '' ? $email : (string)$swimmer?->email,
                    'name' => (string)$swimmer?->first_name,
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('[MeetReg] confirmation dispatch failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * The season a meet's store order belongs to.
     *
     * Store orders are always a season's revenue, and a meet has no season of its own: it has dates.
     * The season those dates fall in is the honest answer; an out-of-season meet falls back to
     * whichever season the club is running, and finally to the most recent one, because the column
     * cannot be empty.
     */
    private function seasonOf(int $meetId): ?int
    {
        $seasons = $this->fetchTable('Seasons');
        $start = $this->fetchTable('Meets')->find()
            ->select(['id', 'start_datetime'])
            ->where(['Meets.id' => $meetId])
            ->first()?->get('start_datetime');
        if ($start !== null) {
            $season = $seasons->find('covering', day: $start->format('Y-m-d'))->first();
            if ($season !== null) {
                return (int)$season->get('id');
            }
        }

        $fallback = $seasons->find('currentSeason')->first()
            ?? $seasons->find('currentRegistrationSeason')->first()
            ?? $seasons->find()->orderByDesc('Seasons.start_date')->first();

        return $fallback === null ? null : (int)$fallback->get('id');
    }
}
