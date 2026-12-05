<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Widgets and theme blocks described as elements, with their HTML generated from the description.
 *
 * Until now each was one string of HTML, and every editor that was not Monaco had to read its
 * choices back out of that string -- the carousel by regular expression, the jumbotron not at all.
 * A block owned by a builder now keeps the builder's name and its description (`config`) beside
 * the HTML. The HTML stays what the public site renders; nothing that reads it changes.
 *
 * `generated_hash` is the sha1 of the HTML the builder last wrote. When the stored HTML no longer
 * matches it, somebody has edited the markup by hand since, and the visual editor says so before
 * it rebuilds anything.
 *
 * `cms_tokens.owner` marks the tokens a visual editor created for one block (`widget:12`,
 * `block:site_banner`): they are shown in the token library as belonging to that block, and they
 * are deleted with the element that wrote them. Every token that existed before is shared (null).
 */
class AddVisualBuilderColumns extends BaseMigration
{
    private const BLOCK_TABLES = ['cms_widgets', 'cms_theme_blocks'];

    public function up(): void
    {
        foreach (self::BLOCK_TABLES as $name) {
            $table = $this->table($name);
            if (!$table->hasColumn('builder')) {
                $table->addColumn('builder', 'string', [
                    'limit'   => 50,
                    'default' => null,
                    'null'    => true,
                    'comment' => 'The builder that generates this HTML; null when it is edited as HTML',
                ]);
            }
            if (!$table->hasColumn('config')) {
                $table->addColumn('config', 'text', [
                    'limit'   => 4294967295,
                    'default' => null,
                    'null'    => true,
                    'comment' => 'JSON: the elements and settings the builder renders',
                ]);
            }
            if (!$table->hasColumn('generated_hash')) {
                $table->addColumn('generated_hash', 'char', [
                    'limit'   => 40,
                    'default' => null,
                    'null'    => true,
                    'comment' => 'sha1 of the HTML the builder last wrote',
                ]);
            }
            $table->update();
        }

        $tokens = $this->table('cms_tokens');
        if (!$tokens->hasColumn('owner')) {
            $tokens->addColumn('owner', 'string', [
                'limit'   => 64,
                'default' => null,
                'null'    => true,
                'after'   => 'description',
                'comment' => 'The block whose visual editor wrote this token (widget:12, block:site_footer); null = shared',
            ]);
        }
        if (!$tokens->hasIndexByName('cms_tokens_owner')) {
            $tokens->addIndex(['owner'], ['name' => 'cms_tokens_owner']);
        }
        $tokens->update();
    }

    public function down(): void
    {
        $tokens = $this->table('cms_tokens');
        if ($tokens->hasIndexByName('cms_tokens_owner')) {
            $tokens->removeIndexByName('cms_tokens_owner');
        }
        if ($tokens->hasColumn('owner')) {
            $tokens->removeColumn('owner');
        }
        $tokens->update();

        foreach (self::BLOCK_TABLES as $name) {
            $table = $this->table($name);
            foreach (['builder', 'config', 'generated_hash'] as $column) {
                if ($table->hasColumn($column)) {
                    $table->removeColumn($column);
                }
            }
            $table->update();
        }
    }
}
