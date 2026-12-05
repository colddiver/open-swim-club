<?php
declare(strict_types=1);

namespace App\Lib;

use RuntimeException;

/**
 * The payment provider has already sent this charge back.
 *
 * Distinct from every other reason a refund can fail, because it is the only one where the money
 * has *moved* and the site is the thing that is wrong. Told apart from the rest, it can be said
 * plainly; folded in with them it becomes "the refund was not processed", which invites somebody to
 * post a cheque for money the member already has.
 */
class ProviderAlreadyRefundedException extends RuntimeException
{
}
