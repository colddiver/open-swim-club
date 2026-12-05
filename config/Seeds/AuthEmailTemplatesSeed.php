<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed admin-editable copy for the branded CakeDC auth emails (one-time login,
 * password reset, email validation). Per-slug idempotent — no global count
 * guard — so these land on existing installs (which already have other email
 * templates) as well as fresh ones. BrandedUsersMailer falls back to built-in
 * copy when a row is absent, so branding never depends on this running.
 */
class AuthEmailTemplatesSeed extends AppSeed
{
    public function run(): void
    {
        $table = $this->ormTable('EmailTemplates');
        $rows  = $this->loadData('auth_email_templates');

        $this->withoutWhoDidIt('EmailTemplates', function ($table) use ($rows): void {
            foreach ($rows as $row) {
                if ($table->find()->where(['slug' => $row['slug']])->count() > 0) {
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
                    'is_active'    => true,
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);

                $translations = $this->buildTranslations($row, ['subject', 'default_body']);
                if (!empty($translations)) {
                    $entity->set('_translations', $translations);
                }

                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('AuthEmailTemplatesSeed: could not seed ' .
                        $row['slug'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
