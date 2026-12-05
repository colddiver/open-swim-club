<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\DuplicatePlaces;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Locator\LocatorInterface;
use Cake\ORM\Locator\TableLocator;
use Cake\ORM\TableRegistry;

/**
 * Whether the pool somebody is about to create already exists.
 *
 * The quick-add modal is reachable from every wizard and nothing looked before saving, so the same
 * water accumulated under several names. Distance is the test that catches what a name cannot: one
 * pool entered twice, once in each language, sits a few metres apart because that is how far a
 * geocoder spreads two renderings of one address.
 */
class DuplicatePlacesTest extends AppTestCase
{
    /** Dalplex, near enough. */
    private const LAT = 44.6366;
    private const LNG = -63.5917;

    private const HERE = 9980;
    private const FAR = 9981;
    private const PLACE_HERE = 9982;
    private const PLACE_FAR = 9983;

    private DuplicatePlaces $duplicates;

    private LocatorInterface $cliLocator;

    protected function setUp(): void
    {
        parent::setUp();
        // The locator the site runs with, not the one the command line gets: Application refuses
        // a fallback table class outside the CLI, so a table named without its plugin resolves
        // here and throws on the website. That is how FB-0042 reached production green.
        $this->cliLocator = FactoryLocator::get('Table');
        FactoryLocator::add('Table', (new TableLocator())->allowFallbackClass(false));
        $this->wipe();
        $conn = ConnectionManager::get('test');

        // One pool where we are about to add another, and one in the next province.
        $this->givenPlace(self::PLACE_HERE, self::HERE, 'Dalplex', self::LAT, self::LNG, practices: false);
        $this->givenPlace(self::PLACE_FAR, self::FAR, 'Centennial Park Pool', 46.0878, -64.7782, practices: true);

        $this->duplicates = new DuplicatePlaces();
        unset($conn);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        FactoryLocator::add('Table', $this->cliLocator);
        parent::tearDown();
    }

    /**
     * The case a name search can never catch: the same pool, entered in the other language.
     */
    public function testAPlaceAtTheSameSpotIsFoundHoweverItIsNamed(): void
    {
        $found = $this->duplicates->like(['Centre aquatique Dalhousie'], $this->aLocation(self::LAT, self::LNG));

        $this->assertCount(1, $found);
        $this->assertSame('Dalplex', $found[0]['name']);
        $this->assertLessThanOrEqual(DuplicatePlaces::NEAR_METRES, $found[0]['metres']);
    }

    public function testAPlaceInAnotherTownIsNotADuplicate(): void
    {
        $this->assertSame([], $this->duplicates->like(['Somewhere Else'], $this->aLocation(self::LAT, self::LNG + 1)));
    }

    /**
     * Name alone is enough to ask, even with no coordinates to compare.
     */
    public function testANearlyIdenticalNameIsEnoughOnItsOwn(): void
    {
        $found = $this->duplicates->like(['Dalplex Pool'], null);

        $this->assertCount(1, $found);
        $this->assertTrue($found[0]['same_name']);
        $this->assertNull($found[0]['metres'], 'nothing was compared, so nothing is claimed');
    }

    /**
     * The commonest remedy depends on what the match is already marked for, so it is reported.
     */
    public function testWhatTheMatchIsAlreadyMarkedForIsReported(): void
    {
        $found = $this->duplicates->like(['Dalplex'], null);
        $this->assertFalse($found[0]['for_practices'], 'which is why it never came up in the wizard');

        $found = $this->duplicates->like(['Centennial Park Pool'], null);
        $this->assertTrue($found[0]['for_practices']);
    }

    /**
     * Editing a place must not find itself.
     */
    public function testAPlaceIsNotItsOwnDuplicate(): void
    {
        $this->assertSame(
            [],
            $this->duplicates->like(['Dalplex'], $this->aLocation(self::LAT, self::LNG), self::PLACE_HERE),
        );
    }

    private function aLocation(float $lat, float $lng): int
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('locations', [
            'id' => 9999, 'lat' => $lat, 'lng' => $lng,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        return 9999;
    }

    private function givenPlace(int $id, int $locationId, string $name, float $lat, float $lng, bool $practices): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('locations', [
            'id' => $locationId, 'lat' => $lat, 'lng' => $lng,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('places', [
            'id' => $id, 'location_id' => $locationId,
            'is_used_for_season_practices' => $practices ? 1 : 0,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('content_translations', [
            'model' => 'Places', 'foreign_key' => $id,
            'locale' => 'en', 'field' => 'name', 'content' => $name,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $places = self::PLACE_HERE . ',' . self::PLACE_FAR;
        $conn->execute("DELETE FROM content_translations WHERE model = 'Places' AND foreign_key IN ({$places})");
        $conn->execute("DELETE FROM places WHERE id IN ({$places})");
        $conn->execute('DELETE FROM locations WHERE id IN (' . self::HERE . ',' . self::FAR . ',9999)');
        TableRegistry::getTableLocator()->clear();
    }
}
