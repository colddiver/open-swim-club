<?php
declare(strict_types=1);

namespace App\Service\Season;

use App\Service\HtmlSanitizer;
use Cake\I18n\I18n;

/**
 * A season wizard as a document a model can read and change (Docs/ai-assistance.md, section 7.1),
 * and the way back into the wizard.
 *
 * read() writes steps 1 to 4 with names in place of ids: practice groups, places, fee types and
 * governing-body fees by name, each row with a ref saying which wizard row it came from. Step 6
 * (executives and coaches) is about people and is never written, and neither are coach packages,
 * which belong with it; step 5 (recurring events) and step 7 (the store) are not either. All of
 * those are carried into the new wizard untouched.
 *
 * apply() takes the document back. Code resolves every name to an id and refuses a name the club
 * does not have, with a note; it never creates a group, a place or a fee type. A row keeps its
 * ref's wizard row, so the fields the document does not show are kept too.
 */
final class SeasonDocument
{
    public const DAYS = [1 => 'monday', 2 => 'tuesday', 3 => 'wednesday', 4 => 'thursday',
        5 => 'friday', 6 => 'saturday', 7 => 'sunday'];

    /**
     * @var list<string>
     */
    private array $notes = [];

    /**
     * Which document row each row of the wizard apply() built came from, by section and position.
     *
     * @var array<string, array<string, string>>
     */
    private array $refs = [];

    /**
     * @param list<string> $locales The club's languages.
     * @param array<int, array<string, string>> $groups Practice group id => name by language.
     * @param array<int, array{names: array<string, string>, place_type_id: int|null, rate: float|null,
     *   lane_capacity: int|null}> $places The places practices are held in.
     * @param array<int, array{code: string, names: array<string, string>}> $feeTypes The season's
     *   own fee types (not the governing body's).
     * @param array<int, array{names: array<string, string>, amount: float}> $govFees The governing
     *   body's fee schedules for the year the season is in, by schedule id.
     */
    public function __construct(
        private readonly array $locales,
        private readonly array $groups,
        private readonly array $places,
        private readonly array $feeTypes,
        private readonly array $govFees,
    ) {
    }

    /**
     * The club's names for what a season document may name, for the model to choose from.
     *
     * @return array<string, mixed>
     */
    public function catalogue(): array
    {
        return [
            'practice_groups' => array_values(array_map([$this, 'name'], $this->groups)),
            'places' => array_values(array_map(fn(array $p): string => $this->name($p['names']), $this->places)),
            'fee_types' => array_values(array_map(
                fn(array $t): array => ['code' => $t['code'], 'name' => $this->name($t['names'])],
                $this->feeTypes,
            )),
            'governing_body_fees' => array_values(array_map(
                fn(int $id, array $f): array => ['ref' => 'gov-' . $id, 'name' => $this->name($f['names']),
                    'amount' => $f['amount']],
                array_keys($this->govFees),
                $this->govFees,
            )),
        ];
    }

    /**
     * Steps 1 to 4 of the wizard as a document.
     *
     * @param array<string, mixed> $wizard
     * @return array<string, mixed>
     */
    public function read(array $wizard): array
    {
        $s1 = (array)($wizard['step1'] ?? []);
        $doc = [
            'season' => [
                'name' => $this->byLocale($s1['_translations'] ?? [], 'name'),
                'description' => $this->byLocale($s1['_translations'] ?? [], 'description'),
            ],
            'fees' => [],
            'schedule' => [],
            'packages' => [],
        ];
        foreach ((array)($wizard['step2']['fees'] ?? []) as $i => $fee) {
            $type = $this->feeTypes[(int)($fee['fee_type_id'] ?? 0)] ?? null;
            if ($type === null) {
                continue;
            }
            $doc['fees'][] = [
                'ref' => 'fee-' . $i,
                'fee_type' => $type['code'],
                'amount' => self::number($fee['amount'] ?? null),
                'non_refundable_amount' => self::number($fee['non_refundable_amount'] ?? null),
                'non_refundable_after' => self::date($fee['non_refundable_after'] ?? null),
                'valid_from' => self::date($fee['valid_from'] ?? null),
                'valid_until' => self::date($fee['valid_until'] ?? null),
            ];
        }
        foreach ((array)($wizard['step3']['days'] ?? []) as $dow => $day) {
            if (empty($day['enabled']) || !isset(self::DAYS[(int)$dow])) {
                continue;
            }
            foreach ((array)($day['slots'] ?? []) as $i => $slot) {
                $place = $this->places[(int)($slot['place_id'] ?? 0)] ?? null;
                $doc['schedule'][] = [
                    'ref' => 'slot-' . $dow . '-' . $i,
                    'day' => self::DAYS[(int)$dow],
                    'start' => self::time($slot['start_time'] ?? null),
                    'end' => self::time($slot['end_time'] ?? null),
                    'place' => $place !== null ? $this->name($place['names']) : null,
                    'groups' => $this->groupNames((array)($slot['practice_group_ids'] ?? [])),
                    'lanes' => self::laneList($slot['lanes'] ?? null),
                    'pool_rental_per_hour' => self::number($slot['pool_rental_fee_per_hour'] ?? null),
                    'coaching_per_hour' => self::number($slot['coaching_fee_per_hour'] ?? null),
                ];
            }
        }
        foreach ((array)($wizard['step4']['packages'] ?? []) as $i => $pkg) {
            if (!empty($pkg['is_coach_package'])) {
                continue;
            }
            $forNew = (string)($pkg['is_for_new_swimmers'] ?? '');
            $doc['packages'][] = [
                'ref' => 'package-' . $i,
                'name' => $this->byLocale($pkg['_translations'] ?? [], 'name'),
                'description' => $this->byLocale($pkg['_translations'] ?? [], 'description'),
                'fee' => self::number($pkg['fee'] ?? null),
                'for_new_swimmers' => $forNew === '1' ? 'yes' : ($forNew === '0' ? 'no' : 'any'),
                'included_fees' => self::feeRefs((array)($pkg['fee_schedule_idxs'] ?? [])),
                'groups' => $this->groupNames((array)($pkg['practice_group_ids'] ?? [])),
                'available_from' => self::date($pkg['available_start_date'] ?? null),
                'available_until' => self::date($pkg['available_end_date'] ?? null),
                'covers_from' => self::date($pkg['validity_start_date'] ?? null),
                'covers_until' => self::date($pkg['validity_end_date'] ?? null),
                'weekly_practice_limit' => self::number($pkg['weekly_practice_limit'] ?? null),
                'total_practice_limit' => self::number($pkg['total_practice_limit'] ?? null),
            ];
        }

        return $doc;
    }

    /**
     * The wizard with a changed document put back into it, and the notes on what was refused.
     *
     * @param array<string, mixed> $doc A document of read()'s shape, as the model changed it.
     * @param array<string, mixed> $wizard The wizard the document was read from.
     * @return array{wizard: array<string, mixed>, notes: list<string>, refs: array<string, array<string, string>>}
     *   refs says which document row each wizard row came from, for changes().
     */
    public function apply(array $doc, array $wizard): array
    {
        $this->notes = [];
        $this->refs = ['fees' => [], 'schedule' => [], 'packages' => []];
        $wizard['step1'] = $this->step1((array)($doc['season'] ?? []), (array)($wizard['step1'] ?? []));
        [$fees, $feeIndex] = $this->fees((array)($doc['fees'] ?? []), (array)($wizard['step2']['fees'] ?? []));
        $wizard['step2'] = ['fees' => $fees] + (array)($wizard['step2'] ?? []);
        $wizard['step3'] = ['days' => $this->schedule((array)($doc['schedule'] ?? []), $wizard)]
            + (array)($wizard['step3'] ?? []);
        $wizard['step4'] = ['packages' => $this->packages((array)($doc['packages'] ?? []), $wizard, $feeIndex)]
            + (array)($wizard['step4'] ?? []);

        return ['wizard' => $wizard, 'notes' => array_values(array_unique($this->notes)), 'refs' => $this->refs];
    }

    /**
     * Weekly practices read from a pool's schedule (PoolScheduleExtraction) as step 3 slots, with
     * a line for each to show, and notes on the names the club does not have.
     *
     * @param list<array<string, mixed>> $rows PoolScheduleExtraction::check()'s rows.
     * @return array{days: array<int, array<string, mixed>>, items: list<array{text: string, quote: string}>,
     *   notes: list<string>}
     */
    public function proposedSlots(array $rows): array
    {
        $this->notes = [];
        $this->refs = ['fees' => [], 'schedule' => [], 'packages' => []];
        $docRows = [];
        $items = [];
        foreach ($rows as $row) {
            $docRow = [
                'ref' => '', 'day' => $row['day'], 'start' => $row['start'], 'end' => $row['end'],
                'place' => $row['facility'], 'groups' => $row['group'] !== null ? [$row['group']] : [],
                'lanes' => $row['lanes'], 'pool_rental_per_hour' => null, 'coaching_per_hour' => null,
            ];
            $docRows[] = $docRow;
            $lanes = $row['lanes'] !== [] ? ' — ' . __('lanes {0}', implode(', ', $row['lanes'])) : '';
            $items[] = ['text' => $this->slotLabel($docRow) . $lanes, 'quote' => (string)$row['quote']];
        }
        $days = $this->schedule($docRows, []);

        return ['days' => $days, 'items' => $items, 'notes' => array_values(array_unique($this->notes))];
    }

    /**
     * Step 3's days with proposed slots added, or put in their place.
     *
     * Added, a slot the day already has (same start, end and place) is not added twice.
     *
     * @param array<int|string, array<string, mixed>> $days Step 3's days as they stand.
     * @param array<int, array<string, mixed>> $proposed proposedSlots()'s days.
     * @return array<int|string, array<string, mixed>>
     */
    public static function withSlots(array $days, array $proposed, bool $replace): array
    {
        if ($replace) {
            return $proposed;
        }
        foreach ($proposed as $dow => $day) {
            $key = fn(array $slot): string => ($slot['start_time'] ?? '') . '|' . ($slot['end_time'] ?? '')
                . '|' . ($slot['place_id'] ?? '');
            $have = [];
            foreach ((array)($days[$dow]['slots'] ?? []) as $slot) {
                $have[$key($slot)] = true;
            }
            foreach ($day['slots'] as $slot) {
                if (!isset($have[$key($slot)])) {
                    $days[$dow]['slots'][] = $slot;
                    $have[$key($slot)] = true;
                }
            }
            $days[$dow]['enabled'] = true;
            $days[$dow]['slots'] = array_values((array)($days[$dow]['slots'] ?? []));
        }
        ksort($days);

        return $days;
    }

    /**
     * What differs between two documents, step by step, in sentences for the person.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after read() of the wizard apply() built.
     * @param array<string, array<string, string>> $refs apply()'s refs, so that a row is compared with
     *   the row it came from rather than with the one now at its position.
     * @return array<int, list<string>> Step number => changes; steps without any are left out.
     */
    public function changes(array $before, array $after, array $refs = []): array
    {
        $prefixes = ['fees' => '/^fee-(\d+)$/', 'schedule' => '/^slot-(\d+-\d+)$/', 'packages' => '/^package-(\d+)$/'];
        foreach ($prefixes as $key => $pattern) {
            foreach ((array)($after[$key] ?? []) as $i => $row) {
                if (preg_match($pattern, (string)$row['ref'], $m) === 1 && isset($refs[$key][$m[1]])) {
                    $after[$key][$i]['ref'] = $refs[$key][$m[1]];
                }
            }
        }
        $out = [];
        foreach (['name', 'description'] as $field) {
            foreach ($this->locales as $locale) {
                $was = (string)($before['season'][$field][$locale] ?? '');
                $now = (string)($after['season'][$field][$locale] ?? '');
                if ($was !== $now) {
                    $out[1][] = $field === 'name'
                        ? __('Name ({0}): “{1}” becomes “{2}”', strtoupper($locale), $was, $now)
                        : __('Description ({0}) rewritten', strtoupper($locale));
                }
            }
        }
        $sections = [
            2 => ['fees', fn(array $r): string => $this->feeLabel($r)],
            3 => ['schedule', fn(array $r): string => $this->slotLabel($r)],
            4 => ['packages', fn(array $r): string => $this->name((array)$r['name'])],
        ];
        foreach ($sections as $step => [$key, $label]) {
            $old = [];
            foreach ((array)($before[$key] ?? []) as $row) {
                $old[$row['ref']] = $row;
            }
            foreach ((array)($after[$key] ?? []) as $row) {
                $was = $old[$row['ref'] ?? ''] ?? null;
                unset($old[$row['ref'] ?? '']);
                if ($was === null) {
                    $out[$step][] = __('Added: {0}', $label($row));
                    continue;
                }
                $differs = [];
                foreach ($row as $field => $value) {
                    if ($field !== 'ref' && $value != ($was[$field] ?? null)) {
                        $differs[] = __(
                            '{0}: {1} → {2}',
                            $this->fieldLabel($field),
                            self::show($was[$field] ?? null),
                            self::show($value),
                        );
                    }
                }
                if ($differs !== []) {
                    $out[$step][] = __('Changed: {0} ({1})', $label($was), implode('; ', $differs));
                }
            }
            foreach ($old as $row) {
                $out[$step][] = __('Removed: {0}', $label($row));
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * @param array<string, mixed> $season
     * @param array<string, mixed> $s1
     * @return array<string, mixed>
     */
    private function step1(array $season, array $s1): array
    {
        foreach ($this->locales as $locale) {
            $name = trim((string)($season['name'][$locale] ?? ''));
            if ($name !== '') {
                $s1['_translations'][$locale]['name'] = $name;
            }
            if (array_key_exists($locale, (array)($season['description'] ?? []))) {
                $s1['_translations'][$locale]['description'] = (string)HtmlSanitizer::clean(
                    (string)$season['description'][$locale],
                );
            }
        }

        return $s1;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<int|string, array<string, mixed>> $was
     * @return array{0: list<array<string, mixed>>, 1: array<string, int>} The fees, and each ref's new index.
     */
    private function fees(array $rows, array $was): array
    {
        $fees = [];
        $index = [];
        foreach ($rows as $row) {
            $typeId = $this->feeTypeId((string)($row['fee_type'] ?? ''));
            if ($typeId === null) {
                $this->notes[] = __(
                    '“{0}” is not one of the club’s fee types; that fee is left out.',
                    (string)($row['fee_type'] ?? ''),
                );
                continue;
            }
            $ref = (string)($row['ref'] ?? '');
            $base = str_starts_with($ref, 'fee-') ? ($was[substr($ref, 4)] ?? null) : null;
            $fee = $base ?? ['id' => ''];
            $fee['fee_type_id'] = $typeId;
            $fee['amount'] = self::keep($fee['amount'] ?? null, self::text($row['amount'] ?? null));
            $fee['non_refundable_amount'] = self::keep(
                $fee['non_refundable_amount'] ?? null,
                self::text($row['non_refundable_amount'] ?? null) ?: '0',
            );
            $fee['non_refundable_after'] = self::date($row['non_refundable_after'] ?? null) ?? '';
            $fee['valid_from'] = self::date($row['valid_from'] ?? null) ?? '';
            $fee['valid_until'] = self::date($row['valid_until'] ?? null) ?? '';
            if ($ref !== '') {
                $index[$ref] = count($fees);
                $this->refs['fees'][(string)count($fees)] = $ref;
            }
            $fees[] = $fee;
        }

        return [$fees, $index];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $wizard
     * @return array<int, array<string, mixed>>
     */
    private function schedule(array $rows, array $wizard): array
    {
        $wasDays = (array)($wizard['step3']['days'] ?? []);
        $days = [];
        foreach ($rows as $row) {
            $dow = array_search($row['day'] ?? null, self::DAYS, true);
            $start = self::time($row['start'] ?? null);
            $end = self::time($row['end'] ?? null);
            if ($dow === false || $start === null || $end === null || $end <= $start) {
                $this->notes[] = __(
                    'A practice without a day, or with an end before its start, is left out: {0}',
                    $this->slotLabel($row),
                );
                continue;
            }
            $base = null;
            if (preg_match('/^slot-(\d)-(\d+)$/', (string)($row['ref'] ?? ''), $m) === 1) {
                $base = $wasDays[(int)$m[1]]['slots'][(int)$m[2]] ?? null;
            }
            $placeId = $this->placeId($row['place'] ?? null);
            $place = $placeId !== null ? $this->places[$placeId] : null;
            $slot = ($base ?? []) + [
                'place_type_id' => $place['place_type_id'] ?? 1,
                'cost_type' => 'per_hour',
                'lane_capacity' => $place['lane_capacity'] ?? '',
            ];
            if ($base !== null && (int)($base['place_id'] ?? 0) !== (int)$placeId && $place !== null) {
                $slot['place_type_id'] = $place['place_type_id'] ?? 1;
                $slot['lane_capacity'] = $place['lane_capacity'] ?? '';
            }
            $slot['place_id'] = $placeId ?? '';
            $slot['start_time'] = $start;
            $slot['end_time'] = $end;
            $slot['practice_group_ids'] = $this->groupIds((array)($row['groups'] ?? []));
            $lanes = self::laneList($row['lanes'] ?? null);
            $slot['lanes'] = $lanes === [] ? '' : (string)json_encode($lanes);
            $slot['pool_rental_fee_per_hour'] = self::keep(
                $slot['pool_rental_fee_per_hour'] ?? null,
                self::text($row['pool_rental_per_hour'] ?? null) ?: (string)($place['rate'] ?? '0'),
            );
            $slot['coaching_fee_per_hour'] = self::keep(
                $slot['coaching_fee_per_hour'] ?? null,
                self::text($row['coaching_per_hour'] ?? null) ?: '0',
            );
            $days[$dow]['enabled'] = true;
            $this->refs['schedule'][$dow . '-' . count($days[$dow]['slots'] ?? [])] = (string)($row['ref'] ?? '');
            $days[$dow]['slots'][] = $slot;
        }
        ksort($days);

        return $days;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $wizard
     * @param array<string, int> $feeIndex
     * @return list<array<string, mixed>>
     */
    private function packages(array $rows, array $wizard, array $feeIndex): array
    {
        $was = (array)($wizard['step4']['packages'] ?? []);
        $byRef = [];
        foreach ($rows as $row) {
            $ref = (string)($row['ref'] ?? '');
            if (str_starts_with($ref, 'package-') && isset($was[(int)substr($ref, 8)])) {
                $byRef[(int)substr($ref, 8)] = $row;
            }
        }
        $out = [];
        foreach ($was as $i => $pkg) {
            if (!empty($pkg['is_coach_package'])) {
                // A coach package is not in the document: kept as it was, its fees renumbered.
                $refs = self::feeRefs((array)($pkg['fee_schedule_idxs'] ?? []));
                $pkg['fee_schedule_idxs'] = $this->feeKeys($refs, $feeIndex, false, $refs);
                $out[] = $pkg;
            } elseif (isset($byRef[$i])) {
                $this->refs['packages'][(string)count($out)] = 'package-' . $i;
                $out[] = $this->package($byRef[$i], $pkg, $feeIndex);
            }
        }
        foreach ($rows as $row) {
            $ref = (string)($row['ref'] ?? '');
            if (!str_starts_with($ref, 'package-') || !isset($was[(int)substr($ref, 8)])) {
                $this->refs['packages'][(string)count($out)] = $ref;
                $out[] = $this->package($row, ['id' => '', 'is_coach_package' => '0'], $feeIndex);
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $pkg
     * @param array<string, int> $feeIndex
     * @return array<string, mixed>
     */
    private function package(array $row, array $pkg, array $feeIndex): array
    {
        foreach ($this->locales as $locale) {
            $name = trim((string)($row['name'][$locale] ?? ''));
            if ($name !== '') {
                $pkg['_translations'][$locale]['name'] = $name;
            }
            $pkg['_translations'][$locale]['name'] ??= '';
            $pkg['_translations'][$locale]['description'] = (string)HtmlSanitizer::clean(
                (string)($row['description'][$locale] ?? $pkg['_translations'][$locale]['description'] ?? ''),
            );
        }
        $pkg['fee'] = self::keep($pkg['fee'] ?? null, self::text($row['fee'] ?? null));
        $pkg['is_for_new_swimmers'] = ['yes' => '1', 'no' => '0'][$row['for_new_swimmers'] ?? ''] ?? '';
        $pkg['fee_schedule_idxs'] = $this->feeKeys(
            (array)($row['included_fees'] ?? []),
            $feeIndex,
            true,
            self::feeRefs((array)($pkg['fee_schedule_idxs'] ?? [])),
        );
        $pkg['practice_group_ids'] = $this->groupIds((array)($row['groups'] ?? []));
        $pkg['available_start_date'] = self::date($row['available_from'] ?? null) ?? '';
        $pkg['available_end_date'] = self::date($row['available_until'] ?? null) ?? '';
        $pkg['validity_start_date'] = self::date($row['covers_from'] ?? null) ?? '';
        $pkg['validity_end_date'] = self::date($row['covers_until'] ?? null) ?? '';
        $pkg['weekly_practice_limit'] = self::keep(
            $pkg['weekly_practice_limit'] ?? null,
            self::text($row['weekly_practice_limit'] ?? null),
        );
        $pkg['total_practice_limit'] = self::keep(
            $pkg['total_practice_limit'] ?? null,
            self::text($row['total_practice_limit'] ?? null),
        );

        return $pkg;
    }

    /**
     * Fee refs as a package's fee_schedule_idxs: a season fee by its new index, a governing-body
     * fee as gov:{schedule id}.
     *
     * A governing-body fee the package already had is kept even when the new season's year does
     * not offer it, as the wizard keeps it without a description.
     *
     * @param array<mixed> $refs
     * @param array<string, int> $feeIndex
     * @param list<string> $had The refs of the package's own fees before the change.
     * @return list<int|string>
     */
    private function feeKeys(array $refs, array $feeIndex, bool $note, array $had = []): array
    {
        $keys = [];
        foreach ($refs as $ref) {
            $ref = (string)$ref;
            if (isset($feeIndex[$ref])) {
                $keys[] = $feeIndex[$ref];
            } elseif (
                preg_match('/^gov-(\d+)$/', $ref, $m) === 1
                && (isset($this->govFees[(int)$m[1]]) || in_array($ref, $had, true))
            ) {
                $keys[] = 'gov:' . $m[1];
            } elseif ($note && !str_starts_with($ref, 'fee-')) {
                $this->notes[] = __('A package includes a fee the season does not have ({0}); it is left out.', $ref);
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * A package's fee_schedule_idxs as document refs: fee-{step 2 index}, gov-{schedule id}.
     *
     * @param array<mixed> $keys
     * @return list<string>
     */
    private static function feeRefs(array $keys): array
    {
        $refs = [];
        foreach ($keys as $key) {
            if ($key === '' || $key === null) {
                continue;
            }
            $key = (string)$key;
            $refs[] = str_starts_with($key, 'gov:') ? 'gov-' . substr($key, 4) : 'fee-' . $key;
        }

        return $refs;
    }

    private function feeTypeId(string $name): ?int
    {
        foreach ($this->feeTypes as $id => $type) {
            if (self::same($name, $type['code']) || $this->named($name, $type['names'])) {
                return $id;
            }
        }

        return null;
    }

    private function placeId(mixed $name): ?int
    {
        if ($name === null || trim((string)$name) === '') {
            return null;
        }
        foreach ($this->places as $id => $place) {
            if ($this->named((string)$name, $place['names'])) {
                return $id;
            }
        }
        $this->notes[] = __(
            '“{0}” is not one of the club’s practice places; choose the pool on step 3.',
            (string)$name,
        );

        return null;
    }

    /**
     * @param array<mixed> $names
     * @return list<string>
     */
    private function groupIds(array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $found = null;
            foreach ($this->groups as $id => $groupNames) {
                if ($this->named((string)$name, $groupNames)) {
                    $found = $id;
                    break;
                }
            }
            if ($found === null) {
                $this->notes[] = __(
                    '“{0}” is not one of the club’s practice groups; it is left out. Add the group first if it is new.',
                    (string)$name,
                );
            } else {
                $ids[] = (string)$found;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param array<mixed> $ids
     * @return list<string>
     */
    private function groupNames(array $ids): array
    {
        $names = [];
        foreach ($ids as $id) {
            if (isset($this->groups[(int)$id])) {
                $names[] = $this->name($this->groups[(int)$id]);
            }
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $translations
     * @return array<string, string>
     */
    private function byLocale(mixed $translations, string $field): array
    {
        $out = [];
        foreach ($this->locales as $locale) {
            $out[$locale] = (string)($translations[$locale][$field] ?? '');
        }

        return $out;
    }

    /**
     * A name in the page's language, or the first the record has.
     *
     * @param array<string, string> $names
     */
    private function name(array $names): string
    {
        $name = trim((string)($names[I18n::getLocale()] ?? ''));
        if ($name !== '') {
            return $name;
        }
        foreach ($names as $other) {
            if (trim((string)$other) !== '') {
                return trim((string)$other);
            }
        }

        return '';
    }

    /**
     * @param array<string, string> $names
     */
    private function named(string $name, array $names): bool
    {
        foreach ($names as $candidate) {
            if (self::same($name, (string)$candidate)) {
                return true;
            }
        }

        return false;
    }

    private static function same(string $a, string $b): bool
    {
        $norm = fn(string $s): string => mb_strtolower((string)preg_replace('/\s+/u', ' ', trim($s)));

        return $a !== '' && $norm($a) === $norm($b);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function feeLabel(array $row): string
    {
        $name = (string)($row['fee_type'] ?? '');
        foreach ($this->feeTypes as $type) {
            if (self::same($name, $type['code'])) {
                $name = $this->name($type['names']) ?: $name;
            }
        }

        return $name . ' — ' . self::show($row['amount'] ?? null);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function slotLabel(array $row): string
    {
        $day = array_search($row['day'] ?? null, self::DAYS, true);
        $dayName = $day !== false ? self::dayName($day) : (string)($row['day'] ?? '?');
        $groups = implode(', ', array_map('strval', (array)($row['groups'] ?? [])));

        return trim(sprintf(
            '%s %s–%s, %s%s',
            $dayName,
            (string)($row['start'] ?? '?'),
            (string)($row['end'] ?? '?'),
            (string)($row['place'] ?? '?'),
            $groups !== '' ? ' (' . $groups . ')' : '',
        ));
    }

    private function fieldLabel(string $field): string
    {
        return [
            'fee_type' => __('fee type'), 'amount' => __('amount'),
            'non_refundable_amount' => __('non-refundable amount'),
            'non_refundable_after' => __('non-refundable after'),
            'valid_from' => __('valid from'), 'valid_until' => __('valid until'),
            'day' => __('day'), 'start' => __('start'), 'end' => __('end'), 'place' => __('place'),
            'groups' => __('groups'), 'lanes' => __('lanes'),
            'pool_rental_per_hour' => __('pool rental per hour'), 'coaching_per_hour' => __('coaching per hour'),
            'name' => __('name'), 'description' => __('description'), 'fee' => __('fee'),
            'for_new_swimmers' => __('for new swimmers'), 'included_fees' => __('included fees'),
            'available_from' => __('available from'), 'available_until' => __('available until'),
            'covers_from' => __('covers from'), 'covers_until' => __('covers until'),
            'weekly_practice_limit' => __('practices per week'), 'total_practice_limit' => __('practices in all'),
        ][$field] ?? $field;
    }

    private static function show(mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }
        if (is_array($value)) {
            return implode(', ', array_map(fn($v): string => is_array($v) ? implode(' / ', $v) : (string)$v, $value));
        }

        return is_float($value) ? rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') : (string)$value;
    }

    /**
     * The wizard's own value when the document's means the same number, so an unchanged amount is
     * left exactly as it was written.
     */
    private static function keep(mixed $was, string $now): mixed
    {
        return self::number($was) === self::number($now) && $was !== null ? $was : $now;
    }

    private static function number(mixed $value): ?float
    {
        return $value === null || $value === '' || !is_numeric($value) ? null : (float)$value;
    }

    private static function text(mixed $value): string
    {
        $n = self::number($value);

        return $n === null || $n < 0 ? '' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    private static function date(mixed $value): ?string
    {
        $value = trim((string)$value);
        $valid = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1;
        if (!$valid || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return null;
        }

        return $value;
    }

    private static function time(mixed $value): ?string
    {
        $value = trim((string)$value);
        if (preg_match('/^(\d{1,2}):(\d{2})/', $value, $m) !== 1 || (int)$m[1] > 23 || (int)$m[2] > 59) {
            return null;
        }

        return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    }

    /**
     * Lane numbers from a slot's JSON list, or from the model's list.
     *
     * @return list<int>
     */
    private static function laneList(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        $lanes = array_values(array_unique(array_filter(
            array_map('intval', is_array($value) ? $value : []),
            fn(int $lane): bool => $lane > 0 && $lane <= 20,
        )));
        sort($lanes);

        return $lanes;
    }

    private static function dayName(int $day): string
    {
        return [
            1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'),
            5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday'),
        ][$day];
    }
}
