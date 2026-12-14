<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Season;

use App\Service\Season\SeasonWizardValidator;
use App\Test\TestCase\AppTestCase;

/**
 * What a season wizard's data must satisfy before it is saved: the checks both wizards run, and a
 * season drafted from a description goes through.
 */
class SeasonWizardValidatorTest extends AppTestCase
{
    public function testACompleteSeasonPasses(): void
    {
        $this->assertSame([], (new SeasonWizardValidator())->errors($this->season()));
    }

    public function testTheSeasonNeedsItsDates(): void
    {
        $data = $this->season();
        $data['step1']['start_date'] = '';
        $data['step1']['end_date'] = '';

        $this->assertSame(
            ['Step 1: start date is required.', 'Step 1: end date is required.'],
            (new SeasonWizardValidator())->errors($data),
        );
    }

    public function testExecutivesAndCoachesNeedARoleAndAFeeType(): void
    {
        $data = $this->season();
        $data['step6'] = [
            'executives' => [['user_id' => 'u1', 'club_role_id' => ''], ['user_id' => '', 'club_role_id' => '']],
            'coaches' => [['user_id' => '', 'fee_type' => ''], ['user_id' => 'u2', 'fee_type' => '']],
        ];

        $this->assertSame(
            ['Step 6: executive #1 is missing a role.', 'Step 6: coach #2 is missing a fee type.'],
            (new SeasonWizardValidator())->errors($data),
            'rows with nobody chosen are blank, not wrong',
        );
    }

    public function testAPackageNeedsSoundDates(): void
    {
        $data = $this->season();
        $data['step4']['packages'] = [
            ['_translations' => ['en' => ['name' => '']]],
            $this->package('Novice', ['available_start_date' => '', 'available_end_date' => '']),
            $this->package('Coach', ['is_coach_package' => '1', 'available_start_date' => '', 'available_end_date' => '']),
            $this->package('Masters', ['available_start_date' => '2026-09-10', 'available_end_date' => '2026-09-01']),
            $this->package('Summer', ['validity_start_date' => '2026-08-01', 'validity_end_date' => '2027-07-01']),
            $this->package('Short', ['validity_start_date' => '2026-12-01', 'validity_end_date' => '2026-11-01']),
        ];

        $this->assertSame([
            'Step 4: package "Novice" is missing a "From" availability date.',
            'Step 4: package "Novice" is missing an "Until" availability date.',
            'Step 4: package "Masters" — the "Until" date must be on or after the "From" date.',
            'Step 4: package "Summer" — "Covers from" is before the season starts.',
            'Step 4: package "Summer" — "Covers until" is after the season ends.',
            'Step 4: package "Short" — the "Covers until" date must be on or after the "Covers from" date.',
        ], (new SeasonWizardValidator())->errors($data), 'a blank row and a coach package need no availability');
    }

    public function testAGroupOrderNeedsADeadline(): void
    {
        $data = $this->season();
        $data['step7'] = ['group_product_ids' => ['', '4'], 'deadline' => ' '];

        $this->assertSame(
            ['Step 7: a group order deadline is required when group products are selected.'],
            (new SeasonWizardValidator())->errors($data),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function season(): array
    {
        return [
            'step1' => ['start_date' => '2026-09-01', 'end_date' => '2027-06-30'],
            'step4' => ['packages' => [$this->package('Age group', [])]],
            'step6' => ['executives' => [], 'coaches' => []],
            'step7' => ['group_product_ids' => [], 'deadline' => ''],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function package(string $name, array $fields): array
    {
        return $fields + [
            '_translations' => ['en' => ['name' => $name]],
            'is_coach_package' => '0',
            'available_start_date' => '2026-08-01',
            'available_end_date' => '2026-10-01',
        ];
    }
}
