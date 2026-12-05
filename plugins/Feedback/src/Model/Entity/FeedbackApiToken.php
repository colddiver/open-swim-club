<?php
declare(strict_types=1);

namespace Feedback\Model\Entity;

use Cake\I18n\DateTime;
use Cake\ORM\Entity;
use Feedback\Service\ApiScopes;

/**
 * One machine's credential.
 *
 * @property int $id
 * @property string $name
 * @property string $token_hash
 * @property string $token_hint
 * @property string $scopes
 * @property \Cake\I18n\DateTime|null $expires_at
 * @property \Cake\I18n\DateTime|null $revoked_at
 * @property \Cake\I18n\DateTime|null $last_used_at
 * @property string|null $last_used_ip
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property-read list<string> $scope_list
 * @property-read bool $is_usable
 */
class FeedbackApiToken extends Entity
{
    /**
     * The hash is not mass-assignable, and neither is the usage trail.
     *
     * A token's secret is set once, by the code that generated it, from bytes nobody chose. A form
     * post that could reach `token_hash` would be a form post that could set the credential to a
     * value the poster knows.
     */
    protected array $_accessible = [
        'name' => true,
        'scopes' => true,
        'expires_at' => true,
        'token_hash' => false,
        'token_hint' => false,
        'revoked_at' => false,
        'last_used_at' => false,
        'last_used_ip' => false,
        'id' => false,
    ];

    /**
     * Never let the hash out by accident.
     *
     * It is not the secret, but it is the thing an offline guess is checked against, and there is
     * no page or payload here that has any use for it.
     */
    protected array $_hidden = ['token_hash'];

    protected array $_virtual = ['scope_list', 'is_usable'];

    /** @return list<string> */
    protected function _getScopeList(): array
    {
        return ApiScopes::clean((string)($this->scopes ?? ''));
    }

    /**
     * Would this token be accepted right now?
     *
     * Revocation is permanent and expiry is a wall-clock fact, so both are answered here rather
     * than in a query — the settings page and the authenticator ask the same question and must not
     * come to different answers about a token that expired a minute ago.
     */
    protected function _getIsUsable(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        $expires = $this->expires_at;

        return !$expires instanceof DateTime || !$expires->isPast();
    }

    /** Does this token carry the named permission? */
    public function allows(string $scope): bool
    {
        return in_array($scope, $this->scope_list, true);
    }
}
