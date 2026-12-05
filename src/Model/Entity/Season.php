<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * Season Entity
 *
 * @property int $id
 * @property \Cake\I18n\Date $start_date
 * @property \Cake\I18n\Date $end_date
 * @property bool|null $is_closed_for_registration
 * @property \Cake\I18n\DateTime|null $financials_locked_at
 * @property \Cake\I18n\DateTime|null $financials_unlocked_at
 * @property int|null $club_liability_waiver_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property int|null $club_governing_body_year_id
 * @property string|null $name
 * @property string|null $description
 * @property \App\Model\Entity\ClubAwardRecipient[] $club_award_recipients
 * @property \App\Model\Entity\ClubExecutive[] $club_executives
 * @property \App\Model\Entity\ClubCoach[] $coaches
 * @property \App\Model\Entity\ClubCommittee[] $club_committees
 * @property \App\Model\Entity\ClubCommitteeMember[] $club_committee_members
 * @property \App\Model\Entity\ClubCommitteeObjective[] $club_committee_objectives
 * @property \App\Model\Entity\ClubEvent[] $events
 * @property \App\Model\Entity\SeasonMembershipPackage[] $membership_packages
 * @property \App\Model\Entity\SeasonMembership[] $memberships
 * @property \App\Model\Entity\ClubNewsArticle[] $club_news_articles
 * @property \App\Model\Entity\SeasonPractice[] $practices
 * @property \App\Model\Entity\StoreOrder[] $store_orders
 * @property \App\Model\Entity\ClubExpense[] $club_expenses
 * @property \App\Model\Entity\ClubRevenue[] $club_revenues
 * @property \App\Model\Entity\StoreGroupOrder[] $store_group_orders
 * @property \App\Model\Entity\CmsWidget[] $cms_widgets
 * @property \App\Model\Entity\ClubFeeSchedule[] $fee_schedules
 * @property \App\Model\Entity\ClubLiabilityWaiver $club_liability_waiver
 * @property \App\Model\Entity\ClubGoverningBodyYear $club_governing_body_year
 * @property \App\Model\Entity\StoreProduct[] $store_products
 * @property string $name_en
 * @property string $name_fr
 * @property string $description_en
 * @property string $description_fr
 * @property string $waiver_en
 * @property string $waiver_fr
 * @property float $club_registration_fee
 * @property float $coach_registration_fee
 * @property float $swimmer_registration_fee
 * @property \App\Model\Entity\Payment[] $payments
 */
class Season extends Entity
{
    use TranslateTrait;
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
        '_translations' => true,
        'name'          => true,
        'description'   => true,
        'start_date' => true,
        'end_date' => true,
        'club_registration_fee' => true,
        'coach_registration_fee' => true,
        'swimmer_registration_fee' => true,
        'is_closed_for_registration' => true,
        'club_liability_waiver_id' => true,
        'club_liability_waiver' => true,
        'club_governing_body_year_id' => true,
        'club_governing_body_year' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'award_recipients' => true,
        'club_executives' => true,
        'coaches' => true,
        'committee_members' => true,
        'committee_objectives' => true,
        'events' => true,
        'membership_packages' => true,
        'memberships' => true,
        'news' => true,
        'payments' => true,
        'practices' => true,
        'sales' => true,
        'club_expenses' => true,
        'club_revenues' => true,
    ];
}
