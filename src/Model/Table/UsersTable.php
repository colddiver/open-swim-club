<?php
namespace App\Model\Table;

use App\Model\Entity\User;
use App\Service\PasswordPolicy;
use App\Service\ServableImage;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use CakeDC\Users\Model\Table\UsersTable as CakeDCUsersTable;

/**
 * Users Model
 *
 * @property \App\Model\Table\SwimGendersTable&\Cake\ORM\Association\BelongsTo $SwimGenders
 * @property \App\Model\Table\ClubPrivacyPoliciesTable&\Cake\ORM\Association\BelongsTo $ClubPrivacyPolicies
 * @property \App\Model\Table\ClubAwardRecipientsTable&\Cake\ORM\Association\HasMany $ClubAwardRecipients
 * @property \App\Model\Table\ClubAssetsTable&\Cake\ORM\Association\HasMany $ClubAssets
 * @property \App\Model\Table\ClubExecutivesTable&\Cake\ORM\Association\HasMany $ClubExecutives
 * @property \App\Model\Table\ClubCoachesTable&\Cake\ORM\Association\HasMany $ClubCoaches
 * @property \App\Model\Table\ClubCommitteeMembersTable&\Cake\ORM\Association\HasMany $ClubCommitteeMembers
 * @property \App\Model\Table\ClubEventParticipantsTable&\Cake\ORM\Association\HasMany $ClubEventParticipants
 * @property \App\Model\Table\SeasonMembershipsTable&\Cake\ORM\Association\HasMany $SeasonMemberships
 * @property \App\Model\Table\PaymentsTable&\Cake\ORM\Association\HasMany $Payments
 * @property \App\Model\Table\StoreOrdersTable&\Cake\ORM\Association\HasMany $StoreOrders
 * @method \App\Model\Entity\User newEmptyEntity()
 * @method \App\Model\Entity\User newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\User> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\User get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\User findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\User patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\User> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\User|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\User saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\User>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\User>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\User>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\User> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\User>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\User>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\User>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\User> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\PasswordBehavior
 * @mixin \App\Model\Behavior\RegisterBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \App\Model\Behavior\PhotoCleanupBehavior
 * @mixin \Proffer\Model\Behavior\ProfferBehavior
 */
class UsersTable extends CakeDCUsersTable
{
    use OnceOnlyTrait;

    public function initialize(array $config): void
    {
        parent::initialize($config);

        // Roles are defined in config/users.php
        $roles = Configure::read('Users.roles') ?? [];

        $this->getValidator('default')
            ->inList('role', $roles)
            ->allowEmptyString('role');

        $this->setTable('users');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        // Replace plugin behaviors with app overrides that qualify column names
        // with the table alias (fixes ambiguous column errors from the WhoDidIt
        // self-join on users.created_by / modified_by).
        $this->removeBehavior('Password');
        $this->addBehavior('App.Password');

        $this->removeBehavior('Register');
        $this->addBehavior('App.Register');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->addBehavior('PhotoCleanup', ['priority' => 5]);
        $this->addBehavior('Proffer.Proffer', [
            'photo' => [
                'root'            => WWW_ROOT . 'files',
                'dir'             => 'photo_dir',
                'skipEmpty'       => true,
                // Stored under the type its bytes say, by a name Proffer chooses.
                'accept'          => [ServableImage::class, 'extensionOfFile'],
                // Photographs of people: no GPS position, no camera serial, on any route in.
                'stripMetadata'   => true,
                'uncleanMessage'  => ServableImage::uncleanMessage(...),
                'thumbnailSizes'  => [
                    'square' => ['w' => 200, 'h' => 200, 'jpeg_quality' => 100],
                    'portrait' => ['w' => 100, 'h' => 300],
                    'mobile'  => ['w' => 421, 'upsize' => false],
                ],
                'thumbnailMethod' => 'gd',
            ],
        ]);



        $this->belongsTo('HereGeocoding.Locations', [
            'foreignKey' => 'location_id',
        ]);

        $this->belongsTo('SwimGenders', [
            'foreignKey' => 'swim_gender_id',
        ]);

        $this->belongsTo('ClubPrivacyPolicies', [
            'foreignKey' => 'club_privacy_policy_id',
            'joinType'   => 'LEFT',   // nullable — admin users may not have a policy yet
        ]);

        $this->hasMany('ClubAwardRecipients', [
            'foreignKey' => 'user_id',
        ]);

        $this->hasMany('ClubAssets', [
            'foreignKey' => 'user_id',
        ]);

        $this->hasMany('ClubExecutives', [
            'foreignKey' => 'user_id',
        ]);

        $this->hasMany('ClubCoaches', [
            'foreignKey' => 'user_id',
        ]);

        $this->hasMany('ClubCommitteeMembers', [
            'foreignKey' => 'user_id',
        ]);

        $this->hasMany('ClubEventParticipants', [
            'foreignKey' => 'user_id',
        ]);

        $this->hasMany('SeasonMemberships', [
            'foreignKey' => 'user_id',
        ]);

        $this->hasMany('Payments', [
            'foreignKey' => 'user_id',
        ]);

        $this->hasMany('StoreOrders', [
            'foreignKey' => 'user_id',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): \Cake\Validation\Validator
    {
        $validator
            ->allowEmptyString('id', null, 'create');

        $validator
            ->scalar('first_name')
            ->maxLength('first_name', 100)
            ->requirePresence('first_name', 'create')
            ->notEmptyString('first_name');

        $validator
            ->scalar('last_name')
            ->maxLength('last_name', 100)
            ->requirePresence('last_name', 'create')
            ->notEmptyString('last_name');

        $validator
            ->email('email')
            ->requirePresence('email', 'create')
            ->notEmptyString('email');

        $validator
            ->scalar('username')
            ->maxLength('username', 45)
            ->requirePresence('username', 'create')
            ->notEmptyString('username');

        $validator
            ->scalar('password')
            ->requirePresence('password', 'create')
            ->allowEmptyString('password', null, 'update')
            ->notEmptyString('password', null, 'create');
        PasswordPolicy::apply($validator);

        $validator
            ->date('date_of_birth')
            ->requirePresence('date_of_birth', 'create')
            ->notEmptyDate('date_of_birth');

        $validator
            ->integer('location_id')
            ->allowEmptyString('location_id');

        $validator
            ->scalar('preferred_language')
            ->maxLength('preferred_language', 10)
            ->allowEmptyString('preferred_language');

        $validator
            ->scalar('phone')
            ->maxLength('phone', 45)
            ->requirePresence('phone', 'create')
            ->notEmptyString('phone');

        $validator
            ->boolean('providedPrivacyConsent')
            ->requirePresence('providedPrivacyConsent', 'create')
            ->notEmptyString('providedPrivacyConsent');

        $validator
            ->allowEmptyString('photo')
            ->add('photo', 'received', [
                'rule' => fn($value): bool => ServableImage::wasReceived($value),
                'message' => __('The photo did not arrive whole. It may be larger than the limit; try a smaller one.'),
                'last' => true,
            ])
            ->add('photo', 'image', [
                'rule' => fn($value): bool => ServableImage::isAcceptableUpload($value),
                'message' => __('The photo must be a JPEG, PNG, GIF or WebP image.'),
            ]);

        $validator
            ->scalar('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->scalar('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }
    /**
     * Validation ruleset for first-run admin account creation.
     *
     * Skips fields that are not relevant at setup time:
     *   - address / city / province / postal_code (requires geocoder)
     *   - providedPrivacyConsent (no policy exists yet)
     *   - privacy_policy_id (set to null; FK rule is conditional)
     */
    public function validationSetup(Validator $validator): Validator
    {
        $validator
            ->notEmptyString('first_name')
            ->maxLength('first_name', 100);

        $validator
            ->notEmptyString('last_name')
            ->maxLength('last_name', 100);

        $validator
            ->notEmptyString('username')
            ->maxLength('username', 100);

        $validator
            ->email('email')
            ->notEmptyString('email');

        $validator->notEmptyString('password');
        PasswordPolicy::apply($validator);

        $validator
            ->date('date_of_birth')
            ->allowEmptyDate('date_of_birth');

        $validator
            ->scalar('phone')
            ->maxLength('phone', 45)
            ->allowEmptyString('phone');

        $validator
            ->integer('swim_gender_id')
            ->allowEmptyString('swim_gender_id');

        return $validator;
    }

    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): \Cake\ORM\RulesChecker
    {
        $rules->add($rules->isUnique(['email']), ['errorField' => 'email']);
        $rules->add($rules->isUnique(['username']), ['errorField' => 'username']);
        // Nobody takes another's email address for a username: signing in and resetting a password accept
        // either. One from before the rule stays until it is changed.
        $rules->add(
            fn(EntityInterface $user): bool => (
                !$user->isNew() && $user->getOriginal('username') === $user->get('username')
            ) || preg_match(User::USERNAME_PATTERN, (string)$user->get('username')) === 1,
            'usernamePattern',
            ['errorField' => 'username', 'message' => self::usernameMessage()],
        );
        // club_privacy_policy_id is nullable; only enforce FK when a value is provided
        $rules->add(
            function ($entity, $options) {
                if ($entity->club_privacy_policy_id === null) {
                    return true;
                }
                return $this->ClubPrivacyPolicies->exists(['ClubPrivacyPolicies.id' => $entity->club_privacy_policy_id]);
            },
            'validPrivacyPolicy',
            ['errorField' => 'club_privacy_policy_id', 'message' => __('Invalid privacy policy.')]
        );

        return $rules;
    }

    /** What a username looks like, for whoever typed another. */
    public static function usernameMessage(): string
    {
        return __('A username is 3 to 30 letters or digits, and may use dots, hyphens and underscores. No spaces.');
    }

    /**
     * Forget the email address an account asked to move to, if it did: its confirmation link stops working.
     */
    public function dropEmailChange(string $userId): void
    {
        $row = $this->unhydratedFind()->select(['additional_data'])->where(['id' => $userId])->first();
        $data = $row['additional_data'] ?? null;
        if (is_array($data) && isset($data['email_change'])) {
            unset($data['email_change']);
            // A link that stops working, not an edit of the account: not in Change History.
            $this->updateAll(['additional_data' => $data ?: null], ['id' => $userId]);
        }
    }

    /**
     * Step one of self-registration: just enough to own an account.
     *
     * Everything the club actually needs about a member -- name, date of birth,
     * gender, phone, address -- is asked for after the address is verified and
     * they are signed in, on the complete-profile screen. Registration itself is
     * public, and the address field is a geocoder backed by a metered third-party
     * API; asking for it before anyone has proved they can receive mail put that
     * API in front of the open internet.
     *
     * The columns skipped here are all nullable, and the account cannot be used
     * for anything until the profile is finished (see User::_getIsProfileComplete).
     */
    public function validationSignup(Validator $validator): Validator
    {
        $validator
            ->email('email')
            ->requirePresence('email', 'create')
            ->notEmptyString('email');

        $validator
            ->scalar('username')->maxLength('username', 100)
            ->requirePresence('username', 'create')
            ->notEmptyString('username')
            ->regex(
                'username',
                User::USERNAME_PATTERN,
                self::usernameMessage(),
            );

        $validator
            ->scalar('password')
            ->requirePresence('password', 'create')
            ->notEmptyString('password');
        PasswordPolicy::apply($validator);

        return $validator;
    }

    /**
     * The plugin's password/confirm validator, plus the strength policy (audit finding F17).
     *
     * This is the validator CakeDC's `changePassword` builds for a reset link and for a change from
     * the account page, so overriding it here is what puts the twelve-character minimum and the
     * breached-password check on those two flows -- not only on the screens this app wrote itself.
     */
    public function validationPasswordConfirm(Validator $validator): Validator
    {
        $validator = parent::validationPasswordConfirm($validator);
        PasswordPolicy::apply($validator);

        return $validator;
    }

    /**
     * The plugin's rule for a change from the account page refuses a blank current password, but not
     * one that was never sent; and the behaviour then compares it only when it is not empty(), which
     * "0" is. Either way a hand-made request set a new password without knowing the old one.
     */
    public function validationCurrentPassword(Validator $validator): Validator
    {
        $message = __('Please enter your current password.');

        return parent::validationCurrentPassword($validator)
            ->requirePresence('current_password', true, $message)
            ->add('current_password', 'given', [
                'rule' => fn(mixed $value): bool => !empty($value),
                'message' => $message,
            ]);
    }

    /**
     * Lax validation for "guest" sign-ups: a meet swimmer or volunteer who
     * provides only email + name. date_of_birth, phone, privacy consent etc.
     * remain optional and can be filled in later if they ever become a member.
     */
    public function validationGuest(Validator $validator): Validator
    {
        $validator
            ->email('email')
            ->requirePresence('email', 'create')
            ->notEmptyString('email');

        $validator
            ->scalar('first_name')->maxLength('first_name', 100)
            ->requirePresence('first_name', 'create')
            ->notEmptyString('first_name');

        $validator
            ->scalar('last_name')->maxLength('last_name', 100)
            ->requirePresence('last_name', 'create')
            ->notEmptyString('last_name');

        $validator
            ->scalar('username')->maxLength('username', 100)
            ->requirePresence('username', 'create')
            ->notEmptyString('username');

        $validator
            ->scalar('password')
            ->requirePresence('password', 'create')
            ->notEmptyString('password');

        return $validator;
    }

    /**
     * Everybody's name, by id, in the order of a list: for a picker, which needs nothing else of them.
     *
     * @param bool $lastFirst "Tremblay, Anne" rather than "Anne Tremblay".
     * @return array<string, string>
     */
    public function names(bool $lastFirst = false): array
    {
        return $this->unhydratedFind()
            ->select(['Users.id', 'Users.first_name', 'Users.last_name'])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()
            ->combine('id', fn(array $user): string => $lastFirst
                ? $user['last_name'] . ', ' . $user['first_name']
                : $user['first_name'] . ' ' . $user['last_name'])
            ->toArray();
    }

    /**
     * Find a user by email, or create a "guest" account if none exists.
     *
     * Guest accounts are User rows with a random unusable password — they exist
     * only so that the CakeDC/Users magic-link flow can authenticate the email
     * recipient (meet swimmers, volunteers, etc. who aren't club members).
     * A guest who later becomes a member just gains a `season_membership`; the
     * `users` row is the same.
     *
     * @return \App\Model\Entity\User
     */
    public function findOrCreateGuest(string $email, string $firstName, string $lastName): \App\Model\Entity\User
    {
        $email = strtolower(trim($email));
        $existing = $this->find()->where(['Users.email' => $email])->first();
        if ($existing) {
            return $existing;
        }

        // Short of the 30 characters a username has, for the number that may follow.
        $base = substr((string)preg_replace('~[^a-z0-9]+~', '', strtolower($firstName . $lastName)), 0, 25);
        $base = strlen($base) < 3 ? 'guest' . $base : $base;
        $username = $base;
        $suffix = 0;
        // Qualify the column — the WhoDidIt behavior adds a self-join (CreatedBy /
        // ModifiedBy) which both also have a `username` column.
        while ($this->exists(['Users.username' => $username])) {
            $suffix++;
            $username = $base . $suffix;
        }

        $user = $this->newEntity([
            'email'      => $email,
            'first_name' => trim($firstName),
            'last_name'  => trim($lastName),
            'username'   => $username,
            'password'   => bin2hex(random_bytes(16)),
        ], ['validate' => 'guest']);
        $user->set('active', true);
        // Flag used by callers (e.g. MeetsController::requestAccess) to decide
        // between "send to login" vs "send a magic link" for a returning email.
        // Cleared when the user later sets a real password via updateAccount /
        // password-reset / register.
        $user->set('additional_data', ['is_guest' => true]);

        $this->saveOrFail($user);
        return $user;
    }

    /**
     * Issue a fresh one-time login token for a user and return it, WITHOUT
     * sending CakeDC's generic email — so the caller can embed the magic-login
     * link in its own branded email. Mirrors OneTimeLoginLinkBehavior's token
     * generation (same column writes) so CakeDC's authenticator validates it.
     */
    public function issueLoginToken(\App\Model\Entity\User $user): string
    {
        $token = bin2hex(random_bytes(16));
        // A sign-in link, not an edit of the account: not in Change History.
        $this->updateAll(
            [
                'login_token'          => $token,
                'token_send_requested' => 0,
                'login_token_date'     => \Cake\I18n\DateTime::now(),
            ],
            ['id' => $user->id]
        );

        return $token;
    }

    /**
     * Keep `deactivated_at` in step with `active`, whichever screen changed it.
     *
     * Only an account that was on is switched off. One waiting for its address to be confirmed is
     * saved with `active` false too, and may still ask for the email again.
     *
     * @param \Cake\Event\EventInterface<\App\Model\Table\UsersTable> $event
     */
    public function beforeSave(EventInterface $event, EntityInterface $user): void
    {
        if ($user->isNew() || !$user->isDirty('active')) {
            return;
        }
        if ($user->get('active')) {
            $user->set('deactivated_at', null);
        } elseif ($user->getOriginal('active')) {
            $user->set('deactivated_at', DateTime::now());
        }
    }

    /**
     * Who asked not to get the newsletters asked for themselves, whatever their address is now.
     *
     * @param \Cake\Event\EventInterface<\App\Model\Table\UsersTable> $event
     */
    public function afterSave(EventInterface $event, EntityInterface $user): void
    {
        $was = $user->isNew() || !$user->isDirty('email') ? null : $user->getOriginal('email');
        if (is_string($was) && $was !== '' && (string)$user->get('email') !== '') {
            /** @var \App\Model\Table\EmailOptOutsTable $optOuts */
            $optOuts = TableRegistry::getTableLocator()->get('EmailOptOuts');
            $optOuts->moved($was, (string)$user->get('email'));
        }
    }

    /**
     * The one-time login link's sign-in, answered by the behaviour that owns it.
     *
     * cakedc/auth's OneTimeTokenAuthenticator calls `loginWithToken()` on the table, which reaches
     * the behaviour through `Table::__call()` -- deprecated since CakePHP 5.3 and raised on every
     * request that carries a `token` parameter. Declaring the method here keeps that call off the
     * deprecated path without touching the authenticator.
     */
    public function loginWithToken(string $token): ?EntityInterface
    {
        /** @var \CakeDC\Users\Model\Behavior\OneTimeLoginLinkBehavior $behavior */
        $behavior = $this->getBehavior('OneTimeLoginLink');

        return $behavior->loginWithToken($token);
    }

    /** Email a one-time sign-in link to one account; declared here for the reason loginWithToken() is. */
    public function sendLoginLink(string $username): void
    {
        /** @var \CakeDC\Users\Model\Behavior\OneTimeLoginLinkBehavior $behavior */
        $behavior = $this->getBehavior('OneTimeLoginLink');
        $behavior->sendLoginLink($username);
    }

    /**
     * Accounts that registered, never confirmed their address, and so cannot sign in.
     *
     * Self-registration leaves `active` false until the member clicks the link in their email. When
     * that mail goes missing -- or, as it did for a year, expires an hour after it is sent -- the
     * member is stranded silently: they have an account, they cannot use it, and nobody is told.
     * This is how the admin dashboard finds them.
     *
     * A grace period keeps the list honest. Somebody who registered four minutes ago and is reading
     * their mail right now is not stranded, and flagging them would teach a registrar to ignore the
     * warning. The default of a day is comfortably longer than anyone takes to check their email
     * and comfortably shorter than the week a link now lasts.
     *
     * Ordered oldest first: the person who has been waiting longest is the one to chase.
     *
     * `$withinDays` bounds the other end, for the card. Self-registration draws bots, and a bot's
     * account sits here for ever; unbounded, the card on the season screen grew by one every few
     * days (October 2026) until it was mostly strangers. Somebody real who has not confirmed in a
     * month has stopped watching their mail for us, and the account is still on the users list.
     *
     * @param \Cake\ORM\Query\SelectQuery $query The query to scope.
     * @param int $graceHours How long to leave someone alone before counting them stranded.
     * @param int|null $withinDays Only those who registered in this many days; null for all.
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findWaitingToConfirm(
        SelectQuery $query,
        int $graceHours = 24,
        ?int $withinDays = null,
    ): SelectQuery {
        $query
            ->where([
                'Users.active' => false,
                'Users.deactivated_at IS' => null,
                'Users.created <=' => DateTime::now()->subHours($graceHours),
            ])
            ->orderBy(['Users.created' => 'ASC']);

        if ($withinDays !== null) {
            $query->where(['Users.created >' => DateTime::now()->subDays($withinDays)]);
        }

        return $query;
    }

    /**
     * Self-registrations that never confirmed their address and have now been left long enough to
     * be deleted. What `prune_registrations` removes, so every condition here is a guard.
     *
     * Narrower than {@see self::findWaitingToConfirm()} on purpose. `active` false is also how a
     * departed member is retired, and their history must survive; so an account qualifies only if
     * nothing about it ever worked: never activated (by the link or by an administrator, both of
     * which stamp `activation_date`), never signed in, and still owing the profile it was created
     * without. Such an account has no name, no registrations and no payments to lose.
     *
     * @param \Cake\ORM\Query\SelectQuery $query The query to scope.
     * @param int $olderThanDays How long an unconfirmed account is kept before it is deleted.
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findNeverConfirmed(SelectQuery $query, int $olderThanDays = 30): SelectQuery
    {
        return $query
            ->where([
                'Users.active' => false,
                'Users.activation_date IS' => null,
                'Users.last_login IS' => null,
                'Users.created <=' => DateTime::now()->subDays($olderThanDays),
                'JSON_VALID(Users.additional_data)',
                'JSON_EXTRACT(Users.additional_data, \'$.needs_profile\') IN (true, 1)',
            ])
            ->orderBy(['Users.created' => 'ASC']);
    }

    /**
     * Accounts that confirmed their address and then never finished their profile.
     *
     * Self-registration is two steps, and only the first one announces itself. The member picks a
     * password, clicks the link in their email, and lands on a form asking for the things the club
     * actually needs -- name, date of birth, phone, address. Nothing requires them to finish it in
     * that sitting, and if they close the tab there the account is left in a state no screen
     * reports: it can sign in, it has no name, and `needs_profile` is still set, so every request
     * sends them back to the same form. They have not failed at anything. They simply stopped, and
     * the club never hears about it.
     *
     * That is not hypothetical. It is how one member spent seventy-six seconds on the form on
     * 18 September 2026, saved their address, closed the tab and was never seen again -- found only
     * because somebody went reading the audit log by hand a fortnight later.
     *
     * **Deliberately limited to accounts that can sign in.** Somebody who never confirmed their
     * address also still carries `needs_profile`, and they belong to
     * {@see self::findWaitingToConfirm()} instead: their problem is the email, not the form, and
     * the remedy is a different one. Scoping here to `active` keeps the two cards disjoint, so
     * nobody is chased twice for two different reasons.
     *
     * Measured from `created` rather than `modified`, which matters more than it looks. Sending the
     * nudge stamps the account, and stamping writes `modified` -- so a list keyed on `modified`
     * would drop each member the moment they were chased, which is precisely when somebody wants
     * to see whether the chasing worked.
     *
     * `JSON_VALID` guards the extract because `additional_data` is a text column rather than a JSON
     * one: nothing at the database level guarantees what is in it, and MariaDB is entitled to
     * complain about a row that is not JSON. Checked against production, where all 358 accounts
     * parse cleanly -- the guard is for the row that does not exist yet.
     *
     * Ordered oldest first: the person who has been stuck longest is the one to chase.
     *
     * `$withinDays` bounds the other end for the card, as on {@see self::findWaitingToConfirm()}.
     * Bots confirm addresses too, by clicking the link from a mailbox they control, so this list
     * fills with them just the same.
     *
     * @param \Cake\ORM\Query\SelectQuery $query The query to scope.
     * @param int $graceHours How long to leave someone alone before counting them stalled.
     * @param int|null $withinDays Only those who registered in this many days; null for all.
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findStalledProfile(
        SelectQuery $query,
        int $graceHours = 24,
        ?int $withinDays = null,
    ): SelectQuery {
        $query
            ->where([
                'Users.active' => true,
                'Users.created <=' => DateTime::now()->subHours($graceHours),
                'JSON_VALID(Users.additional_data)',
                'JSON_EXTRACT(Users.additional_data, \'$.needs_profile\') IN (true, 1)',
            ])
            ->orderBy(['Users.created' => 'ASC']);

        if ($withinDays !== null) {
            $query->where(['Users.created >' => DateTime::now()->subDays($withinDays)]);
        }

        return $query;
    }

    /** Two people registering one name or one address in the same moment: the second is told so. */
    protected function onceOnlyField(string $message): string
    {
        return preg_match("/for key '[^']*username'\$/", $message) === 1 ? 'username' : 'email';
    }
}
