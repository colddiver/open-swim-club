<?php
declare(strict_types=1);

namespace App\Command;

use App\Model\Entity\CmsThemeBlock;
use App\Model\Entity\CmsWidget;
use App\Service\Cms\AbstractBlockBuilder;
use App\Service\Cms\BlockBuilder;
use App\Service\Cms\BlockOwner;
use App\Service\Cms\Builder\FooterBuilder;
use App\Service\Cms\BuilderRegistry;
use App\Service\Cms\MenuEditor;
use App\Service\Cms\VisualBlocks;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;

/**
 * Hand the widgets and theme blocks written as HTML over to the visual editor, where that changes
 * nothing anybody sees.
 *
 *   bin/cake cms_adopt_builders --dry-run   # say what would be adopted
 *   bin/cake cms_adopt_builders             # adopt it
 *
 * A block is adopted only when its builder, given what it read out of the markup, writes the same
 * markup back (whitespace aside) -- which the carousels the old wizard made do, and the banner as
 * shipped does. Anything else is listed and left alone: it is adopted, with a preview to check,
 * when somebody opens it in the visual editor and saves.
 *
 * The footer is the one exception, and the command says so. Its links move into the `footer`
 * menu, so its markup changes even though what it shows does not.
 *
 * Running it twice does nothing the second time: an adopted block has a builder.
 */
class CmsAdoptBuildersCommand extends Command
{
    private VisualBlocks $visual;
    private ConsoleIo $console;
    private bool $dry = false;

    /**
     * @var array<string>
     */
    private array $locales = [];

    public static function defaultName(): string
    {
        return 'cms_adopt_builders';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Hand widgets and theme blocks written as HTML over to the visual editor, '
                . 'where nothing visible changes.')
            ->addOption('dry-run', ['boolean' => true, 'help' => 'Report only; change nothing.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $this->console = $io;
        $this->dry     = (bool)$args->getOption('dry-run');
        $this->locales = array_values((array)Configure::read('App.configuredLocales', ['en', 'fr']));
        $this->visual  = new VisualBlocks();
        $registry      = new BuilderRegistry();
        $adopted       = 0;
        $left          = 0;

        $widgets = $this->fetchTable('CmsWidgets');
        $unbuilt = $widgets->find()
            ->contain(['CmsWidgetTypes'])
            ->where(['CmsWidgets.builder IS' => null, 'CmsWidgets.config IS' => null])
            ->all();
        foreach ($unbuilt as $widget) {
            if (!$widget instanceof CmsWidget) {
                continue;
            }
            $builder = $registry->forWidgetType($widget->cms_widget_type->slug ?? null);
            if ($builder === null || trim((string)$widget->html_content) === '') {
                continue;
            }
            $label = sprintf('widget #%d "%s"', $widget->id, $widget->name);
            $this->adopt($widgets, $widget, 'html_content', $builder, BlockOwner::widget($widget), $label)
                ? $adopted++ : $left++;
        }

        $blocks = $this->fetchTable('CmsThemeBlocks');
        foreach ($blocks->find()->where(['builder IS' => null, 'config IS' => null])->all() as $block) {
            if (!$block instanceof CmsThemeBlock) {
                continue;
            }
            $builder = $registry->forThemeBlock($block->block_name);
            if ($builder === null) {
                continue;
            }
            $owner = BlockOwner::themeBlock($block);
            $label = sprintf('theme block %s', $block->block_name);
            $done = $builder instanceof FooterBuilder
                ? $this->adoptFooter($blocks, $block, $builder, $owner, $label)
                : $this->adopt($blocks, $block, 'block_html', $builder, $owner, $label);
            $done ? $adopted++ : $left++;
        }

        $io->out(sprintf('%s %d; left as HTML: %d.', $this->dry ? 'Would adopt' : 'Adopted', $adopted, $left));

        return static::CODE_SUCCESS;
    }

    /**
     * Adopt one block if its builder writes its markup back unchanged.
     */
    private function adopt(
        Table $table,
        EntityInterface $subject,
        string $htmlField,
        BlockBuilder $builder,
        BlockOwner $owner,
        string $label,
    ): bool {
        $html  = (string)$subject->get($htmlField);
        $state = $this->visual->stateFromHtml($builder, $html, $owner, $this->locales);
        $again = $state !== null ? $this->visual->renderAsIs($builder, $state, $owner) : null;
        if ($again === null || AbstractBlockBuilder::normalise($again) !== AbstractBlockBuilder::normalise($html)) {
            $this->console->out("  left as HTML: {$label} "
                . '(the visual editor would change its markup; open it there to check and save)');

            return false;
        }
        $this->console->out(($this->dry ? '  would adopt: ' : '  adopted: ') . $label);
        if ($this->dry) {
            return true;
        }

        return $this->save($table, $subject, $htmlField, $builder, $owner, $state, $html, $label);
    }

    /**
     * The footer: its links into the `footer` menu, then the block rebuilt around that menu.
     */
    private function adoptFooter(
        Table $table,
        EntityInterface $block,
        FooterBuilder $builder,
        BlockOwner $owner,
        string $label,
    ): bool {
        $html  = (string)$block->get('block_html');
        $state = $this->visual->stateFromHtml($builder, $html, $owner, $this->locales);
        if ($state === null) {
            $this->console->out("  left as HTML: {$label} "
                . '(not columns of links; open it in the visual editor to rebuild it)');

            return false;
        }
        $columns = count((new MenuEditor())->legacyFooterState($this->locales)['items']);
        $this->console->out(sprintf(
            '  %s: %s (its %d column(s) of links move into the footer menu)',
            $this->dry ? 'would adopt' : 'adopted',
            $label,
            $columns,
        ));
        if ($this->dry) {
            return true;
        }
        if (!$this->fetchTable('CmsMenus')->exists(['handle' => FooterBuilder::MENU_HANDLE])) {
            (new MenuEditor())->create(FooterBuilder::MENU_HANDLE, $this->locales);
        }

        return $this->save($table, $block, 'block_html', $builder, $owner, $state, $html, $label);
    }

    /**
     * @param array<string, mixed> $state
     */
    private function save(
        Table $table,
        EntityInterface $subject,
        string $htmlField,
        BlockBuilder $builder,
        BlockOwner $owner,
        array $state,
        string $html,
        string $label,
    ): bool {
        $visual  = $this->visual;
        $locales = $this->locales;
        $state   = $visual->normalise($builder, $state, $locales);
        $write = function () use ($table, $subject, $htmlField, $builder, $owner, $state, $html, $visual): bool {
            $result = $visual->build($builder, $state, $owner, null, $html, $this->locales);
            if ($result['failed']) {
                return false;
            }
            $subject->set($htmlField, $result['html']);
            $subject->set('builder', $builder->slug());
            $subject->set('config', $result['config']);
            $subject->set('generated_hash', $result['hash']);
            if (!$table->save($subject)) {
                return false;
            }
            $visual->sweep($owner, $result['keys']);

            return true;
        };
        $ok = (bool)$table->getConnection()->transactional($write);
        if (!$ok) {
            $this->console->err("  could not save {$label}");
        }

        return $ok;
    }
}
