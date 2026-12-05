<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\SwimResultsFixtureTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The swimming sections of a member's own profile, in both languages.
 *
 * The dates on them are the ones FB-0047 is about: a date printed for a person has to be formatted
 * in the reader's language from a date, never parsed back out of text that already followed it.
 */
class ProfileSwimSectionsTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SwimResultsFixtureTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSwimResults();
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'profile_swim_test'");
        $conn->insert('site_settings', ['setting_key' => 'profile_swim_test', 'setting_value' => '1']);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ALEX)]);
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key = 'profile_swim_test'");
        $this->wipeSwimResults();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function sections(): array
    {
        return [
            'personal bests, English' => ['personal-bests', 'en', ['30.50', 'Nov 15, 2025', 'Jan 20, 2026']],
            'personal bests, French' => ['personal-bests', 'fr', ['30.50', '15 nov. 2025', '20 janv. 2026']],
            'swimmer profile, French' => ['swimmer-profile', 'fr', ['30.50', '15 nov. 2025', '2025']],
            'swimmer stats, French' => ['swimmer-stats', 'fr', ['2025']],
            'meet history, French' => ['meet-history', 'fr', ['Omnium d&#039;automne', 'Spring Classic', '30.50']],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('sections')]
    #[WithoutErrorHandler]
    public function testTheSectionRenders(string $section, string $lang, array $expected): void
    {
        $this->session(['App.lang' => $lang]);
        $this->get('/users/profile-section/' . $section);

        $this->assertResponseOk();
        foreach ($expected as $text) {
            $this->assertResponseContains($text);
        }
    }
}
