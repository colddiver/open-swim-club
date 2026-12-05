<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * Who can do what here, and where each answer comes from.
 *
 * Access in this application has two layers, and the difference between them is the thing people
 * get wrong.
 *
 * **Account roles** are written on the account: superuser, admin, or the ordinary user everyone
 * starts as. Somebody sets them deliberately and somebody can unset them.
 *
 * **Earned roles** -- coach, executive, season member -- are not stored anywhere as roles. They
 * are worked out from club data every time they are asked for: a row in this season's coaching
 * staff, a seat on the committee, a membership that has not been cancelled. They cannot be granted
 * or revoked on the user at all, because they are consequences. Removing somebody's access means
 * changing the thing that gives it, which is on a different screen entirely, and saying which
 * screen is most of what this class is for.
 *
 * The rules are duplicated from User::_getIsCoach(), _getIsExecutive() and _getIsValidMember()
 * rather than derived from them, because the entity answers for one person at a time and these
 * screens ask about everybody at once. The tests hold the two in step.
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
                'key' => 'admin',
                'label' => __('Administrator'),
                'kind' => self::ACCOUNT,
                'grants' => __('The whole administration area, short of the superuser-only tools.'),
                'from' => __('Set on the account itself.'),
                'change' => __('Edit the person and change their role.'),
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
                'from' => __('Holding a seat on the committee of the current season, the season open for '
                    . 'registration, or the most recent season that has a committee at all.'),
                'change' => __('Season Management → the season → Committee. The last clause is deliberate: '
                    . 'between one season ending and the next being set up there is no current '
                    . 'season, and without it the committee would lose the admin panel the '
                    . 'morning after the old season ended.'),
                'editable' => false,
            ],
            [
                'key' => 'member',
                'label' => __('Season member'),
                'kind' => self::EARNED,
                'grants' => __('The members-only parts of the site, and the practice stopwatch during a '
                    . 'practice.'),
                'from' => __('Holding a registration for the current season that has not been cancelled. '
                    . 'Note that this does not depend on having paid.'),
                'change' => __('Registrations → the member. Cancelling their registration takes it away; '
                    . 'marking it unpaid does not.'),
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
        return match ($key) {
            'superuser' => $this->accountHolders(['Users.is_superuser' => true]),
            'admin' => $this->accountHolders(['Users.role' => 'admin', 'Users.is_superuser' => false]),
            'coach' => $this->coachHolders(),
            'executive' => $this->executiveHolders(),
            'member' => $this->memberHolders(),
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
            $holders = $this->holders($role['key']);
            foreach ($holders as $holder) {
                if ((string)$holder['id'] === (string)$user->get('id')) {
                    $held[] = $role + ['detail' => $holder['detail']];
                    break;
                }
            }
        }

        return $held;
    }

    /**
     * Groups, which grant nothing at present.
     *
     * They are a leftover from the authentication plugin that duplicates the account role, and
     * nothing in config/permissions.php reads them -- five of the six accounts in the group called
     * "Admin" have no administrative access whatever. Kept because finer-grained roles (a store
     * manager, a treasurer) are the obvious thing to build on them.
     *
     * @return array<int, array{id: int, name: string, members: int}>
     */
    public function groups(): array
    {
        $groups = TableRegistry::getTableLocator()->get('Groups');

        // No ->select(): the translation strategy needs the row, and restricting the columns
        // leaves `name` unhydrated so every group comes back as "#1".
        $users = TableRegistry::getTableLocator()->get('Users');
        $rows = [];
        foreach ($groups->find('translations')->all() as $group) {
            $id = (int)$group->get('id');
            $rows[] = [
                'id' => $id,
                'name' => (string)($group->get('name') ?? '#' . $id),
                'members' => $users->find()->where(['Users.group_id' => $id])->count(),
            ];
        }

        return $rows;
    }

    // ── Where each earned role actually comes from ────────────────────────────

    /** @return array<int, int> */
    private function activeSeasonIds(bool $includeLatestWithExecutives = false): array
    {
        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $ids = [
            $seasons->find('currentSeason')->first()?->get('id'),
            $seasons->find('currentRegistrationSeason')->first()?->get('id'),
        ];

        if ($includeLatestWithExecutives) {
            $ids[] = TableRegistry::getTableLocator()->get('ClubExecutives')->unhydratedFind()
                ->select(['ClubExecutives.season_id'])
                ->innerJoinWith('Seasons')
                ->orderBy(['Seasons.start_date' => 'DESC', 'Seasons.id' => 'DESC'])
                ->first()['season_id'] ?? null;
        }

        return array_values(array_unique(array_filter($ids)));
    }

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

    /** @return array<int, array{id: string, name: string, detail: string|null}> */
    private function coachHolders(): array
    {
        return $this->seasonScoped('ClubCoaches', $this->activeSeasonIds(), []);
    }

    /** @return array<int, array{id: string, name: string, detail: string|null}> */
    private function executiveHolders(): array
    {
        return $this->seasonScoped('ClubExecutives', $this->activeSeasonIds(true), []);
    }

    /** @return array<int, array{id: string, name: string, detail: string|null}> */
    private function memberHolders(): array
    {
        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $current = $seasons->find('currentSeason')->first();
        if ($current === null) {
            return [];
        }

        return $this->seasonScoped(
            'SeasonMemberships',
            [(int)$current->get('id')],
            ['SeasonMemberships.is_cancelled' => false],
        );
    }

    /**
     * Everyone attached to one of these seasons through the given table.
     *
     * @param array<int, int> $seasonIds
     * @param array<string, mixed> $extra
     * @return array<int, array{id: string, name: string, detail: string|null}>
     */
    private function seasonScoped(string $table, array $seasonIds, array $extra): array
    {
        if (!$seasonIds) {
            return [];
        }

        $rows = TableRegistry::getTableLocator()->get($table)->unhydratedFind()
            ->select([
                'user_id' => $table . '.user_id',
                'season_id' => $table . '.season_id',
                'first_name' => 'Users.first_name',
                'last_name' => 'Users.last_name',
                'email' => 'Users.email',
            ])
            ->innerJoinWith('Users')
            ->where([$table . '.season_id IN' => $seasonIds] + $extra)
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
