<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Service\Cms\Wording;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * EmailTemplate Entity
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $category
 * @property string|null $description
 * @property string $body_html
 * @property string $subject
 * @property string|null $default_body
 * @property bool $is_active
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property \App\Model\Entity\EmailLog[] $email_logs
 */
class EmailTemplate extends AppEntity
{
    use TranslateTrait;

    protected array $_accessible = [
        'slug'           => true,
        'name'           => true,
        'category'       => true,
        'description'    => true,
        'body_html'      => true,
        'subject'        => true,
        'default_body'   => true,
        'is_active'      => true,
        '_translations'  => true,
        'created'        => false,
        'modified'       => false,
        'created_by'     => false,
        'modified_by'    => false,
    ];

    /**
     * Returns the translated subject for a given locale.
     * Falls back as everything translated does (Wording) when there is none.
     */
    public function subjectForLocale(string $locale): string
    {
        return (new Wording($locale))->of($this, 'subject');
    }

    /**
     * Returns the translated default_body for a given locale.
     * Falls back as everything translated does (Wording) when there is none.
     */
    public function defaultBodyForLocale(string $locale): string
    {
        return (new Wording($locale))->of($this, 'default_body');
    }
}
