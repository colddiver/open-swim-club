<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Finding a pool by where it is, not only by what it is called.
 *
 * Pools are named Dalplex and the Canada Games Centre, and neither name says Halifax. Somebody
 * looking for "the Halifax one" — which is how people actually hold this — had nothing they could
 * type. This is the one endpoint behind every place picker in the application, so widening it here
 * widens it everywhere: meets, practices, club events and the season and meet wizards.
 */
class PlaceAutocompleteTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9bb00000-0000-4000-8000-000000000001';
    private const GROUP = 9962;
    private const LOCATION = 9970;
    private const PLACE = 9971;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'place-admin', 'email' => 'place-admin@example.test',
            'password' => 'x', 'role' => 'admin', 'is_superuser' => 0, 'active' => 1,
            'group_id' => self::GROUP, 'first_name' => 'Place', 'last_name' => 'Admin',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        // A pool whose name says nothing about where it is — the case that prompted this.
        $conn->insert('locations', [
            'id' => self::LOCATION, 'state_code' => 'NS', 'postal_code' => 'B3H 1T8',
            // Coordinates, because the proximity check is the half a name search cannot do.
            'lat' => 44.6366, 'lng' => -63.5917,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $address = [
            'title' => '6280 South St, Halifax, NS B3H 1T8, Canada',
            'city' => 'Halifax',
            'state' => 'Nova Scotia',
        ];
        foreach ($address as $field => $content) {
            $conn->insert('content_translations', [
                'model' => 'Locations', 'foreign_key' => self::LOCATION,
                'locale' => 'en', 'field' => $field, 'content' => $content,
            ]);
        }
        $conn->insert('places', [
            'id' => self::PLACE, 'location_id' => self::LOCATION, 'lanes' => 8,
            'pool_length' => 50, 'pool_length_unit' => 'm',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('content_translations', [
            'model' => 'Places', 'foreign_key' => self::PLACE,
            'locale' => 'en', 'field' => 'name', 'content' => 'Dalplex',
        ]);

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function search(string $q): array
    {
        $this->get('/admin/places/autocomplete?q=' . rawurlencode($q));
        $this->assertResponseOk();

        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    #[WithoutErrorHandler]
    public function testAPoolIsFoundByItsTown(): void
    {
        $results = $this->search('Halifax');
        $this->assertCount(1, $results, 'the town is not in the name, and that was the whole problem');
        $this->assertSame('Dalplex', $results[0]['name']);
    }

    #[WithoutErrorHandler]
    public function testAPoolIsFoundByItsProvinceSpeltOutOrAbbreviated(): void
    {
        $this->assertCount(1, $this->search('Nova Scotia'));
        $this->assertCount(1, $this->search('NS'), 'somebody typing NS means Nova Scotia');
    }

    #[WithoutErrorHandler]
    public function testTheNameStillWorks(): void
    {
        $this->assertCount(1, $this->search('dalp'), 'and is still matched part-way and case-blind');
    }

    /**
     * The suggestion has to carry what tells two pools apart.
     */
    #[WithoutErrorHandler]
    public function testASuggestionCarriesTheLengthLanesAndAddress(): void
    {
        $found = $this->search('Dalplex')[0];
        $this->assertSame(50, $found['pool_length']);
        $this->assertSame('m', $found['pool_length_unit']);
        $this->assertSame(8, $found['lanes']);
        $this->assertSame('Halifax', $found['city']);
        $this->assertSame('Nova Scotia', $found['state']);
        $this->assertStringContainsString('Halifax', (string)$found['location_label']);
    }

    #[WithoutErrorHandler]
    public function testSomethingThatMatchesNothingFindsNothing(): void
    {
        $this->assertSame([], $this->search('Saskatoon'));
    }

    /**
     * A place the caller's list does not yet include is shown, not hidden.
     *
     * The usage used to filter, and that made the season wizard the worst place in the application
     * for creating a duplicate pool: its picker shows only places marked for season practices, so
     * one the club already had but had never marked was simply absent, and creating another was the
     * only move the screen appeared to offer.
     */
    #[WithoutErrorHandler]
    public function testAPlaceNotYetMarkedForTheCallersListStillAppears(): void
    {
        $this->get('/admin/places/autocomplete?q=Dalplex&usage=practices');
        $this->assertResponseOk();
        $results = (array)json_decode((string)$this->_response->getBody(), true);

        $this->assertCount(1, $results, 'it exists, so it must be offered rather than invented again');
        $this->assertFalse($results[0]['for_practices'], 'and it says what it is missing');
    }

    /**
     * Taking one that was only missing a tick sets the tick.
     */
    #[WithoutErrorHandler]
    public function testAnExistingPlaceCanBeAdoptedForAList(): void
    {
        $this->enableCsrfToken();
        $places = TableRegistry::getTableLocator()->get('Places');
        $this->assertFalse((bool)$places->get(self::PLACE)->is_used_for_season_practices);

        $this->post('/admin/places/adopt-for-usage', ['id' => self::PLACE, 'usage' => 'practices']);
        $this->assertResponseOk();

        $places->getEventManager();
        $this->assertTrue(
            (bool)$places->get(self::PLACE)->is_used_for_season_practices,
            'so the wizard will list it from now on',
        );
    }

    /**
     * Creating a pool where one already stands asks first.
     */
    #[WithoutErrorHandler]
    public function testQuickAddRefusesUntilTheMatchHasBeenSeen(): void
    {
        $this->enableCsrfToken();

        $this->post('/admin/places/quick-add', [
            '_translations' => ['en' => ['name' => 'Dalplex Aquatic Centre']],
        ]);
        $this->assertResponseCode(409);
        $body = (array)json_decode((string)$this->_response->getBody(), true);
        $this->assertNotEmpty($body['duplicates']);
        $this->assertSame('Dalplex', $body['duplicates'][0]['name']);
    }

    /**
     * Somebody who has seen it and means it is not blocked: two pools can share a roof.
     */
    #[WithoutErrorHandler]
    public function testQuickAddGoesAheadOnceConfirmed(): void
    {
        $this->enableCsrfToken();

        $this->post('/admin/places/quick-add', [
            '_translations' => ['en' => ['name' => 'Dalplex Aquatic Centre']],
            'confirm' => '1',
        ]);
        $this->assertResponseOk();
        $body = (array)json_decode((string)$this->_response->getBody(), true);
        $this->assertTrue($body['success']);

        ConnectionManager::get('test')->execute(
            "DELETE FROM content_translations WHERE model = 'Places' AND foreign_key = " . (int)$body['id'],
        );
        ConnectionManager::get('test')->execute('DELETE FROM places WHERE id = ' . (int)$body['id']);
    }

    /**
     * The question is answerable the instant an address is chosen, so it is asked then.
     *
     * It used to be asked only on save, which meant somebody could find the pool's website, count
     * its lanes and measure it before being told the pool was already in the list. The work was
     * wasted by the time the warning arrived.
     */
    #[WithoutErrorHandler]
    public function testTheDuplicateCheckCanBeAskedWithAnAddressAlone(): void
    {
        $this->get('/admin/places/possible-duplicates?location_id=' . self::LOCATION);
        $this->assertResponseOk();

        $body = (array)json_decode((string)$this->_response->getBody(), true);
        $this->assertCount(1, $body['duplicates'], 'the pool at that address is already recorded');
        $this->assertSame('Dalplex', $body['duplicates'][0]['name']);
        $this->assertSame(0, $body['duplicates'][0]['metres'], 'at the same spot, so nothing is guessed');
    }

    /**
     * A quick-add carrying no address at all is not an error.
     *
     * The key was read without a default, so a post that never set one raised a warning; with debug
     * on that warning printed ahead of the JSON and the browser could only say "an error occurred".
     */
    #[WithoutErrorHandler]
    public function testAQuickAddWithNoAddressStillAnswersInJson(): void
    {
        $this->enableCsrfToken();

        $this->post('/admin/places/quick-add', [
            '_translations' => ['en' => ['name' => 'A Name Nothing Shares 8741']],
        ]);
        $this->assertResponseOk();

        $body = (array)json_decode((string)$this->_response->getBody(), true);
        $this->assertTrue($body['success'] ?? false, 'the response must be JSON, and nothing else');

        ConnectionManager::get('test')->execute(
            "DELETE FROM content_translations WHERE model = 'Places' AND foreign_key = " . (int)$body['id'],
        );
        ConnectionManager::get('test')->execute('DELETE FROM places WHERE id = ' . (int)$body['id']);
    }

    /**
     * A pool found as a point of interest still shows a street.
     *
     * A geocoded location carries two renderings, and for a POI -- which is how a pool is usually
     * found, by typing its name -- `title` is only the name while the street lives in `label`. The
     * list read `title`, so exactly the pools whose name says least about where they are were the
     * ones showing no address.
     */
    #[WithoutErrorHandler]
    public function testAPointOfInterestShowsItsStreetAndNotJustItsName(): void
    {
        $this->givenAPointOfInterest();

        $found = $this->search('Dalplex')[0];
        $this->assertSame(
            '6280 South St, Halifax, NS B3H 1T8, Canada',
            $found['location_label'],
            "the venue's own name is dropped from the front; the line beside it already says it",
        );
    }

    /**
     * And is findable by that street, which the placeholder now says out loud.
     */
    #[WithoutErrorHandler]
    public function testAPoolIsFoundByItsStreet(): void
    {
        $this->givenAPointOfInterest();

        $this->assertCount(1, $this->search('South St'));
    }

    /**
     * Re-shape the fixture as the geocoder shapes a point of interest: the title is only the venue's
     * name, and the street is in the fuller label beside it.
     */
    private function givenAPointOfInterest(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute(
            "UPDATE content_translations SET content = 'Dalplex'
             WHERE model = 'Locations' AND foreign_key = " . self::LOCATION . " AND field = 'title'",
        );
        $conn->insert('content_translations', [
            'model' => 'Locations', 'foreign_key' => self::LOCATION,
            'locale' => 'en', 'field' => 'label',
            'content' => 'Dalplex, 6280 South St, Halifax, NS B3H 1T8, Canada',
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM content_translations WHERE model = 'Places' AND foreign_key = " . self::PLACE);
        $conn->execute("DELETE FROM content_translations WHERE model = 'Locations' AND foreign_key = " . self::LOCATION);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute('DELETE FROM locations WHERE id = ' . self::LOCATION);
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
