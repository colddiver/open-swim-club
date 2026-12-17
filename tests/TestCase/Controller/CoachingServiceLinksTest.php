<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\Swim\Dto\ParsedMeet;
use App\Service\Swim\SwimServiceRegistry;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Controller\Admin\Season\SeasonChecksFixtureTrait;
use App\Test\TestCase\Service\Swim\FakeSwimService;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use ReflectionProperty;

/**
 * A coach links a swimmer to their results elsewhere: a member of the club, a service that is on, an
 * identity that is nobody else's, and times only for what is linked.
 */
class CoachingServiceLinksTest extends AppTestCase
{
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private FakeSwimService $fake;

    /**
     * @var array<string, \App\Service\Swim\SwimServiceInterface>
     */
    private array $registered;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $c = ConnectionManager::get('test');
        $c->update('season_memberships', ['is_complete' => 1], ['user_id' => self::MEMBER]);
        $this->registered = SwimServiceRegistry::all();
        $this->fake = new FakeSwimService('fake');
        $this->services(['fake' => $this->fake]);
        $this->as(self::COACH);
    }

    protected function tearDown(): void
    {
        $this->services($this->registered);
        ConnectionManager::get('test')->execute("DELETE FROM user_swim_services WHERE user_id LIKE '9cb95400-%'");
        $this->wipeSeasons();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testACoachLinksASwimmer(): void
    {
        $this->link(self::MEMBER, 'fake', '111');
        $this->assertResponseOk();
        $this->fetch(self::MEMBER, 'fake', '111');
        $this->assertResponseOk();
        $this->assertNotSame([], $this->fake->asked);
    }

    #[WithoutErrorHandler]
    public function testOnlyAMemberIsLinkedAndOnlyToAServiceThatIsThere(): void
    {
        $this->link(self::STRANGER, 'fake', '111');
        $this->assertResponseCode(403);
        $this->link(self::MEMBER, 'made-up', '111');
        $this->assertResponseCode(409);
        $this->assertSame(0, (int)$this->value('SELECT COUNT(*) FROM user_swim_services'));
    }

    #[WithoutErrorHandler]
    public function testAnIdentityThatIsSomebodyElsesIsRefused(): void
    {
        ConnectionManager::get('test')->insert('user_swim_services', [
            'user_id' => self::STRANGER, 'service_identifier' => 'fake', 'external_id' => '111',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->link(self::MEMBER, 'fake', '111');
        $this->assertResponseCode(409);
    }

    #[WithoutErrorHandler]
    public function testTimesAreFetchedOnlyForAnIdentityThatIsLinked(): void
    {
        $this->fetch(self::MEMBER, 'fake', '222');
        $this->assertResponseCode(409);
        $this->fetch(self::STRANGER, 'fake', '222');
        $this->assertResponseCode(403);
        $this->assertSame([], $this->fake->asked);
    }

    /** A meet that could not be read was left out without a word, and "Done" was all anybody saw. */
    #[WithoutErrorHandler]
    public function testMeetsThatCouldNotBeReadAreSaid(): void
    {
        $this->link(self::MEMBER, 'fake', '111');
        $stub = new ParsedMeet('m1', 'Lost Meet', new DateTimeImmutable('2026-11-01'), null, [], 'RAC');
        $this->fake->meets = ['111' => [$stub]];
        $this->fake->meetFails = ['m1'];

        $this->fetch(self::MEMBER, 'fake', '111');
        $this->assertResponseOk();
        $this->assertSame(['Lost Meet'], json_decode((string)$this->_response?->getBody(), true)['not_read'] ?? null);

        $this->as(self::MEMBER);
        $this->post('/users/fetch-service-times', ['service_identifier' => 'fake', 'external_id' => '111']);
        $this->assertResponseOk();
        $this->assertSame(['Lost Meet'], json_decode((string)$this->_response?->getBody(), true)['not_read'] ?? null);
    }

    private function link(string $user, string $service, string $id): void
    {
        $this->post('/coaching/swimmer-service-link', [
            'swimmer_user_id' => $user, 'service_identifier' => $service, 'external_id' => $id, 'display_name' => 'Somebody',
        ]);
    }

    private function fetch(string $user, string $service, string $id): void
    {
        $this->post('/coaching/swimmer-service-fetch', [
            'swimmer_user_id' => $user, 'service_identifier' => $service, 'external_id' => $id,
        ]);
    }

    /**
     * @param array<string, \App\Service\Swim\SwimServiceInterface> $services
     */
    private function services(array $services): void
    {
        (new ReflectionProperty(SwimServiceRegistry::class, 'services'))->setValue(null, $services);
        SwimServiceRegistry::forgetSettings();
    }
}
