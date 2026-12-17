<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * Somebody an executive asked to have added to a season's committee, or taken off it.
 *
 * @property int $id
 * @property int $season_id
 * @property string $user_id
 * @property int $club_executive_role_id
 * @property string $wants
 * @property string $status
 * @property bool|null $waiting
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $decided_at
 * @property string|null $decided_by
 * @property \App\Model\Entity\ClubExecutiveRole $club_executive_role
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\User|null $createdBy
 * @property \App\Model\Entity\Season $season
 * @property-read string $what What is asked for, in words; the person and the role are loaded with it.
 */
class ClubExecutiveRequest extends AppEntity
{
    public const ADD = 'add';
    public const REMOVE = 'remove';

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REFUSED = 'refused';
    public const WITHDRAWN = 'withdrawn';

    /**
     * Nothing about one comes from a form as it is: App\Service\ExecutiveChanges makes and decides them.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'season_id' => true,
        'user_id' => true,
        'club_executive_role_id' => true,
        'wants' => true,
    ];

    /**
     * What one of them came to, in words.
     *
     * @return array<string, string>
     */
    public static function outcomes(): array
    {
        return [
            self::PENDING => __('Waiting'),
            self::APPROVED => __('Approved'),
            self::REFUSED => __('Refused'),
            self::WITHDRAWN => __('Withdrawn'),
        ];
    }

    protected function _getWhat(): string
    {
        $name = (string)$this->user->get('full_name');
        $role = (string)$this->club_executive_role->name;

        return $this->wants === self::ADD ? __('Add {0} as {1}', $name, $role) : __('Remove {0}, {1}', $name, $role);
    }
}
