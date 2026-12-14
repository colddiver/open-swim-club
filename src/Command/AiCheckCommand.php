<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\Ai\AiClient;
use App\Service\Ai\AiRequest;
use App\Service\Ai\AiSettings;
use App\Service\Ai\AiUnavailableException;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Send a one-line request to each task category that is on, and say what answered.
 *
 *     bin/cake ai_check
 *
 * It spends a few tokens per category, so it is not part of bin/check. Each call is in the run log.
 */
class AiCheckCommand extends Command
{
    public static function getDescription(): string
    {
        return 'Send a one-line request to each AI task category that is on, and report what answered.';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription(self::getDescription());
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $settings = AiSettings::load();
        $client = new AiClient($settings);
        $failed = false;
        foreach (AiSettings::CATEGORIES as $category) {
            if (!$client->isEnabled($category)) {
                $io->out(sprintf('%-12s off', $category));
                continue;
            }
            $connection = $settings->connection((int)$settings->category($category)['connection']);
            try {
                $response = $client->run(new AiRequest('ai_check', $category, 'Reply with the single word: ready'));
                $io->success(sprintf(
                    '%-12s %s on connection %d (%s): %s',
                    $category,
                    $response->model,
                    $connection?->number,
                    $connection?->type,
                    trim(mb_substr($response->text, 0, 40)),
                ));
            } catch (AiUnavailableException $e) {
                $failed = true;
                $io->error(sprintf(
                    '%-12s connection %d (%s): %s',
                    $category,
                    $connection?->number,
                    $connection?->type,
                    AiClient::describe($e->getPrevious() ?? $e),
                ));
            }
        }

        return $failed ? static::CODE_ERROR : static::CODE_SUCCESS;
    }
}
