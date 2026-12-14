<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * One term of the club's terminology, in every language (Docs/ai-assistance.md, section 4.3).
 *
 * @property int $id
 * @property string|null $term Translated: one wording per language, in content_translations.
 * @property string|null $notes When the term applies, for the model and for the next administrator.
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 */
class AiGlossaryTerm extends AppEntity
{
    use TranslateTrait;

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        // The translated field too: each language's row is an entity of this class, and a field
        // missing here is dropped from it in silence.
        'term' => true,
        'notes' => true,
        '_translations' => true,
    ];
}
