<?php
declare(strict_types=1);

namespace App\Service\Email;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Who a group email goes to.
 *
 * A send names one or more groups, and gets everyone in any of them, each address once. The groups
 * are queries against the club's records, not lists anybody keeps: Season Members are the season's
 * membership records, Coaches the season's coaching staff, and so on. Coaches used to be in none of
 * them, so a newsletter to the season's members never reached a coach who was not also a member.
 *
 * The groups an email log records are stored as their keys joined with commas, in the order of
 * {@see self::labels()}.
 */
class RecipientGroups
{
    use LocatorAwareTrait;

    /** Groups whose filter is a season (none chosen means every season, except Season Members). */
    public const SEASON_GROUPS = ['season_members', 'coaches', 'club_executives', 'committee_members'];

    /** Groups whose filter is a meet, which they require. */
    public const MEET_GROUPS = ['meet_swimmers', 'meet_volunteers'];

    /** What the send screen ticks before anyone touches it: the club's general audience. */
    public const DEFAULT_GROUPS = ['season_members', 'coaches'];

    /**
     * The groups a send can choose, by key, with their labels.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'season_members'    => __('Season Members'),
            'coaches'           => __('Coaches'),
            'meet_swimmers'     => __('Meet Swimmers'),
            'meet_volunteers'   => __('Meet Volunteers'),
            'club_executives'   => __('Club Executives'),
            'committee_members' => __('Committee Members'),
        ];
    }

    /**
     * The known groups among those asked for, in the order of {@see self::labels()}.
     *
     * @param mixed $groups A list of keys, a single key, or a comma-joined string of them.
     * @return list<string>
     */
    public static function normalise(mixed $groups): array
    {
        if (is_string($groups)) {
            $groups = explode(',', $groups);
        }
        if (!is_array($groups)) {
            return [];
        }
        $asked = array_map(fn($g) => trim((string)$g), $groups);

        return array_values(array_filter(array_keys(self::labels()), fn($k) => in_array($k, $asked, true)));
    }

    /**
     * A stored group value (one key, or several joined with commas) as people read it.
     */
    public static function describe(?string $stored): string
    {
        if ($stored === null || $stored === '') {
            return '—';
        }
        $labels = self::labels() + ['individual' => __('Individual')];
        $parts = array_map(fn($k) => $labels[$k] ?? $k, explode(',', $stored));

        return implode(', ', $parts);
    }

    /**
     * Everyone in any of the groups, each address once.
     *
     * @param list<string> $groups Group keys, as {@see self::normalise()} returns them.
     * @param array<string, mixed> $filter `season_id`, `meet_id`, `status`.
     * @return list<array{email: string, name: string}>
     */
    public function resolve(array $groups, array $filter): array
    {
        $list = [];
        foreach (self::normalise($groups) as $group) {
            foreach ($this->people($group, $filter) as $person) {
                $email = trim((string)($person['email'] ?? ''));
                if ($email === '' || isset($list[strtolower($email)])) {
                    continue;
                }
                $list[strtolower($email)] = [
                    'email' => $email,
                    'name'  => trim(($person['first_name'] ?? '') . ' ' . ($person['last_name'] ?? '')),
                ];
            }
        }

        return array_values($list);
    }

    /**
     * @param array<string, mixed> $filter
     * @return iterable<array{email?: string|null, first_name?: string|null, last_name?: string|null}>
     */
    private function people(string $group, array $filter): iterable
    {
        $seasonId = (int)($filter['season_id'] ?? 0) ?: null;
        $meetId   = (int)($filter['meet_id'] ?? 0);
        $person   = ['email' => 'Users.email', 'first_name' => 'Users.first_name', 'last_name' => 'Users.last_name'];

        switch ($group) {
            case 'season_members':
                // A season is required: "every member of every season" is not an audience.
                if ($seasonId === null) {
                    return [];
                }

                return $this->fetchTable('SeasonMemberships')->unhydratedFind()
                    ->select($person)->innerJoinWith('Users')
                    ->where(['SeasonMemberships.season_id' => $seasonId])
                    ->all();

            case 'coaches':
                $q = $this->fetchTable('ClubCoaches')->unhydratedFind()
                    ->select($person)->innerJoinWith('Users');
                if ($seasonId !== null) {
                    $q->where(['ClubCoaches.season_id' => $seasonId]);
                }

                return $q->all();

            case 'club_executives':
                $q = $this->fetchTable('ClubExecutives')->unhydratedFind()
                    ->select($person)->innerJoinWith('Users');
                if ($seasonId !== null) {
                    $q->where(['ClubExecutives.season_id' => $seasonId]);
                }

                return $q->all();

            case 'committee_members':
                $q = $this->fetchTable('ClubCommitteeMembers')->unhydratedFind()
                    ->select($person)->innerJoinWith('Users');
                if ($seasonId !== null) {
                    $q->where(['ClubCommitteeMembers.season_id' => $seasonId]);
                }

                return $q->all();

            case 'meet_swimmers':
                $conditions = ['MeetSwimmers.meet_id' => $meetId];
                if (!empty($filter['status'])) {
                    $conditions['MeetSwimmerRegistrations.registration_status'] = $filter['status'];
                }

                return $this->fetchTable('MeetSwimmerRegistrations')->unhydratedFind()
                    ->select([
                        'email'      => 'MeetSwimmers.email',
                        'first_name' => 'MeetSwimmers.first_name',
                        'last_name'  => 'MeetSwimmers.last_name',
                    ])
                    ->innerJoinWith('MeetSwimmers')
                    ->where($conditions)
                    ->all();

            case 'meet_volunteers':
                return $this->fetchTable('MeetVolunteers')->unhydratedFind()
                    ->select(['email', 'first_name', 'last_name'])
                    ->where(['MeetVolunteers.meet_id' => $meetId])
                    ->all();
        }

        return [];
    }
}
