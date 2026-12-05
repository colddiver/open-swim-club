<?php
declare(strict_types=1);

namespace Feedback\Model\Table;

use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Feedback\Model\Entity\FeedbackApiToken;
use Feedback\Service\ApiScopes;

/**
 * The tokens, and the only place one is ever minted.
 *
 * @method \Feedback\Model\Entity\FeedbackApiToken newEmptyEntity()
 * @method \Feedback\Model\Entity\FeedbackApiToken newEntity(array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackApiToken> newEntities(array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackApiToken get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Feedback\Model\Entity\FeedbackApiToken findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackApiToken patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackApiToken> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackApiToken|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackApiToken saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackApiToken>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackApiToken>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackApiToken>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackApiToken> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackApiToken>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackApiToken>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackApiToken>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackApiToken> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class FeedbackApiTokensTable extends Table
{
    /**
     * What every token starts with.
     *
     * A recognisable prefix is not decoration: it is what lets a secret scanner spot one in a
     * commit, a log or a pasted snippet and say what it is.
     */
    public const PREFIX = 'fbk_';

    /** 32 bytes. Long enough that the hash is the only practical way in. */
    private const SECRET_BYTES = 32;

    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('feedback_api_tokens');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('name', 'create')
            ->notEmptyString('name', __d('feedback', 'Give it a name, so it can be told apart from the next one.'))
            ->maxLength('name', 100)
            ->allowEmptyDateTime('expires_at')
            // `notEmptyString` before the rule, and no `allowEmptyString` at all: an empty
            // string is "allowed" by that helper in the sense of *stopping validation for
            // the field*, so the rule below would never run on the one value it most needs
            // to reject. A token permitted to do nothing is not a token.
            ->requirePresence('scopes', 'create')
            ->notEmptyString('scopes', __d('feedback', 'Choose at least one thing this token may do.'))
            ->add('scopes', 'atLeastOne', [
                'rule' => fn(mixed $value): bool => ApiScopes::clean((string)$value) !== [],
                'message' => __d('feedback', 'Choose at least one thing this token may do.'),
            ]);

        return $validator;
    }

    /**
     * Mint a token: return the secret once, store only its hash.
     *
     * The secret is returned rather than saved anywhere because this is the single moment it
     * exists in a readable form. The caller shows it to whoever asked for it and then it is gone —
     * see the migration for why that is the intended behaviour rather than an inconvenience.
     *
     * @param string $name Which caller this is.
     * @param list<string> $scopes What it may do.
     * @param \Cake\I18n\DateTime|null $expiresAt When it stops working on its own, or null.
     * @param string|null $actor Who issued it.
     * @return array{0: \Feedback\Model\Entity\FeedbackApiToken, 1: string} The row, and the secret.
     */
    public function mint(
        string $name,
        array $scopes,
        ?DateTime $expiresAt = null,
        ?string $actor = null,
    ): array {
        $secret = self::PREFIX . rtrim(strtr(base64_encode(random_bytes(self::SECRET_BYTES)), '+/', '-_'), '=');

        $token = $this->newEntity([
            'name' => $name,
            'scopes' => implode(' ', ApiScopes::clean($scopes)),
            'expires_at' => $expiresAt,
        ]);
        $token->set('token_hash', self::hash($secret));
        // Enough to recognise, not enough to use: the prefix plus the first six characters of a
        // 43-character secret.
        $token->set('token_hint', substr($secret, 0, strlen(self::PREFIX) + 6));
        $token->set('created_by', $actor);

        return [$token, $secret];
    }

    /**
     * Find the token a presented secret belongs to, or null.
     *
     * The lookup is by hash, so the comparison the database performs is between two hashes and a
     * wrong secret never reaches a string comparison against the right one. Usability — revoked,
     * expired — is answered by the entity afterwards rather than in the `where`, so the caller can
     * tell "no such token" from "that token is finished" if it ever needs to.
     */
    public function findBySecret(string $secret): ?FeedbackApiToken
    {
        $secret = trim($secret);
        if ($secret === '') {
            return null;
        }

        /** @var \Feedback\Model\Entity\FeedbackApiToken|null $token */
        $token = $this->find()->where(['token_hash' => self::hash($secret)])->first();

        return $token;
    }

    /**
     * Note that a token was used, without getting in the way of the request that used it.
     *
     * `updateAll` deliberately: this bypasses validation, rules and AuditStash, and that is the
     * point. It is a usage timestamp on a credential, not a change anybody audits, and routing it
     * through a save would put a modified-by stamp and an audit row on every API call.
     */
    public function noteUse(FeedbackApiToken $token, ?string $ip): void
    {
        $this->updateAll(
            ['last_used_at' => new DateTime(), 'last_used_ip' => $ip],
            ['id' => $token->id],
        );
    }

    /** Withdraw a token. Permanent by design — see the migration. */
    public function revoke(FeedbackApiToken $token, ?string $actor = null): bool
    {
        if ($token->revoked_at !== null) {
            return true;
        }

        $token->set('revoked_at', new DateTime());
        $token->set('modified_by', $actor);

        return (bool)$this->save($token);
    }

    /**
     * SHA-256, hex.
     *
     * Not a password hash. Argon2 and bcrypt are slow on purpose because a password is short and
     * chosen by a person; this is 32 bytes from `random_bytes`, where there is nothing to brute
     * force and a per-request key derivation would only be a per-request cost. What matters is that
     * the stored form is not reversible, and that the lookup is a single indexed read.
     */
    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }
}
