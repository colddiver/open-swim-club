<?php
declare(strict_types=1);

namespace App\Lib;

use Cake\Http\ServerRequest;
use Cake\Routing\Router;

/**
 * Letting go of the session before a long wait.
 *
 * Whoever holds it keeps every other page of the same person waiting, so it is closed before a model or
 * another site is asked something that may take a while. What is written to it afterwards opens it again.
 */
final class HeldSession
{
    public static function release(?ServerRequest $request = null): void
    {
        // On the command line Cake only pretends to have one, and closing that would empty it.
        if (session_status() === PHP_SESSION_ACTIVE) {
            ($request ?? Router::getRequest())?->getSession()->close();
        }
    }
}
