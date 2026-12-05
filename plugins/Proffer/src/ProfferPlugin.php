<?php
declare(strict_types=1);

namespace Proffer;

use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Proffer\Command\ProfferCleanupCommand;
use Proffer\Command\ProfferGenerateCommand;

/**
 * Plugin for Proffer: a behaviour, a database type and two commands.
 *
 * It serves nothing over HTTP. The skeleton's routes() connected a `/proffer` scope with fallbacks
 * and no controllers behind it, an address space that could only ever answer "missing controller";
 * it is gone, along with the other empty hooks.
 */
class ProfferPlugin extends BasePlugin
{
    protected bool $routesEnabled = false;

    protected bool $middlewareEnabled = false;

    protected bool $servicesEnabled = false;

    /**
     * @param \Cake\Console\CommandCollection $commands The command collection to update.
     * @return \Cake\Console\CommandCollection
     */
    public function console(CommandCollection $commands): CommandCollection
    {
        $commands->add('proffer generate', ProfferGenerateCommand::class);
        $commands->add('proffer cleanup', ProfferCleanupCommand::class);

        return $commands;
    }
}
