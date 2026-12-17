<?php
declare(strict_types=1);

namespace App\Utility;

class MsoStringCleaner
{
    /** What a small accented letter comes out as in the MSO database. */
    private const SMALL = [
        'Ì' => 'é', 'Í' => 'ê', 'Î' => 'ë', 'È' => 'è', 'Ï' => 'ï',
        'Ó' => 'ô', 'Ò' => 'ò', 'Ù' => 'ù', 'Ô' => 'û', 'Ý' => 'ý',
    ];

    /** And a capital one. */
    private const CAPITAL = ['Ë' => 'É', 'Ê' => 'È'];

    /**
     * Repairs corrupted character encodings from MSO data.
     *
     * Two repair passes:
     * 1. Byte-level: detects double-encoded UTF-8 (UTF-8 bytes stored as Latin-1 then
     *    re-encoded as UTF-8, producing "Ã©" for "é"). Converts UTF-8→Latin-1 to recover
     *    the raw bytes, and only replaces the string if those bytes are themselves valid UTF-8.
     * 2. Lookup table: handles residual single-character mojibake patterns specific to
     *    the MSO database (e.g. "Ì" → "é") that survive the byte-level pass.
     *
     * Both leave alone what was right already: most of the damaged characters are also correct
     * French capitals, so one is only damage where a capital could not stand.
     */
    public static function repair(string $s): string
    {
        $s = self::repairByteLevel($s);
        $s = self::repairMojibakeTable($s);
        return $s;
    }

    private static function repairByteLevel(string $s): string
    {
        // Convert the string from UTF-8 to Windows-1252 to obtain the underlying raw bytes,
        // then check if those bytes form valid UTF-8.  If they do, the string was double-encoded
        // (UTF-8 bytes were misread as Windows-1252 / Latin-1 then re-encoded as UTF-8).
        //
        // Windows-1252 is used rather than strict ISO-8859-1 because the MSO database was
        // built on a Windows system.  The difference matters for 0x80–0x9F: ISO-8859-1 maps
        // those to C1 control characters (which can't be round-tripped), while Windows-1252
        // maps them to printable characters like "‰" (0x89 → U+2030), allowing "É" (UTF-8
        // \xC3\x89) misread as Windows-1252 "Ã‰" to be correctly recovered.
        //
        // Example (double-encoded):
        //   mb_convert_encoding("Ã©", 'Windows-1252', 'UTF-8') = \xC3\xA9  → "é" ✓
        //   mb_convert_encoding("Ã‰ric", 'Windows-1252', 'UTF-8') = \xC3\x89… → "Éric" ✓
        //
        // Counter-example (already correct UTF-8):
        //   mb_convert_encoding("Émile", 'Windows-1252', 'UTF-8') = \xC9mile
        //   mb_check_encoding(\xC9mile, 'UTF-8') = false  →  return original ✓
        $bytes = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        // A letter Windows-1252 does not have (ń, Ł, ễ) goes in as itself and comes out as `?`: the
        // string was right, and is not for converting.
        $lost = substr_count((string)$bytes, '?') > substr_count($s, '?');
        if ($bytes !== false && $bytes !== $s && !$lost && mb_check_encoding($bytes, 'UTF-8')) {
            return $bytes;
        }
        return $s;
    }

    private static function repairMojibakeTable(string $s): string
    {
        // Ã-prefix patterns (double-encoded UTF-8) — must be processed first
        $repairs = [
            'Ã©' => 'é',
            'Ã¨' => 'è',
            'Ã«' => 'ë',
            'Ã´' => 'ô',
            'Ã¹' => 'ù',
            'Ã®' => 'î',
            'Ã¢' => 'â',
            'Ã ' => 'à',
            'Ã§' => 'ç',
            'Ã¶' => 'ö',
            'Ã¼' => 'ü',
        ];
        $s = str_replace(array_keys($repairs), array_values($repairs), $s);

        // A small letter that came out as a capital: inside a word, next to a small letter. Not at
        // the start of one (Marie-Ève, Îles) nor among capitals (NOËL), where it is what was typed.
        $s = (string)preg_replace_callback(
            '/(?<=\p{Ll})[ÌÍÎÈÏÓÒÙÔÝ]|(?<=\p{L})[ÌÍÎÈÏÓÒÙÔÝ](?=\p{Ll})/u',
            fn(array $m): string => self::SMALL[$m[0]],
            $s,
        );

        // A capital that came out as another one, which no French word starts with.
        return (string)preg_replace_callback(
            '/(?<!\p{L})[ËÊ](?=\p{Ll})/u',
            fn(array $m): string => self::CAPITAL[$m[0]],
            $s,
        );
    }
}
