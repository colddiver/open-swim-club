<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Cms;

use App\Model\Entity\CmsWidget;
use App\Service\Cms\AbstractBlockBuilder;
use App\Service\Cms\BlockOwner;
use App\Service\Cms\Builder\CarouselBuilder;
use App\Service\Cms\Builder\FooterBuilder;
use App\Service\Cms\Builder\HeroBuilder;
use App\Service\Cms\MenuEditor;
use App\Service\Cms\MenuTree;
use App\Service\Cms\SiteTokens;
use App\Service\Cms\TokenUsages;
use App\Service\Cms\VisualBlocks;
use App\Test\TestCase\AppTestCase;
use Cake\I18n\I18n;
use Cake\ORM\TableRegistry;

/**
 * The visual editor's model: blocks described as elements, wording kept in tokens the editor names
 * and owns, HTML generated rather than parsed.
 *
 * The things worth pinning down are the ones a person would only notice later: a carousel the old
 * wizard made comes across without its rendering changing; a deleted slide takes its wording with
 * it but never anybody else's; a browser cannot write over `site.name` by claiming it as a caption;
 * the footer's links survive the move into a menu, in both languages.
 */
class VisualBlocksTest extends AppTestCase
{
    private const WIDGET = 96101;
    private const TYPE = 96102;
    private const TEMPLATE = 96103;
    private const LOCALES = ['en', 'fr'];

    /** What the carousel wizard wrote: two slides, captions as tokens, one shared credit. */
    private const WIZARD_CAROUSEL = <<<'HTML'
<div id="carousel-front-page" class="carousel slide mb-4" data-bs-ride="carousel">
  <div class="carousel-indicators">
    <button type="button" data-bs-target="#carousel-front-page" data-bs-slide-to="0" class="active" aria-current="true" aria-label="Slide 1"></button>
    <button type="button" data-bs-target="#carousel-front-page" data-bs-slide-to="1" aria-label="Slide 2"></button>
  </div>
  <div class="carousel-inner">
    <div class="carousel-item active">
      <img src="{{img.vb-pool}}" class="d-block w-100" alt="{{carousel.front-page.vb-pool.heading}}">
      <div class="carousel-caption d-none d-md-block bg-dark bg-opacity-50">
        <h5 class="opacity-100">{{carousel.front-page.vb-pool.heading}}</h5>
        <span><small>{{credit.photo-vb-jane}}</small></span>
      </div>
    </div>
    <div class="carousel-item">
      <img src="{{img.vb-relay}}" class="d-block w-100" alt="">
    </div>
  </div>
  <button class="carousel-control-prev" type="button" data-bs-target="#carousel-front-page" data-bs-slide="prev">
    <span class="carousel-control-prev-icon" aria-hidden="true"></span>
    <span class="visually-hidden">Previous</span>
  </button>
  <button class="carousel-control-next" type="button" data-bs-target="#carousel-front-page" data-bs-slide="next">
    <span class="carousel-control-next-icon" aria-hidden="true"></span>
    <span class="visually-hidden">Next</span>
  </button>
</div>
HTML;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $locator = TableRegistry::getTableLocator();
        $locator->get('CmsWidgetTypes')->insertQuery()
            ->insert(['id', 'name', 'slug'])->values(['id' => self::TYPE, 'name' => 'VB Carousel', 'slug' => 'carousel'])->execute();
        $locator->get('CmsWidgetTemplates')->insertQuery()
            ->insert(['id', 'cms_widget_type_id', 'name', 'template_html', 'is_system'])
            ->values(['id' => self::TEMPLATE, 'cms_widget_type_id' => self::TYPE, 'name' => 'VB', 'template_html' => '<div></div>', 'is_system' => 0])
            ->execute();
        $locator->get('CmsWidgets')->insertQuery()
            ->insert(['id', 'name', 'cms_widget_type_id', 'cms_widget_template_id', 'html_content', 'is_active', 'sort_order', 'position'])
            ->values([
                'id' => self::WIDGET, 'name' => 'Front page', 'cms_widget_type_id' => self::TYPE,
                'cms_widget_template_id' => self::TEMPLATE, 'html_content' => self::WIZARD_CAROUSEL,
                'is_active' => 0, 'sort_order' => 0, 'position' => 'top',
            ])->execute();
        $this->token('carousel.front-page.vb-pool.heading', ['en' => 'Summer finals', 'fr' => 'Finales d’été']);
        $this->token('credit.photo-vb-jane', ['en' => 'Photo: VB Jane']);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testACarouselTheWizardMadeIsAdoptedWithoutItsMarkupChanging(): void
    {
        $visual  = new VisualBlocks();
        $builder = new CarouselBuilder();
        $owner   = BlockOwner::widget($this->widget());

        $state = $visual->stateFromHtml($builder, self::WIZARD_CAROUSEL, $owner, self::LOCALES);
        $this->assertNotNull($state);
        $this->assertCount(2, $state['items']);
        $this->assertSame('vb-pool', $state['items'][0]['fields']['image']);
        $this->assertSame('Finales d’été', $state['items'][0]['fields']['heading']['values']['fr']);

        $result = $visual->build($builder, $visual->normalise($builder, $state, self::LOCALES), $owner, null, self::WIZARD_CAROUSEL, self::LOCALES);

        $this->assertSame(
            AbstractBlockBuilder::normalise(self::WIZARD_CAROUSEL),
            AbstractBlockBuilder::normalise($result['html']),
        );
        // The caption keeps its key, and -- used nowhere else -- now belongs to the widget.
        $this->assertSame($owner->tag, $this->ownerOf('carousel.front-page.vb-pool.heading'));
        // A credit is shared wording, owned by nobody.
        $this->assertNull($this->ownerOf('credit.photo-vb-jane'));
    }

    public function testWordingTypedInTheEditorGoesIntoTokensItNamesAndOwns(): void
    {
        $visual  = new VisualBlocks();
        $builder = new CarouselBuilder();
        $owner   = BlockOwner::widget($this->widget());

        $state = ['items' => [[
            'uid' => 'abc123', 'type' => 'slide', 'fields' => [
                'image'   => 'vb-pool',
                'heading' => ['values' => ['en' => 'Relay day', 'fr' => 'Jour des relais']],
                'link'    => ['values' => ['en' => '/meets', 'fr' => '']],
            ],
        ]]];
        $result = $visual->build($builder, $visual->normalise($builder, $state, self::LOCALES), $owner, null, '', self::LOCALES);

        $key = 'widget.' . self::WIDGET . '.abc123.heading';
        $this->assertStringContainsString('{{' . $key . '}}', $result['html']);
        $this->assertSame('Jour des relais', $this->stored($key, 'fr'));
        $this->assertSame($owner->tag, $this->ownerOf($key));
        $link = TableRegistry::getTableLocator()->get('CmsTokens')->find()->where(['token_key' => 'widget.' . self::WIDGET . '.abc123.link'])->firstOrFail();
        $this->assertSame('url', $link->type);
        $this->assertNull($this->stored('widget.' . self::WIDGET . '.abc123.link', 'fr'), 'the same address in every language is no French row');
    }

    public function testRemovingASlideDeletesItsOwnWordingAndNothingElse(): void
    {
        $visual  = new VisualBlocks();
        $builder = new CarouselBuilder();
        $owner   = BlockOwner::widget($this->widget());
        $two = ['items' => [
            ['uid' => 'one111', 'type' => 'slide', 'fields' => ['image' => 'vb-pool', 'heading' => ['values' => ['en' => 'First']]]],
            ['uid' => 'two222', 'type' => 'slide', 'fields' => [
                'image' => 'vb-relay', 'heading' => ['values' => ['en' => 'Second']],
                'credit' => ['values' => ['en' => 'Photo: VB Jane']],
            ]],
        ]];
        $first = $visual->build($builder, $visual->normalise($builder, $two, self::LOCALES), $owner, null, '', self::LOCALES);
        $visual->sweep($owner, $first['keys']);

        $one = $two;
        array_pop($one['items']);
        $second = $visual->build($builder, $visual->normalise($builder, $one, self::LOCALES), $owner, $first['config'], $first['html'], self::LOCALES);
        $visual->sweep($owner, $second['keys']);

        $this->assertNotNull($this->stored('widget.' . self::WIDGET . '.one111.heading', 'en'));
        $this->assertNull($this->stored('widget.' . self::WIDGET . '.two222.heading', 'en'));
        $this->assertSame('Photo: VB Jane', $this->stored('credit.photo-vb-jane', 'en'), 'a shared credit outlives the slide');
    }

    public function testABrowserCannotWriteOverSharedWordingByClaimingItsKey(): void
    {
        $this->token('vb.shared.motto', ['en' => 'Swim fast']);
        $visual  = new VisualBlocks();
        $builder = new CarouselBuilder();
        $owner   = BlockOwner::widget($this->widget());

        $state = ['items' => [[
            'uid' => 'evil00', 'type' => 'slide', 'fields' => [
                'image'   => 'vb-pool',
                'heading' => ['key' => 'vb.shared.motto', 'values' => ['en' => 'Overwritten']],
                'link'    => ['values' => ['en' => 'javascript:alert(1)']],
            ],
        ]]];
        $result = $visual->build($builder, $visual->normalise($builder, $state, self::LOCALES), $owner, null, '', self::LOCALES);

        $this->assertSame('Swim fast', $this->stored('vb.shared.motto', 'en'));
        $this->assertSame('Overwritten', $this->stored('widget.' . self::WIDGET . '.evil00.heading', 'en'));
        $this->assertStringNotContainsString('javascript:', $result['html']);
        $this->assertNotEmpty($visual->warnings());
    }

    public function testLinkedWordingIsReferencedNotCopied(): void
    {
        $visual  = new VisualBlocks();
        $builder = new HeroBuilder();
        $owner   = BlockOwner::widget($this->widget());

        $state = [
            'settings' => ['heading' => ['key' => 'meet.name', 'linked' => true]],
            'items' => [['type' => 'button', 'fields' => [
                'label' => ['key' => 'meet.register_label', 'linked' => true],
                'url'   => ['key' => 'meet.register_url', 'linked' => true],
                'icon'  => 'bi-pencil-square',
            ]]],
        ];
        $result = $visual->build($builder, $visual->normalise($builder, $state, self::LOCALES), $owner, null, '', self::LOCALES);

        $this->assertStringContainsString('>{{meet.name}}</h1>', $result['html']);
        $this->assertStringContainsString('href="{{meet.register_url}}"', $result['html']);
        $this->assertSame([], $result['keys'], 'nothing of its own to write');
    }

    public function testAQuoteInAHeadingStaysInsideThePicturesDescription(): void
    {
        $html = (new CarouselBuilder())->render(['items' => [[
            'type' => 'slide', 'fields' => ['image' => 'vb-pool', 'heading' => ['key' => 'vb.quote']],
        ]]]);

        $shown = SiteTokens::expand($html, ['vb.quote' => 'The "Big" meet', 'img.vb-pool' => '/media/img/p.jpg']);

        $this->assertStringContainsString('alt="The &quot;Big&quot; meet"', $shown);
    }

    public function testHandEditedHtmlIsRecognised(): void
    {
        $html = '<div>generated</div>';
        $this->assertFalse(VisualBlocks::handEdited($html, sha1($html)));
        $this->assertTrue(VisualBlocks::handEdited('<div>changed</div>', sha1($html)));
        $this->assertFalse(VisualBlocks::handEdited('<div>anything</div>', null), 'never built: nothing to compare with');
    }

    public function testTheFootersLinksMoveIntoTheFooterMenuInBothLanguages(): void
    {
        $blocks = TableRegistry::getTableLocator()->get('CmsThemeBlocks');
        $block = $blocks->find()->where(['block_name' => 'site_footer'])->first()
            ?? $blocks->newEntity(['block_name' => 'site_footer', 'label' => 'Site Footer']);
        $block->block_html = '<div class="container"><div class="row">'
            . '<div class="col-md-4"><strong>{{vbf.heading}}</strong>'
            . '<a href="{{vbf.url}}" class="site-footer-link">{{vbf.text}}</a></div>'
            . '</div><p class="small">&copy; {{site.year}}</p></div>';
        $block->builder = null;
        $blocks->saveOrFail($block);
        $this->token('vbf.heading', ['en' => 'About us', 'fr' => 'À propos']);
        $this->token('vbf.text', ['en' => 'Our story', 'fr' => 'Notre histoire']);
        $this->token('vbf.url', ['en' => '/content/about', 'fr' => '/content/a-propos']);

        $menu = (new MenuEditor())->create(FooterBuilder::MENU_HANDLE, self::LOCALES);
        $this->assertNotNull($menu);

        I18n::setLocale('fr');
        try {
            $items = (new MenuTree())->items(FooterBuilder::MENU_HANDLE);
        } finally {
            I18n::setLocale('en');
        }
        $this->assertCount(1, $items);
        $this->assertSame('À propos', $items[0]->label);
        $this->assertSame('Notre histoire', $items[0]->child_items[0]->label);
        $this->assertSame('/content/a-propos', $items[0]->child_items[0]->href);

        $html = (new MenuTree())->tokensIn('{{menu.footer}}')['menu.footer'];
        $this->assertStringContainsString('About us', $html);
        $this->assertStringContainsString('href="/content/about"', $html);
    }

    public function testAMenuLabelWithNoFrenchShowsTheEnglishInFrench(): void
    {
        $editor = new MenuEditor();
        $menu = $editor->create(FooterBuilder::MENU_HANDLE, self::LOCALES);
        $this->assertNotNull($menu);
        $state = ['items' => [['type' => 'item', 'fields' => [
            'label' => ['values' => ['en' => 'Results', 'fr' => '']],
            'url'   => ['values' => ['en' => '/results', 'fr' => '']],
            'link_type' => 'url', 'is_visible' => true,
        ]]]];
        $this->assertTrue($editor->save($menu, (new VisualBlocks())->normalise($editor->builder(), $state, self::LOCALES), self::LOCALES));

        I18n::setLocale('fr');
        try {
            $items = (new MenuTree())->items(FooterBuilder::MENU_HANDLE);
        } finally {
            I18n::setLocale('en');
        }
        $this->assertSame('Results', $items[0]->label);
        $this->assertSame('/results', $items[0]->href);
    }

    public function testAWidgetCreatedByAWizardIsTheVisualEditorsFromTheStart(): void
    {
        $widget = (new VisualBlocks())->createWidget('carousel', ['name' => 'VB made', 'is_active' => false], [
            'items' => [['type' => 'slide', 'fields' => ['image' => 'vb-pool', 'heading' => ['values' => ['en' => 'Made']]]]],
        ], self::LOCALES);

        $this->assertNotNull($widget);
        $this->assertSame('carousel', $widget->builder);
        $this->assertSame(sha1((string)$widget->html_content), $widget->generated_hash);
        $this->assertStringContainsString('{{widget.' . $widget->id . '.', (string)$widget->html_content);

        TableRegistry::getTableLocator()->get('CmsWidgets')->delete($widget);
        (new VisualBlocks())->sweep(BlockOwner::widget($widget), []);
        $this->assertSame(0, TableRegistry::getTableLocator()->get('CmsTokens')->find()->where(['owner' => 'widget:' . $widget->id])->count());
    }

    public function testTokenUsagesCountWidgets(): void
    {
        $counts = (new TokenUsages())->counts(['carousel.front-page.vb-pool.heading', 'vb.unused']);

        $this->assertSame(1, $counts['carousel.front-page.vb-pool.heading']);
        $this->assertSame(0, $counts['vb.unused']);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function widget(): CmsWidget
    {
        /** @var \App\Model\Entity\CmsWidget */
        return TableRegistry::getTableLocator()->get('CmsWidgets')->get(self::WIDGET);
    }

    /** @param array<string, string> $values */
    private function token(string $key, array $values): void
    {
        $table = TableRegistry::getTableLocator()->get('CmsTokens');
        $token = $table->newEntity(['token_key' => $key, 'type' => 'text']);
        foreach ($values as $locale => $value) {
            $token->translation($locale)->set('value', $value);
        }
        $token->setDirty('_translations', true);
        $table->saveOrFail($token);
    }

    private function stored(string $key, string $locale): ?string
    {
        $token = TableRegistry::getTableLocator()->get('CmsTokens')->find('translations')
            ->where(['CmsTokens.token_key' => $key])->first();
        $value = $token?->get('_translations')[$locale]->value ?? null;

        return $value === null ? null : (string)$value;
    }

    private function ownerOf(string $key): ?string
    {
        return TableRegistry::getTableLocator()->get('CmsTokens')->find()
            ->where(['token_key' => $key])->firstOrFail()->owner;
    }

    private function wipe(): void
    {
        $locator = TableRegistry::getTableLocator();
        $tokens = $locator->get('CmsTokens');
        $doomed = $tokens->find()->where(['OR' => [
            'token_key LIKE' => 'widget.' . self::WIDGET . '.%',
            ['token_key LIKE' => 'carousel.front-page.%'],
            ['token_key LIKE' => 'credit.photo-vb-%'],
            ['token_key LIKE' => 'vb%'],
        ]])->all();
        foreach ($doomed as $token) {
            $tokens->delete($token);
        }
        $menus = $locator->get('CmsMenus');
        foreach ($menus->find()->where(['handle' => FooterBuilder::MENU_HANDLE])->all() as $menu) {
            $locator->get('CmsMenuItems')->deleteAll(['cms_menu_id' => $menu->id]);
            $menus->delete($menu);
        }
        $locator->get('ContentTranslations')->deleteAll(['model' => 'CmsMenuItems']);
        $locator->get('CmsThemeBlocks')->deleteAll(['block_name' => 'site_footer']);
        $locator->get('CmsWidgets')->deleteAll(['id' => self::WIDGET]);
        $locator->get('CmsWidgetTemplates')->deleteAll(['id' => self::TEMPLATE]);
        $locator->get('CmsWidgetTypes')->deleteAll(['id' => self::TYPE]);
    }
}
