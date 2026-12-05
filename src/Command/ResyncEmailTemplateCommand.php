<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Resync an existing email_templates row's subject + default_body (en/fr) and
 * shell from the seed data file. Use after editing a template in the seed.
 *
 *   bin/cake resync_email_template user_welcome
 */
class ResyncEmailTemplateCommand extends Command
{
    use LocatorAwareTrait;

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->addArgument('slug', ['help' => 'Template slug to resync', 'required' => true]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $slug = (string)$args->getArgument('slug');
        $rows = require CONFIG . 'Seeds/data/email_templates_seed.php';

        $row = null;
        foreach ($rows as $r) {
            if (($r['slug'] ?? '') === $slug) {
                $row = $r;
                break;
            }
        }
        if ($row === null) {
            $io->error("Seed row '{$slug}' not found.");

            return self::CODE_ERROR;
        }

        $templates = $this->fetchTable('EmailTemplates');
        $tpl = $templates->find('translations')->where(['slug' => $slug])->first();
        if ($tpl === null) {
            $io->error("Template '{$slug}' not installed.");

            return self::CODE_ERROR;
        }

        $tpl = $templates->patchEntity($tpl, [
            'name'        => $row['name'],
            'description' => $row['description'] ?? null,
            'body_html'   => $row['body_html'],
            '_translations' => [
                'en' => ['subject' => $row['en_subject'] ?? '', 'default_body' => $row['en_default_body'] ?? ''],
                'fr' => ['subject' => $row['fr_subject'] ?? '', 'default_body' => $row['fr_default_body'] ?? ''],
            ],
        ], ['accessibleFields' => ['*' => true], 'validate' => false]);

        if ($templates->save($tpl, ['checkRules' => false])) {
            $io->success("Resynced template '{$slug}' (id={$tpl->id}) from seed.");

            return self::CODE_SUCCESS;
        }
        $io->error('Save failed: ' . json_encode($tpl->getErrors()));

        return self::CODE_ERROR;
    }
}
