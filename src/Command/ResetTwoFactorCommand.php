<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Clear a user's two-factor secret from the command line (audit finding F10).
 *
 * The last-resort recovery: a superuser who has lost their authenticator and has no one above
 * them to reset it needs a way back in that does not itself require signing in. Anyone with shell
 * access on the server already has the keys to the kingdom, so this grants nothing new -- it just
 * removes the second factor so the account can enrol again at the next sign-in.
 *
 *   bin/cake reset_two_factor <username-or-email>
 */
class ResetTwoFactorCommand extends Command
{
    use LocatorAwareTrait;

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Clear a user\'s two-factor authentication secret so they can enrol again.')
            ->addArgument('user', [
                'help' => 'The username or email address of the account to reset.',
                'required' => true,
            ]);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $reference = (string)$args->getArgument('user');
        $users = $this->fetchTable('Users');
        $user = $users->find()
            ->select(['id', 'username', 'email', 'secret', 'secret_verified'])
            ->where(['OR' => ['username' => $reference, 'email' => $reference]])
            ->first();

        if ($user === null) {
            $io->error(sprintf('No account found for "%s".', $reference));

            return static::CODE_ERROR;
        }

        if (empty($user->get('secret_verified')) && empty($user->get('secret'))) {
            $io->info(sprintf('%s has no two-factor set up; nothing to reset.', $user->get('username')));

            return static::CODE_SUCCESS;
        }

        // An update query, not a save: there is no user to validate, only two columns to clear.
        // Change History would hold nothing of it either way -- it records nothing from the command
        // line (AuditTrail::recording()), and never a `secret` -- so the log line below is the
        // only trace that this account lost its second factor.
        $users->updateQuery()
            ->set(['secret' => null, 'secret_verified' => false])
            ->where(['id' => $user->get('id')])
            ->execute();
        Log::info(sprintf(
            '[reset_two_factor] Two-factor authentication reset from the command line for %s (%s, %s).',
            $user->get('username'),
            $user->get('email'),
            $user->get('id'),
        ));

        $io->success(sprintf(
            'Two-factor authentication reset for %s (%s). They will enrol again at the next sign-in.',
            $user->get('username'),
            $user->get('email'),
        ));

        return static::CODE_SUCCESS;
    }
}
