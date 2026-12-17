<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Meet;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Whoever leaves the meet manager to change something comes back to the page of it they left, and the
 * meet's own page still knows the season manager it was opened from.
 */
class BackToTheMeetManagerTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ID = 99821;
    private const USER = '9b998210-0000-4000-8000-000000000001';
    private const MEETS = '/admin/meet/meets/';
    private const SEASON_MANAGER = '/admin/season/season-manager/meets/7';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('swim_courses', ['id' => self::ID]);
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->insert('places', ['id' => self::ID, 'place_type_id' => 1]);
        $c->insert('meets', [
            'id' => self::ID, 'is_externally_hosted' => 0, 'has_club_registration' => 1, 'place_type_id' => 1,
            'place_id' => self::ID, 'swim_course_id' => self::ID, 'start_datetime' => '2027-02-13 07:30:00',
            'end_datetime' => '2027-02-14 12:00:00', 'is_published' => 1, 'age_rule' => 'age_on_dec31',
        ]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        $c->insert('users', [
            'id' => self::USER, 'username' => 'back-to-meet', 'email' => 'back-to-meet@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Back', 'last_name' => 'Tester', 'date_of_birth' => '1990-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->signIn();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /** @return array<string, array{string, string}> Page of the manager, and what it opens. */
    public static function links(): array
    {
        $id = self::ID;

        return [
            'an email to the swimmers' => [self::MEETS . 'registrations/' . $id, '/admin/email/campaigns/add'],
            'an email to the volunteers' => [self::MEETS . 'volunteers/' . $id, '/admin/email/campaigns/add'],
            'an expense' => [self::MEETS . 'finances/' . $id, '/admin/season/expenses/add'],
            'the pool' => [self::MEETS . 'view/' . $id, '/admin/places/view/' . $id],
            'the course' => [self::MEETS . 'view/' . $id, '/admin/swim/courses/view/' . $id],
            'the quick editor' => [self::MEETS . 'view/' . $id, self::MEETS . 'edit/' . $id],
        ];
    }

    #[DataProvider('links')]
    #[WithoutErrorHandler]
    public function testWhatAPageOpensComesBackToIt(string $page, string $opens): void
    {
        $this->get($page);
        $this->assertResponseOk();
        $found = preg_match('~href="(' . preg_quote($opens, '~') . '\?[^"]*)"~', (string)$this->_response->getBody(), $link);
        $this->assertSame(1, $found, $page . ' links to ' . $opens);

        $this->signIn();
        $this->get(html_entity_decode($link[1]));

        $this->assertResponseOk();
        $this->assertResponseRegExp('~href="' . preg_quote($page, '~') . '" class="btn btn-outline-secondary~');
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function saves(): array
    {
        return [
            'the meet' => [self::MEETS . 'edit/' . self::ID, ['name' => 'Winter Meet']],
            'the pool' => ['/admin/places/edit/' . self::ID, ['name' => 'Back Pool']],
            'the course' => ['/admin/swim/courses/edit/' . self::ID, ['name' => 'Back Course']],
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('saves')]
    #[WithoutErrorHandler]
    public function testSavingComesBack(string $address, array $data): void
    {
        $here = self::MEETS . 'manage/' . self::ID;
        $this->post($address . '?redirect=' . urlencode($here), $data);

        $this->assertRedirectEquals($here);
    }

    /** An email that cannot go leaves the form as it was opened, for this meet and with its way back. */
    #[WithoutErrorHandler]
    public function testAnEmailThatDoesNotGoKeepsItsMeet(): void
    {
        $address = '/admin/email/campaigns/add?recipient_type=swimmers&meet_id=' . self::ID
            . '&redirect=' . urlencode(self::MEETS . 'registrations/' . self::ID);
        $this->post($address, ['email_template_id' => 0]);

        $this->assertRedirectEquals($address);
    }

    /** The results on a meet's page are sorted by stroke, which failed on a site with no stroke set up. */
    #[WithoutErrorHandler]
    public function testAMeetOpensBeforeAnyStrokeIsSetUp(): void
    {
        $this->assertSame([], TableRegistry::getTableLocator()->get('SwimStrokes')->find()->all()->toList());

        $this->get(self::MEETS . 'view/' . self::ID);

        $this->assertResponseOk();
    }

    /** From the season manager to the meet, on to its manager, and back by the arrow: the season is not lost. */
    #[WithoutErrorHandler]
    public function testTheMeetRemembersTheSeasonManagerWhileItIsManaged(): void
    {
        $view = self::MEETS . 'view/' . self::ID;
        $back = 'href="' . self::SEASON_MANAGER . '" class="btn btn-outline-secondary"';
        $this->get($view . '?redirect=' . urlencode(self::SEASON_MANAGER));
        $this->assertResponseContains($back);
        $kept = ['WizardExit' => $_SESSION['WizardExit']];

        $from = [
            self::MEETS . 'finances/' . self::ID => true,
            '/admin/swim/meet-import/' . self::ID => true,
            '/admin/places/view/3?redirect=' . urlencode($view) => true,
            self::MEETS . 'manage/' . self::ID . '9' => false,
            '/admin/meet/meets' => false,
        ];
        foreach ($from as $page => $remembers) {
            $this->signIn($kept);
            $this->configRequest(['headers' => ['Referer' => 'http://localhost' . $page]]);
            $this->get($view);
            $this->assertResponseOk();
            if ($remembers) {
                $this->assertResponseContains($back, 'from ' . $page);
            } else {
                $this->assertResponseNotContains($back, 'from ' . $page);
            }
        }
    }

    /** @param array<string, mixed> $more */
    private function signIn(array $more = []): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::USER)] + $more);
        $this->enableCsrfToken();
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        foreach (['meets', 'places', 'swim_courses'] as $table) {
            $c->deleteQuery($table)->where(['id' => self::ID])->execute();
        }
        $c->deleteQuery('content_translations')->where(['foreign_key' => (string)self::ID])->execute();
        $c->deleteQuery('users')->where(['id' => self::USER])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }
}
