<?php
declare(strict_types=1);

namespace App\Service\Season;

/**
 * What a season wizard's data must satisfy before it is saved.
 *
 * The new-season wizard and the edit wizard check it before saving, and a season drafted from a
 * description (Docs/ai-assistance.md, section 7.1) is checked against it before the wizard opens.
 */
final class SeasonWizardValidator
{
    /**
     * The problems with the wizard's data, one sentence each, naming the step; none when it can be saved.
     *
     * @param array<string, mixed> $data The wizard's data, keyed step1..step8.
     * @return list<string>
     */
    public function errors(array $data): array
    {
        $errors = [];
        $s1 = $data['step1'] ?? [];
        $s6 = $data['step6'] ?? [];

        if (empty($s1['start_date'])) {
            $errors[] = __('Step 1: start date is required.');
        }
        if (empty($s1['end_date'])) {
            $errors[] = __('Step 1: end date is required.');
        }
        if (!empty($s1['start_date']) && !empty($s1['end_date']) && $s1['end_date'] < $s1['start_date']) {
            $errors[] = __('Step 1: the season must end on or after the day it starts.');
        }
        $s3 = $data['step3'] ?? [];
        $chosen = $s3['regenerate_from_custom'] ?? null;
        $isFromADay = !empty($s3['regenerate_practices']) && ($s3['regenerate_from'] ?? '') === 'custom';
        if ($isFromADay && !PracticeSchedule::isDay($chosen)) {
            $errors[] = __('Step 3: choose the date the schedule applies from.');
        }
        foreach ($data['step5']['redefinitions'] ?? [] as $rule) {
            $isFromADay = !empty($rule['enabled']) && ($rule['from_label'] ?? '') === 'custom';
            if ($isFromADay && !PracticeSchedule::isDay($rule['from_date_custom'] ?? null)) {
                $errors[] = __('Step 5: choose the date each redefined event applies from.');
                break;
            }
        }

        foreach ($s6['executives'] ?? [] as $i => $exec) {
            if (empty($exec['user_id'])) {
                continue;
            }
            if (empty($exec['club_role_id'])) {
                $errors[] = __('Step 6: executive #{0} is missing a role.', $i + 1);
            }
        }

        foreach ($s6['coaches'] ?? [] as $i => $coach) {
            if (empty($coach['user_id'])) {
                continue;
            }
            if (empty($coach['fee_type'])) {
                $errors[] = __('Step 6: coach #{0} is missing a fee type.', $i + 1);
            }
        }

        foreach ($data['step4']['packages'] ?? [] as $pkg) {
            // Only real packages (those with a name) are persisted; skip blank rows.
            $name = '';
            foreach ($pkg['_translations'] ?? [] as $t) {
                if (!empty($t['name'])) {
                    $name = $t['name'];
                    break;
                }
            }
            if ($name === '') {
                continue;
            }
            // Swimmer packages must carry explicit availability dates (the column is
            // NOT NULL); coach packages are not self-registered, so they default to
            // the season range on save and are not required here.
            if (empty($pkg['is_coach_package'])) {
                if (empty($pkg['available_start_date'])) {
                    $errors[] = __('Step 4: package "{0}" is missing a "From" availability date.', $name);
                }
                if (empty($pkg['available_end_date'])) {
                    $errors[] = __('Step 4: package "{0}" is missing an "Until" availability date.', $name);
                }
            }
            if (
                !empty($pkg['available_start_date']) && !empty($pkg['available_end_date'])
                && $pkg['available_end_date'] < $pkg['available_start_date']
            ) {
                $errors[] = __('Step 4: package "{0}" — the "Until" date must be on or after the "From" date.', $name);
            }
            // Coverage dates are optional (blank = the whole season), but a
            // backwards window would silently produce a one-week practice total.
            if (
                !empty($pkg['validity_start_date']) && !empty($pkg['validity_end_date'])
                && $pkg['validity_end_date'] < $pkg['validity_start_date']
            ) {
                $errors[] = __(
                    'Step 4: package "{0}" — the "Covers until" date must be on or after the "Covers from" date.',
                    $name,
                );
            }
            $coverage = ['validity_start_date' => __('Covers from'), 'validity_end_date' => __('Covers until')];
            foreach ($coverage as $field => $label) {
                if (empty($pkg[$field])) {
                    continue;
                }
                if (!empty($s1['start_date']) && $pkg[$field] < $s1['start_date']) {
                    $errors[] = __('Step 4: package "{0}" — "{1}" is before the season starts.', $name, $label);
                }
                if (!empty($s1['end_date']) && $pkg[$field] > $s1['end_date']) {
                    $errors[] = __('Step 4: package "{0}" — "{1}" is after the season ends.', $name, $label);
                }
            }
        }

        $s7 = $data['step7'] ?? [];
        $groupIds = array_filter((array)($s7['group_product_ids'] ?? []));
        if (!empty($groupIds) && empty(trim($s7['deadline'] ?? ''))) {
            $errors[] = __('Step 7: a group order deadline is required when group products are selected.');
        }

        return $errors;
    }
}
