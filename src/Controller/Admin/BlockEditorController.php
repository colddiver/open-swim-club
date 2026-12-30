<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Model\Entity\CmsMediaItem;
use App\Model\Entity\CmsThemeBlock;
use App\Model\Entity\CmsWidget;
use App\Service\Cms\AbstractBlockBuilder;
use App\Service\Cms\BlockBuilder;
use App\Service\Cms\BlockOwner;
use App\Service\Cms\Builder\FooterBuilder;
use App\Service\Cms\BuilderRegistry;
use App\Service\Cms\MenuEditor;
use App\Service\Cms\MenuTree;
use App\Service\Cms\SeasonPackageList;
use App\Service\Cms\SiteTokens;
use App\Service\Cms\VisualBlocks;
use App\Service\ContentTokens;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\I18n;
use Cake\ORM\Table;
use Cake\Routing\Router;

/**
 * The visual editor for widgets and theme blocks.
 *
 * A block is a list of elements -- slides, buttons, details -- each opened in a form of its own,
 * with the page's preview beside it. Saving writes the wording into tokens the editor names and
 * owns, and the HTML is generated from the elements; nobody types markup or defines a token. The
 * code editor stays one press away (Widgets::edit, Settings::editThemeBlock), and saving there
 * hands the block over to it -- see _detachIfHandEdited() in those controllers' callers.
 */
class BlockEditorController extends AppController
{
    private BuilderRegistry $registry;
    private VisualBlocks $visual;

    public function initialize(): void
    {
        parent::initialize();
        $this->registry = new BuilderRegistry();
        $this->visual   = new VisualBlocks();
    }

    /**
     * Edit a widget visually. A widget whose type has no builder (custom HTML) goes to the code
     * editor instead.
     */
    public function widget(int $id): ?Response
    {
        $table = $this->fetchTable('CmsWidgets');
        /** @var \App\Model\Entity\CmsWidget $widget */
        $widget = $table->get($id, contain: ['CmsWidgetTypes', 'Meets', 'Seasons']);
        $builder = $this->registry->get($widget->builder)
            ?? $this->registry->forWidgetType($widget->cms_widget_type->slug ?? null);
        if ($builder === null) {
            return $this->redirect(['controller' => 'Widgets', 'action' => 'edit', $id]);
        }
        $owner = BlockOwner::widget($widget);

        if ($this->request->is(['post', 'put'])) {
            $positions = ['top', 'main-top', 'sidebar-top', 'sidebar-bottom'];
            $name      = trim((string)$this->request->getData('name'));
            $position  = (string)$this->request->getData('position');
            if ($name !== '') {
                $widget->name = mb_substr($name, 0, 255);
            }
            if (in_array($position, $positions, true)) {
                $widget->position = $position;
            }

            if ($this->_save($table, $widget, 'html_content', $builder, BlockOwner::widget($widget))) {
                $this->Flash->success(__('Widget saved.'));

                return $this->redirect(['action' => 'widget', $id]);
            }
        }

        $this->_prepare($builder, $widget, (string)($widget->html_content ?? ''), $owner);
        $this->set('subject', $widget);
        $this->set('kind', 'widget');
        $this->set('heading', $widget->name);
        $this->set('codeUrl', ['controller' => 'Widgets', 'action' => 'edit', $id]);
        $this->set('backUrl', ['controller' => 'Widgets', 'action' => 'index']);
        $this->set('title', __('Edit Widget: {0}', $widget->name));

        return $this->render('edit');
    }

    /**
     * Edit a theme block (the banner, the footer) visually.
     */
    public function themeBlock(int $id): ?Response
    {
        $table = $this->fetchTable('CmsThemeBlocks');
        /** @var \App\Model\Entity\CmsThemeBlock $block */
        $block = $table->get($id);
        $builder = $this->registry->get($block->builder) ?? $this->registry->forThemeBlock($block->block_name);
        if ($builder === null) {
            return $this->redirect(['controller' => 'Settings', 'action' => 'editThemeBlock', $id]);
        }
        $owner = BlockOwner::themeBlock($block);

        $footerMenuMissing = $builder instanceof FooterBuilder
            && !$this->fetchTable('CmsMenus')->exists(['handle' => FooterBuilder::MENU_HANDLE]);

        if ($this->request->is(['post', 'put'])) {
            // The footer's links live in the footer menu. The first time the footer is saved here,
            // that menu is made from the links its HTML holds -- before the HTML is replaced.
            if ($footerMenuMissing) {
                (new MenuEditor())->create(FooterBuilder::MENU_HANDLE, $this->_locales());
            }
            if ($this->_save($table, $block, 'block_html', $builder, $owner)) {
                $this->Flash->success(__('Theme block has been saved.'));

                return $this->redirect(['action' => 'themeBlock', $id]);
            }
        }

        $this->_prepare($builder, $block, (string)($block->block_html ?? ''), $owner);
        $this->set('footerMenuMissing', $footerMenuMissing);
        $this->set('subject', $block);
        $this->set('kind', 'theme_block');
        $this->set('heading', $block->label ?: $block->block_name);
        $this->set('codeUrl', ['controller' => 'Settings', 'action' => 'editThemeBlock', $id]);
        $this->set('backUrl', ['controller' => 'Settings', 'action' => 'themeBlocks']);
        $this->set('title', __('Edit Theme Block: {0}', $block->label ?: $block->block_name));

        return $this->render('edit');
    }

    /**
     * The block as it would look, from the editor's unsaved state, in one language. Rendered into
     * the editor's preview frame with the public stylesheets. Writes nothing.
     */
    public function preview(): Response
    {
        $this->request->allowMethod(['post']);
        $kind = (string)$this->request->getData('kind');
        $id   = (int)$this->request->getData('id');
        $locales = $this->_locales();
        $lang = (string)$this->request->getData('lang');
        if (!in_array($lang, $locales, true)) {
            $lang = $locales[0];
        }

        if ($kind === 'widget') {
            /** @var \App\Model\Entity\CmsWidget $subject */
            $subject = $this->fetchTable('CmsWidgets')->get($id, contain: ['CmsWidgetTypes']);
            $builder = $this->registry->get($subject->builder)
                ?? $this->registry->forWidgetType($subject->cms_widget_type->slug ?? null);
            $owner   = BlockOwner::widget($subject);
            $wrapper = 'widget';
        } else {
            /** @var \App\Model\Entity\CmsThemeBlock $subject */
            $subject = $this->fetchTable('CmsThemeBlocks')->get($id);
            $builder = $this->registry->get($subject->builder) ?? $this->registry->forThemeBlock($subject->block_name);
            $owner   = BlockOwner::themeBlock($subject);
            $wrapper = $subject->block_name === 'site_footer' ? 'footer' : 'banner';
        }
        if ($builder === null) {
            throw new NotFoundException();
        }

        $state = json_decode((string)$this->request->getData('state'), true);
        $state = $this->visual->normalise($builder, $state, $locales);
        $html  = $this->visual->preview($builder, $state, $owner, $lang, $locales);

        $this->viewBuilder()->setLayout('block_preview');
        $this->set(compact('html', 'wrapper', 'lang'));

        return $this->render('preview');
    }

    /**
     * Markup from the code editor, resolved in one language, for its preview frame. Writes nothing.
     */
    public function previewHtml(): Response
    {
        $this->request->allowMethod(['post']);
        $locales = $this->_locales();
        $lang = (string)$this->request->getData('lang');
        if (!in_array($lang, $locales, true)) {
            $lang = $locales[0];
        }
        $html = (string)$this->request->getData('html');

        $previous = I18n::getLocale();
        I18n::setLocale($lang);
        try {
            $rendered = (new MenuTree())->tokensIn($html) + (new SeasonPackageList())->tokensIn($html);
            $map = (new SiteTokens())->map($lang) + $this->_unsavedWording($lang, $locales);
        } finally {
            I18n::setLocale($previous);
        }

        $this->viewBuilder()->setLayout('block_preview');
        $kind = (string)$this->request->getData('kind');
        $this->set('html', SiteTokens::expand($html, $map, $rendered));
        $this->set('wrapper', in_array($kind, ['banner', 'footer'], true) ? $kind : 'widget');
        $this->set('lang', $lang);

        return $this->render('preview');
    }

    /**
     * What a change *Edit with AI* proposes says, in one language, before its tokens are stored.
     *
     * @param array<string> $locales
     * @return array<string, string>
     */
    private function _unsavedWording(string $lang, array $locales): array
    {
        $map = [];
        foreach ((array)json_decode((string)$this->request->getData('wording'), true) as $item) {
            $value = $item['values'][$lang] ?? $item['values'][$locales[0]] ?? null;
            if (is_string($item['key'] ?? null) && is_string($value)) {
                $map[$item['key']] = $value;
            }
        }

        return $map;
    }

    /**
     * The code editor's "Insert link": a label and an address in each language, made into the two
     * tokens a link needs in one step, owned by the block they are for. Answers with their keys,
     * and the editor writes `<a href="{{…url}}">{{…text}}</a>` where the cursor is.
     *
     * The two-token link is the most common thing anybody types in the code editor, and it used to
     * take two trips to the token library and a key invented for each.
     */
    public function insertLink(): Response
    {
        $this->request->allowMethod(['post']);
        $locales = $this->_locales();
        $kind = (string)$this->request->getData('kind');
        $id   = (int)$this->request->getData('id');

        if ($kind === 'widget') {
            $owner = BlockOwner::widget($this->fetchTable('CmsWidgets')->get($id));
        } else {
            $owner = BlockOwner::themeBlock($this->fetchTable('CmsThemeBlocks')->get($id));
        }

        $label = [];
        $url   = [];
        foreach ($locales as $i => $locale) {
            $label[$locale] = trim((string)$this->request->getData("label.{$locale}"));
            $address = str_replace(['"', '<', '>'], '', trim((string)$this->request->getData("url.{$locale}")));
            if (preg_match('/^\s*(javascript|vbscript|data)\s*:/i', $address)) {
                $address = '';
            }
            $url[$locale] = $i > 0 && $this->request->getData('same_url') ? '' : $address;
        }

        $first = $locales[0];
        if ($label[$first] === '' || $url[$first] === '') {
            return $this->_json([
                'success' => false,
                'error'   => __('Give the link a label and an address in {0}.', strtoupper($first)),
            ]);
        }

        $base   = $owner->prefix . '.l' . AbstractBlockBuilder::uid();
        $tokens = new ContentTokens();
        $ok = $tokens->write($base . '.text', $label, 'text', $owner->tag, __('{0} — link', $owner->label))
            && $tokens->write($base . '.url', $url, 'url', $owner->tag, __('{0} — link address', $owner->label));
        if (!$ok) {
            return $this->_json(['success' => false, 'error' => __('The link could not be saved. Please try again.')]);
        }

        return $this->_json(['success' => true, 'text' => $base . '.text', 'url' => $base . '.url']);
    }

    // ── Shared ───────────────────────────────────────────────────────────────

    /**
     * Save the posted state: tokens, then the block, then the sweep of tokens it no longer uses,
     * in one transaction so a failed save leaves the wording as it was.
     *
     * @param \App\Model\Entity\CmsWidget|\App\Model\Entity\CmsThemeBlock $subject
     */
    private function _save(
        Table $table,
        EntityInterface $subject,
        string $htmlField,
        BlockBuilder $builder,
        BlockOwner $owner,
    ): bool {
        $locales = $this->_locales();
        $state = json_decode((string)$this->request->getData('state'), true);
        if (!is_array($state)) {
            $this->Flash->error(__('Nothing was received from the editor. Your changes were not saved.'));

            return false;
        }
        $state = $this->visual->normalise($builder, $state, $locales);

        $result = null;
        $write = function () use ($table, $subject, $htmlField, $builder, $owner, $state, $locales, &$result): bool {
            $previous = $subject->get('builder') !== null || $subject->get('config') !== null
                ? (array)$subject->get('config')
                : null;
            $html   = (string)$subject->get($htmlField);
            $result = $this->visual->build($builder, $state, $owner, $previous, $html, $locales);
            if ($result['failed']) {
                // Nothing is kept: the wording it was to replace would go with what could not be saved.
                return false;
            }

            $subject->set($htmlField, $result['html']);
            $subject->set('builder', $builder->slug());
            $subject->set('config', $result['config']);
            $subject->set('generated_hash', $result['hash']);
            if (!$table->save($subject)) {
                return false;
            }
            $this->visual->sweep($owner, $result['keys']);

            return true;
        };
        $saved = $table->getConnection()->transactional($write);

        foreach ($this->visual->warnings() as $warning) {
            $this->Flash->warning($warning);
        }
        if (!$saved) {
            $this->Flash->error($result !== null && $result['failed']
                ? __('Nothing was saved, because this wording could not be: {0}', implode(', ', $result['failed']))
                : __('The changes could not be saved. Please try again.'));

            return false;
        }

        return true;
    }

    /**
     * Everything the editor page needs: the builder's schema, the block's state, the media
     * library and the shared wording a field may be linked to.
     *
     * @param \App\Model\Entity\CmsWidget|\App\Model\Entity\CmsThemeBlock $subject
     */
    private function _prepare(BlockBuilder $builder, EntityInterface $subject, string $html, BlockOwner $owner): void
    {
        $locales = $this->_locales();
        $config  = $subject->get('config');
        $notice  = null;

        if ($subject->get('builder') !== null && is_array($config)) {
            $state = $this->visual->stateFromConfig($builder, $config, $locales);
            if (VisualBlocks::handEdited($html, $subject->get('generated_hash'))) {
                $notice = 'hand-edited';
            }
        } elseif (is_array($config)) {
            // Handed over to the code editor since the visual editor last saved it.
            $state  = $this->visual->stateFromConfig($builder, $config, $locales);
            $notice = 'detached';
        } elseif (trim($html) !== '') {
            $state = $this->visual->stateFromHtml($builder, $html, $owner, $locales);
            $notice = $state === null ? 'unreadable' : 'adopting';
            $state ??= $this->visual->initialState($builder, $locales, $owner->context);
        } else {
            $state = $this->visual->initialState($builder, $locales, $owner->context);
        }

        $media = [];
        $mediaItems = $this->fetchTable('CmsMediaItems')->find('translations')
            ->orderBy(['CmsMediaItems_name_translation.content' => 'ASC'])->all();
        foreach ($mediaItems as $m) {
            if ($m instanceof CmsMediaItem) {
                $media[] = ['name' => (string)$m->name, 'src' => (string)$m->file_path, 'image' => $m->isImage()];
            }
        }

        // Shared wording a field can be linked to: tokens no block owns. Owned ones are another
        // block's words, and linking to them would tie two blocks together without either saying so.
        $shared = [];
        $tokens = $this->fetchTable('CmsTokens')->find('translations')
            ->where(['CmsTokens.owner IS' => null, 'CmsTokens.type IN' => ['text', 'url']])
            ->orderBy(['CmsTokens.token_key' => 'ASC'])->all();
        foreach ($tokens as $t) {
            $trans = (array)($t->get('_translations') ?? []);
            $shared[] = [
                'key'   => (string)$t->get('token_key'),
                'type'  => (string)$t->get('type'),
                'value' => mb_substr((string)($trans['en']->value ?? ''), 0, 80),
            ];
        }
        // Computed values for a widget attached to a meet or a season.
        foreach ($this->_computedKeys($subject) as $key => $label) {
            $shared[] = ['key' => $key, 'type' => 'computed', 'value' => $label];
        }

        $schema = $builder->schema();
        foreach ((array)($schema['links'] ?? []) as $i => $link) {
            $schema['links'][$i]['url'] = Router::url($link['url']);
        }

        $this->set('builder', $builder);
        $this->set('schema', $schema);
        $this->set('state', $state);
        $this->set('notice', $notice);
        $this->set('media', $media);
        $this->set('sharedTokens', $shared);
        $this->set('locales', $locales);
    }

    /**
     * The `{{meet.*}}` / `{{season.*}}` placeholders a widget attached to one may use.
     *
     * @return array<string, string>
     */
    private function _computedKeys(EntityInterface $subject): array
    {
        if ($subject instanceof CmsWidget && $subject->meet_id) {
            return [
                'meet.name'                  => __('Meet name'),
                'meet.description'           => __('Meet description'),
                'meet.start_date'            => __('Start date'),
                'meet.end_date'              => __('End date'),
                'meet.registration_deadline' => __('Registration deadline date'),
                'meet.register_url'          => __('Swimmer registration URL'),
                'meet.register_label'        => __('Registration CTA label'),
                'meet.register_by_label'     => __('"Register by:" label'),
                'meet.volunteer_url'         => __('Volunteer sign-up URL'),
                'meet.volunteer_label'       => __('Volunteer CTA label'),
            ];
        }
        if ($subject instanceof CmsWidget && $subject->season_id) {
            return [
                'season.name'         => __('Season name'),
                'season.description'  => __('Season description'),
                'season.start_date'   => __('Start date'),
                'season.end_date'     => __('End date'),
                'season.register_url' => __('Membership registration URL'),
            ];
        }
        if ($subject instanceof CmsThemeBlock || $subject instanceof CmsWidget) {
            return ['site.year' => __('The current year')];
        }

        return [];
    }

    /** @return array<string> */
    private function _locales(): array
    {
        return array_values((array)Configure::read('App.configuredLocales', ['en']));
    }
}
