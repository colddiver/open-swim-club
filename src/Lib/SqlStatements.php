<?php
declare(strict_types=1);

namespace App\Lib;

use Generator;

/**
 * The statements of an SQL script, one at a time, read from a stream: a whole database does not fit
 * in memory more than once.
 */
final class SqlStatements
{
    /**
     * Where a long list of rows is divided. The server refuses a statement over `max_allowed_packet`,
     * 16 MB unless somebody raised it, and a backup used to hold each table in one INSERT.
     */
    private const LONG = 4 * 1024 * 1024;

    /** The start of an INSERT as DatabaseDumpService writes it, with its rows on the lines that follow. */
    private const INSERT = '/^\s*INSERT INTO `[^`]+` \([^()]*\) VALUES$/';

    /**
     * Whole-line `--` comments are left out, so that an apostrophe in one opens no string. A
     * semicolon, or a line that looks like a comment, inside a string is part of it.
     *
     * @param resource $stream
     * @return \Generator<int, string>
     */
    public static function from($stream): Generator
    {
        $statement = '';
        $quote = null; // the character that ends the string we are in
        $depth = 0; // of brackets
        $insert = null; // the start of the INSERT we are in, to repeat for the rows after a division

        while (($line = fgets($stream)) !== false) {
            if ($quote === null && str_starts_with(ltrim($line), '--')) {
                continue;
            }
            $length = strlen($line);
            $start = 0;
            $i = 0;
            while ($i < $length) {
                if ($quote !== null) {
                    // A backslash takes the character after it, whatever that is: in 'Smith\\' the
                    // second is the one taken, and the quote still ends the string.
                    $i += strcspn($line, $quote === '`' ? '`' : $quote . '\\', $i);
                    if ($i >= $length) {
                        break;
                    }
                    if ($line[$i] === '\\') {
                        $i += 2;
                    } else {
                        $quote = null;
                        $i++;
                    }
                    continue;
                }
                $i += strcspn($line, '\'"`;()', $i);
                if ($i >= $length) {
                    break;
                }
                $char = $line[$i++];
                if ($char === '(') {
                    $depth++;
                } elseif ($char === ')') {
                    $depth--;
                } elseif ($char === ';') {
                    $statement = trim($statement . substr($line, $start, $i - 1 - $start));
                    if ($statement !== '') {
                        yield $statement;
                    }
                    $start = $i;
                    $statement = '';
                    $insert = null;
                    $depth = 0;
                } else {
                    $quote = $char;
                }
            }
            $statement .= substr($line, $start);

            if ($quote !== null || $depth !== 0) {
                continue;
            }
            if ($insert === null) {
                // Only the start of a statement is short enough to be worth looking at.
                if (strlen($statement) < 65536 && preg_match(self::INSERT, rtrim($statement))) {
                    $insert = trim($statement);
                }
            } elseif (strlen($statement) > self::LONG && str_ends_with(rtrim($line), '),')) {
                yield rtrim(rtrim($statement), ',');
                $statement = $insert . "\n";
            }
        }

        $statement = trim($statement);
        if ($statement !== '') {
            yield $statement;
        }
    }
}
