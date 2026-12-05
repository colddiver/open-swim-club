<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Swim;

use App\Service\Swim\TimeEntryImporter;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use ReflectionMethod;

/**
 * An imported time takes its date from its meet. FB-0047's follow-up: the meet's start came out of
 * the query as a DateTime and was cast to text, which in French reads 31/08/2026 09:00 and does not
 * parse — so importing results from a French screen failed.
 */
class TimeEntryImporterMeetDateTest extends AppTestCase
{
    private const MEET = 9947;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        ConnectionManager::get('test')->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 0, 'has_club_registration' => 0, 'is_published' => 0,
            'age_rule' => 'meet_start', 'start_datetime' => '2026-08-31 09:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        I18n::setLocale('en');
        $this->wipe();
        parent::tearDown();
    }

    public function testTheMeetsDateInFrench(): void
    {
        I18n::setLocale('fr');
        $method = new ReflectionMethod(TimeEntryImporter::class, 'meetDate');

        $this->assertSame('2026-08-31', $method->invoke(new TimeEntryImporter(), self::MEET));
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->execute('DELETE FROM meets WHERE id = ' . self::MEET);
    }
}
