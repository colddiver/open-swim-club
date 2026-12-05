<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\StripeHealth;
use App\Service\StripeWebhookSources;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use RuntimeException;

/**
 * Telling Stripe's webhook senders from everybody else.
 *
 * What is fetched is added to what shipped, never put in its place, and a document that is not the
 * list leaves the list alone. Behind the proxy only the address nginx appended counts: anything a
 * client wrote into X-Forwarded-For itself is somebody claiming to be Stripe.
 */
class StripeWebhookSourcesTest extends AppTestCase
{
    private mixed $debugBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->debugBefore = Configure::read('debug');
        Cache::clear(StripeHealth::CACHE_CONFIG);
    }

    protected function tearDown(): void
    {
        Configure::write('debug', $this->debugBefore);
        Cache::clear(StripeHealth::CACHE_CONFIG);
        parent::tearDown();
    }

    public function testStripesAddressBehindTheProxyIsStripe(): void
    {
        Configure::write('debug', false);

        $this->assertTrue(StripeWebhookSources::sent($this->from('3.18.12.63')));
        $this->assertFalse(StripeWebhookSources::sent($this->from('93.184.216.34')));
    }

    public function testAnAddressAClientWroteItselfIsNotStripe(): void
    {
        Configure::write('debug', false);
        // The client sent `X-Forwarded-For: 3.18.12.63`; nginx appended where it really came from.
        $forged = new ServerRequest(['environment' => [
            'REMOTE_ADDR' => '172.16.0.2',
            'HTTP_X_FORWARDED_FOR' => '3.18.12.63, 93.184.216.34',
        ]]);

        $this->assertFalse(StripeWebhookSources::sent($forged));
    }

    public function testWithDebugOnAPrivateAddressCountsForTheStripeCli(): void
    {
        Configure::write('debug', true);
        $this->assertTrue(StripeWebhookSources::sent($this->from('172.16.0.9')));

        Configure::write('debug', false);
        $this->assertFalse(StripeWebhookSources::sent($this->from('172.16.0.9')));
    }

    public function testAFetchedListIsAddedToTheShippedOne(): void
    {
        $stored = StripeWebhookSources::refresh(
            fn(): string => '{"WEBHOOKS":["3.18.12.63","198.51.100.7","not-an-address"]}',
        );

        $this->assertTrue($stored);
        $addresses = StripeWebhookSources::addresses();
        $this->assertContains('198.51.100.7', $addresses);
        $this->assertContains('54.187.216.72', $addresses, 'nothing shipped is dropped');
        $this->assertNotContains('not-an-address', $addresses);
    }

    public function testADocumentThatIsNotTheListChangesNothing(): void
    {
        $this->assertFalse(StripeWebhookSources::refresh(fn(): string => '<html>Maintenance</html>'));
        $this->assertFalse(StripeWebhookSources::refresh(fn(): string => '{"WEBHOOKS":[]}'));
        $this->assertFalse(StripeWebhookSources::refresh(function (): string {
            throw new RuntimeException('connection refused');
        }));

        $this->assertSame(StripeWebhookSources::SHIPPED, StripeWebhookSources::addresses());
    }

    private function from(string $ip): ServerRequest
    {
        return new ServerRequest(['environment' => ['REMOTE_ADDR' => '172.16.0.2', 'HTTP_X_FORWARDED_FOR' => $ip]]);
    }
}
