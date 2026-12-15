<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\Ai\AiClient;
use App\Service\Email\CampaignCheck;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\I18n\Date;

/**
 * Read sent group emails for club events the calendar does not have (Docs/ai-assistance.md, 5.4).
 *
 *   bin/cake campaign_event_scan                 # the last 30 days, at most 20 emails
 *   bin/cake campaign_event_scan --days 365 --limit 200
 *
 * Meant for cron, nightly, on a site with a model connected for reading documents; the admin's
 * *Read sent emails* button does the same a few at a time. An email is read once: what it
 * announced, or that it announced nothing, is recorded against its log, and an email already
 * linked to an event is skipped. What it finds waits on Admin › Email › Announced events, in the
 * season manager's events tab, and as a setup issue on every admin page. Nothing is created here.
 */
class CampaignEventScanCommand extends Command
{
    public static function defaultName(): string
    {
        return 'campaign_event_scan';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription('Read sent group emails for club events the calendar does not have.');
        $parser->addOption('days', ['help' => 'How far back to look (default 30).', 'default' => '30']);
        $parser->addOption('limit', ['help' => 'At most this many emails in one run (default 20).', 'default' => '20']);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $days = (int)$args->getOption('days');
        $limit = (int)$args->getOption('limit');
        if ($days < 1 || $limit < 1) {
            $io->error('--days and --limit are whole numbers from 1.');

            return self::CODE_ERROR;
        }
        if (!AiClient::fromSettings()->isEnabled('extraction')) {
            // Not an error: cron runs this on every install, most without a model.
            $io->out('No model is connected for reading documents; nothing to do.');

            return self::CODE_SUCCESS;
        }
        $result = (new CampaignCheck())->scan(Date::today()->subDays($days), $limit);
        $io->out(sprintf(
            'Read %d sent email(s); %d club event(s) or extra practice(s) found; %d failed; %d left for the next run.',
            $result['read'],
            $result['found'],
            $result['failed'],
            $result['left'],
        ));
        $waiting = (new CampaignCheck())->countOutstanding();
        if ($waiting > 0) {
            $io->out(sprintf(
                '%d announced club event(s) or extra practice(s) wait for a decision '
                . '(Admin › Email › Announced events).',
                $waiting,
            ));
        }

        return $result['failed'] > 0 && $result['read'] === 0 ? self::CODE_ERROR : self::CODE_SUCCESS;
    }
}
