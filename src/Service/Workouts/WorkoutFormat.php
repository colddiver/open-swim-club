<?php
declare(strict_types=1);

namespace App\Service\Workouts;

/**
 * The workout builder's format (`club_workouts.workout_json`, written by webroot/js/workout.js),
 * for a workout that arrives as a structure from a model rather than row by row from a coach.
 *
 * The builder stores a stroke, a modifier and a pace as the index of a label in its lists, so
 * those lists are repeated here in the same order. Change one, change the other.
 *
 * A series repeats its items `repetitions` times. An item may repeat on its own as well (the
 * "4x25" inside "2x: 150, 4x25, 50"): its `repetitions`, absent from workouts saved before it
 * existed, counts as 1. Its send-off and rest apply to each of its repetitions.
 */
final class WorkoutFormat
{
    public const SECTIONS = ['warmup', 'mainset', 'cooldown'];
    public const STROKES = ['Free', 'Back', 'Breast', 'Fly', 'IM', 'IM Order', 'Reverse IM', 'Reverse IM Order',
        'Choice', 'Stroke', 'Sculling'];
    public const MODIFIERS = ['—', 'Kick', 'Drill', 'Pull', 'Easy'];
    public const PACES = ['—', 'Easy', 'Moderate', 'Fast', 'Sprint', 'Easy → Fast', 'Fast → Easy'];

    /**
     * The strokes as people read them, in the same order.
     *
     * @return list<string>
     */
    public static function strokeNames(): array
    {
        return [
            __('Free'), __x('stroke', 'Back'), __('Breast'), __('Fly'), __('IM'), __('IM Order'), __('Reverse IM'),
            __('Reverse IM Order'), __('Choice'), __('Stroke'), __('Sculling'),
        ];
    }

    /** @return list<string> */
    public static function modifierNames(): array
    {
        return ['—', __('Kick'), __('Drill'), __('Pull'), __('Easy')];
    }

    /** @return list<string> */
    public static function paceNames(): array
    {
        return [
            '—', __('Easy'), __('Moderate'), __('Fast'), __('Sprint'), __('Easy → Fast'), __('Fast → Easy'),
        ];
    }

    /**
     * The JSON schema of one series as a model writes it: names, not indexes, and times as "m:ss".
     *
     * @return array<string, mixed>
     */
    public static function seriesSchema(): array
    {
        $time = ['type' => 'string', 'description' => 'm:ss, or empty'];

        return [
            'type' => 'object',
            'properties' => [
                'repetitions' => ['type' => 'integer'],
                'rest' => $time,
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'repetitions' => ['type' => 'integer', 'description' => 'times this item is swum '
                                . 'in each repetition of the series; 1 unless it is repeated on its own'],
                            'distance' => ['type' => 'integer'],
                            'stroke' => ['type' => 'string', 'enum' => self::STROKES],
                            'modifier' => ['type' => 'string', 'enum' => self::MODIFIERS],
                            'pace' => ['type' => 'string', 'enum' => self::PACES],
                            'interval' => $time + ['description' => 'the send-off (@), m:ss, or empty'],
                            'rest' => $time,
                            'instructions' => ['type' => 'string'],
                        ],
                        'required' => ['repetitions', 'distance', 'stroke', 'modifier', 'pace', 'interval', 'rest',
                            'instructions'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['repetitions', 'rest', 'items'],
            'additionalProperties' => false,
        ];
    }

    /**
     * A model's structure in the builder's format.
     *
     * @param array<string, mixed> $sections section => list of series, as seriesSchema() describes
     * @return array<string, list<array<string, mixed>>>
     */
    public static function toBuilder(array $sections): array
    {
        $out = [];
        foreach (self::SECTIONS as $section) {
            $out[$section] = [];
            foreach ((array)($sections[$section] ?? []) as $series) {
                [$restMin, $restSec] = self::split((string)($series['rest'] ?? ''));
                $items = [];
                foreach ((array)($series['items'] ?? []) as $item) {
                    [$timeMin, $timeSec] = self::split((string)($item['interval'] ?? ''));
                    [$itemRestMin, $itemRestSec] = self::split((string)($item['rest'] ?? ''));
                    $items[] = [
                        'repetitions' => max(1, (int)($item['repetitions'] ?? 1)),
                        'distance' => max(0, (int)($item['distance'] ?? 0)),
                        'stroke' => self::index(self::STROKES, $item['stroke'] ?? null),
                        'strokeMod' => self::index(self::MODIFIERS, $item['modifier'] ?? null),
                        'pace' => self::index(self::PACES, $item['pace'] ?? null),
                        'timeMin' => $timeMin,
                        'timeSec' => $timeSec,
                        'restMin' => $itemRestMin,
                        'restSec' => $itemRestSec,
                        'instructions' => mb_substr(trim(strip_tags((string)($item['instructions'] ?? ''))), 0, 200),
                    ];
                }
                $out[$section][] = [
                    'repetitions' => max(1, (int)($series['repetitions'] ?? 1)),
                    'restMin' => $restMin,
                    'restSec' => $restSec,
                    'items' => $items,
                ];
            }
        }

        return $out;
    }

    /**
     * What a workout in the builder's format adds up to, counted as ShorthandTotals counts.
     *
     * @param array<string, mixed> $builder
     * @return array{distance: int, intervals: int}
     */
    public static function totals(array $builder): array
    {
        $distance = 0;
        $intervals = 0;
        foreach (self::swims($builder) as [$times, $item]) {
            $distance += $times * (int)($item['distance'] ?? 0);
            $intervals += $times * ((int)($item['timeMin'] ?? 0) * 60 + (int)($item['timeSec'] ?? 0));
        }

        return ['distance' => $distance, 'intervals' => $intervals];
    }

    /**
     * Metres in a stored workout (the builder's JSON), tolerant of missing keys.
     *
     * @param array<string, mixed> $builder
     */
    public static function distance(array $builder): int
    {
        return self::totals($builder)['distance'];
    }

    /**
     * How many times one item is swum: its series' repetitions times its own.
     *
     * @param array<string, mixed> $series
     * @param array<string, mixed> $item
     */
    public static function times(array $series, array $item): int
    {
        return max(1, (int)($series['repetitions'] ?? 1)) * max(1, (int)($item['repetitions'] ?? 1));
    }

    /**
     * Every item of a workout, with how many times it is swum.
     *
     * @param array<string, mixed> $builder
     * @return list<array{0: int, 1: array<string, mixed>}>
     */
    private static function swims(array $builder): array
    {
        $out = [];
        foreach (self::SECTIONS as $section) {
            foreach ((array)($builder[$section] ?? []) as $series) {
                foreach ((array)($series['items'] ?? []) as $item) {
                    $out[] = [self::times((array)$series, (array)$item), (array)$item];
                }
            }
        }

        return $out;
    }

    /**
     * "1:40" → ['1', '40']; ":50" → ['0', '50']; anything else → ['', ''].
     *
     * @return array{0: string, 1: string}
     */
    private static function split(string $time): array
    {
        if (!preg_match('/^\s*(\d{1,2})?:(\d{2})\s*$/', $time, $m)) {
            return ['', ''];
        }

        return [(string)(int)($m[1] ?: 0), (string)(int)$m[2]];
    }

    /**
     * @param list<string> $labels
     */
    private static function index(array $labels, mixed $label): int
    {
        $found = array_search((string)$label, $labels, true);

        return $found === false ? 0 : (int)$found;
    }
}
