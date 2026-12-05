<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\RequestThrottle;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Http\ServerRequest;

/**
 * The counting behind every public door: a max of N lets the Nth through and refuses the
 * N+1th, a peek never counts, a success forgets the target and only the target, and the
 * visitor is whoever the proxy says accepted the connection -- not whoever the header claims.
 */
class RequestThrottleTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear('rate_limit');
    }

    protected function tearDown(): void
    {
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    public function testTheLimitRefusesTheAttemptAfterTheLast(): void
    {
        $throttle = new RequestThrottle('t', [['window' => 60, 'max' => 2]], [['window' => 60, 'max' => 10]]);
        $request = $this->request('10.0.0.1');

        $this->assertFalse($throttle->blocked($request, 'a@example.test'));
        $this->assertFalse($throttle->hit($request, 'a@example.test'), 'first');
        $this->assertFalse($throttle->hit($request, 'a@example.test'), 'second: the max itself is allowed');
        $this->assertTrue($throttle->blocked($request, 'a@example.test'), 'a peek now says no, and counts nothing');
        $this->assertTrue($throttle->hit($request, 'a@example.test'), 'third');
    }

    public function testBothBucketsCountAndEitherRefuses(): void
    {
        $throttle = new RequestThrottle('t', [['window' => 60, 'max' => 5]], [['window' => 60, 'max' => 2]]);

        // One visitor, a fresh target each time: the visitor bucket trips on the third.
        $one = $this->request('10.0.0.1');
        $this->assertFalse($throttle->hit($one, 'a@example.test'));
        $this->assertFalse($throttle->hit($one, 'b@example.test'));
        $this->assertTrue($throttle->hit($one, 'c@example.test'));

        // Many visitors, one target: the target bucket trips on the sixth.
        $throttle = new RequestThrottle('u', [['window' => 60, 'max' => 5]], [['window' => 60, 'max' => 50]]);
        for ($i = 1; $i <= 5; $i++) {
            $this->assertFalse($throttle->hit($this->request("10.0.1.$i"), 'x@example.test'), "visitor $i");
        }
        $this->assertTrue($throttle->hit($this->request('10.0.1.99'), 'x@example.test'));
    }

    public function testForgetWipesTheTargetAndLeavesTheVisitorAlone(): void
    {
        $throttle = new RequestThrottle('t', [['window' => 60, 'max' => 2]], [['window' => 60, 'max' => 3]]);
        $request = $this->request('10.0.0.1');

        $throttle->hit($request, 'a@example.test');
        $throttle->hit($request, 'a@example.test');
        $this->assertTrue($throttle->blocked($request, 'a@example.test'));

        $throttle->forget($request, 'a@example.test');
        $this->assertFalse($throttle->blocked($request, 'a@example.test'), 'the target starts over');

        // The two earlier attempts still stand against the visitor.
        $this->assertFalse($throttle->hit($request, 'b@example.test'));
        $this->assertTrue($throttle->hit($request, 'c@example.test'));
    }

    public function testPairingTheTargetWithTheVisitorKeepsStrangersOutOfEachOthersBuckets(): void
    {
        $throttle = new RequestThrottle('t', [['window' => 60, 'max' => 1]], [['window' => 60, 'max' => 50]], true);

        $this->assertFalse($throttle->hit($this->request('10.0.0.1'), 'member'));
        $this->assertTrue($throttle->blocked($this->request('10.0.0.1'), 'member'));
        // Somebody else guessing at the same username from elsewhere has not locked the member out.
        $this->assertFalse($throttle->blocked($this->request('10.0.0.2'), 'member'));
    }

    public function testDoorsDoNotShareBuckets(): void
    {
        $a = new RequestThrottle('a', [['window' => 60, 'max' => 1]], [['window' => 60, 'max' => 1]]);
        $b = new RequestThrottle('b', [['window' => 60, 'max' => 1]], [['window' => 60, 'max' => 1]]);
        $request = $this->request('10.0.0.1');

        $a->hit($request, 'x@example.test');
        $this->assertTrue($a->blocked($request, 'x@example.test'));
        $this->assertFalse($b->blocked($request, 'x@example.test'));
    }

    public function testTheVisitorIsTheLastHopTheProxyAccepted(): void
    {
        // Behind one proxy the real client is the last entry: everything before it is what
        // the client sent and is free to forge.
        $forged = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '172.16.0.2', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.9'],
        ]);
        $this->assertSame('203.0.113.9', RequestThrottle::resolveClientIp($forged));

        $plain = new ServerRequest(['environment' => ['REMOTE_ADDR' => '172.16.0.2', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9']]);
        $this->assertSame('203.0.113.9', RequestThrottle::resolveClientIp($plain));

        $junk = new ServerRequest(['environment' => ['REMOTE_ADDR' => '172.16.0.2', 'HTTP_X_FORWARDED_FOR' => 'not-an-address']]);
        $this->assertSame('172.16.0.2', RequestThrottle::resolveClientIp($junk), 'a malformed header falls back to the peer');

        $direct = new ServerRequest(['environment' => ['REMOTE_ADDR' => '127.0.0.1']]);
        $this->assertSame('127.0.0.1', RequestThrottle::resolveClientIp($direct));
    }

    private function request(string $clientIp): ServerRequest
    {
        return new ServerRequest(['environment' => ['REMOTE_ADDR' => $clientIp]]);
    }
}
