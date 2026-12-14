<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Season;

use App\Service\Season\SeasonDocument;
use App\Test\TestCase\AppTestCase;
use Cake\I18n\I18n;

/**
 * A season wizard as a document with names, and back: what the model sees, and what code does with
 * what it returns (Docs/ai-assistance.md, section 7.1).
 */
class SeasonDocumentTest extends AppTestCase
{
    private const LOCALES = ['en', 'fr'];

    protected function setUp(): void
    {
        parent::setUp();
        I18n::setLocale('en');
    }

    public function testTheDocumentNamesWhatTheWizardHoldsAsIds(): void
    {
        $doc = $this->document()->read($this->wizard());

        $this->assertSame(['en' => 'Fall 2026', 'fr' => 'Automne 2026'], $doc['season']['name']);
        $this->assertSame([
            'ref' => 'fee-0', 'fee_type' => 'CLUB', 'amount' => 120.0, 'non_refundable_amount' => 20.0,
            'non_refundable_after' => '2026-09-15', 'valid_from' => null, 'valid_until' => null,
        ], $doc['fees'][0]);
        $this->assertSame([
            'ref' => 'slot-2-0', 'day' => 'tuesday', 'start' => '18:00', 'end' => '19:30',
            'place' => 'Riverbend Pool', 'groups' => ['Masters'], 'lanes' => [1, 2, 3],
            'pool_rental_per_hour' => 90.0, 'coaching_per_hour' => 0.0,
        ], $doc['schedule'][0]);
        $this->assertCount(1, $doc['packages'], 'the coach package is not in it');
        $this->assertSame(['fee-0', 'gov-77'], $doc['packages'][0]['included_fees']);
        $this->assertSame('no', $doc['packages'][0]['for_new_swimmers']);
        $this->assertArrayNotHasKey('step6', $doc);
        $this->assertStringNotContainsString('u-coach', (string)json_encode($doc), 'no person is in the document');
    }

    public function testAnUnchangedDocumentLeavesTheWizardAsItWas(): void
    {
        $wizard = $this->wizard();
        $document = $this->document();

        $applied = $document->apply($document->read($wizard), $wizard);

        $this->assertSame([], $applied['notes']);
        $this->assertEquals($wizard['step2'], $applied['wizard']['step2']);
        $this->assertEquals($wizard['step3'], $applied['wizard']['step3']);
        $this->assertEquals($wizard['step4'], $applied['wizard']['step4']);
        $this->assertSame($wizard['step6'], $applied['wizard']['step6']);
        $this->assertSame([], $document->changes($document->read($wizard), $document->read($applied['wizard']), $applied['refs']));
    }

    public function testAGoverningBodyFeeThePackageHadIsKeptOutsideItsYear(): void
    {
        // The new season's dates fall outside the year of fee 77, so the catalogue lacks it; the
        // wizard keeps the link without a description, and must keep it with one.
        $document = $this->document(govFees: []);
        $wizard = $this->wizard();
        $wizard['step4']['packages'][0]['fee_schedule_idxs'] = [0, 'gov:77'];
        $doc = $document->read($wizard);
        $doc['packages'][] = ['ref' => 'new-package-9', 'name' => ['en' => 'Late', 'fr' => 'Tardif'],
            'description' => ['en' => '', 'fr' => ''], 'fee' => 10, 'for_new_swimmers' => 'any',
            'included_fees' => ['gov-77'], 'groups' => [], 'available_from' => null, 'available_until' => null,
            'covers_from' => null, 'covers_until' => null, 'weekly_practice_limit' => null, 'total_practice_limit' => null];

        $applied = $document->apply($doc, $wizard);

        $this->assertSame([0, 'gov:77'], $applied['wizard']['step4']['packages'][0]['fee_schedule_idxs']);
        $this->assertSame([], end($applied['wizard']['step4']['packages'])['fee_schedule_idxs'], 'a new package may not borrow it');
        $this->assertStringContainsString('gov-77', implode(' ', $applied['notes']));
    }

    public function testChangesComeBackWithNamesResolvedAndTheUnknownRefused(): void
    {
        $wizard = $this->wizard();
        $document = $this->document();
        $doc = $document->read($wizard);
        // Masters moves to Thursday at 6, in the other pool; a new fee; the package costs more.
        $doc['schedule'][0]['day'] = 'thursday';
        $doc['schedule'][0]['place'] = 'lakeside pool';
        $doc['schedule'][0]['groups'] = ['Masters', 'Junior Elite'];
        $doc['schedule'][] = ['ref' => 'new-slot-1', 'day' => 'saturday', 'start' => '9:00', 'end' => '10:00',
            'place' => 'Harbour Lido', 'groups' => ['Maîtres'], 'lanes' => [], 'pool_rental_per_hour' => null,
            'coaching_per_hour' => null];
        array_unshift($doc['fees'], ['ref' => 'new-fee-1', 'fee_type' => 'Summer camp', 'amount' => 40,
            'non_refundable_amount' => null, 'non_refundable_after' => null, 'valid_from' => null, 'valid_until' => null]);
        $doc['fees'][] = ['ref' => 'new-fee-2', 'fee_type' => 'PARKING', 'amount' => 5,
            'non_refundable_amount' => null, 'non_refundable_after' => null, 'valid_from' => null, 'valid_until' => null];
        $doc['packages'][0]['fee'] = 260;
        $doc['packages'][0]['included_fees'] = ['fee-0', 'new-fee-1', 'gov-77', 'gov-99'];
        $doc['packages'][0]['description']['fr'] = '<p>Pour <script>x</script>tous</p>';

        $applied = $document->apply($doc, $wizard);
        $w = $applied['wizard'];

        $this->assertSame([4, 6], array_keys($w['step3']['days']), 'Tuesday is empty now, Thursday and Saturday are not');
        $thursday = $w['step3']['days'][4]['slots'][0];
        $this->assertSame(['8', 2, '[1,2,3]', ['31']], [
            (string)$thursday['place_id'], $thursday['place_type_id'], $thursday['lanes'], $thursday['practice_group_ids'],
        ], 'the pool by name in any case; the unknown group left out');
        $this->assertSame('per_hour', $thursday['cost_type'], 'fields the document does not show are kept');
        $saturday = $w['step3']['days'][6]['slots'][0];
        $this->assertSame(['', '09:00', ['31'], '0'], [
            $saturday['place_id'], $saturday['start_time'], $saturday['practice_group_ids'], $saturday['pool_rental_fee_per_hour'],
        ], 'a group named in French; a place the club does not have is left blank');

        $this->assertSame([12, 11], array_column($w['step2']['fees'], 'fee_type_id'), 'the unknown fee type is refused');
        $this->assertSame('', $w['step2']['fees'][0]['id']);
        $this->assertSame(501, $w['step2']['fees'][1]['id'], 'a kept fee keeps its row');
        $pkg = $w['step4']['packages'][0];
        $this->assertSame('260', $pkg['fee']);
        $this->assertSame([1, 0, 'gov:77'], $pkg['fee_schedule_idxs'], 'fees renumbered; the unknown one refused');
        $this->assertSame('<p>Pour tous</p>', $pkg['_translations']['fr']['description']);
        $coach = $w['step4']['packages'][1];
        $this->assertSame('1', $coach['is_coach_package']);
        $this->assertSame([1], $coach['fee_schedule_idxs'], 'the coach package follows its fee to its new place');

        $notes = implode("\n", $applied['notes']);
        $this->assertStringContainsString('“Junior Elite”', $notes);
        $this->assertStringContainsString('“Harbour Lido”', $notes);
        $this->assertStringContainsString('“PARKING”', $notes);
        $this->assertStringContainsString('gov-99', $notes);

        $summary = $document->changes($document->read($wizard), $document->read($w), $applied['refs']);
        $this->assertSame([2, 3, 4], array_keys($summary));
        $this->assertContains('Added: Summer camp — 40', $summary[2]);
        $this->assertStringContainsString('Changed: Tuesday 18:00–19:30, Riverbend Pool (Masters) (day: tuesday → thursday; place: Riverbend Pool → Lakeside Pool', implode("\n", $summary[3]));
        $this->assertStringContainsString('fee: 220 → 260', implode("\n", $summary[4]));
    }

    public function testARemovedPackageAndARowWithoutADayGo(): void
    {
        $wizard = $this->wizard();
        $document = $this->document();
        $doc = $document->read($wizard);
        $doc['packages'] = [];
        $doc['schedule'][0]['end'] = '17:00';

        $applied = $document->apply($doc, $wizard);

        $this->assertSame(['1'], array_column($applied['wizard']['step4']['packages'], 'is_coach_package'), 'only the coach package is left');
        $this->assertSame([], $applied['wizard']['step3']['days']);
        $this->assertStringContainsString('end before its start', implode(' ', $applied['notes']));
        $summary = $document->changes($document->read($wizard), $document->read($applied['wizard']), $applied['refs']);
        $this->assertSame('Removed: Age group', $summary[4][0]);
    }

    public function testTheCatalogueNamesWhatTheModelMayUse(): void
    {
        $catalogue = $this->document()->catalogue();

        $this->assertSame(['Masters', 'Juniors'], $catalogue['practice_groups']);
        $this->assertSame(['Riverbend Pool', 'Lakeside Pool'], $catalogue['places']);
        $this->assertSame(['code' => 'CLUB', 'name' => 'Club membership'], $catalogue['fee_types'][0]);
        $this->assertSame([['ref' => 'gov-77', 'name' => 'Registration', 'amount' => 45.0]], $catalogue['governing_body_fees']);
    }

    /**
     * @param array<int, array{names: array<string, string>, amount: float}>|null $govFees
     */
    private function document(?array $govFees = null): SeasonDocument
    {
        return new SeasonDocument(
            self::LOCALES,
            [31 => ['en' => 'Masters', 'fr' => 'Maîtres'], 32 => ['en' => 'Juniors', 'fr' => 'Juniors']],
            [
                7 => ['names' => ['en' => 'Riverbend Pool', 'fr' => 'Piscine Riverbend'], 'place_type_id' => 1,
                    'rate' => 90.0, 'lane_capacity' => 6],
                8 => ['names' => ['en' => 'Lakeside Pool', 'fr' => ''], 'place_type_id' => 2, 'rate' => null,
                    'lane_capacity' => null],
            ],
            [
                11 => ['code' => 'CLUB', 'names' => ['en' => 'Club membership', 'fr' => 'Adhésion au club']],
                12 => ['code' => 'CAMP', 'names' => ['en' => 'Summer camp', 'fr' => 'Camp d’été']],
            ],
            $govFees ?? [77 => ['names' => ['en' => 'Registration', 'fr' => 'Inscription'], 'amount' => 45.0]],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function wizard(): array
    {
        return [
            'step1' => [
                '_translations' => [
                    'en' => ['name' => 'Fall 2026', 'description' => '<p>Our fall season.</p>'],
                    'fr' => ['name' => 'Automne 2026', 'description' => '<p>Notre saison d’automne.</p>'],
                ],
                'start_date' => '2026-09-01', 'end_date' => '2026-12-20', 'club_liability_waiver_id' => '3',
            ],
            'step2' => ['fees' => [[
                'id' => 501, 'fee_type_id' => 11, 'amount' => '120.00', 'non_refundable_amount' => '20.00',
                'non_refundable_after' => '2026-09-15', 'valid_from' => '', 'valid_until' => '',
            ]]],
            'step3' => ['days' => [2 => ['enabled' => true, 'slots' => [[
                'place_id' => 7, 'place_type_id' => 1, 'start_time' => '18:00', 'end_time' => '19:30',
                'practice_group_ids' => [31], 'pool_rental_fee_per_hour' => 90.0, 'coaching_fee_per_hour' => 0,
                'cost_type' => 'per_hour', 'lanes' => '[1,2,3]', 'lane_capacity' => 6,
            ]]]]],
            'step4' => ['packages' => [
                [
                    'id' => 601,
                    '_translations' => [
                        'en' => ['name' => 'Age group', 'description' => '<p>For all.</p>'],
                        'fr' => ['name' => 'Groupe d’âge', 'description' => '<p>Pour tous.</p>'],
                    ],
                    'is_for_new_swimmers' => '0', 'is_coach_package' => '0', 'fee' => '220',
                    'fee_schedule_idxs' => [0, 'gov:77'], 'practice_group_ids' => [32],
                    'available_start_date' => '2026-08-01', 'available_end_date' => '2026-10-01',
                    'validity_start_date' => '', 'validity_end_date' => '',
                    'weekly_practice_limit' => '', 'total_practice_limit' => '',
                ],
                [
                    'id' => 602,
                    '_translations' => ['en' => ['name' => 'Coach', 'description' => ''], 'fr' => ['name' => 'Entraîneur', 'description' => '']],
                    'is_for_new_swimmers' => '', 'is_coach_package' => '1', 'fee' => '0',
                    'fee_schedule_idxs' => [0], 'practice_group_ids' => [],
                ],
            ]],
            'step6' => ['executives' => [['club_role_id' => 1, 'user_id' => 'u-exec']],
                'coaches' => [['user_id' => 'u-coach', 'fee_type' => 'hourly']]],
            'step7' => ['regular_product_ids' => [], 'group_product_ids' => [], 'deadline' => ''],
        ];
    }
}
