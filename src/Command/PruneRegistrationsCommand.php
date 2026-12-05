<?php
declare(strict_types=1);

namespace App\Command;

use App\Model\Entity\User;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Delete the self-registrations that never confirmed their address.
 *
 *   bin/cake prune_registrations             # list what would go, delete nothing
 *   bin/cake prune_registrations --delete    # and delete it
 *   bin/cake prune_registrations --days=60   # keep them longer than the default 30
 *
 * Self-registration draws bots. In October 2026 one arrived every two or three days, and each left
 * an account that can never sign in. The admin cards stop naming them after a month; this takes
 * them out of the database. What qualifies is {@see \App\Model\Table\UsersTable::findNeverConfirmed()},
 * which is careful to leave a deactivated member alone.
 *
 * Accounts that confirmed and then stalled on the profile form are not touched. A real member can
 * be one of those, and deciding is a person's job (the help topic *Sign-ups, bots and the
 * reminder buttons*).
 *
 * Dry run by default, because a command that deletes accounts should have to be asked twice.
 * Deletes through the ORM so the photo clean-up and the rest of the delete path run. Change
 * History records nothing from the command line, so each deletion is logged here instead.
 */
class PruneRegistrationsCommand extends Command
{
    use LocatorAwareTrait;

    public static function defaultName(): string
    {
        return 'prune_registrations';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Delete self-registrations that never confirmed their email address.')
            ->addOption('days', [
                'help' => 'How many days an unconfirmed account is kept.',
                'default' => '30',
            ])
            ->addOption('delete', [
                'boolean' => true,
                'help' => 'Delete them. Without it, only list them.',
            ]);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $days = (int)$args->getOption('days');
        if ($days < 7) {
            // A confirmation link lasts a week. Anything shorter could delete an account whose
            // link is still sitting unread in somebody's inbox.
            $io->error('--days must be at least 7: a confirmation link is good for a week.');

            return static::CODE_ERROR;
        }

        $users = $this->fetchTable('Users');
        $found = $users->find('neverConfirmed', olderThanDays: $days)->all()->toList();

        if (!$found) {
            $io->out(sprintf('No unconfirmed registrations older than %d days.', $days));

            return static::CODE_SUCCESS;
        }

        $delete = (bool)$args->getOption('delete');
        $deleted = 0;
        foreach ($found as $user) {
            assert($user instanceof User);
            $line = sprintf(
                '%s  %s <%s>',
                $user->created?->format('Y-m-d'),
                $user->username,
                $user->email,
            );
            if (!$delete) {
                $io->out($line);
                continue;
            }
            if ($users->delete($user)) {
                $deleted++;
                $io->out('deleted  ' . $line);
                Log::info(sprintf(
                    '[prune_registrations] Deleted unconfirmed registration %s (%s, %s), created %s.',
                    $user->username,
                    $user->email,
                    $user->id,
                    $user->created?->format('Y-m-d'),
                ));
            } else {
                $io->warning('could not delete  ' . $line);
            }
        }

        if (!$delete) {
            $io->info(sprintf('%d would be deleted. Run again with --delete to delete them.', count($found)));
        } else {
            $io->success(sprintf('Deleted %d of %d.', $deleted, count($found)));
        }

        return $deleted === count($found) || !$delete ? static::CODE_SUCCESS : static::CODE_ERROR;
    }
}
