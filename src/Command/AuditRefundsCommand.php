<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\RefundAuditService;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Does the payment provider agree with the books about what has been refunded?
 *
 * Answers the question nobody could answer when a $730 membership turned out to have been refunded
 * at the provider months after the fact: is that the only one?
 *
 *   bin/cake audit_refunds              # the 500 newest Stripe payments
 *   bin/cake audit_refunds --limit 50   # just the recent ones
 *
 * Reports only. Correcting a payment is a decision, and the payment's own page has the control for
 * it.
 */
class AuditRefundsCommand extends Command
{
    public static function defaultName(): string
    {
        return 'audit_refunds';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Compare refunds held by the payment provider against the ones on the books.')
            ->addOption('limit', ['help' => 'How many payments to examine.', 'default' => '500']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $result = (new RefundAuditService())->run((int)$args->getOption('limit'));

        if ($result['error'] !== null) {
            $io->error($result['error']);

            return static::CODE_ERROR;
        }

        $io->out(sprintf('%d payment(s) checked against the provider.', $result['checked']));
        if ($result['unreachable'] > 0) {
            $io->warning(sprintf(
                '%d could not be asked about — this site may be pointed at a different provider account.',
                $result['unreachable'],
            ));
        }
        $io->out('');

        if ($result['checked'] === 0) {
            // Saying they agree would be a claim about payments nobody managed to look at.
            $io->warning('Nothing could be checked, so nothing is known either way.');

            return static::CODE_SUCCESS;
        }

        if (empty($result['findings'])) {
            $io->success(sprintf('The provider and the books agree on all %d.', $result['checked']));

            return static::CODE_SUCCESS;
        }

        foreach ($result['findings'] as $f) {
            if ($f['kind'] === 'missing_here') {
                $io->out(sprintf(
                    '  <error>!</error> %s  %s — provider refunded %.2f, books have %.2f. '
                        . '<error>%.2f is missing from the books.</error>',
                    $f['payment'],
                    $f['reference'],
                    $f['atProvider'],
                    $f['onBooks'],
                    $f['difference'],
                ));
                $io->out(sprintf('      %s, payment of %.2f', $f['user'], $f['amount']));

                continue;
            }

            $io->out(sprintf(
                '  <warning>?</warning> %s  %s — books have %.2f refunded, provider has %.2f. '
                    . 'Recorded here but not issued there, or returned by hand.',
                $f['payment'],
                $f['reference'],
                $f['onBooks'],
                $f['atProvider'],
            ));
        }

        $io->out('');
        $missing = array_filter($result['findings'], fn(array $f): bool => $f['kind'] === 'missing_here');
        $io->out(sprintf(
            '%d disagreement(s); %d of them money the club has sent back without recording it.',
            count($result['findings']),
            count($missing),
        ));

        if ($missing) {
            $io->info('Use “Record a refund made elsewhere” on each of those payments to put the books right.');
        }

        // Not a failure exit: a disagreement is a finding to act on, not a broken command.
        return static::CODE_SUCCESS;
    }
}
