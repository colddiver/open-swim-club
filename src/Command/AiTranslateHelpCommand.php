<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Task\TranslateHelpTopic;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Draft a help topic in another language from its English file (Docs/ai-assistance.md, 4.4).
 *
 *   bin/cake ai_translate_help translating-with-ai           # writes fr.md
 *   bin/cake ai_translate_help season-finances --force       # replaces an existing fr.md
 *
 * A developer tool, run on a machine whose database has a model connected for translation. The
 * draft goes into the working tree to be read in a diff before it is committed; nothing marks it
 * as a draft afterwards, so the reading is the review. An existing translation is never replaced
 * without `--force`: it is somebody's reviewed wording.
 */
class AiTranslateHelpCommand extends Command
{
    public static function defaultName(): string
    {
        return 'ai_translate_help';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription('Draft a help topic in another language from its English file, for review.');
        $parser->addArgument('topic', ['help' => 'The topic slug, as in resources/help/<topic>/.', 'required' => true]);
        $parser->addOption('locale', ['help' => 'Language to draft (default: fr).', 'default' => 'fr']);
        $parser->addOption('force', ['help' => 'Replace an existing translation.', 'boolean' => true]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $topic = (string)$args->getArgument('topic');
        $locale = (string)$args->getOption('locale');
        if (!preg_match('/^[a-z0-9-]+$/', $topic) || !preg_match('/^[a-z]{2}(?:_[A-Z]{2})?$/', $locale)) {
            $io->error('A topic is a slug (letters, digits, dashes) and a locale a code such as fr.');

            return self::CODE_ERROR;
        }
        $dir = ROOT . DS . 'resources' . DS . 'help' . DS . $topic . DS;
        $source = $dir . 'en.md';
        $target = $dir . $locale . '.md';
        if (!is_file($source)) {
            $io->error("No such topic: {$source} does not exist.");

            return self::CODE_ERROR;
        }
        if ($locale === 'en') {
            $io->error('The English file is the source; choose another language.');

            return self::CODE_ERROR;
        }
        if (is_file($target) && $args->getOption('force') !== true) {
            $io->error("{$target} exists: it is somebody's reviewed translation. Pass --force to replace it.");

            return self::CODE_ERROR;
        }
        $client = AiClient::fromSettings();
        if (!$client->isEnabled('translation')) {
            $io->error('No model is connected for translation in this database (Admin → Site → AI assistance).');

            return self::CODE_ERROR;
        }

        $task = new TranslateHelpTopic($client, $this->fetchTable('AiGlossaryTerms'));
        try {
            $draft = $task->translate((string)file_get_contents($source), 'en', $locale, $topic);
        } catch (AiRefusedException $e) {
            $io->error('The draft was refused: ' . $e->getMessage() . '. Nothing was written; try again.');

            return self::CODE_ERROR;
        } catch (AiUnavailableException $e) {
            $io->error('The model did not answer: ' . $e->getMessage());

            return self::CODE_ERROR;
        }
        file_put_contents($target, $draft);
        $io->success("Drafted {$target}.");
        $io->out('Read it in the diff before committing: names of screens and buttons especially, and the');
        $io->out('figures, which are drawn in English. Then run bin/cake audit_help.');

        return self::CODE_SUCCESS;
    }
}
