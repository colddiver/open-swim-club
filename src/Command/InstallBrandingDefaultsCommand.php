<?php
declare(strict_types=1);

namespace App\Command;

use App\Model\Entity\CmsMediaItem;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Installs the default "Open Swim Club" branding (logo + favicon) as CMS media
 * items, so a fresh install has a logo in the site banner and a favicon out of
 * the box (the theme_blocks/site_styles seeds already reference {{img.logo}} /
 * {{img.favicon}}, but nothing shipped the items to satisfy them).
 *
 * Idempotent — each item is created only if a media item with that name does not
 * already exist. `--reset` repoints existing items back to the shipped /img
 * defaults (powers the "Reset to default" button in Admin → Branding).
 *
 *   bin/cake install_branding_defaults          # create missing logo/favicon items
 *   bin/cake install_branding_defaults --reset  # also repoint existing ones to /img defaults
 */
class InstallBrandingDefaultsCommand extends Command
{
    use LocatorAwareTrait;

    /** Media items to ensure. name = token key ({{img.<name>}}); path = shipped default under webroot/img. */
    public const DEFAULTS = [
        ['name' => 'logo',    'file' => 'logo.svg',    'path' => '/img/logo.svg',    'mime' => 'image/svg+xml'],
        ['name' => 'favicon', 'file' => 'favicon.svg', 'path' => '/img/favicon.svg', 'mime' => 'image/svg+xml'],
    ];

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription('Install default OSC branding (logo + favicon) media items. Idempotent.');
        $parser->addOption('reset', [
            'help'    => 'Repoint existing logo/favicon items back to the shipped /img defaults.',
            'boolean' => true,
        ]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $locales = (array)Configure::read('App.configuredLocales', ['en']) ?: ['en'];
        $result  = $this->install((bool)$args->getOption('reset'), $locales, fn(string $m) => $io->out($m));

        if ($result === null) {
            $io->warning('cms_media_item_types not seeded yet — skipping branding install (runs again after setup).');

            return static::CODE_SUCCESS;
        }

        $io->out(sprintf(
            'Branding defaults: %d created, %d reset, %d skipped.',
            $result['created'],
            $result['reset'],
            $result['skipped']
        ));

        return static::CODE_SUCCESS;
    }

    /**
     * Ensure the default branding media items exist. Callable from the setup
     * wizard without a console.
     *
     * @param bool $reset Repoint existing items to the shipped defaults.
     * @param array<string> $locales Locales to write the name/description translation for.
     * @param callable|null $log Optional per-line logger.
     * @return array{created:int,reset:int,skipped:int}|null Null when reference data is not seeded yet.
     */
    public function install(bool $reset, array $locales, ?callable $log = null): ?array
    {
        $log ??= fn(string $m) => null;
        $table = $this->fetchTable('CmsMediaItems');

        // Image media type (id 1). Bail gracefully if reference data isn't seeded yet
        // (e.g. the container's first boot, before the /setup wizard runs the seeders).
        if (!$this->fetchTable('CmsMediaItemTypes')->exists(['CmsMediaItemTypes.id' => 1])) {
            return null;
        }
        if (empty($locales)) {
            $locales = ['en'];
        }

        // Index existing media items by their (translated) name.
        $byName = [];
        foreach ($table->find('translations')->all() as $item) {
            if ($item->name !== null && $item->name !== '') {
                $byName[$item->name] = $item;
            }
        }

        $counts = ['created' => 0, 'reset' => 0, 'skipped' => 0];
        foreach (self::DEFAULTS as $def) {
            $existing = $byName[$def['name']] ?? null;

            if ($existing) {
                if (!$reset) {
                    $log("skip   {$def['name']} (already exists)");
                    $counts['skipped']++;
                    continue;
                }
                $existing->file_name = $def['file'];
                $existing->file_path = $def['path'];
                $existing->mime_type = $def['mime'];
                $existing->file_size = $this->_shippedFileSize($def['file']);
                $table->save($existing);
                $log("reset  {$def['name']} -> {$def['path']}");
                $counts['reset']++;
                continue;
            }

            $translations = [];
            foreach ($locales as $loc) {
                $translations[$loc] = ['name' => $def['name'], 'description' => 'Open Swim Club default ' . $def['name']];
            }
            $item = $table->newEntity([
                '_translations'          => $translations,
                'cms_media_item_type_id' => 1,
                'file_name'              => $def['file'],
                'file_path'              => $def['path'],
                'mime_type'              => $def['mime'],
                'file_size'              => $this->_shippedFileSize($def['file']),
            ], ['accessibleFields' => CmsMediaItem::FILE_FIELDS]);
            if ($table->save($item)) {
                $log("create {$def['name']} -> {$def['path']}");
                $counts['created']++;
            } else {
                $log("ERROR  {$def['name']}: " . json_encode($item->getErrors()));
            }
        }

        return $counts;
    }

    private function _shippedFileSize(string $file): int
    {
        $path = WWW_ROOT . 'img' . DS . $file;

        return is_file($path) ? (int)filesize($path) : 0;
    }
}
