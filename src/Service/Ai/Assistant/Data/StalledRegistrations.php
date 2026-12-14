<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\Assistant\AssistantContext;
use App\Service\StalledRegistrations as Card;

/** `stalled_registrations`: accounts that signed in but never finished their profile. */
final class StalledRegistrations extends DataTool
{
    public function name(): string
    {
        return 'stalled_registrations';
    }

    public function description(): string
    {
        return 'People who created an account and confirmed their email in the last 30 days but never finished '
            . 'their profile, so they cannot register: the Users page card. How many, and since when. '
            . 'Names only if member data is allowed.';
    }

    public function schema(): array
    {
        return self::object(['days' => ['type' => 'integer', 'description' => 'How far back, in days (default 30)']]);
    }

    protected function offersNames(): bool
    {
        return true;
    }

    protected function screen(array $input): array
    {
        return ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'index'];
    }

    protected function read(array $input, AssistantContext $context): array
    {
        $days = max(1, min(365, self::id($input, 'days') ?? Card::WITHIN_DAYS));
        $query = $this->fetchTable('Users')->find('stalledProfile', withinDays: $days);
        $out = ['days' => $days, 'count' => (clone $query)->count()];
        $oldest = (clone $query)->first();
        // An instant: given with its offset, so the club's day is not mistaken for UTC's.
        $out['oldest_created'] = $oldest?->get('created')?->format(DATE_ATOM);
        if ($this->names()) {
            $out['names'] = $query->limit(50)->all()
                ->map(fn($user): string => trim($user->get('first_name') . ' ' . $user->get('last_name')))
                ->toList();
        }

        return $out;
    }
}
