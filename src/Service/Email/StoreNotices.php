<?php
declare(strict_types=1);

namespace App\Service\Email;

use App\Model\Entity\User;
use Cake\Datasource\EntityInterface;
use Cake\Log\Log;
use Throwable;

/**
 * Tells a buyer what became of what they ordered: cancelled, refunded, ready, handed over.
 *
 * The buyer and the items are given, since an order does not say by itself which of them an email is
 * about. Everything is worded in the buyer's language, not that of whoever pressed the button.
 */
final class StoreNotices
{
    /**
     * @param string $event `store_order.cancelled`, `.refunded`, `.fulfilled` or `group_order.pickup_ready`.
     * @param \Cake\Datasource\EntityInterface $about The order, or the item, the email is about.
     * @param \Cake\Datasource\EntityInterface|null $buyer An account or a meet's swimmer; nothing is sent
     *   to one without an address.
     * @param array<array{product?: string, variant?: string, qty?: int, variant_id?: int}> $items
     * @param \Cake\Datasource\EntityInterface|null $for The meet or the season it was ordered for.
     * @param string $notes What the club wrote to the buyer.
     * @return bool Whether it was handed to the triggers.
     */
    public static function send(
        string $event,
        EntityInterface $about,
        ?EntityInterface $buyer,
        array $items,
        ?EntityInterface $for = null,
        string $notes = '',
    ): bool {
        $email = trim((string)$buyer?->get('email'));
        if ($buyer === null || $email === '') {
            return false;
        }
        $firstName = (string)$buyer->get('first_name');
        $note = $notes === '' ? '' : '<p style="color:#6c757d"><em>' . nl2br(h($notes)) . '</em></p>';
        try {
            (new EmailDispatcher())->dispatch($event, $about, [
                'subject' => [
                    'email' => $email,
                    'name' => $firstName !== '' ? $firstName : $email,
                    'locale' => $buyer instanceof User ? $buyer->preferred_language : null,
                ],
                'tokens' => fn(): array => [
                    'user.first_name' => $firstName,
                    'context.name' => EmailTokenBuilder::forWhat($for),
                    'order.items' => EmailTokenBuilder::itemsHtml($items),
                    'order.notes' => $note,
                ],
            ]);
        } catch (Throwable $e) {
            Log::error("[Store] $event not sent: " . $e->getMessage(), ['exception' => $e]);

            return false;
        }

        return true;
    }
}
