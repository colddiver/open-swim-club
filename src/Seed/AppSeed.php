<?php
declare(strict_types=1);

namespace App\Seed;

use Cake\Core\Configure;
use Cake\ORM\Entity;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Migrations\BaseSeed;

/**
 * Base class for all application seeds.
 *
 * Provides ORM-based, locale-aware seeding helpers so individual seeds never
 * touch raw SQL or hardcoded translation columns — every translated field is
 * written through TranslateBehavior into content_translations.
 *
 * Design notes:
 *   • Lives in src/ (PSR-4 App\Seed), NOT config/Seeds, so the seed runner does
 *     not treat it as a runnable seed.
 *   • Concrete seeds are idempotent (check for existing rows before inserting),
 *     so re-runs and the wizard's double-run are safe.
 *   • The WhoDidIt behavior is stripped while seeding because there is no
 *     authenticated user during first-run / CLI seeding.
 */
abstract class AppSeed extends BaseSeed
{
    /** @var string[]|null Cached configured locales. */
    private ?array $localeCache = null;

    /**
     * Configured locales for translation seeding.
     *
     * Precedence: App.configuredLocales (written by the wizard / CLI before
     * seeding) → SiteSettings 'locales' row → ['en']. English is always first
     * so there is always at least one usable translation.
     *
     * @return string[]
     */
    protected function locales(): array
    {
        if ($this->localeCache !== null) {
            return $this->localeCache;
        }

        $locales = Configure::read('App.configuredLocales');

        if (empty($locales)) {
            try {
                $setting = TableRegistry::getTableLocator()
                    ->get('SiteSettings')
                    ->find()->where(['setting_key' => 'locales'])->first();
                $locales = $setting ? json_decode($setting->setting_value, true) : null;
            } catch (\Throwable) {
                $locales = null;
            }
        }

        $locales = $locales ?: ['en'];
        if (!in_array('en', $locales, true)) {
            array_unshift($locales, 'en');
        }

        return $this->localeCache = array_values($locales);
    }

    /**
     * Fetch an ORM table instance from the registry.
     */
    protected function ormTable(string $alias): Table
    {
        return TableRegistry::getTableLocator()->get($alias);
    }

    /**
     * Load a PHP seed data file from config/Seeds/data/{name}_seed.php.
     *
     * @param  string $name Snake_case data-file name (e.g. 'genders').
     * @return array<array<string,mixed>>
     * @throws \RuntimeException if the file is missing.
     */
    protected function loadData(string $name): array
    {
        $path = CONFIG . 'Seeds' . DS . 'data' . DS . $name . '_seed.php';
        if (!is_file($path)) {
            throw new \RuntimeException("Seed data file not found: {$path}");
        }

        return require $path;
    }

    /**
     * Build the _translations array from locale-prefixed row keys.
     *
     * Keys follow the pattern {locale}_{field} (e.g. en_name, fr_name). Only
     * configured locales are included; a missing/empty value falls back to the
     * English value so every locale has usable content.
     *
     * @param  array<string,mixed> $row
     * @param  string[]            $fields Translatable field names.
     * @return array<string, \Cake\ORM\Entity>
     */
    protected function buildTranslations(array $row, array $fields): array
    {
        $translations = [];

        foreach ($this->locales() as $locale) {
            $localeFields = [];
            foreach ($fields as $field) {
                $value = $row["{$locale}_{$field}"] ?? '';
                if ($value === '' && $locale !== 'en') {
                    $value = $row["en_{$field}"] ?? ''; // fallback to English
                }
                if ($value !== '') {
                    $localeFields[$field] = $value;
                }
            }
            if (!empty($localeFields)) {
                // EavStrategy requires Entity objects, not plain arrays.
                $translations[$locale] = new Entity($localeFields);
            }
        }

        return $translations;
    }

    /**
     * Execute a callback with the WhoDidIt behavior removed from the table.
     *
     * Seeds always run without an authenticated user, so WhoDidIt must never
     * fire. The behavior is not restored: re-adding it throws because its
     * CreatedBy/ModifiedBy associations are already registered, and the table
     * registry is discarded at the end of the run regardless.
     */
    protected function withoutWhoDidIt(string $alias, callable $fn): void
    {
        $table = $this->ormTable($alias);
        if ($table->hasBehavior('WhoDidIt')) {
            $table->removeBehavior('WhoDidIt');
        }
        $fn($table);
    }
}
