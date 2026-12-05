<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\StripeService;
use App\Test\TestCase\AppTestCase;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RuntimeException;

/**
 * The SDK's `stripe-notice` warnings go to the log, only for the length of a call into it.
 *
 * The filter used to be installed once, process-wide, when the service was first built. Under
 * PHPUnit that outlived the test that built it -- the first integration test to load a page
 * touching Stripe was reported as risky for leaving an error handler behind -- and the handler it
 * had captured as "previous" went on receiving errors for the rest of the run.
 */
class StripeServiceNoticesTest extends AppTestCase
{
    /**
     * @var list<string>
     */
    private array $passedOn = [];

    #[WithoutErrorHandler]
    public function testBuildingTheServiceLeavesTheErrorHandlerAlone(): void
    {
        $before = $this->currentHandler();

        new StripeService();

        $this->assertSame($before, $this->currentHandler());
    }

    #[WithoutErrorHandler]
    public function testAProviderNoticeIsTakenAndAnythingElseIsPassedOn(): void
    {
        set_error_handler(function (int $severity, string $message): bool {
            $this->passedOn[] = $message;

            return true;
        });

        try {
            [$sdkNotice, $ownWarning] = $this->callSdk(function (): array {
                $filter = $this->currentHandler();

                return [
                    $filter(E_USER_WARNING, 'Received a notice', '/app/vendor/stripe/stripe-php/lib/ApiRequestor.php', 1),
                    $filter(E_USER_WARNING, 'Something of ours', '/app/src/Service/Thing.php', 1),
                ];
            });
        } finally {
            restore_error_handler();
        }

        $this->assertTrue($sdkNotice, 'the SDK notice is handled, so it never reaches the page');
        $this->assertTrue($ownWarning, 'the previous handler took ours and said so');
        $this->assertSame(['Something of ours'], $this->passedOn, 'only the warning from outside the SDK is passed on');
    }

    #[WithoutErrorHandler]
    public function testTheFilterIsRemovedAfterTheCallEvenWhenItThrows(): void
    {
        $before = $this->currentHandler();

        try {
            $this->callSdk(static fn() => throw new RuntimeException('The provider said no.'));
            $this->fail('The exception should have reached the caller.');
        } catch (RuntimeException $e) {
            $this->assertSame('The provider said no.', $e->getMessage());
        }

        $this->assertSame($before, $this->currentHandler());
    }

    /**
     * StripeService::sdk() is private: every caller is a method that talks to Stripe for real.
     */
    private function callSdk(callable $call): mixed
    {
        $service = new StripeService();

        return (fn() => $this->sdk($call))->call($service);
    }

    private function currentHandler(): ?callable
    {
        $handler = set_error_handler(static fn(): bool => false);
        restore_error_handler();

        return $handler;
    }
}
