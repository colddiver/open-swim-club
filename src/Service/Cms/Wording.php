<?php
declare(strict_types=1);

namespace App\Service\Cms;

use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

/**
 * What a translated field says in one language, and what stands in for it when it says nothing there.
 *
 * A language left blank is not translated. The club's other languages are tried in the order it
 * chose them, its main one first, then whatever the field does have: a colour or an address that is
 * the same everywhere is kept under one language only. English has no place of its own in this.
 *
 * Read the rows with `find('translations')`.
 */
final class Wording
{
    /**
     * @var list<string>
     */
    private array $order;

    /** @param string|null $language The one wanted; the club's main language when null. */
    public function __construct(?string $language = null)
    {
        $languages = self::languages();
        $this->order = array_values(array_unique([$language ?? $languages[0], ...$languages]));
    }

    /**
     * The club's languages, its main one first.
     *
     * @return non-empty-list<string>
     */
    public static function languages(): array
    {
        /** @var \App\Model\Table\SiteSettingsTable $settings */
        $settings = TableRegistry::getTableLocator()->get('SiteSettings');

        return $settings->locales();
    }

    /** The language everything falls back to. */
    public static function mainLanguage(): string
    {
        return self::languages()[0];
    }

    /** A field of a row, or '' when it says nothing in any language. */
    public function of(EntityInterface $row, string $field): string
    {
        $values = [];
        foreach ((array)($row->get('_translations') ?? []) as $language => $translation) {
            $values[$language] = $translation instanceof EntityInterface && $translation->has($field)
                ? (string)$translation->get($field)
                : '';
        }
        $said = $this->among($values);

        return $said !== '' ? $said : (string)($row->get($field) ?? '');
    }

    /**
     * The same choice among values by language.
     *
     * @param array<string, mixed> $values language => value
     */
    public function among(array $values): string
    {
        foreach ([...$this->order, ...array_keys($values)] as $language) {
            $value = (string)($values[$language] ?? '');
            if (trim($value) !== '') {
                return $value;
            }
        }

        return '';
    }
}
