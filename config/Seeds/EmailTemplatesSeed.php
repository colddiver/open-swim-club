<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed email templates with translated subject + default_body.
 * Idempotent per-row on slug.
 *
 * Deliberately has NO global "table is non-empty" guard. Seeds run in
 * alphabetical order, so AuthEmailTemplatesSeed writes its three auth rows to
 * this same table first; a count-based guard here would see them and skip all
 * of these templates on a fresh install. The per-slug check below is the only
 * guard needed — it also lets new templates land on existing deployments.
 */
class EmailTemplatesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('EmailTemplates');
        $rows  = $this->loadData('email_templates');
        $this->withoutWhoDidIt('EmailTemplates', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                $existing = $table->find()->where(['slug' => $row['slug']])->first();
                if ($existing) {
                    continue;
                }

                $entity = $table->newEntity([
                    'slug'         => $row['slug'],
                    'name'         => $row['name'],
                    'category'     => $row['category'],
                    'description'  => $row['description'] ?? null,
                    'body_html'    => $row['body_html'],
                    'subject'      => $row['en_subject']      ?? '',
                    'default_body' => $row['en_default_body'] ?? '',
                    'is_active'    => $row['is_active'] ?? true,
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);

                $translations = $this->buildTranslations($row, ['subject', 'default_body']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('EmailTemplatesSeed: could not seed email_template ' .
                        $row['slug'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
