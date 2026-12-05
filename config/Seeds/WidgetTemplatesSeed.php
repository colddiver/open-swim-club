<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed CMS widget templates. Resolves the parent widget type by slug, so it
 * must run after WidgetTypesSeed (declared via getDependencies()).
 *
 * Idempotent: skips entirely once any template exists.
 */
class WidgetTemplatesSeed extends AppSeed
{
    /**
     * @return string[]
     */
    public function getDependencies(): array
    {
        return ['WidgetTypesSeed'];
    }

    public function run(): void
    {
        $table = $this->ormTable('CmsWidgetTemplates');
        if ($table->find()->count() > 0) {
            return;
        }

        // slug => id lookup for resolving the parent widget type.
        $typeIdBySlug = $this->ormTable('CmsWidgetTypes')
            ->find()->select(['id', 'slug'])->all()
            ->combine('slug', 'id')->toArray();

        $rows = $this->loadData('widget_templates');
        $this->withoutWhoDidIt('CmsWidgetTemplates', function ($table) use ($rows, $typeIdBySlug): void {
            foreach ($rows as $row) {
                $typeSlug = $row['widget_type_slug'] ?? '';
                $typeId   = $typeIdBySlug[$typeSlug] ?? null;
                if (!$typeId) {
                    Log::warning("WidgetTemplatesSeed: unknown widget_type_slug '{$typeSlug}' — skipping template.");
                    continue;
                }
                $entity = $table->newEntity([
                    'cms_widget_type_id' => $typeId,
                    'name'               => $row['name'],
                    'description'        => $row['description'] ?? null,
                    'template_html'      => $row['template_html'],
                    'helper_html'        => $row['helper_html'] ?? null,
                    'is_system'          => $row['is_system'] ?? false,
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                if (!$table->save($entity, ['checkRules' => false])) {
                    Log::warning('WidgetTemplatesSeed: could not seed widget_template ' .
                        $row['name'] . ': ' . json_encode($entity->getErrors()));
                }
            }
        });
    }
}
