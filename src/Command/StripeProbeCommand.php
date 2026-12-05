<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\PaymentProblems;
use App\Service\StripeHealth;
use App\Service\StripeProbe;
use App\Service\StripeService;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Throwable;

/**
 * Make a test-mode payment and refund it, and file a report if any step fails. See StripeProbe.
 *
 * Started by supervisord when the container starts (`docker/supervisord.conf`), with
 * `--wait-for` pointed at the site, so it runs only once nginx, php-fpm and the database are all
 * answering: a probe that fails because the site is still booting is a false alarm. Without a test
 * key saved it does nothing, so a container that has none starts exactly as before.
 *
 * While it is at it, it asks whether webhook events have stopped arriving (StripeHealth's
 * silence rule), which a deploy is a likely moment to break.
 */
class StripeProbeCommand extends Command
{
    /** How long to wait between attempts to reach the site. */
    private const WAIT_INTERVAL = 3;

    public static function defaultName(): string
    {
        return 'stripe_probe';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Make a Stripe test-mode payment, refund it, and report any step that fails.')
            ->addOption('wait-for', [
                'help' => 'A URL to wait for first; the probe starts once it answers without a server error.',
            ])
            ->addOption('wait-timeout', [
                'help' => 'Seconds to wait for --wait-for before giving up without probing.',
                'default' => '180',
            ]);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $url = (string)$args->getOption('wait-for');
        if ($url !== '' && !$this->waitFor($url, (int)$args->getOption('wait-timeout'), $io)) {
            // Somebody else's alarm: a site that never came up is not a payment problem.
            $io->err(sprintf('The site at %s did not answer in time; no test payment was made.', $url));

            return static::CODE_ERROR;
        }

        $result = (new StripeProbe())->run();

        $code = static::CODE_SUCCESS;
        if ($result['status'] === 'skipped') {
            $io->out('No Stripe test key is saved; nothing to probe.');
        } elseif ($result['status'] === 'passed') {
            $io->success(sprintf(
                'Stripe test payment passed (%s): %s.',
                StripeService::API_VERSION,
                implode(', ', array_map(fn(array $s): string => $s['name'] . ' ' . $s['ms'] . 'ms', $result['steps'])),
            ));
        } else {
            $io->error(sprintf(
                'Stripe test payment failed at "%s": %s',
                $result['failedStep'],
                $result['error']['message'] ?? $result['reason'] ?? 'unknown',
            ));
            PaymentProblems::probeFailed($result);
            $code = static::CODE_ERROR;
        }

        $this->checkWebhookSilence($io);

        return $code;
    }

    /**
     * Wait until the URL answers with anything but a server error. A redirect counts: the site
     * sends one to its canonical host, and getting it means php-fpm ran the application.
     */
    private function waitFor(string $url, int $timeout, ConsoleIo $io): bool
    {
        $deadline = time() + max(0, $timeout);
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => 10,
        ]]);

        do {
            // A refused connection is a PHP warning; here it only means "not up yet".
            set_error_handler(fn(): bool => true);
            try {
                $headers = get_headers($url, false, $context);
            } finally {
                restore_error_handler();
            }
            if (is_array($headers) && preg_match('#^HTTP/\S+\s+(\d{3})#', (string)($headers[0] ?? ''), $m)) {
                if ((int)$m[1] < 500) {
                    return true;
                }
            }
            if (time() + self::WAIT_INTERVAL > $deadline) {
                return false;
            }
            $io->verbose(sprintf('Waiting for %s…', $url));
            sleep(self::WAIT_INTERVAL);
        } while (true);
    }

    private function checkWebhookSilence(ConsoleIo $io): void
    {
        if (!(new StripeService())->isConfigured()) {
            return;
        }

        try {
            $delivery = StripeHealth::delivery();
            $silence = StripeHealth::webhookSilence($delivery['lastVerifiedAt']);
        } catch (Throwable $e) {
            $io->warning('Could not check the webhook deliveries: ' . $e->getMessage());

            return;
        }

        if ($silence !== null) {
            $io->warning(sprintf(
                '%d Stripe payment(s) recorded with no webhook event verified since.',
                $silence['payments'],
            ));
            PaymentProblems::webhookSilent($silence['payments'], $delivery['lastVerifiedAt']);
        }
    }
}
