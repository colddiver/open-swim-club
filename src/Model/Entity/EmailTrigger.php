<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * EmailTrigger entity.
 *
 * One configurable rule that maps an application event (event_key) to an email
 * template + a set of recipient roles. The EmailDispatcher reads active triggers
 * to decide whether to send, to whom, and with which template.
 *
 * @property int $id
 * @property string $event_key
 * @property string|null $name
 * @property int|null $email_template_id
 * @property string|null $recipient_roles
 * @property string|null $conditions
 * @property bool $is_active
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property string|null $recipient_emails
 * @property \App\Model\Entity\EmailTemplate $email_template
 * @property string|null $condition         JSON field-gate
 */
class EmailTrigger extends Entity
{
    use TranslateTrait;

    protected array $_accessible = [
        'event_key'         => true,
        'name'              => true,
        'email_template_id' => true,
        'recipient_roles'   => true,
        'recipient_emails'  => true,
        'conditions'        => true,
        'is_active'         => true,
        'email_template'    => true,
        '_translations'     => true,
        'created'           => false,
        'modified'          => false,
        'created_by'        => false,
        'modified_by'       => false,
    ];

    /**
     * Decoded recipient roles, e.g. ['actor','executives'].
     *
     * @return array<int, string>
     */
    protected function _getRecipientRolesList(): array
    {
        $raw = $this->recipient_roles;
        if (empty($raw)) {
            return [];
        }
        $decoded = json_decode((string)$raw, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /**
     * Decoded fixed recipient email addresses.
     *
     * @return array<int, string>
     */
    protected function _getRecipientEmailsList(): array
    {
        $raw = $this->recipient_emails;
        if (empty($raw)) {
            return [];
        }
        $decoded = json_decode((string)$raw, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /**
     * Decoded condition map, e.g. ['is_complete' => true, 'is_paid' => true].
     *
     * @return array<string, mixed>
     */
    protected function _getConditionMap(): array
    {
        $raw = $this->conditions;
        if (empty($raw)) {
            return [];
        }
        $decoded = json_decode((string)$raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
