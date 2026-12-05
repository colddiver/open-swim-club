<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\Cms\StyleTokens;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\ORM\TableRegistry;

/**
 * Deploys custom.css from the site_styles DB record to webroot/css/custom.css.
 * Run automatically by the container entrypoint and available as:
 *   bin/cake deploy_styles
 */
class DeployStylesCommand extends Command
{
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $table = TableRegistry::getTableLocator()->get('SiteStyles');
        $siteStyle = $table->find()->where(['style_key' => 'custom'])->first();

        if (!$siteStyle) {
            $io->warning('No custom styles found in database — skipping.');
            return self::CODE_SUCCESS;
        }

        $resolved = (new StyleTokens())->resolve($siteStyle->css_content);
        $cssFile  = WWW_ROOT . 'css' . DS . 'custom.css';

        if (file_put_contents($cssFile, $resolved) === false) {
            $io->error("Could not write {$cssFile} — check permissions on webroot/css/.");
            return self::CODE_ERROR;
        }

        $siteStyle->deployed_hash = hash('sha256', $resolved);
        $table->save($siteStyle);

        $io->success("custom.css deployed to {$cssFile}");
        return self::CODE_SUCCESS;
    }
}
