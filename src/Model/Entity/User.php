<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Auth\ClubRoles;
use App\Model\Table\SwimAgeGroupsTable;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use CakeDC\Users\Model\Entity\User as CakeDCUsersUser;

/**
 * User Entity
 *
 * @property string $id
 * @property string $username
 * @property string|null $email
 * @property string $password
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $token
 * @property \Cake\I18n\DateTime|null $token_expires
 * @property string|null $api_token
 * @property \Cake\I18n\DateTime|null $activation_date
 * @property string|null $secret
 * @property bool|null $secret_verified
 * @property \Cake\I18n\DateTime|null $tos_date
 * @property bool $active
 * @property \Cake\I18n\DateTime|null $deactivated_at When the club switched it off; null if never confirmed.
 * @property bool $is_superuser
 * @property string|null $role
 * @property \Cake\I18n\DateTime $created
 * @property \Cake\I18n\DateTime $modified
 * @property array|null $additional_data
 * @property \Cake\I18n\DateTime|null $last_login
 * @property \Cake\I18n\DateTime|null $lockout_time
 * @property string|null $login_token
 * @property \Cake\I18n\DateTime|null $login_token_date
 * @property bool $token_send_requested
 * @property int|null $swim_gender_id
 * @property \Cake\I18n\Date|null $date_of_birth
 * @property string|null $phone
 * @property int|null $club_privacy_policy_id
 * @property string|null $photo
 * @property string|null $photo_dir
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property int|null $location_id
 * @property string|null $address_unit
 * @property string|null $preferred_language
 * @property string|null $provider_payout_account_id
 * @property bool $provider_payout_onboarding_complete
 * @property \Cake\I18n\DateTime|null $info_confirmed_at
 * @property int $session_epoch
 * @property \Cake\I18n\DateTime|null $last_active_at
 * @property \App\Model\Entity\SwimGender $swim_gender
 * @property \App\Model\Entity\ClubPrivacyPolicy $club_privacy_policy
 * @property \App\Model\Entity\ClubAwardRecipient[] $club_award_recipients
 * @property \App\Model\Entity\ClubAsset[] $club_assets
 * @property \App\Model\Entity\ClubExecutive[] $club_executives
 * @property \App\Model\Entity\ClubCoach[] $club_coaches
 * @property \App\Model\Entity\ClubCommitteeMember[] $club_committee_members
 * @property \App\Model\Entity\ClubEventParticipant[] $club_event_participants
 * @property \App\Model\Entity\SeasonMembership[] $season_memberships
 * @property \App\Model\Entity\Payment[] $payments
 * @property \App\Model\Entity\StoreOrder[] $store_orders
 * @property-read bool $is_executive Elected executive of the current, registration or latest season.
 * @property-read bool $is_coach
 * @property-read bool $is_valid_member
 * @property-read bool $is_profile_complete
 */
class User extends CakeDCUsersUser
{
    use ChecksFieldNamesTrait;

    /**
     * Never stored, travelling on the entity through a form on purpose: the photo form's "Remove
     * photo" (read by PhotoCleanupBehavior before the save), the second password box, the privacy
     * consent box and the page to return to (read by UsersController from the request).
     */
    public const TRANSIENT = [
        'remove_photo',
        'password_confirm',
        'current_password',
        'redirect',
        'providedPrivacyConsent',
    ];

    public const PHOTO_CROP_W = 200;
    public const PHOTO_CROP_H = 200;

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
        // What an account may do, whether it works, where its money goes, and the records it owns are
        // set one by one by the code that decides them, never from a form.
        'role' => false,
        'active' => false,
        'additional_data' => false,
        'provider_payout_account_id' => false,
        'provider_payout_onboarding_complete' => false,
        'club_assets' => false,
        'club_executives' => false,
        'payments' => false,
        'first_name' => true,
        'last_name' => true,
        'email' => true,
        'username' => true,
        'password' => true,
        'swim_gender_id' => true,
        'swim_gender' => true,
        'date_of_birth' => true,
        'location_id' => true,
        'address_unit' => true,
        'phone' => true,
        'preferred_language' => true,
        'providedPrivacyConsent' => true,
        'club_privacy_policy_id' => true,
        'photo' => true,
        // Proffer's to set, from an upload; a posted value once named any folder on the server.
        'photo_dir' => false,
        'remove_photo' => true,
        'deactivated_at' => false, // follows `active`: UsersTable::beforeSave()
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
    ];

    /**
     * Fields that are excluded from array and JSON versions of the entity. This list replaces the
     * plugin's, so it names all the plugin hides: `login_token` signs somebody in.
     *
     * @var list<string>
     */
    protected array $_hidden = [
        'additional_data',
        'api_token',
        'login_token',
        'login_token_date',
        'password',
        'secret',
        'token',
        'token_expires',
    ];

    protected function _getAgeGroup(): string
    {
        return $this->clubAgeGroup()?->label ?? 'N/A';
    }

    protected function _getAgeGroupId(): ?int
    {
        return $this->clubAgeGroup()?->id;
    }

    /** By the club's own rule, as a registration is. */
    private function clubAgeGroup(): ?SwimAgeGroup
    {
        $groups = TableRegistry::getTableLocator()->get('SwimAgeGroups');
        assert($groups instanceof SwimAgeGroupsTable);

        return $groups->forDateOfBirth($this->get('date_of_birth'));
    }

    // Memoize computed role properties — one DB hit per property per request
    // (CurrentAccountMiddleware reads the account afresh for each).
    protected array $_roleCache = [];

    /**
     * Override role properties for impersonation testing (debug only).
     * Called by RoleImpersonationMiddleware on a cloned entity.
     */
    public function applyRoleOverrides(array $overrides): void
    {
        if (isset($overrides['role'])) {
            $this->set('role', $overrides['role']);
            // SuperuserPolicy checks is_superuser; zero it out so it doesn't bypass RBAC.
            $this->set('is_superuser', $overrides['role'] === 'superuser');
        }
        foreach (['is_coach', 'is_executive', 'is_valid_member'] as $prop) {
            if (array_key_exists($prop, $overrides)) {
                $this->_roleCache[$prop] = (bool)$overrides[$prop];
            }
        }
    }

    protected function _getIsExecutive(): bool
    {
        return $this->_roleCache['is_executive'] ??= (new ClubRoles())
            ->holds(ClubRoles::EXECUTIVES, (string)$this->get('id'));
    }

    protected function _getIsCoach(): bool
    {
        return $this->_roleCache['is_coach'] ??= (new ClubRoles())
            ->holds(ClubRoles::COACHES, (string)$this->get('id'));
    }

    protected function _getIsValidMember(): bool
    {
        if (array_key_exists('is_valid_member', $this->_roleCache)) {
            return $this->_roleCache['is_valid_member'];
        }
        $seasonsTable = TableRegistry::getTableLocator()->get('Seasons');
        $currentSeason = $seasonsTable->find('currentSeason')->first();

        if (!$currentSeason) {
            return $this->_roleCache['is_valid_member'] = false;
        }

        /** @var \App\Model\Table\SeasonMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('SeasonMemberships');

        return $this->_roleCache['is_valid_member'] = $memberships
            ->isMemberOf((string)$this->get('id'), (int)$currentSeason->id);
    }

    /**
     * What a username chosen at sign-up may be: 3 to 30 letters, digits, dots, hyphens and
     * underscores. No spaces, so it cannot carry a sentence. The sign-up bots of late 2026 used the
     * username for an advert ("Pick Up Your Welcome Bonus example.ru"); nobody signing up for a
     * swim club needs a space in theirs. Accounts made before the rule keep what they have.
     */
    public const USERNAME_PATTERN = '/^[\p{L}\p{N}._-]{3,30}$/u';

    /** The same rule for a browser's `pattern` attribute (the `v` flag: a hyphen is escaped). */
    public const USERNAME_HTML_PATTERN = '[\p{L}\p{N}._\-]{3,30}';

    /** additional_data key marking an account that still owes its profile. */
    public const NEEDS_PROFILE = 'needs_profile';

    /**
     * Whether the account has finished onboarding.
     *
     * Two ways in, both cleared by completeProfile. Admin-created accounts start
     * as "guests" (unusable password, additional_data.is_guest set). Accounts
     * that registered themselves start with needs_profile set, because
     * registration asks only for the credentials -- name, date of birth, gender,
     * phone and address are collected once the member has verified their address
     * and is signed in.
     *
     * Kept apart rather than reusing is_guest: a guest is somebody the club
     * created a record for, who has never chosen a password, and the screen says
     * different things to each of them.
     */
    protected function _getIsProfileComplete(): bool
    {
        $data = $this->get('additional_data');
        if (!is_array($data)) {
            return true;
        }

        return empty($data['is_guest']) && empty($data[self::NEEDS_PROFILE]);
    }

    /**
     * How many reminders to finish their profile anybody is sent by hand.
     *
     * Two: one in case the first was missed, and that is all. Most of the accounts that stall on
     * that form are bots, often holding an address that belongs to somebody else entirely, and a
     * club that keeps writing to it is the one marked as a spammer.
     */
    public const PROFILE_NUDGE_LIMIT = 2;

    /**
     * How many of those reminders this account has been sent.
     *
     * The count was added after the stamp (October 2026). A stamp without one is an account
     * reminded before then, at least once, and is counted as once.
     */
    public function profileNudgesSent(): int
    {
        $data = (array)$this->get('additional_data');
        if (isset($data['profile_nudge_count'])) {
            return (int)$data['profile_nudge_count'];
        }

        return empty($data['profile_nudge_sent_at']) ? 0 : 1;
    }

    /**
     * Whether this account has no password it could actually sign in with.
     *
     * The accounts carried over from the old site hold 40-character SHA-1 hashes, which
     * password_verify can never match — so those members cannot sign in with their old
     * password no matter what they type, and the only way in is a reset link or a login
     * link. Anyone who arrived by login link still has no usable password afterwards, so
     * the confirmation screen is where they are offered one.
     *
     * Recognising the hash rather than storing a flag means this answers itself again the
     * moment a real password is saved.
     */
    protected function _getNeedsPassword(): bool
    {
        $hash = (string)$this->get('password');
        if ($hash === '') {
            return true;
        }

        return empty(password_get_info($hash)['algo']);
    }

    /**
     * Whether this member still has to confirm their own account information.
     *
     * Everyone does, once: the accounts on this site came from the old one, several with a
     * date of birth that was wrong, and that field is not cosmetic — it goes to the
     * governing bodies and it decides the age group a swimmer's times are filed under.
     *
     * Guests are excluded because they have a screen of their own: an admin-created account
     * has nothing to confirm yet, and completeProfile collects the same fields and stamps
     * this on the way through. Clearing info_confirmed_at asks again, which is how a club
     * would re-check details in a later season.
     */
    protected function _getNeedsInfoConfirmation(): bool
    {
        return $this->get('info_confirmed_at') === null && $this->get('is_profile_complete');
    }

    /**
     * The member's address for display: the geocoded location label with the
     * apartment/unit appended (HERE can't store the unit, so we keep it on the
     * user). Null when there is no geocoded location. Requires Locations to be
     * contained.
     */
    protected function _getAddressLine(): ?string
    {
        $label = $this->location?->label;
        if ($label === null || $label === '') {
            return null;
        }
        $unit = trim((string)$this->address_unit);

        return $unit !== '' ? $label . ' (' . __('Unit {0}', $unit) . ')' : $label;
    }

    /**
     * The member's most recent registration still awaiting completion — an
     * admin-created or coach membership that is neither complete nor cancelled.
     * Drives the post-login redirect so a member is guided to finish it however
     * they signed in. Null when there is nothing pending.
     */
    protected function _getPendingRegistration()
    {
        $id = $this->get('id');
        if (empty($id)) {
            return null;
        }

        return TableRegistry::getTableLocator()->get('SeasonMemberships')->find()
            ->where([
                'SeasonMemberships.user_id'      => $id,
                'SeasonMemberships.is_complete'  => false,
                'SeasonMemberships.is_cancelled' => false,
                'OR' => [
                    'SeasonMemberships.is_admin_created'    => true,
                    'SeasonMemberships.is_coach_membership' => true,
                ],
            ])
            ->orderBy(['SeasonMemberships.created' => 'DESC'])
            ->first();
    }

    protected function _getFullName(): string
    {
        return $this->get('first_name') . ' ' .
        $this->get('last_name');
    }

    protected function _getPhotoUrl(): ?string
    {
        if (empty($this->photo) || empty($this->photo_dir)) {
            return null;
        }
        $file = WWW_ROOT . 'files' . DS . 'users' . DS . 'photo' . DS . $this->photo_dir . DS . $this->photo;
        if (!file_exists($file)) {
            return null;
        }

        // Members-only, served behind a sign-in check (audit finding F3): the file is no longer
        // reachable by its path. See App\Controller\MediaController::member().
        return sprintf('/image/member/%s', $this->id);
    }

    /**
     * The public variant, for the one place a member photo is shown to the whole internet: the
     * coaches list. Only a coach ever has this rendered, and the endpoint refuses anyone who is
     * not one -- see MediaController::coach().
     */
    protected function _getCoachPhotoUrl(): ?string
    {
        return $this->_getPhotoUrl() === null
            ? null
            : sprintf('/image/coach/%s', $this->id);
    }

}
