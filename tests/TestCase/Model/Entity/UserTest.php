<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\User;
use App\Test\TestCase\AppTestCase;
use CakeDC\Users\Model\Entity\User as PluginUser;

/**
 * An account turned into an array or JSON carries nothing that signs somebody in.
 */
class UserTest extends AppTestCase
{
    /** Our list replaces the plugin's, so a field the plugin starts to hide has to be added to it. */
    public function testHidesAllThatThePluginHides(): void
    {
        $this->assertSame([], array_values(array_diff((new PluginUser())->getHidden(), (new User())->getHidden())));
    }

    public function testASerialisedAccountHasNoTokens(): void
    {
        $user = new User(
            ['id' => 1, 'username' => 'somebody', 'token' => 'the-link-in-the-email', 'login_token' => 'the-sign-in-link'],
            ['useSetters' => false, 'guard' => false],
        );

        $json = (string)json_encode($user);

        $this->assertStringContainsString('somebody', $json);
        $this->assertStringNotContainsString('the-link-in-the-email', $json);
        $this->assertStringNotContainsString('the-sign-in-link', $json);
        $this->assertSame('the-sign-in-link', $user->login_token, 'the code itself still reads it');
    }
}
