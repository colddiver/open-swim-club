<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;

/**
 * bin/cake seed [--locales en,fr]
 *
 * Thin wrapper around CakePHP's native seed runner — useful for dev resets and CI.
 * Publishes the chosen locales to Configure, then runs all config/Seeds.
 */
class SeedCommand extends Command
{
    public static function defaultName(): string
    {
        return 'seed';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser
            ->setDescription('Seed the database with default reference data.')
            ->addOption('locales', [
                'short'   => 'l',
                'help'    => 'Comma-separated list of locale codes to seed translations for.',
                'default' => null,
            ]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $localeArg = $args->getOption('locales');
        if ($localeArg) {
            $locales = array_filter(array_map('trim', explode(',', (string)$localeArg)));
        } else {
            // Fall back to configured locales from site_settings if available
            try {
                $setting = \Cake\ORM\TableRegistry::getTableLocator()
                    ->get('SiteSettings')
                    ->find()->where(['setting_key' => 'locales'])->first();
                $locales = $setting ? json_decode($setting->setting_value, true) : null;
            } catch (\Throwable) {
                $locales = null;
            }
            $locales = $locales ?? Configure::read('App.configuredLocales', ['en']);
        }

        $io->out("Seeding with locales: " . implode(', ', $locales));

        // Publish locales so AppSeed-based seeds translate for exactly these.
        Configure::write('App.configuredLocales', $locales);

        try {
            (new \Migrations\Migrations())->seed();
            $io->success('Database seeded successfully.');
            return self::CODE_SUCCESS;
        } catch (\Throwable $e) {
            $io->error('Seeding failed: ' . $e->getMessage());
            return self::CODE_ERROR;
        }
    }
}
