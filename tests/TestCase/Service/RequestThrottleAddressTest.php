<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\RequestThrottle;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The address every limit counts by: what the proxy says it is, and only when a proxy says it.
 */
class RequestThrottleAddressTest extends AppTestCase
{
    protected function tearDown(): void
    {
        Configure::delete('App.trustedProxies');
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string|null, string}>
     */
    public static function addressProvider(): array
    {
        return [
            'from a proxy on the private network' => ['172.20.0.2', null, '203.0.113.7'],
            'from the same machine' => ['127.0.0.1', null, '203.0.113.7'],
            'from a proxy over IPv6' => ['fd00::2', null, '203.0.113.7'],
            'straight from the internet' => ['198.51.100.4', null, '198.51.100.4'],
            'from the proxy that is named' => ['172.20.0.2', '172.20.0.2', '203.0.113.7'],
            'from a proxy in the network that is named' => ['172.20.0.2', '10.0.0.1, 172.20.0.0/24', '203.0.113.7'],
            'from another machine of the network' => ['10.1.2.3', '172.20.0.2', '10.1.2.3'],
            'from a public proxy that is named' => ['198.51.100.4', '198.51.100.0/24', '203.0.113.7'],
            'over IPv6 from one that is named' => ['2001:db8::5', '2001:db8::/32', '203.0.113.7'],
            'a name that is no address' => ['172.20.0.2', 'proxy, 1.2.3.4/99', '172.20.0.2'],
        ];
    }

    #[DataProvider('addressProvider')]
    public function testOnlyAProxyIsBelieved(string $from, ?string $trusted, string $expected): void
    {
        if ($trusted !== null) {
            Configure::write('App.trustedProxies', $trusted);
        }
        $request = new ServerRequest(['environment' => [
            'REMOTE_ADDR' => $from, 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.7',
        ]]);

        $this->assertSame($expected, RequestThrottle::resolveClientIp($request));
    }
}
