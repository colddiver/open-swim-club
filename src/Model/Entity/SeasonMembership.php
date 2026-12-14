<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\TableRegistry;
use Cake\Core\Configure;

/**
 * Membership Entity
 *
 * @property string $id
 * @property string $user_id
 * @property int $season_id
 * @property int|null $season_membership_package_id
 * @property int|null $swim_age_group_id
 * @property int|null $club_practice_group_id
 * @property float|string|null $total_cost
 * @property bool|null $is_waiver_accepted
 * @property bool|null $is_paid
 * @property \Cake\I18n\DateTime|null $offline_payment_requested_at
 * @property bool|null $is_registered_with_governing_body
 * @property bool|null $is_complete
 * @property bool|null $is_cancelled
 * @property \Cake\I18n\DateTime|null $cancelled_at
 * @property string|null $cancellation_notes
 * @property bool|null $is_coach_membership
 * @property bool $is_admin_created
 * @property \Cake\I18n\DateTime|null $invitation_sent_at
 * @property int $wizard_step
 * @property string|null $wizard_data
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\SeasonMembershipPackage $season_membership_package
 * @property \App\Model\Entity\SwimAgeGroup $swim_age_group
 * @property \App\Model\Entity\PaymentItem[] $payment_items
 * @property \App\Model\Entity\SeasonPractice[] $season_practices
 * @property \App\Model\Entity\ClubPracticeGroup $club_practice_group
 * @property \App\Model\Entity\SeasonMembershipRebate[] $season_membership_rebates
 * @property \App\Model\Entity\SeasonMembershipGroupHistory[] $season_membership_group_history
 */
class SeasonMembership extends AppEntity
{
    /**
     * Never stored on the membership: the admin add form's new-member, rebate and first-payment
     * fields, which MembershipsController::add() reads from the request to create those rows.
     */
    public const TRANSIENT = [
        'new_first_name', 'new_last_name', 'new_email',
        'rebate_amount', 'rebate_notes',
        'payment_received', 'payment_method', 'payment_amount', 'payment_reference',
    ];

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        // Stamped when the member chose to settle by cheque or e-transfer. It
        // records intent only — is_paid and is_complete stay false until the
        // registrar records the money.
        'offline_payment_requested_at' => true,
        'user_id' => true,
        'season_id' => true,
        'season_membership_package_id' => true,
        'swim_age_group_id' => true,
        'swim_age_group' => true,
        'is_waiver_accepted' => true,
        'is_paid' => true,
        'is_registered_with_governing_body' => true,
        'is_complete' => true,
        'is_cancelled'        => true,
        'is_coach_membership' => true,
        'is_admin_created'    => true,
        'invitation_sent_at'  => true,
        'wizard_step'         => true,
        'wizard_data'         => true,
        'total_cost' => true,
        'club_practice_group_id' => true,
        'club_practice_group' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'user' => true,
        'season' => true,
        'season_membership_rebates' => true,
        'season_membership_group_history' => true,
    ];

    protected function _getMembershipPackageName()
    {
        $t = TableRegistry::getTableLocator()->get('SeasonMembershipPackages');
        //get row property
        $v = $this->get('season_membership_package_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
        else
            return "";
    }

    protected function _getIsExpired(): bool
    {
        if ($this->is_cancelled) {
            return true;
        }
        $endDate = $this->season->end_date ?? null;
        if ($endDate === null) {
            return false;
        }
        return $endDate->isPast();
    }

    protected function _getIsValid(): bool
    {
        return $this->is_complete && !$this->_getIsExpired();
    }

    protected function _getSeasonName()
    {
        $t = TableRegistry::getTableLocator()->get('Seasons');
        //get row property
        $v = $this->get('season_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
        else
            return "";
    }
    protected function _getUserName()
    {
        $t = TableRegistry::getTableLocator()->get('Users');
        //get row property
        $v = $this->get('user_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->FullName ?? '';
        else
            return "";
    }
}
