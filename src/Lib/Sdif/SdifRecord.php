<?php
declare(strict_types=1);

namespace App\Lib\Sdif;

use Cake\Chronos\ChronosDate;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * One 160-byte record of a Standard Data Interchange Format (SDIF v3) file -- an `.sd3`.
 *
 * SDIF is the fixed-width format swimming software has exchanged entries and results in since
 * 1998: every record is 160 characters plus CRLF, every field sits at a position the standard
 * names, and an empty field is spaces. The standard is USA Swimming's
 * (https://www.usms.org/admin/sdifv3f.txt); governing bodies' entry systems (Swimming Canada's
 * REMS among them) read it as an entry
 * formats. Positions here are 1-based, as the standard writes them, so a field can be checked
 * against the document by eye.
 *
 * The field types are the standard's:
 *
 * - **alpha** is left-justified and cut to length -- except that a value of digits only is
 *   right-justified, which is the standard's rule and how an id or an event number is written.
 * - **int** is right-justified.
 * - **date** is MMDDYYYY.
 * - **time** is `mm:ss.ss`, right-justified with blanks to the left of the first digit: `   31.25`,
 *   ` 1:05.30`.
 * - **name** is `Last, First` -- the standard's NAME type.
 *
 * Text is held as characters and encoded as Windows-1252 only when the file is written (see
 * Sd3File), so a French name keeps its accents and every field keeps its width.
 */
final class SdifRecord
{
    public const LENGTH = 160;

    /**
     * One character per position.
     *
     * @var list<string>
     */
    private array $chars;

    public function __construct(string $type)
    {
        if (strlen($type) !== 2) {
            throw new InvalidArgumentException('An SDIF record type is two characters: ' . $type);
        }
        $this->chars = array_fill(0, self::LENGTH, ' ');
        $this->put(1, 2, $type);
    }

    public function alpha(int $start, int $length, ?string $value): self
    {
        $value = self::clean((string)$value);
        $value = mb_substr($value, 0, $length);
        if ($value !== '' && ctype_digit($value)) {
            return $this->put($start, $length, str_pad($value, $length, ' ', STR_PAD_LEFT));
        }

        return $this->put($start, $length, $value);
    }

    /**
     * Left-justified whatever it holds, digits included: how Hy-Tek Team Manager writes a swimmer's
     * registration number, in a file Swimming Canada's entry system accepted (`128849116   `), where
     * the standard's rule for an all-digit alpha field would right-justify it.
     */
    public function left(int $start, int $length, ?string $value): self
    {
        return $this->put($start, $length, mb_substr(self::clean((string)$value), 0, $length));
    }

    public function int(int $start, int $length, ?int $value): self
    {
        if ($value === null) {
            return $this;
        }
        $text = (string)$value;
        if (strlen($text) > $length) {
            throw new InvalidArgumentException(sprintf('%d does not fit in %d digits at %d', $value, $length, $start));
        }

        return $this->put($start, $length, str_pad($text, $length, ' ', STR_PAD_LEFT));
    }

    /**
     * An event number, with the letter of its age group when it has one: the digits right-justified
     * in the first three characters and the letter, or a blank, in the fourth -- `  4 `, `  1A`,
     * `101U`. That is how Hy-Tek Team Manager and Team Unify write it, in files Swimming Canada's
     * entry system has accepted; the standard says only "event number", and a bare `   4` would
     * leave nowhere for the letter.
     */
    public function event(int $start, ?int $number, ?string $letter): self
    {
        if ($number === null) {
            return $this;
        }
        $digits = (string)$number;
        if (strlen($digits) > 3) {
            // Four digits fill the field, and leave no room for a letter.
            return $this->int($start, 4, $number);
        }
        $letter = strtoupper(trim((string)$letter));

        return $this->put($start, 4, str_pad($digits, 3, ' ', STR_PAD_LEFT) . ($letter !== '' ? $letter[0] : ' '));
    }

    /**
     * SDIF's six-character TEAM Code: two for the region (an American LSC), then the club's code.
     *
     * A code of four characters or fewer is the club's alone, written after a blank region: `  RAC`,
     * as Hy-Tek Team Manager wrote it in a file Swimming Canada's entry system accepted, where the
     * club is known by its code and nothing else. A longer one already carries a region and is
     * written as it is.
     */
    public function team(int $start, string $code): self
    {
        $code = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $code));
        $code = substr($code, 0, 6);
        $text = strlen($code) <= 4 ? '  ' . str_pad($code, 4) : str_pad($code, 6);

        return $this->put($start, 6, $text);
    }

    /** A date or a datetime: birth dates and session days are Cake `Date`s, which are not DateTimeInterface. */
    public function date(int $start, DateTimeInterface|ChronosDate|null $date): self
    {
        return $date === null ? $this : $this->put($start, 8, $date->format('mdY'));
    }

    /**
     * A time in centiseconds. Null leaves the field blank -- which is also how SDIF says NT.
     */
    public function time(int $start, ?int $centiseconds): self
    {
        if ($centiseconds === null || $centiseconds <= 0) {
            return $this;
        }
        $minutes = intdiv($centiseconds, 6000);
        if ($minutes > 99) {
            throw new InvalidArgumentException('A time over 99 minutes does not fit an SDIF time field');
        }
        $seconds = intdiv($centiseconds % 6000, 100);
        $hundredths = $centiseconds % 100;
        $text = $minutes > 0
            ? sprintf('%d:%02d.%02d', $minutes, $seconds, $hundredths)
            : sprintf('%d.%02d', $seconds, $hundredths);

        return $this->put($start, 8, str_pad($text, 8, ' ', STR_PAD_LEFT));
    }

    /** `Last, First` -- with the middle name or initial after the first, when there is one. */
    public function name(int $start, int $length, string $last, string $first): self
    {
        return $this->put($start, $length, mb_substr(self::clean($last) . ', ' . self::clean($first), 0, $length));
    }

    /** The record as characters, without its line ending. */
    public function toString(): string
    {
        return implode('', $this->chars);
    }

    private function put(int $start, int $length, string $value): self
    {
        if ($start < 1 || $start + $length - 1 > self::LENGTH) {
            throw new InvalidArgumentException(sprintf('Field %d/%d is outside the record', $start, $length));
        }
        $chars = mb_str_split($value);
        for ($i = 0; $i < $length; $i++) {
            $this->chars[$start - 1 + $i] = $chars[$i] ?? ' ';
        }

        return $this;
    }

    /** One line of printable text: no control characters, no runs of spaces, nothing at either end. */
    private static function clean(string $value): string
    {
        $value = (string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);

        return trim((string)preg_replace('/ {2,}/', ' ', $value));
    }
}
