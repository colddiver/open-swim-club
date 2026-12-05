<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\ORM\Entity;
use Cake\Log\Log;

/**
 * Seed CMS tokens with a translated value per configured locale.
 *
 * Token values (e.g. colours) are often locale-independent, so every configured
 * locale is guaranteed a value, falling back to the English value.
 * Idempotent per-row on token_key.
 */
class TokensSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('CmsTokens');
        if ($table->find()->count() > 0) {
            return;
        }

        $rows = $this->loadData('tokens');
        $this->withoutWhoDidIt('CmsTokens', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $existing = $table->find()
                    ->where(['CmsTokens.token_key' => $row['token_key']])->first();
                if ($existing) {
                    continue;
                }

                $entity = $table->newEntity([
                    'token_key'   => $row['token_key'],
                    'type'        => $row['type']        ?? 'text',
                    'description' => $row['description'] ?? null,
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);

                $translations = $this->buildTranslations($row, ['value']);

                // Ensure every configured locale has a value (fallback to en).
                $enValue = $translations['en']?->get('value') ?? $row['en_value'] ?? '';
                foreach ($this->locales() as $loc) {
                    if (empty($translations[$loc]?->get('value'))) {
                        $translations[$loc] = new Entity(['value' => $enValue]);
                    }
                }

                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('TokensSeed: could not seed token ' .
                        $row['token_key'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
