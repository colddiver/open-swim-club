<?php
declare(strict_types=1);

namespace App\Service\Email;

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

    private ?int $currentSeasonId = null;
    private bool $currentSeasonResolved = false;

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
                'locale' => (string)($s['locale'] ?? $this->defaultLocale),
            ]];
        }

        $userId = $entity->has('user_id') ? $entity->get('user_id') : null;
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

    /**
     * Executives/coaches for the entity's season.
     *
     * @return array<int, array{email:string, name:string, locale:string}>
     */
    private function seasonScoped(string $table, EntityInterface $entity): array
    {
        // Group recipients (executives/coaches/…) are ALWAYS pinned to a single
        // season: the entity's own when it has one, else the current/active
        // season. We never query across all seasons — that would email every
        // season's executives/coaches/swimmers, which must never happen.
        $seasonId = $entity->has('season_id') ? $entity->get('season_id') : null;

        return $this->usersForSeason($table, $seasonId ?: $this->currentSeasonId());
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
        $seasonId = $this->currentSeasonId();
        $out = [];
        foreach ($roles as $role) {
            $out[$role] = match ($role) {
                EmailEventRegistry::ROLE_EXECUTIVES => [
                    'contextual' => false, 'season_id' => $seasonId,
                    'recipients' => $this->usersForSeason('ClubExecutives', $seasonId),
                ],
                EmailEventRegistry::ROLE_COACHES => [
                    'contextual' => false, 'season_id' => $seasonId,
                    'recipients' => $this->usersForSeason('ClubCoaches', $seasonId),
                ],
                default => ['contextual' => true, 'season_id' => null, 'recipients' => []],
            };
        }

        return $out;
    }

    /**
     * The current/active season id: date-based (today within start/end), falling
     * back to the season currently open for registration. Cached per instance.
     * Null when neither applies — callers then return NO season-scoped group
     * recipients (never an all-seasons send).
     */
    private function currentSeasonId(): ?int
    {
        if ($this->currentSeasonResolved) {
            return $this->currentSeasonId;
        }
        $this->currentSeasonResolved = true;

        $seasons = $this->fetchTable('Seasons');
        $season  = $seasons->find('currentSeason')->first()
            ?? $seasons->find('currentRegistrationSeason')->first();
        $this->currentSeasonId = $season ? (int)$season->id : null;

        return $this->currentSeasonId;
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
