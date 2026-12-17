<?php
declare(strict_types=1);

namespace App\Error;

use Cake\Http\Exception\NotFoundException;

/**
 * Nothing is at this address, and nobody is signed in: not worth a line in the log (`Error.skipLog`).
 */
class UnknownPageException extends NotFoundException
{
}
