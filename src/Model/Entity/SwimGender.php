<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * Gender Entity
 *
 * @property int $id
 * @property bool $applies_to_individuals
 * @property bool $applies_to_events
 * @property string|null $name
 * @property string|null $acronym
 */
class SwimGender extends AppEntity
{
    use TranslateTrait;

    /** The first rows of the reference data, as the entry files and the document reader count on too. */
    public const MALE = 1;
    public const FEMALE = 2;
    /** Not an individual's: an event open to everybody. */
    public const MIXED = 3;

    /** By the letter that entry files and results services write. */
    public const IDS = ['M' => self::MALE, 'F' => self::FEMALE, 'X' => self::MIXED];

    protected array $_accessible = [
        '_translations'          => true,
        'name'                   => true,
        'applies_to_individuals' => true,
        'applies_to_events'      => true,
    ];

    /**
     * Whether an event of this gender is open to everybody: mixed, or open. Told by its being no
     * individual's gender, and never by its name, which is the club's to change and is translated.
     */
    public function isForEverybody(): bool
    {
        return !$this->applies_to_individuals;
    }
}
