<?php
declare(strict_types=1);

namespace App\Service\Email;

use App\Auth\ClubRoles;
use App\Model\Entity\User;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Resolves a trigger's recipient roles into concrete recipients for an entity.
 *
 * Each recipient is ['email' => string, 'name' => string, 'locale' => string],
 * deduplicated by email. Locale comes from users.preferred_language (null = site
 * default).
 */
class RecipientResolver
{
    use LocatorAwareTrait;

    public function __construct(private string $defaultLocale = 'en')
    {
    }

    /**
     * @param array<int,string> $roles  subset of EmailEventRegistry::roles()
     * @param array<string,mixed> $context  may contain 'actor_id'
     * @return array<int, array{email:string, name:string, locale:string}>
     */
    public function resolve(array $roles, EntityInterface $entity, array $context = [], array $fixedEmails = []): array
    {
        $out = [];
        foreach ($roles as $role) {
            $found = match ($role) {
                EmailEventRegistry::ROLE_ACTOR      => $this->actor($context),
                EmailEventRegistry::ROLE_SUBJECT    => $this->subject($entity, $context),
                EmailEventRegistry::ROLE_EXECUTIVES => $this->seasonScoped('ClubExecutives', $entity),
                EmailEventRegistry::ROLE_COACHES    => $this->seasonScoped('ClubCoaches', $entity),
                EmailEventRegistry::ROLE_SUPERUSERS => $this->superusers(),
                default                             => [],
            };
            foreach ($found as $r) {
                if (!empty($r['email'])) {
                    $out[strtolower($r['email'])] = $r;   // dedupe by email
                }
            }
        }

        // Fixed addresses (e.g. a club inbox) — site default locale.
        foreach ($fixedEmails as $email) {
            $email = trim((string)$email);
            if ($email !== '') {
                $key = strtolower($email);
                $out[$key] = $out[$key] ?? ['email' => $email, 'name' => $email, 'locale' => $this->defaultLocale];
            }
        }

        return array_values($out);
    }

    /**
     * @return array<int, array{email:string, name:string, locale:string}>
     */
    private function actor(array $context): array
    {
        $actorId = $context['actor_id'] ?? null;

        return $actorId ? $this->usersById([$actorId]) : [];
    }

    /**
     * The user the entity is about. Prefers a linked user_id; for guest meet
     * swimmers, uses the row's own email/name fields.
     *
     * @return array<int, array{email:string, name:string, locale:string}>
     */
    private function subject(EntityInterface $entity, array $context = []): array
    {
        // Explicit subject supplied by the dispatcher (e.g. a meet guest swimmer
        // whose contact info lives on a related row, not the dispatched entity).
        if (!empty($context['subject']['email'])) {
            $s = $context['subject'];

            return [[
                'email'  => (string)$s['email'],
                'name'   => (string)($s['name'] ?? $s['email']),
                'locale' => (string)($s['locale'] ?? $this->localeOf((string)$s['email'])),
            ]];
        }

        // An account is about itself, and has no such field to ask for.
        $userId = !$entity instanceof User && $entity->has('user_id') ? $entity->get('user_id') : null;
        if ($userId) {
            return $this->usersById([$userId]);
        }

        // Guest/self fallback (e.g. MeetSwimmers, or a User entity itself): the
        // row carries its own contact info.
        $email = $entity->has('email') ? $entity->get('email') : null;
        if ($email) {
            $name   = trim((string)($entity->get('first_name') ?? '') . ' ' . (string)($entity->get('last_name') ?? ''));
            $locale = ($entity->has('preferred_language') && $entity->get('preferred_language'))
                ? (string)$entity->get('preferred_language')
                : $this->defaultLocale;

            return [['email' => (string)$email, 'name' => $name ?: (string)$email, 'locale' => $locale]];
        }

        return [];
    }

    /** The language whoever has this address asked for, or the site's. */
    private function localeOf(string $email): string
    {
        $account = $this->fetchTable('Users')->find()
            ->select(['Users.preferred_language'])
            ->where(['Users.email' => $email, 'Users.preferred_language IS NOT' => null])
            ->first();

        return (string)$account?->get('preferred_language') ?: $this->defaultLocale;
    }

    /**
     * Executives/coaches for the entity's season.
     *
     * @return array<int, array{email:string, name:string, locale:string}>
     */
    private function seasonScoped(string $table, EntityInterface $entity): array
    {
        // Group recipients (executives/coaches/…) are ALWAYS pinned to a single
        // season: the entity's own when it has one, else the one the role is
        // held through now (ClubRoles). We never query across all seasons — that would email every
        // season's executives/coaches/swimmers, which must never happen.
        // (An account is of no season, and has no such field to ask for.)
        $seasonId = !$entity instanceof User && $entity->has('season_id') ? $entity->get('season_id') : null;

        $found = $this->usersForSeason($table, $seasonId);
        // A season being set up has no committee yet: the one there is hears about it.
        if ($seasonId && ($found !== [] || $table !== ClubRoles::EXECUTIVES)) {
            return $found;
        }

        return $this->usersForSeason($table, (new ClubRoles())->season($table));
    }

    /**
     * Those who run the site, whatever the season.
     *
     * @return array<int, array{email:string, name:string, locale:string}>
     */
    private function superusers(): array
    {
        $ids = $this->fetchTable('Users')->find()
            ->where(['Users.is_superuser' => true, 'Users.active' => true])
            ->all()
            ->extract('id')
            ->toList();

        return $this->usersById($ids);
    }

    /**
     * Members of a season-scoped table (ClubExecutives/ClubCoaches/…) for one
     * season. Returns [] when $seasonId is null — never an all-seasons query.
     *
     * @return array<int, array{email:string, name:string, locale:string}>
     */
    private function usersForSeason(string $table, ?int $seasonId): array
    {
        if (!$seasonId) {
            return [];
        }
        $userIds = $this->fetchTable($table)->find()
            ->select(['user_id'])
            ->where([$table . '.season_id' => $seasonId])
            ->all()->extract('user_id')->toArray();

        return $this->usersById(array_filter($userIds));
    }

    /**
     * Preview who each role would reach, for the admin UI. Season-scoped roles
     * are pinned to the current/active season (same rule as a real send).
     * Per-registration roles (subject/actor) are 'contextual' — their recipient
     * depends on the individual event, so no fixed list is shown.
     *
     * @param array<int,string> $roles
     * @return array<string, array{contextual:bool, season_id:?int, recipients:array}>
     */
    public function preview(array $roles): array
    {
        $held = new ClubRoles();
        $fixed = fn(string $table, ?int $season): array => [
            'contextual' => false,
            'season_id' => $season,
            'recipients' => $this->usersForSeason($table, $season),
        ];
        $out = [];
        foreach ($roles as $role) {
            $out[$role] = match ($role) {
                EmailEventRegistry::ROLE_EXECUTIVES =>
                    $fixed(ClubRoles::EXECUTIVES, $held->season(ClubRoles::EXECUTIVES)),
                EmailEventRegistry::ROLE_COACHES => $fixed(ClubRoles::COACHES, $held->season(ClubRoles::COACHES)),
                EmailEventRegistry::ROLE_SUPERUSERS => [
                    'contextual' => false, 'season_id' => null, 'recipients' => $this->superusers(),
                ],
                default => ['contextual' => true, 'season_id' => null, 'recipients' => []],
            };
        }

        return $out;
    }

    /**
     * Load users by id → recipient rows.
     *
     * @param array<int,mixed> $ids
     * @return array<int, array{email:string, name:string, locale:string}>
     */
    private function usersById(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (empty($ids)) {
            return [];
        }
        $rows = [];
        $users = $this->fetchTable('Users')->find()
            ->select(['first_name', 'last_name', 'email', 'preferred_language'])
            ->where(['Users.id IN' => $ids])->all();
        foreach ($users as $u) {
            if (empty($u->email)) {
                continue;
            }
            $rows[] = [
                'email'  => (string)$u->email,
                'name'   => trim((string)$u->first_name . ' ' . (string)$u->last_name) ?: (string)$u->email,
                'locale' => $u->preferred_language ?: $this->defaultLocale,
            ];
        }

        return $rows;
    }
}
