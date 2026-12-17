<?php
declare(strict_types=1);

namespace Proffer\Exception;

use RuntimeException;

/**
 * A picture whose metadata could not be taken out, so it was not kept.
 */
class UncleanImageException extends RuntimeException
{
}
