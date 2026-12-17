<?php
declare(strict_types=1);

namespace App\Service\Ai\Task;

use App\Service\Ai\AiRefusedException;
use Throwable;

/**
 * The model answered, but its change broke a rule, named by `reason` so that the screen can say which.
 */
final class CodeNotEdited extends AiRefusedException
{
    public const PLACE = 'place';
    public const TOKEN = 'token';
    public const SCRIPT = 'script';
    public const ADDRESS = 'address';
    public const BROKEN = 'broken';
    public const REQUIRED = 'required';

    public function __construct(public readonly string $reason, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
