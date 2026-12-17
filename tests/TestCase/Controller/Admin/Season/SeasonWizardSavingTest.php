<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The season wizards save everything they ask, or nothing, and only over what they showed.
 */
class SeasonWizardSavingTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const NEW = '/admin/season/seasons/wizard/8';
    private const EDIT = '/admin/season/seasons/edit-wizard/' . self::NOW . '/';
    private const ADD = '/admin/season/seasons/add-practices/' . self::NOW;
    private const PLACE = 99450;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipeMore();
        $this->seedSeasons();
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('places', [
            'id' => self::PLACE, 'place_type_id' => 1, 'lanes' => 6, 'hourly_rental_rate' => 40,
            'is_used_for_season_practices' => 1,
        ]);
        $c->insert('club_practice_groups', ['id' => self::PLACE, 'sort_order' => 1, 'color' => '#123456']);
        $c->insert('club_event_types', ['id' => self::PLACE, 'icon' => 'bi-cup']);
        $c->insert('club_fee_types', ['id' => self::PLACE, 'code' => 'wiz-fee', 'is_governing_body_fee' => 0]);
        $this->called('Seasons', self::NOW, 'This season');
        $this->called('SeasonMembershipPackages', self::NOW, 'Full season');
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        $this->as(self::SUPER);
    }

    protected function tearDown(): void
    {
        $this->wipeMore();
        $this->wipeSeasons();
        parent::tearDown();
    }

    /** What the create wizard makes: every step's rows, and the practices with their lanes and groups. */
    #[WithoutErrorHandler]
    public function testASeasonIsMadeWithEverythingItsStepsSay(): void
    {
        $this->session(['SeasonWizard' => $this->answers()]);

        $this->post(self::NEW, ['_wizard_action' => 'create']);

        $this->assertFlashMessage('The season has been created successfully with all practices and events.');
        $id = $this->made();
        $this->assertNotSame(0, $id);
        $this->assertSame('9', (string)$this->value("SELECT COUNT(*) FROM season_practices WHERE season_id = $id"));
        $practice = "FROM season_practices WHERE season_id = $id ORDER BY date LIMIT 1";
        $this->assertSame('[1,2]', $this->value("SELECT lanes $practice"));
        $this->assertSame('5', (string)$this->value("SELECT lane_capacity $practice"));
        $this->assertSame('9', (string)$this->value(
            'SELECT COUNT(*) FROM club_practice_groups_season_practices g JOIN season_practices p'
            . " ON p.id = g.season_practice_id WHERE p.season_id = $id AND g.club_practice_group_id = " . self::PLACE,
        ));
        $this->assertSame('9', (string)$this->value("SELECT COUNT(*) FROM club_events WHERE season_id = $id"));
        $this->assertSame('2', (string)$this->value(
            "SELECT COUNT(*) FROM season_membership_packages WHERE season_id = $id",
        ));
        $this->assertSame('1', (string)$this->value(
            'SELECT COUNT(*) FROM season_membership_package_fees f JOIN season_membership_packages p'
            . " ON p.id = f.season_membership_package_id WHERE p.season_id = $id",
        ));
        $this->assertSame(self::EXEC, $this->value("SELECT user_id FROM club_executives WHERE season_id = $id"));
        $this->assertSame(self::COACH, $this->value("SELECT user_id FROM club_coaches WHERE season_id = $id"));
        $this->assertSame('80.00', (string)$this->value(
            "SELECT total_cost FROM season_memberships WHERE season_id = $id AND is_coach_membership = 1",
        ));
        $this->assertSame('55.00', $this->rate());
    }

    /** BUG-82. */
    #[WithoutErrorHandler]
    public function testWhatCannotBeSavedNamesItsStepAndLeavesNothing(): void
    {
        $answers = $this->answers();
        $answers['step4']['packages'][0]['fee'] = '99999999999999';
        $this->session(['SeasonWizard' => $answers]);

        $this->post(self::NEW, ['_wizard_action' => 'create']);

        $this->assertRedirectContains('/seasons/wizard/4');
        $this->assertSame(0, $this->made());
        $this->assertSame('40.00', $this->rate(), 'the rate of the pool');
        $this->assertSame($answers['step1'], $_SESSION['SeasonWizard']['step1'], 'what was typed');
    }

    /** BUG-82, the edit wizard. */
    #[WithoutErrorHandler]
    public function testAnEditThatCannotBeSavedNamesItsStepAndChangesNothing(): void
    {
        $wizard = $this->opened();
        $wizard['step1']['_translations']['en']['name'] = 'Another name';
        $wizard['step3'] = $this->answers()['step3'];
        $wizard['step4']['packages'][0]['fee'] = '99999999999999';
        $this->update($wizard);

        $this->assertRedirectContains('/edit-wizard/' . self::NOW . '/4');
        $this->assertSame('40.00', $this->rate());
        $this->assertSame('This season', $this->value(
            "SELECT content FROM content_translations WHERE model = 'Seasons' AND field = 'name' AND foreign_key = "
            . self::NOW,
        ));
    }

    /**
     * What the steps do not show is not theirs to take away: the club's fee to its governing body, the
     * packages it is part of, and a coach package's dates and audience.
     */
    #[WithoutErrorHandler]
    public function testASeasonSavedUnchangedLosesNothing(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('club_fee_types', [
            'id' => 99451, 'code' => 'wiz-body', 'applies_to' => 'club', 'is_governing_body_fee' => 1,
        ]);
        $c->insert('club_fee_schedules', [
            'id' => 99451, 'club_fee_type_id' => 99451, 'season_id' => self::NOW, 'amount' => 62,
        ]);
        $c->insert('season_membership_package_fees', [
            'season_membership_package_id' => self::NOW, 'club_fee_schedule_id' => 99451, 'sort_order' => 1,
        ]);
        $c->update('season_membership_packages', [
            'is_coach_package' => 1, 'validity_start_date' => '2026-12-05', 'validity_end_date' => '2026-12-20',
            'is_for_new_swimmers' => 0, 'expiry_date' => '2026-12-10 12:00:00',
        ], ['id' => self::NOW]);
        $package = 'SELECT CONCAT_WS(" ", validity_start_date, validity_end_date, is_for_new_swimmers, expiry_date)'
            . ' FROM season_membership_packages WHERE id = ' . self::NOW;
        $before = $this->value($package);

        $wizard = $this->opened();
        // As step 4 posts a coach's package: without what it does not ask about one.
        foreach (['validity_start_date', 'validity_end_date', 'is_for_new_swimmers'] as $field) {
            unset($wizard['step4']['packages'][0][$field]);
        }
        $this->update($wizard);

        $this->assertRedirectContains('/seasons/view/' . self::NOW);
        $this->assertSame('62.00', $this->value('SELECT amount FROM club_fee_schedules WHERE id = 99451'));
        $this->assertSame('1', (string)$this->value(
            'SELECT COUNT(*) FROM season_membership_package_fees WHERE club_fee_schedule_id = 99451',
        ));
        $this->assertSame($before, $this->value($package));
    }

    /** BUG-40: somebody else worked on the season while this wizard stood open. */
    #[WithoutErrorHandler]
    public function testAnOldWizardDoesNotUndoWhatWasDoneSince(): void
    {
        $wizard = $this->opened();
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('club_coaches', ['id' => 99451, 'user_id' => self::STRANGER, 'season_id' => self::NOW, 'fee' => 25]);
        $c->update('season_membership_packages', ['fee' => 320], ['id' => self::NOW]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');

        $this->update($wizard);

        $this->assertSame('1', (string)$this->value('SELECT COUNT(*) FROM club_coaches WHERE id = 99451'));
        $this->assertSame('320.00', $this->value('SELECT fee FROM season_membership_packages WHERE id = ' . self::NOW));
        $this->assertRedirectContains('/edit-wizard/' . self::NOW . '/8');
        $this->assertStringContainsString('changed', $this->said());
    }

    #[WithoutErrorHandler]
    public function testAWizardNobodyOvertookIsSaved(): void
    {
        $wizard = $this->opened();
        $wizard['step4']['packages'][0]['fee'] = '310';

        $this->update($wizard);

        $this->assertSame('310.00', $this->value('SELECT fee FROM season_membership_packages WHERE id = ' . self::NOW));
        $this->assertSame('1', (string)$this->value(
            'SELECT COUNT(*) FROM club_executives WHERE season_id = ' . self::NOW,
        ));
    }

    /** BUG-81: to come, with their lanes and groups, and none that is there already. */
    #[WithoutErrorHandler]
    public function testPracticesAreAddedFromTodayOnceAndWhole(): void
    {
        $first = strtotime('next monday');
        $c = ConnectionManager::get('test');
        $c->insert('season_practices', [
            'id' => 99452, 'season_id' => self::NOW, 'date' => date('Y-m-d', $first), 'start_time' => '18:00:00',
            'end_time' => '19:00:00', 'place_id' => self::PLACE, 'is_cancelled' => 1,
        ]);
        $step = $this->answers()['step3'];
        $this->get(self::ADD . '/1');
        $this->assertResponseOk();
        $this->assertResponseContains('[practice_group_ids][]');
        $this->post(self::ADD . '/1', ['_wizard_action' => 'next'] + $step);
        $this->session((array)$_SESSION);
        $this->get(self::ADD . '/2');
        $this->assertResponseOk();

        $this->post(self::ADD . '/2', ['_wizard_action' => 'create']);

        $on = 'FROM season_practices WHERE season_id = ' . self::NOW;
        $this->assertSame('0', (string)$this->value("SELECT COUNT(*) $on AND date < '" . date('Y-m-d') . "'"));
        $this->assertSame('1', (string)$this->value("SELECT COUNT(*) $on AND date = '" . date('Y-m-d', $first) . "'"));
        $next = date('Y-m-d', strtotime('+7 days', $first));
        $this->assertSame('[1,2]', $this->value("SELECT lanes $on AND date = '$next'"));
        $this->assertSame('5', (string)$this->value("SELECT lane_capacity $on AND date = '$next'"));
        $this->assertSame((string)self::PLACE, (string)$this->value(
            'SELECT club_practice_group_id FROM club_practice_groups_season_practices WHERE season_practice_id ='
            . " (SELECT id $on AND date = '$next')",
        ));
    }

    /** BUG-86: events named in another language only are not one group. */
    #[WithoutErrorHandler]
    public function testEventsWithoutANameInTheFirstLanguageAreNotOneGroup(): void
    {
        $c = ConnectionManager::get('test');
        $c->update('site_settings', ['setting_value' => '["en","fr"]'], ['setting_key' => 'locales']);
        foreach ([99453 => 'Souper', 99454 => 'Pique-nique', 99455 => '', 99456 => ''] as $id => $name) {
            $c->insert('club_events', [
                'id' => $id, 'season_id' => self::NOW, 'club_event_type_id' => self::PLACE,
                'date' => date('Y-m-d', strtotime('+20 days')), 'start_time' => '18:00:00', 'end_time' => '20:00:00',
            ]);
            if ($name !== '') {
                $this->called('ClubEvents', $id, $name, 'fr');
            }
        }

        $this->get(self::EDIT . '5');

        $this->assertResponseOk();
        $this->assertCount(4, (array)$this->viewVariable('eventGroups'));
        $this->assertContains('Souper', array_column((array)$this->viewVariable('eventGroups'), 'name'));
    }

    /** BUG-83: an age group set by hand, and the fee agreed, stay as they are. */
    #[WithoutErrorHandler]
    public function testACoachsMembershipIsNotWorkedOutAgain(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->update('season_membership_packages', ['is_coach_package' => 1], ['id' => self::NOW]);
        $c->insert('season_memberships', [
            'id' => '9cb95400-0000-4000-8000-0000000000b1', 'user_id' => self::COACH, 'season_id' => self::NOW,
            'season_membership_package_id' => self::NOW, 'is_coach_membership' => 1, 'total_cost' => 30,
            'swim_age_group_id' => 99450, 'is_cancelled' => 0,
        ]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');

        $this->update($this->opened());

        $this->assertFlashMessage('The season has been updated successfully.');
        $this->assertSame('99450|30.00', $this->value(
            "SELECT CONCAT(swim_age_group_id, '|', total_cost) FROM season_memberships WHERE user_id = '"
            . self::COACH . "'",
        ));
    }

    /** The date chosen on step 3 came back as the word "custom", and was then taken for today. */
    #[WithoutErrorHandler]
    public function testTheDateTheScheduleAppliesFromIsKept(): void
    {
        $wizard = $this->opened();
        $from = date('Y-m-d', strtotime('+30 days'));
        $wizard['step3'] = $this->answers()['step3'] + [
            'regenerate_practices' => '1', 'regenerate_from' => 'custom', 'regenerate_from_custom' => $from,
        ];
        $this->session(['SeasonWizardEdit_' . self::NOW => $wizard]);
        $this->get(self::EDIT . '3');
        $this->assertResponseOk();
        $this->assertResponseContains('value="' . $from . '"');

        $wizard['step3']['regenerate_from_custom'] = '';
        $this->update($wizard);

        $this->assertStringContainsString('Step 3', $this->said());
        $this->assertSame('0', (string)$this->value(
            'SELECT COUNT(*) FROM season_practices WHERE season_id = ' . self::NOW,
        ));
    }

    /** BUG-121. */
    #[WithoutErrorHandler]
    public function testASeasonDoesNotEndBeforeItStarts(): void
    {
        $before = $this->value('SELECT end_date FROM seasons WHERE id = ' . self::NOW);
        $wizard = $this->opened();
        $wizard['step1']['end_date'] = date('Y-m-d', strtotime('-90 days'));
        $this->update($wizard);

        $this->assertSame($before, $this->value('SELECT end_date FROM seasons WHERE id = ' . self::NOW));
        $this->assertStringContainsString('Step 1', $this->said());
    }

    /** A season an executive makes is saved, and who is on its committee is a superuser's to decide. */
    #[WithoutErrorHandler]
    public function testAnExecutivesNewSeasonAsksForItsCommittee(): void
    {
        $this->as(self::EXEC);
        $this->session(['SeasonWizard' => $this->answers()]);

        $this->post(self::NEW, ['_wizard_action' => 'create']);

        $id = $this->made();
        $this->assertGreaterThan(0, $id);
        $this->assertSame(0, (int)$this->value("SELECT COUNT(*) FROM club_executives WHERE season_id = $id"));
        $this->assertSame('add', $this->value("SELECT wants FROM club_executive_requests WHERE season_id = $id"));
        $this->assertStringContainsString('1 change to the executives waits for a superuser', $this->said());
    }

    /** Whoever is dropped from the list stays until a superuser agrees, and is asked about once. */
    #[WithoutErrorHandler]
    public function testAnExecutiveCannotDropTheOthersInTheWizard(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('club_executive_roles', ['id' => 99450]);
        foreach ([99401, 99450] as $role) {
            $c->insert('club_executives', [
                'season_id' => self::NOW, 'user_id' => self::MEMBER, 'club_executive_role_id' => $role,
            ]);
        }
        $this->as(self::EXEC);

        foreach ([1, 2] as $ignored) {
            $wizard = $this->opened();
            $wizard['step6']['executives'] = [['user_id' => self::EXEC, 'club_role_id' => '99450']];
            $this->update($wizard);
            unset($_SESSION['SeasonWizardEdit_' . self::NOW]);
        }

        $all = 'SELECT COUNT(*) FROM club_executives WHERE season_id = ' . self::NOW . ' AND user_id = ';
        $this->assertSame(2, (int)$this->value($all . "'" . self::MEMBER . "'"));
        $this->assertSame(
            99450,
            (int)$this->value("SELECT club_executive_role_id FROM club_executives WHERE user_id = '" . self::EXEC . "'"),
            'their own role changed, which needs no asking',
        );
        $this->assertSame(1, (int)$this->value('SELECT COUNT(*) FROM club_executive_requests'));
    }

    /**
     * @return array<string, mixed>
     */
    private function answers(): array
    {
        $start = date('Y-m-d', strtotime('first monday of january ' . (date('Y') + 1)));
        $end = date('Y-m-d', strtotime($start . ' +56 days'));

        return [
            'step1' => [
                '_translations' => ['en' => ['name' => 'Wizard season']], 'start_date' => $start, 'end_date' => $end,
                'club_liability_waiver_id' => '',
            ],
            'step2' => ['fees' => [['fee_type_id' => (string)self::PLACE, 'amount' => '12.50']]],
            'step3' => ['days' => [1 => ['enabled' => '1', 'slots' => [[
                'place_type_id' => '1', 'place_id' => (string)self::PLACE, 'start_time' => '18:00',
                'end_time' => '19:00', 'practice_group_ids' => [(string)self::PLACE], 'lanes' => '[2,1]',
                'lane_capacity' => '5', 'cost_type' => 'per_hour', 'pool_rental_fee_per_hour' => '55',
                'coaching_fee_per_hour' => '0',
            ]]]]],
            'step4' => ['packages' => [
                [
                    '_translations' => ['en' => ['name' => 'Everybody']], 'is_coach_package' => '0', 'fee' => '300',
                    'fee_schedule_idxs' => ['0'], 'available_start_date' => $start, 'available_end_date' => $end,
                ],
                ['_translations' => ['en' => ['name' => 'Coaches']], 'is_coach_package' => '1', 'fee' => '80'],
            ]],
            'step5' => ['events' => [[
                '_translations' => ['en' => ['name' => 'Coffee']], 'event_type_id' => (string)self::PLACE,
                'recurrence_mode' => 'standard', 'std_frequency' => 'weekly', 'std_interval' => '1', 'std_days' => ['1'],
                'start_time' => '19:00', 'end_time' => '20:00',
            ]]],
            'step6' => [
                'executives' => [['user_id' => self::EXEC, 'club_role_id' => '99401']],
                'coaches' => [[
                    'user_id' => self::COACH, 'fee' => '20', 'fee_type' => 'hourly', 'coach_package_id' => '1',
                ]],
            ],
            'step7' => [],
        ];
    }

    /**
     * @return array<string, mixed> The edit wizard as it opens.
     */
    private function opened(): array
    {
        $this->get(self::EDIT . '1');
        $this->assertResponseOk();

        return (array)$_SESSION['SeasonWizardEdit_' . self::NOW];
    }

    /**
     * @param array<string, mixed> $wizard
     */
    private function update(array $wizard): void
    {
        $this->session(['SeasonWizardEdit_' . self::NOW => $wizard]);
        $this->post(self::EDIT . '8', ['_wizard_action' => 'update']);
        $this->assertResponseCode(302);
    }

    private function said(): string
    {
        return implode(' ', array_column((array)($_SESSION['Flash']['flash'] ?? []), 'message'));
    }

    private function made(): int
    {
        return (int)$this->value(
            "SELECT foreign_key FROM content_translations WHERE model = 'Seasons' AND content = 'Wizard season'",
        );
    }

    private function rate(): string
    {
        return (string)$this->value('SELECT hourly_rental_rate FROM places WHERE id = ' . self::PLACE);
    }

    private function called(string $model, int $id, string $name, string $locale = 'en'): void
    {
        ConnectionManager::get('test')->insert('content_translations', [
            'model' => $model, 'foreign_key' => $id, 'field' => 'name', 'locale' => $locale, 'content' => $name,
        ]);
    }

    private function wipeMore(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $seasons = [self::NOW, $this->made()];
        foreach ($seasons as $id) {
            $c->execute(
                'DELETE FROM club_practice_groups_season_practices WHERE season_practice_id IN'
                . " (SELECT id FROM season_practices WHERE season_id = $id)",
            );
            $c->execute(
                'DELETE FROM season_membership_package_fees WHERE season_membership_package_id IN'
                . " (SELECT id FROM season_membership_packages WHERE season_id = $id)",
            );
            $tables = [
                'season_practices', 'club_events', 'season_membership_packages', 'club_fee_schedules',
                'club_executives', 'club_executive_requests', 'club_coaches', 'season_memberships',
            ];
            foreach ($tables as $table) {
                $c->execute("DELETE FROM $table WHERE season_id = $id");
            }
            $c->execute("DELETE FROM seasons WHERE id = $id");
        }
        foreach (['places', 'club_practice_groups', 'club_event_types', 'club_fee_types'] as $table) {
            $c->execute("DELETE FROM $table WHERE id IN (99450, 99451)");
        }
        $c->execute(
            "DELETE FROM content_translations WHERE foreign_key BETWEEN '99401' AND '99499' OR content IN"
            . " ('Wizard season', 'Everybody', 'Coaches', 'Coffee')",
        );
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }
}
