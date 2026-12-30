<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Controller\CodeEditorTrait;
use App\Service\Ai\Assistant\Drafts;
use App\Service\Ai\Assistant\Prepare\WidgetDraft;
use App\Service\Cms\BlockOwner;
use App\Service\Cms\BuilderRegistry;
use App\Service\Cms\VisualBlocks;
use App\Service\Cms\Wording;
use App\Service\ContentTokens;
use Cake\Core\Configure;
use Cake\Http\Response;

class WidgetsController extends AppController
{
    use CodeEditorTrait;

    /**
     * List all widgets split into active (ordered) and inactive panes.
     */
    public function index(): void
    {
        $widgetsTable = $this->fetchTable('CmsWidgets');
        $active = $widgetsTable->find()
            ->contain(['CmsWidgetTypes', 'CmsWidgetTemplates'])
            ->where(['CmsWidgets.is_active' => true])
            ->orderBy(['CmsWidgets.sort_order' => 'ASC'])
            ->all()->toList();
        $inactive = $widgetsTable->find()
            ->contain(['CmsWidgetTypes', 'CmsWidgetTemplates'])
            ->where(['CmsWidgets.is_active' => false])
            ->orderBy(['CmsWidgets.name' => 'ASC'])
            ->all()->toList();

        $this->set('activeWidgets', $active);
        $this->set('inactiveWidgets', $inactive);
        $this->set('visualTypes', (new BuilderRegistry())->widgetTypes());
        $this->set('title', __('CmsWidgets'));
    }

    /**
     * Step 1 — choose name, type and template.
     * GET: shows the form. POST: saves a draft widget and opens it in its editor (via setup()).
     */
    public function create(): ?Response
    {
        $widgetsTable     = $this->fetchTable('CmsWidgets');
        $widgetTypes      = $this->fetchTable('CmsWidgetTypes')->find()
            ->orderBy(['CmsWidgetTypes.name' => 'ASC'])->all()->toList();
        $widgetTemplates  = $this->fetchTable('CmsWidgetTemplates')->find()
            ->contain(['CmsWidgetTypes'])->orderBy(['CmsWidgetTemplates.name' => 'ASC'])->all()->toList();

        // Build a JS-friendly map: type_id → templates
        $templatesByType = [];
        foreach ($widgetTemplates as $t) {
            $templatesByType[$t->cms_widget_type_id][] = [
                'id'          => $t->id,
                'name'        => $t->name,
                'description' => $t->description ?? '',
            ];
        }

        $widget = $widgetsTable->newEmptyEntity();
        $draft = $this->_assistantDraft();
        $draftTypeId = 0;
        if ($draft !== null) {
            $draftTypeId = (int)$this->fetchTable('CmsWidgetTypes')->find()
                ->where(['slug' => WidgetDraft::TYPE])
                ->first()?->get('id');
            $widget->name = $draft['attributes']['name'];
            $widget->position = $draft['attributes']['position'];
            $widget->cms_widget_type_id = $draftTypeId;
        }

        if ($this->request->is('post')) {
            $data = $this->request->getData();
            $validPositions = ['top', 'main-top', 'sidebar-top', 'sidebar-bottom'];
            $position = in_array($data['position'] ?? '', $validPositions, true)
                ? $data['position'] : 'top';
            // The assistant's panel, unless another kind was chosen: what it holds is a jumbotron's.
            if ($draft !== null && (int)($data['cms_widget_type_id'] ?? 0) === $draftTypeId) {
                $name = trim((string)($data['name'] ?? ''));
                $made = (new VisualBlocks())->createWidget(
                    WidgetDraft::TYPE,
                    ['name' => $name !== '' ? $name : $draft['attributes']['name'], 'position' => $position]
                        + $draft['attributes'],
                    $draft['state'],
                    Wording::languages(),
                );
                if ($made !== null) {
                    return $this->redirect(['controller' => 'BlockEditor', 'action' => 'widget', $made->id]);
                }
            }
            $widget = $widgetsTable->patchEntity($widget, [
                'name'                   => $data['name'] ?? '',
                'position'               => $position,
                'cms_widget_type_id'     => (int)($data['cms_widget_type_id'] ?? 0),
                'cms_widget_template_id' => (int)($data['cms_widget_template_id'] ?? 0),
                'is_active'              => false,
                'sort_order'             => 0,
            ]);

            if ($widgetsTable->save($widget)) {
                return $this->redirect(['action' => 'setup', $widget->id]);
            }
            $this->Flash->error(__('Please correct the errors below.'));
        }

        $this->set('widget', $widget);
        $this->set('fromAssistant', $draft !== null);
        $this->set('widgetTypes', $widgetTypes);
        $this->set('widgetTemplates', $widgetTemplates);
        $this->set('templatesByTypeJson', json_encode($templatesByType));
        $this->set('title', __('Add Widget'));

        return null;
    }

    /**
     * The widget the assistant described (draft_widget), when the link names one that is this person's.
     *
     * @return array{attributes: array<string, mixed>, state: array<string, mixed>}|null
     */
    private function _assistantDraft(): ?array
    {
        $ref = (string)$this->request->getQuery(Drafts::PARAM);
        if ($ref === '') {
            return null;
        }
        $userId = (string)$this->request->getAttribute('identity')?->get('id');
        $input = (new Drafts())->find($userId, $ref, 'draft_widget');
        // Checked again: the season may be gone since.
        $draft = $input !== null ? WidgetDraft::prefill($input) : null;
        if (!is_array($draft)) {
            $this->Flash->warning(__('The assistant’s draft could not be found. Ask for it again.'));

            return null;
        }

        return $draft;
    }

    /**
     * Where the setup wizard used to be: the visual editor, or the code editor for a type that has
     * no builder (custom HTML).
     *
     * The wizard wrote HTML once from a form and kept no record of what it wrote, so changing a
     * widget meant reading its choices back out of the markup -- the carousel by regular
     * expression, the jumbotron not at all. The visual editor keeps the description and generates
     * the markup from it. This action stays so that links and bookmarks to it keep working.
     */
    public function setup(int $id): Response
    {
        $widget = $this->fetchTable('CmsWidgets')->get($id, contain: ['CmsWidgetTypes']);
        $visual = $widget->builder !== null
            || (new BuilderRegistry())->forWidgetType($widget->cms_widget_type->slug ?? null) !== null;

        return $this->redirect($visual
            ? ['controller' => 'BlockEditor', 'action' => 'widget', $id]
            : ['action' => 'edit', $id]);
    }

    /**
     * Step 3 — Monaco editor, token pickers, and the values of the tokens the markup uses.
     * GET: shows editor. POST: saves html_content and any edited token values.
     */
    public function edit(int $id): ?Response
    {
        $widgetsTable = $this->fetchTable('CmsWidgets');
        $widget = $widgetsTable->get($id, contain: ['CmsWidgetTypes', 'Meets', 'Seasons']);

        $tokens = $this->fetchTable('CmsTokens')->find('translations')
            ->orderBy(['CmsTokens.token_key' => 'ASC'])->all()->toList();
        $mediaItems = $this->fetchTable('CmsMediaItems')
            ->find('translations')->orderBy(['CmsMediaItems_name_translation.content' => 'ASC'])->all()->toList();
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $contentTokens     = new ContentTokens();

        $html = (string)($widget->html_content ?? '');

        if ($this->request->is('post')) {
            $html = $this->_codeToStore((string)($this->request->getData('html_content') ?? ''), $html);
            $widget->html_content = $html;
            // Markup that is not what the visual editor generated hands the widget over to this
            // editor. Its description is kept, so the visual editor can offer to take it back.
            if (VisualBlocks::handEdited($html, $widget->generated_hash)) {
                $widget->builder = null;
            }
            if ($widgetsTable->save($widget)) {
                /*
                 * The markup and the words it displays are saved together, by one button, because
                 * they are one edit: inserting {{club.motto}} and typing what the motto says are
                 * two halves of the same thought. The HTML being saved is also what decides which
                 * values may be written -- a row whose token has just been deleted from the markup
                 * is not written, and a key that was never on the page cannot be smuggled in.
                 */
                $result = $contentTokens->save(
                    (array)($this->request->getData('token_values') ?? []),
                    ContentTokens::keysIn($html),
                    $configuredLocales,
                );

                $this->Flash->success($result['saved']
                    ? __('Widget saved, along with {0} token value(s).', count($result['saved']))
                    : __('Widget saved.'));
                if ($result['failed']) {
                    $this->Flash->error(__(
                        'These token values could not be saved: {0}',
                        implode(', ', $result['failed']),
                    ));
                }
                $this->_warnIfBakedIntoStyles($result['saved']);

                return $this->redirect(['action' => 'edit', $widget->id]);
            }
            $this->Flash->error(__('Could not save the widget.'));
        }

        $this->set('widget', $widget);
        $this->set('tokens', $tokens);
        $this->set('mediaItems', $mediaItems);
        $this->set('configuredLocales', $configuredLocales);
        $this->set('tokenRows', $contentTokens->rowsFor($html, $configuredLocales));
        $this->set('tokenLibrary', $contentTokens->library($configuredLocales));
        $this->set('hasVisual', $widget->builder !== null
            || (new BuilderRegistry())->forWidgetType($widget->cms_widget_type->slug ?? null) !== null);
        $this->set('title', __('Edit Widget: {0}', $widget->name));

        return null;
    }

    /**
     * Say so when a token just edited here is also baked into the deployed stylesheet.
     *
     * Token values reach a widget at render time, so a change shows on the next page load. The
     * site styles are not like that: webroot/css/custom.css is written once with the values
     * resolved into it, so a colour edited here goes on looking unchanged everywhere the CSS uses
     * it until somebody redeploys from Site Styles. Silence there reads as "it didn't work".
     *
     * @param array<string> $keys
     */
    private function _warnIfBakedIntoStyles(array $keys): void
    {
        if (!$keys) {
            return;
        }

        $style = $this->fetchTable('SiteStyles')->find()
            ->where(['style_key' => 'custom'])->select(['css_content'])->first();
        $css = (string)($style->css_content ?? '');

        $baked = array_values(array_filter(
            $keys,
            fn(string $key): bool => str_contains($css, '{{' . $key . '}}'),
        ));
        if (!$baked) {
            return;
        }

        $this->Flash->warning(__(
            'The site styles use {0}. Redeploy them from Site Styles for the change to show everywhere.',
            implode(', ', $baked),
        ));
    }

    /**
     * Update a widget's position (POST only).
     */
    public function setPosition(int $id): ?Response
    {
        $this->request->allowMethod('post');
        $widgetsTable   = $this->fetchTable('CmsWidgets');
        $widget         = $widgetsTable->get($id);
        $validPositions = ['top', 'main-top', 'sidebar-top', 'sidebar-bottom'];
        $position       = $this->request->getData('position');
        if (in_array($position, $validPositions, true)) {
            $widget->position = $position;
            $widgetsTable->save($widget);
            $this->Flash->success(__('Position updated.'));
        }

        return $this->redirect(['action' => 'edit', $id]);
    }

    /**
     * Delete a widget (POST only).
     */
    public function delete(int $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $widget = $this->fetchTable('CmsWidgets')->get($id);
        if ($this->fetchTable('CmsWidgets')->delete($widget)) {
            // The wording its visual editor wrote goes with it; shared wording stays.
            (new VisualBlocks())->sweep(BlockOwner::widget($widget), []);
            $this->Flash->success(__('Widget deleted.'));
        } else {
            $this->Flash->error(__('Could not delete the widget.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Toggle a widget's active/inactive state (POST only).
     */
    public function toggle(int $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $widgetsTable = $this->fetchTable('CmsWidgets');
        $widget = $widgetsTable->get($id);

        if ($widget->is_active) {
            $widget->is_active  = false;
            $widget->sort_order = 0;
        } else {
            $widget->is_active  = true;
            $maxOrder = $widgetsTable->find()
                ->where(['is_active' => true])
                ->select(['sort_order'])
                ->orderBy(['sort_order' => 'DESC'])
                ->first()?->sort_order ?? 0;
            $widget->sort_order = (int)$maxOrder + 1;
        }

        $widgetsTable->save($widget);

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Reorder active widgets (POST, AJAX).
     * Expects form field order[] = [id1, id2, id3, ...]
     */
    public function reorder(): Response
    {
        $this->request->allowMethod(['post']);
        $order = (array)($this->request->getData('order') ?? []);
        $widgetsTable = $this->fetchTable('CmsWidgets');

        foreach ($order as $idx => $widgetId) {
            // The order of the widgets is not one for Change History.
            $widgetsTable->updateAll(
                ['sort_order' => (int)$idx + 1],
                ['id' => (int)$widgetId, 'is_active' => true]
            );
        }

        return $this->_json(['success' => true]);
    }

    /**
     * Return widget templates for a given type (AJAX GET).
     * Query param: type_id
     */
    public function typeTemplates(): Response
    {
        $typeId = (int)$this->request->getQuery('type_id');
        $templates = $this->fetchTable('CmsWidgetTemplates')->find()
            ->where(['cms_widget_type_id' => $typeId])
            ->select(['id', 'name', 'description'])
            ->all()
            ->map(fn($t) => ['id' => $t->id, 'name' => $t->name, 'description' => $t->description ?? ''])
            ->toList();

        return $this->_json($templates);
    }
}
