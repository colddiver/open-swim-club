<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\SeasonDescription;
use App\Service\Season\SeasonWizardValidator;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * A new season from a template and a description of the changes (Docs/ai-assistance.md, 7.1):
 * what is sent, what comes back into the wizard, and the summary shown before it opens.
 */
class SeasonDescriptionTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b962900-0000-4000-8000-000000000001';
    private const COACH = '9b962900-0000-4000-8000-000000000002';
    private const SEASON = 96291;
    private const PLACE = 96291;
    private const GROUP = 96291;
    private const FEE_TYPE = 96291;
    private const FEE = 96291;
    private const PACKAGE = 96291;
    private const PRACTICE = 96291;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $c = ConnectionManager::get('test');
        $settings = ['full_base_url' => 'http://localhost', 'locales' => '["en","fr"]',
            'ai_connection_1_type' => 'fixture', 'ai_connection_1_model' => 'fixture-model',
            'ai_category_extraction' => '{"connection":1}'];
        foreach ($settings as $k => $v) {
            $c->insert('site_settings', ['setting_key' => $k, 'setting_value' => $v]);
        }
        foreach ([[self::ADMIN, 'sd-admin', 'user', 'Sd'], [self::COACH, 'sd-coach', 'user', 'Corinne']] as [$id, $name, $role, $first]) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.invalid', 'password' => 'x',
                'role' => $role, 'is_superuser' => 0, 'active' => 1, 'first_name' => $first, 'last_name' => 'Tremblay-Test',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('places', ['id' => self::PLACE, 'is_used_for_season_practices' => 1,
            'is_used_for_club_events' => 0, 'hourly_rental_rate' => 80, 'lanes' => 6]);
        $c->insert('club_practice_groups', ['id' => self::GROUP, 'sort_order' => 1]);
        $c->insert('club_fee_types', ['id' => self::FEE_TYPE, 'code' => 'SD_CLUB', 'applies_to' => 'swimmer', 'is_governing_body_fee' => 0]);
        $c->insert('seasons', ['id' => self::SEASON, 'start_date' => '2026-01-05', 'end_date' => '2026-03-27']);
        $c->insert('club_fee_schedules', ['id' => self::FEE, 'club_fee_type_id' => self::FEE_TYPE, 'season_id' => self::SEASON,
            'amount' => 100, 'non_refundable_amount' => 0]);
        $c->insert('season_membership_packages', ['id' => self::PACKAGE, 'season_id' => self::SEASON, 'fee' => 220,
            'is_coach_package' => 0, 'available_start_date' => '2025-12-01', 'available_end_date' => '2026-01-31',
            'validity_start_date' => '2026-01-05', 'validity_end_date' => '2026-03-27']);
        $c->insert('season_membership_package_fees', ['season_membership_package_id' => self::PACKAGE, 'club_fee_schedule_id' => self::FEE, 'sort_order' => 0]);
        $c->insert('season_membership_package_practice_groups', ['season_membership_package_id' => self::PACKAGE, 'club_practice_group_id' => self::GROUP]);
        $c->insert('season_practices', ['id' => self::PRACTICE, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => '2026-01-06', 'start_time' => '18:00:00', 'end_time' => '19:30:00',
            'lanes' => '[1,2]', 'is_cancelled' => 0, 'is_not_regular_datetime' => 0]);
        $c->insert('club_practice_groups_season_practices', ['club_practice_group_id' => self::GROUP, 'season_practice_id' => self::PRACTICE]);
        $c->insert('club_coaches', ['season_id' => self::SEASON, 'user_id' => self::COACH, 'fee' => 30, 'fee_type' => 'hourly']);
        foreach (
            [
                ['Seasons', self::SEASON, 'name', 'Winter 2026', 'Hiver 2026'],
                ['Places', self::PLACE, 'name', 'Test Lido Pool', 'Piscine Lido'],
                ['ClubPracticeGroups', self::GROUP, 'name', 'Test Masters', 'Maîtres test'],
                ['ClubFeeTypes', self::FEE_TYPE, 'description', 'Club membership', 'Adhésion au club'],
                ['SeasonMembershipPackages', self::PACKAGE, 'name', 'Masters swim', 'Nage des maîtres'],
            ] as [$model, $id, $field, $en, $fr]
        ) {
            foreach (['en' => $en, 'fr' => $fr] as $locale => $content) {
                $c->insert('content_translations', ['locale' => $locale, 'model' => $model, 'foreign_key' => $id,
                    'field' => $field, 'content' => $content]);
            }
        }
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    public function testTheDescriptionChangesTheTemplateAndTheChangesAreShownFirst(): void
    {
        FixtureProvider::queue(SeasonDescription::TASK, (string)json_encode($this->answer()));

        $this->start('Masters moves to Thursday; the package goes up to $260; add a Juniors package at $120 for the Juniors Elite group. And a social every month.');

        $this->assertRedirect('/admin/season/seasons/described');
        $request = FixtureProvider::$received[0];
        $this->assertSame('extraction', $request->category);
        $this->assertStringContainsString('"Test Masters"', $request->prompt);
        $this->assertStringContainsString('"day": "tuesday"', $request->prompt, 'the template, as a document');
        $this->assertStringContainsString('<description>' . "\n" . 'Masters moves to Thursday', $request->prompt);
        $this->assertStringNotContainsString('Tremblay-Test', $request->prompt, 'no coach or member is sent');
        $this->assertStringNotContainsString('Corinne', $request->prompt);

        $wizard = (array)$_SESSION['SeasonWizard'];
        $this->assertSame([4], array_keys($wizard['step3']['days']), 'Tuesday’s practice is now on Thursday');
        $slot = $wizard['step3']['days'][4]['slots'][0];
        $this->assertSame([(string)self::PLACE, '18:00', '19:30', [(string)self::GROUP], '[1,2]'], [
            (string)$slot['place_id'], $slot['start_time'], $slot['end_time'], $slot['practice_group_ids'], $slot['lanes'],
        ]);
        $packages = $wizard['step4']['packages'];
        $this->assertSame(['260', '120'], array_column($packages, 'fee'));
        $this->assertSame('Juniors', $packages[1]['_translations']['en']['name']);
        $this->assertSame([], $packages[1]['practice_group_ids'], 'the group the club does not have is refused');
        $this->assertSame([0], $packages[1]['fee_schedule_idxs']);
        $this->assertCount(1, $wizard['step6']['coaches'], 'step 6 carried over from the template as it was');
        $this->assertSame('2027-01-04', $wizard['step1']['start_date']);

        $this->session(['Auth' => $this->admin(), 'SeasonWizard' => $wizard, 'SeasonWizardDescribed' => $_SESSION['SeasonWizardDescribed']]);
        $this->get('/admin/season/seasons/described');
        $this->assertResponseOk();
        $this->assertResponseContains('Step 3: Practice Schedule');
        $this->assertResponseContains('day: tuesday → thursday');
        $this->assertResponseContains('Added: Juniors');
        $this->assertResponseContains('fee: 220 → 260');
        $this->assertResponseContains('“Juniors Elite”', 'the refused name is said');
        $this->assertResponseContains('Recurring events are set up on step 5.');
        $this->assertResponseContains('Step 4: package &quot;Juniors&quot; is missing a &quot;From&quot; availability date.', 'the wizard’s own checks');
        $this->assertResponseContains('Moved Masters to Thursday');
    }

    public function testAnAddedPracticeIsAddedAndTheRestIsKept(): void
    {
        $text = fn(string $en, string $fr): array => ['en' => $en, 'fr' => $fr];
        FixtureProvider::queue(SeasonDescription::TASK, (string)json_encode([
            'season' => ['name' => $text('Winter 2026', 'Hiver 2026'), 'description' => $text('', '')],
            'removed_fees' => [], 'removed_schedule' => [], 'removed_packages' => [],
            'rows' => ['fees' => [], 'packages' => [], 'schedule' => [[
                'ref' => 'new-slot-1', 'day' => 'friday', 'start' => '19:00', 'end' => '20:30',
                'place' => 'Test Lido Pool', 'groups' => ['Test Masters'], 'lanes' => [],
                'pool_rental_per_hour' => 80, 'coaching_per_hour' => 0,
            ]]],
            'changes' => [['change' => 'Added a Friday practice', 'reason' => 'an extra practice on Friday, 7-8:30pm']],
            'not_done' => [],
        ]));

        $this->start('Add an extra practice at the Lido pool on Friday, 7-8:30pm');

        $this->assertRedirect('/admin/season/seasons/described');
        $wizard = (array)$_SESSION['SeasonWizard'];
        $this->assertSame([2, 5], array_keys($wizard['step3']['days']), 'Tuesday kept, Friday added');
        $this->assertTrue($wizard['step3']['days'][5]['enabled']);
        $friday = $wizard['step3']['days'][5]['slots'][0];
        $this->assertSame([(string)self::PLACE, '19:00', '20:30'], [(string)$friday['place_id'], $friday['start_time'], $friday['end_time']]);
        $this->assertSame(['220.00'], array_column($wizard['step4']['packages'], 'fee'), 'the package as it was');
    }

    public function testAnAnswerThatFailsTheCheckLeavesTheTemplateAndSaysWhy(): void
    {
        FixtureProvider::queue(SeasonDescription::TASK, (string)json_encode(['season' => []]));

        $this->start('Masters moves to Thursday.');

        $this->assertRedirect('/admin/season/seasons/wizard/1');
        $this->assertSame([2], array_keys($_SESSION['SeasonWizard']['step3']['days']));
        $this->assertFlashElement('flash/warning');
        $this->assertFlashMessageContains('It said:');
    }

    public function testARefusedFormShowsAgainWithTheTemplateChosen(): void
    {
        $this->session(['Auth' => $this->admin()]);
        $this->enableCsrfToken();
        $this->post('/admin/season/seasons/start', [
            'mode' => 'template', 'template_season_id' => (string)self::SEASON, 'start_date' => '2027-09-06',
            'end_date' => '', 'description' => 'Add a Friday practice',
        ]);

        $this->assertResponseOk();
        $this->assertMatchesRegularExpression('/id="mode-template" value="template"\s*checked/', (string)$this->_response?->getBody(), 'still a template');
        $this->assertResponseContains('value="2027-09-06"');
        $this->assertResponseContains('Add a Friday practice');
    }

    public function testDiscardPutsTheTemplateBack(): void
    {
        FixtureProvider::queue(SeasonDescription::TASK, (string)json_encode($this->answer()));
        $this->start('Masters moves to Thursday.');
        $described = $_SESSION['SeasonWizardDescribed'];

        $this->session(['Auth' => $this->admin(), 'SeasonWizard' => $_SESSION['SeasonWizard'], 'SeasonWizardDescribed' => $described]);
        $this->enableCsrfToken();
        $this->post('/admin/season/seasons/described', ['discard' => '1']);

        $this->assertRedirect('/admin/season/seasons/wizard/1');
        $this->assertSame([2], array_keys($_SESSION['SeasonWizard']['step3']['days']), 'Tuesday again');
        $this->assertArrayNotHasKey('SeasonWizardDescribed', $_SESSION);
    }

    public function testAModelThatFailsLeavesTheTemplate(): void
    {
        FixtureProvider::queue(SeasonDescription::TASK, 'not json');

        $this->start('Masters moves to Thursday.');

        $this->assertRedirect('/admin/season/seasons/wizard/1');
        $this->assertSame([2], array_keys($_SESSION['SeasonWizard']['step3']['days']));
        $this->assertArrayNotHasKey('SeasonWizardDescribed', $_SESSION);
    }

    public function testWithoutAModelTheBoxIsNotOfferedAndADescriptionIsIgnored(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_extraction'");
        $this->session(['Auth' => $this->admin()]);
        $this->get('/admin/season/seasons/start');
        $this->assertResponseNotContains('Describe the changes');

        $this->start('Masters moves to Thursday.');

        $this->assertRedirect('/admin/season/seasons/wizard/1');
        $this->assertSame([], FixtureProvider::$received);
        $this->assertSame([2], array_keys($_SESSION['SeasonWizard']['step3']['days']));
    }

    public function testATemplateMovesTheDatesAPackageCovers(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'ai_category_extraction'");

        $this->start('');

        $package = $_SESSION['SeasonWizard']['step4']['packages'][0];
        $this->assertSame(['2027-01-04', '2027-03-26'], [$package['validity_start_date'], $package['validity_end_date']]);
        $this->assertSame([], (new SeasonWizardValidator())->errors($_SESSION['SeasonWizard']));
    }

    public function testTheBoxIsOfferedWithAModel(): void
    {
        $this->session(['Auth' => $this->admin()]);
        $this->get('/admin/season/seasons/start');

        $this->assertResponseContains('Describe the changes (optional)');
        $this->assertResponseContains('never its executives, coaches or members');
    }

    private function start(string $description): void
    {
        $this->session(['Auth' => $this->admin()]);
        $this->enableCsrfToken();
        $this->post('/admin/season/seasons/start', [
            'mode' => 'template', 'template_season_id' => self::SEASON,
            'start_date' => '2027-01-04', 'end_date' => '2027-03-26', 'description' => $description,
        ]);
    }

    private function admin(): mixed
    {
        return TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN);
    }

    /**
     * The model's answer: the template's document, changed as described.
     *
     * @return array<string, mixed>
     */
    private function answer(): array
    {
        $text = fn(string $en, string $fr): array => ['en' => $en, 'fr' => $fr];

        return [
            'season' => ['name' => $text('Winter 2026', 'Hiver 2026'), 'description' => $text('', '')],
            'removed_fees' => [],
            'removed_schedule' => [],
            'removed_packages' => [],
            'rows' => [
                'fees' => [[
                    'ref' => 'fee-0', 'fee_type' => 'SD_CLUB', 'amount' => 100, 'non_refundable_amount' => 0,
                    'non_refundable_after' => null, 'valid_from' => null, 'valid_until' => null,
                ]],
                'schedule' => [[
                    'ref' => 'slot-2-0', 'day' => 'thursday', 'start' => '18:00', 'end' => '19:30',
                    'place' => 'Test Lido Pool', 'groups' => ['Test Masters'], 'lanes' => [1, 2],
                    'pool_rental_per_hour' => 80, 'coaching_per_hour' => 0,
                ]],
                'packages' => [
                    [
                        'ref' => 'package-0', 'name' => $text('Masters swim', 'Nage des maîtres'), 'description' => $text('', ''),
                        'fee' => 260, 'for_new_swimmers' => 'any', 'included_fees' => ['fee-0'], 'groups' => ['Test Masters'],
                        'available_from' => '2026-12-03', 'available_until' => '2027-01-30', 'covers_from' => null,
                        'covers_until' => null, 'weekly_practice_limit' => null, 'total_practice_limit' => null,
                    ],
                    [
                        'ref' => 'new-package-1', 'name' => $text('Juniors', 'Juniors'), 'description' => $text('', ''),
                        'fee' => 120, 'for_new_swimmers' => 'any', 'included_fees' => ['fee-0'], 'groups' => ['Juniors Elite'],
                        'available_from' => null, 'available_until' => null, 'covers_from' => null,
                        'covers_until' => null, 'weekly_practice_limit' => null, 'total_practice_limit' => null,
                    ],
                ],
            ],
            'changes' => [
                ['change' => 'Moved Masters to Thursday', 'reason' => 'Masters moves to Thursday'],
                ['change' => 'Raised the Masters package to 260', 'reason' => 'the package goes up to $260'],
            ],
            'not_done' => ['Recurring events are set up on step 5.'],
        ];
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $c->execute("DELETE FROM ai_runs WHERE task = '" . SeasonDescription::TASK . "'");
        $c->execute('DELETE FROM club_coaches WHERE season_id = ' . self::SEASON);
        $c->execute('DELETE FROM club_practice_groups_season_practices WHERE season_practice_id = ' . self::PRACTICE);
        $c->execute('DELETE FROM season_practices WHERE id = ' . self::PRACTICE);
        $c->execute('DELETE FROM season_membership_package_practice_groups WHERE season_membership_package_id = ' . self::PACKAGE);
        $c->execute('DELETE FROM season_membership_package_fees WHERE season_membership_package_id = ' . self::PACKAGE);
        $c->execute('DELETE FROM season_membership_packages WHERE id = ' . self::PACKAGE);
        $c->execute('DELETE FROM club_fee_schedules WHERE id = ' . self::FEE);
        $c->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $c->execute('DELETE FROM club_fee_types WHERE id = ' . self::FEE_TYPE);
        $c->execute('DELETE FROM club_practice_groups WHERE id = ' . self::GROUP);
        $c->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $c->execute("DELETE FROM content_translations WHERE foreign_key = 96291 AND model IN ('Seasons','Places','ClubPracticeGroups','ClubFeeTypes','SeasonMembershipPackages')");
        $c->execute("DELETE FROM users WHERE id IN ('" . self::ADMIN . "','" . self::COACH . "')");
        $c->execute("DELETE FROM site_settings WHERE setting_key IN ('full_base_url','locales','ai_connection_1_type','ai_connection_1_model','ai_category_extraction')");
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
