<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Http\ServerRequest;
use Cake\Utility\Security;

/**
 * A small calculation the visitor's browser does before a public form is accepted.
 *
 * The bots that get past the hidden field and {@see FormTimer} mostly read the form and post it without
 * running the page's scripts. The page asks for a number that, hashed after the puzzle, gives a hash
 * starting with zeros: a fraction of a second for webroot/js/browser-puzzle.js, nothing to see or
 * solve for a person, and one hash to check here. It does not stop a bot that drives a real browser,
 * but each sign-up then costs it the work again: a puzzle is good once.
 */
final class BrowserPuzzle
{
    public const PUZZLE_FIELD = 'form_puzzle';
    public const ANSWER_FIELD = 'form_answer';

    /** Zeros the hash starts with, in hexadecimal: each one more is sixteen times the work. */
    public const ZEROS = 4;

    private const MAX_AGE_SECONDS = 21600;

    /** Kept longer than a puzzle lasts. */
    private const CACHE_CONFIG = 'rate_limit';

    /** @param string $purpose Which form this is; part of what is signed. */
    public function __construct(private readonly string $purpose)
    {
    }

    /** The puzzle to plant in the form. */
    public function issue(): string
    {
        $question = time() . '-' . bin2hex(random_bytes(8));

        return $question . '.' . $this->sign($question);
    }

    /** Whether the form carries a puzzle of ours, solved, and not used before. Asking uses it up. */
    public function isSolved(ServerRequest $request): bool
    {
        $puzzle = $request->getData(self::PUZZLE_FIELD);
        $answer = $request->getData(self::ANSWER_FIELD);
        if (!is_string($puzzle) || !is_string($answer) || preg_match('/^\d{1,12}$/D', $answer) !== 1) {
            return false;
        }
        [$question, $signature] = explode('.', $puzzle, 2) + [1 => ''];
        if (!hash_equals($this->sign($question), $signature) || time() - (int)$question > self::MAX_AGE_SECONDS) {
            return false;
        }

        return self::isAnswer($question, $answer)
            && Cache::add('puzzle_' . hash('sha256', $question), true, self::CACHE_CONFIG);
    }

    /** What the browser works out. For the tests. */
    public static function solve(string $puzzle): string
    {
        $question = explode('.', $puzzle, 2)[0];
        $answer = 0;
        while (!self::isAnswer($question, (string)$answer)) {
            $answer++;
        }

        return (string)$answer;
    }

    private static function isAnswer(string $question, string $answer): bool
    {
        return str_starts_with(hash('sha256', $question . ':' . $answer), str_repeat('0', self::ZEROS));
    }

    private function sign(string $question): string
    {
        return hash_hmac('sha256', $this->purpose . ':puzzle:' . $question, (string)Security::getSalt());
    }
}
