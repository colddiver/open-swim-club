<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\StripeFeeReconciliationService;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Fills in Stripe's cut on payments that were recorded without it.
 *
 * The fee is not part of a charge: it lives on the balance transaction the
 * charge settles into. Only the webhook ever made that second call, and the
 * membership and meet flows never reached the webhook -- they wrote their own
 * already-succeeded row and the handler returned early. So every payment those
 * flows took carries a fee of zero, which reads as "this payment cost the club
 * nothing" rather than "nobody asked".
 *
 * This asks, once, for every Stripe payment whose fee is unknown or a suspicious
 * zero. It is read-only against Stripe and re-runnable.
 *
 *   bin/cake backfill_stripe_fees --dry-run   # report what would change
 *   bin/cake backfill_stripe_fees             # write the fees
 *
 * A payment Stripe cannot account for is left with a NULL fee -- unknown, and
 * visibly so -- rather than being stamped with a zero that would quietly
 * understate what the club paid to be paid.
 */
class BackfillStripeFeesCommand extends Command
{
    use LocatorAwareTrait;

    public static function defaultName(): string
    {
        return 'backfill_stripe_fees';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Ask Stripe for the fee on payments recorded without one.')
            ->addOption('dry-run', ['boolean' => true, 'help' => 'Report what would change, write nothing.'])
            ->addOption('all', [
                'boolean' => true,
                'help' => 'Re-check every Stripe payment, not just the ones missing a fee.',
            ])
            ->addOption('limit', [
                'help' => 'How many payments to check in this run.',
                'default' => (string)StripeFeeReconciliationService::DEFAULT_LIMIT,
            ])
            ->addOption('after', ['help' => 'Go on from this payment, the last one the run before looked at.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $dryRun = (bool)$args->getOption('dry-run');

        // The work itself lives in a service, so the admin screens can start the same sweep.
        $result = (new StripeFeeReconciliationService())->run(
            $dryRun,
            (bool)$args->getOption('all'),
            (int)$args->getOption('limit'),
            (string)$args->getOption('after') ?: null,
        );

        if ($result['error'] !== null) {
            $io->error($result['error']);

            return static::CODE_ERROR;
        }

        if ($result['checked'] === 0) {
            $io->success('Every Stripe payment already carries a fee.');

            return static::CODE_SUCCESS;
        }

        $io->out(sprintf('%d Stripe payment(s) checked%s.', $result['checked'], $dryRun ? ' (dry run)' : ''));
        $io->out('');

        foreach ($result['rows'] as $row) {
            if ($row['outcome'] === 'unknown' || $row['outcome'] === 'cleared') {
                $io->out(sprintf(
                    '  <warning>?</warning> %s  %s — Stripe could not account for this one%s',
                    $row['id'],
                    $row['reference'],
                    $row['outcome'] === 'cleared' ? ' (a false zero was cleared)' : '',
                ));

                continue;
            }

            $io->out(sprintf(
                '  <success>✔</success> %s  %s — gross %.2f, fee %.2f',
                $row['id'],
                $row['reference'],
                $row['amount'],
                $row['after'],
            ));
        }

        $io->out('');
        $io->out(sprintf(
            '%d costed (%.2f in fees), %d left unknown.',
            $result['costed'],
            $result['total'],
            $result['unknown'],
        ));

        if ($result['next'] !== null) {
            $io->info(sprintf(
                '%d more to go — run it again with --after=%s to continue.',
                $result['remaining'] - $result['checked'],
                $result['next'],
            ));
        }

        if ($dryRun) {
            $io->info('Dry run — nothing was written.');
        }

        return static::CODE_SUCCESS;
    }
}
