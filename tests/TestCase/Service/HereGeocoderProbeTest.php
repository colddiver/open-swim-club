<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use HereGeocoding\Service\HereGeocoderService;

/**
 * The geocoding probe tells a treasurer why a lookup failed, not just that it did.
 *
 * The provider is stood in for with mocked HTTP answers; nothing here reaches the network.
 */
class HereGeocoderProbeTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Geocoding.here.apikey', 'a-saved-key');
    }

    protected function tearDown(): void
    {
        Client::clearMockResponses();
        Configure::write('Geocoding.here.apikey', '');
        parent::tearDown();
    }

    public function testNoKeyIsSaidSoWithoutAsking(): void
    {
        Configure::write('Geocoding.here.apikey', '');
        $this->assertSame('missing', (new HereGeocoderService())->probe()['problem']);
    }

    public function testAWorkingKeyNamesWhatTheProviderFound(): void
    {
        $this->answer(200, '{"items":[{"title":"Parliament Hill, Ottawa, ON K1A 0A9, Canada"}]}');
        $result = (new HereGeocoderService())->probe();
        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('Parliament Hill', $result['sample']);
    }

    public function testEachRefusalIsToldApart(): void
    {
        $answers = [
            401 => ['invalid', '{"error":"Unauthorized","error_description":"apiKey invalid. apiKey not found."}'],
            403 => ['invalid', '{"error":"Forbidden"}'],
            429 => ['quota', '{"title":"Too Many Requests"}'],
            500 => ['error', '{"title":"Internal Server Error"}'],
        ];
        foreach ($answers as $status => [$expected, $body]) {
            Client::clearMockResponses();
            $this->answer($status, $body);
            $result = (new HereGeocoderService())->probe();
            $this->assertFalse($result['ok'], (string)$status);
            $this->assertSame($expected, $result['problem'], (string)$status);
            $this->assertNotSame('', $result['detail'], (string)$status);
        }
    }

    public function testAnEmptyAnswerForAFamousAddressIsAnError(): void
    {
        $this->answer(200, '{"items":[]}');
        $this->assertSame('error', (new HereGeocoderService())->probe()['problem']);
    }

    private function answer(int $status, string $body): void
    {
        // The query string carries the key and the address; the trailing wildcard matches on the
        // endpoint alone.
        Client::addMockResponse(
            'GET',
            'https://geocode.search.hereapi.com/v1/geocode/*',
            new Response(['HTTP/1.1 ' . $status, 'Content-Type: application/json'], $body),
        );
    }
}
