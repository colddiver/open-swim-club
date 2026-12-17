<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use App\View\AppView;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\Http\Session;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Cake\TestSuite\IntegrationTestTrait;
use HereGeocoding\Service\HereGeocoderService;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * An address is what HERE says it is, and a member saves only their own (plugin audit G-M1 to G-M3).
 *
 * Locations are shared rows, keyed by HERE id. The browser used to send the item it was shown and
 * have it saved, so a forged item for a real id became everybody's copy; an error answer from HERE
 * was saved as an address; and any id posted to the account form was saved and read back, which
 * listed every family's address. HERE is stood in for with mocked answers.
 */
class HereGeocodingAddressTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEMBER = '9b970000-0000-4000-8000-000000000001';
    private const OWN = 970001;
    private const OTHER = 970002;
    private const HERE_ID = 'here:test:9b97';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        Configure::write('Geocoding.here.apikey', 'a-saved-key');
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach ([self::OWN, self::OTHER] as $id) {
            $conn->insert('locations', ['id' => $id, 'result_type' => 'manual']);
        }
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'geo-member', 'email' => 'geo-member@example.test',
            'password' => (new DefaultPasswordHasher())->hash('a-real-password'), 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Geo', 'last_name' => 'Member', 'date_of_birth' => '1990-01-01',
            'location_id' => self::OWN, 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }

    protected function tearDown(): void
    {
        Client::clearMockResponses();
        Configure::write('Geocoding.here.apikey', '');
        $this->wipe();
        parent::tearDown();
    }

    public function testAnErrorFromHereIsNotAnAddress(): void
    {
        $this->answer(429, '{"title":"Too Many Requests","status":429}');

        $service = new HereGeocoderService();
        $this->assertNull($service->lookup(self::HERE_ID, 'en'));
        $this->assertNull($service->fetchAndSave(self::HERE_ID, ['en']));
        $this->assertFalse(TableRegistry::getTableLocator()->get('HereGeocoding.Locations')->exists(['here_id' => self::HERE_ID]));
    }

    public function testANewAddressIsTakenFromHereByItsId(): void
    {
        $this->answer(200, json_encode([
            'id' => self::HERE_ID,
            'title' => '12 Rue Principale, Riverbend',
            'resultType' => 'houseNumber',
            'address' => ['label' => '12 Rue Principale, Riverbend, NB', 'city' => 'Riverbend', 'countryCode' => 'CAN'],
            'position' => ['lat' => 46.0878, 'lng' => -64.7782],
        ]));

        $location = (new HereGeocoderService())->fetchAndSave(self::HERE_ID, ['en']);

        $this->assertNotNull($location);
        $this->assertSame(self::HERE_ID, $location->here_id);
        $this->assertEqualsWithDelta(46.0878, (float)$location->lat, 0.0001);
    }

    public function testASessionMayUseOnlyTheAddressesItPicked(): void
    {
        $session = new Session();
        $this->assertTrue(HereGeocoderService::mayUse($session, self::OWN, self::OWN));
        $this->assertTrue(HereGeocoderService::mayUse($session, '', self::OWN));
        $this->assertFalse(HereGeocoderService::mayUse($session, self::OTHER, self::OWN));

        HereGeocoderService::rememberPicked($session, self::OTHER);
        $this->assertTrue(HereGeocoderService::mayUse($session, (string)self::OTHER, self::OWN));
    }

    #[WithoutErrorHandler]
    public function testAMemberCannotSaveSomebodyElsesAddress(): void
    {
        $this->signIn();
        $this->post('/users/update-account', ['first_name' => 'Geo', 'last_name' => 'Member', 'location_id' => self::OTHER]);

        $this->assertSame(self::OWN, $this->locationOfMember());
    }

    #[WithoutErrorHandler]
    public function testAMemberSavesTheAddressTheyPicked(): void
    {
        $this->signIn(['HereGeocoding' => ['picked' => [self::OTHER]]]);
        $this->post('/users/update-account', ['first_name' => 'Geo', 'last_name' => 'Member', 'location_id' => self::OTHER]);

        $this->assertSame(self::OTHER, $this->locationOfMember());
    }

    #[WithoutErrorHandler]
    public function testSearchesPastTheAllowanceAreNotSentToHere(): void
    {
        Configure::write('HereGeocoding.searchesPerMinute', 2);
        try {
            $this->signIn();
            $this->get('/here-geocoding/locations/autocomplete?q=12+rue');
            $this->post('/here-geocoding/locations/save', ['here_id' => '']);
            $this->assertResponseCode(400, 'saving one counts too');

            // Another session of the same account has not a new allowance.
            $this->signIn();
            $this->get('/here-geocoding/locations/autocomplete?q=12+rue');
            $this->assertResponseCode(429);
            $this->post('/here-geocoding/locations/save', ['here_id' => 'here:af:1']);
            $this->assertResponseCode(429);
            $this->post('/here-geocoding/locations/save-manual', ['street' => '12 Rue', 'city' => 'Ville']);
            $this->assertResponseCode(429);
        } finally {
            Configure::delete('HereGeocoding.searchesPerMinute');
        }
    }

    public function testTheWidgetScriptGoesOutOncePerPageWithRoutedAddresses(): void
    {
        // The plugin's own routes, which is all the element builds: the application's need every
        // plugin loaded, which a unit test has not done.
        (require ROOT . '/plugins/HereGeocoding/config/routes.php')(Router::createRouteBuilder('/'));
        $view = new AppView();
        try {
            $html = $view->element('HereGeocoding.autocomplete') . $view->element('HereGeocoding.autocomplete');
        } finally {
            Router::reload();
        }

        $this->assertSame(1, substr_count($html, 'window.hereGeo = {'));
        $this->assertStringContainsString('"autocomplete":"/here-geocoding/locations/autocomplete"', $html);
        $this->assertStringNotContainsString('&lang=', $html);
    }

    /**
     * @param array<string, mixed> $extra More session data.
     */
    private function signIn(array $extra = []): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)] + $extra);
    }

    private function locationOfMember(): int
    {
        return (int)TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)->location_id;
    }

    private function answer(int $status, string $body): void
    {
        Client::addMockResponse(
            'GET',
            'https://lookup.search.hereapi.com/v1/lookup/*',
            new Response(['HTTP/1.1 ' . $status, 'Content-Type: application/json'], $body),
        );
    }

    private function wipe(): void
    {
        $locations = TableRegistry::getTableLocator()->get('HereGeocoding.Locations');
        $ids = $locations->find()
            ->select(['id'])
            ->where(['OR' => [['Locations.id IN' => [self::OWN, self::OTHER]], ['Locations.here_id' => self::HERE_ID]]])
            ->all()
            ->extract('id')
            ->toList();
        TableRegistry::getTableLocator()->get('Users')->deleteAll(['id' => self::MEMBER]);
        if ($ids) {
            TableRegistry::getTableLocator()->get('ContentTranslations')
                ->deleteAll(['model' => 'Locations', 'foreign_key IN' => $ids]);
            $locations->deleteAll(['id IN' => $ids]);
        }
        TableRegistry::getTableLocator()->get('SiteSettings')->deleteAll(['setting_key' => 'locales']);
    }
}
