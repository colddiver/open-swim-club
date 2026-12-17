<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\PasswordPolicy;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\Validation\Validator;

/**
 * A password has to be long, and not one a breach has already handed out (audit finding F17).
 *
 * The breach half calls a network service and is switched off in the suite (see tests/bootstrap),
 * so these exercise the length rule and the shape of the check, not Have I Been Pwned itself.
 */
class PasswordPolicyTest extends AppTestCase
{
    protected function tearDown(): void
    {
        Client::clearMockResponses();
        Configure::write('Users.breachCheck', false);
        parent::tearDown();
    }

    public function testShortPasswordsAreRejectedWithACount(): void
    {
        $this->assertNotNull(PasswordPolicy::errorFor('short'));
        $this->assertNotNull(PasswordPolicy::errorFor('elevenchars'));
        $this->assertStringContainsString('12', (string)PasswordPolicy::errorFor('short'));
    }

    public function testALongEnoughPassphrasePasses(): void
    {
        $this->assertNull(PasswordPolicy::errorFor('correct horse battery staple'));
        $this->assertNull(PasswordPolicy::errorFor('twelvechars!'));
    }

    public function testTheValidatorGetsBothTheLengthRuleAndTheBreachRule(): void
    {
        $validator = PasswordPolicy::apply(new Validator());
        $this->assertNotEmpty($validator->validate(['password' => 'short']));
        $this->assertArrayHasKey('password', $validator->validate(['password' => 'short']));
        $this->assertSame([], $validator->validate(['password' => 'a-long-enough-one']));
    }

    public function testTheBreachCheckIsSkippedWhenTurnedOff(): void
    {
        // Off in the suite, so even a famously-breached password reports clean here; the point is
        // that the switch is honoured and nothing reaches the network.
        Configure::write('Users.breachCheck', false);
        $this->assertFalse(PasswordPolicy::isBreached('password'));
    }

    /** Too short is enough to refuse it: nobody is asked about it, and nobody waits for the answer. */
    public function testAPasswordTooShortIsNotLookedUp(): void
    {
        Configure::write('Users.breachCheck', true);
        $hash = strtoupper(sha1('password'));
        Client::addMockResponse(
            'GET',
            'https://api.pwnedpasswords.com/range/' . substr($hash, 0, 5),
            new Response(['HTTP/1.1 200 OK'], substr($hash, 5) . ':9'),
        );

        $errors = PasswordPolicy::apply(new Validator())->validate(['password' => 'password']);

        $this->assertSame(['minLength'], array_keys($errors['password']));
    }

    public function testALongPasswordFromABreachIsRefused(): void
    {
        Configure::write('Users.breachCheck', true);
        $hash = strtoupper(sha1('passwordpassword'));
        Client::addMockResponse(
            'GET',
            'https://api.pwnedpasswords.com/range/' . substr($hash, 0, 5),
            new Response(['HTTP/1.1 200 OK'], substr($hash, 5) . ':9'),
        );

        $errors = PasswordPolicy::apply(new Validator())->validate(['password' => 'passwordpassword']);

        $this->assertSame(['notBreached'], array_keys($errors['password']));
    }
}
