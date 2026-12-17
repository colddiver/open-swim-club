<?php
declare(strict_types=1);

namespace App\Service;

use App\Auth\ClubRoles;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * Who can do what here, and where each answer comes from.
 *
 * Access in this application has two layers, and the difference between them is the thing people
 * get wrong.
 *
 * **The account role** is written on the account: superuser, or the ordinary user everyone starts
 * as. A superuser sets it deliberately and can unset it. (There was an admin role as well; it
 * gave what the committee seat gives, but for good, so it was retired in favour of the seat.)
 *
 * **Earned roles** -- coach, executive, season member -- are not stored anywhere as roles. They
 * are worked out from club data every time they are asked for: a row in this season's coaching
 * staff, a seat on the committee, a membership that is finished or paid for. They cannot be granted
 * or revoked on the user at all, because they are consequences. Removing somebody's access means
 * changing the thing that gives it, which is on a different screen entirely, and saying which
 * screen is most of what this class is for.
 *
 * For which seasons somebody is a coach or an executive is `App\Auth\ClubRoles`, which the account
 * asks as well; this screen asks about everybody at once.
 */
class RoleDirectory
{
    public const ACCOUNT = 'account';
    public const EARNED = 'earned';

    /**
     * Every role, in the order it is worth reading.
     *
     * @return array<int, array<string, mixed>>
     */
    public function roles(): array
    {
        return [
            [
                'key' => 'superuser',
                'label' => __('Superuser'),
                'kind' => self::ACCOUNT,
                'grants' => __('Everything, including the tools that can empty the site.'),
                'from' => __('Set on the account itself.'),
                'change' => __('Edit the person and tick Superuser. Only a superuser can do this.'),
                'editable' => true,
            ],
            [
                'key' => 'coach',
                'label' => __('Coach'),
                'kind' => self::EARNED,
                'grants' => __('Taking attendance, the practice stopwatch, and the coaching screens.'),
                'from' => __('Being on the coaching staff of the current season, or of the season open for '
                    . 'registration. Past seasons do not count.'),
                'change' => __('Season Management → the season → Coaches. Adding somebody there grants it; '
                    . 'removing them takes it away.'),
                'editable' => false,
            ],
            [
                'key' => 'executive',
                'label' => __('Club executive'),
                'kind' => self::EARNED,
                'grants' => __('The administration area for club business: registrations, seasons, finances, '
                    . 'attendance.'),
                // phpcs:disable Generic.Files.LineLength.TooLong -- translatable sentences
                'from' => __('Being an executive of the current season, or of the season open for registration. Between seasons, those of the last committee keep it until there is a new one.'),
                'change' => __('Season Management → the season → Roles. An executive asks for somebody to be added or removed; a superuser decides.'),
                // phpcs:enable
                'editable' => false,
            ],
            [
                'key' => 'member',
                'label' => __('Season member'),
                'kind' => self::EARNED,
                'grants' => __('The members-only parts of the site, and the practice stopwatch during a '
                    . 'practice.'),
                'from' => __('Holding a registration for the current season that is finished or paid for. One that was '
                    . 'only started does not count, nor one whose cheque or transfer is not recorded yet.'),
                'change' => __('Registrations → the member. Recording their payment gives it; cancelling their '
                    . 'registration takes it away.'),
                'editable' => false,
            ],
        ];
    }

    /**
     * The people who hold a role right now.
     *
     * @return array<int, array{id: string, name: string, detail: string|null}>
     */
    public function holders(string $key): array
    {
        return $this->holding($key, []);
    }

    /**
     * @param array<string, mixed> $who Conditions on the account: nobody in particular, or one person.
     * @return array<int, array{id: string, name: string, detail: string|null}>
     */
    private function holding(string $key, array $who): array
    {
        return match ($key) {
            'superuser' => $this->accountHolders(['Users.is_superuser' => true] + $who),
            'coach' => $this->seasonScoped('ClubCoaches', (new ClubRoles())->seasons(ClubRoles::COACHES), $who),
            'executive' => $this->seasonScoped(
                'ClubExecutives',
                (new ClubRoles())->seasons(ClubRoles::EXECUTIVES),
                $who,
            ),
            'member' => $this->memberHolders($who),
            default => [],
        };
    }

    /**
     * Which roles one person holds, and what gives each of them.
     *
     * Takes any entity with an id: the Users table's entity class comes from the authentication
     * plugin, and the application's own User extends it rather than replacing it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forUser(EntityInterface $user): array
    {
        $held = [];
        foreach ($this->roles() as $role) {
            foreach ($this->holding($role['key'], ['Users.id' => (string)$user->get('id')]) as $holder) {
                $held[] = $role + ['detail' => $holder['detail']];
            }
        }

        return $held;
    }

    // ── Where each earned role actually comes from ────────────────────────────

    /**
     * @param array<string, mixed> $conditions
     * @return array<int, array{id: string, name: string, detail: string|null}>
     */
    private function accountHolders(array $conditions): array
    {
        return TableRegistry::getTableLocator()->get('Users')->unhydratedFind()
            ->select(['id', 'first_name', 'last_name', 'email', 'active'])
            ->where($conditions)
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()
            ->map(fn(array $u) => [
                'id' => (string)$u['id'],
                'name' => trim($u['first_name'] . ' ' . $u['last_name']) ?: $u['email'],
                'detail' => $u['active'] ? null : __('account is inactive'),
            ])
            ->toList();
    }

    /**
     * @param array<string, mixed> $who
     * @return array<int, array{id: string, name: string, detail: string|null}>
     */
    private function memberHolders(array $who): array
    {
        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $current = $seasons->find('currentSeason')->first();
        if ($current === null) {
            return [];
        }

        return $this->seasonScoped(
            'SeasonMemberships',
            [(int)$current->get('id')],
            $who,
            'held',
        );
    }

    /**
     * Everyone attached to one of these seasons through the given table.
     *
     * @param array<int, int> $seasonIds
     * @param array<string, mixed> $who
     * @param string $finder Which of the table's rows count.
     * @return array<int, array{id: string, name: string, detail: string|null}>
     */
    private function seasonScoped(string $table, array $seasonIds, array $who, string $finder = 'all'): array
    {
        if (!$seasonIds) {
            return [];
        }

        $rows = TableRegistry::getTableLocator()->get($table)->unhydratedFind()
            ->find($finder)
            ->select([
                'user_id' => $table . '.user_id',
                'season_id' => $table . '.season_id',
                'first_name' => 'Users.first_name',
                'last_name' => 'Users.last_name',
                'email' => 'Users.email',
            ])
            ->innerJoinWith('Users')
            ->where([$table . '.season_id IN' => $seasonIds] + $who)
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()
            ->toList();

        $seasonNames = $this->seasonNames($seasonIds);
        $held = [];
        foreach ($rows as $row) {
            $id = (string)$row['user_id'];
            $season = $seasonNames[(int)$row['season_id']] ?? (string)$row['season_id'];
            if (isset($held[$id])) {
                $held[$id]['detail'] .= ', ' . $season;
                continue;
            }
            $held[$id] = [
                'id' => $id,
                'name' => trim($row['first_name'] . ' ' . $row['last_name']) ?: (string)$row['email'],
                'detail' => $season,
            ];
        }

        return array_values($held);
    }

    /** @param array<int, int> $ids @return array<int, string> */
    private function seasonNames(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        $names = [];
        foreach (
            TableRegistry::getTableLocator()->get('Seasons')->find('translations')
                ->where(['Seasons.id IN' => $ids])->all() as $season
        ) {
            $names[(int)$season->get('id')] = (string)($season->get('name') ?? $season->get('id'));
        }

        return $names;
    }
}
