<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\Lib\LocalPath;
use Cake\View\Helper;

/**
 * Where Back and Cancel go, and how a link asks to be returned from.
 *
 * Most admin screens can be opened from several places: an expense from the list of expenses, and from
 * a season's books. Whoever links to one says where it should return, in `?redirect=`. The form posts
 * to its own address, so the parameter is still there when it is saved, and the controller reads it
 * with `_safeRedirect()`.
 */
class BackHelper extends Helper
{
    /** Back and Cancel: where the link that came here asked to return, or else the screen's own list. */
    public function to(string $default): string
    {
        return $this->asked() ?? $default;
    }

    /**
     * A link to another screen, which comes back to this one, with whatever it was itself asked to return to.
     *
     * @param string $fragment The part of this page to come back to, as '#coaches'.
     */
    public function from(string $url, string $fragment = ''): string
    {
        return self::with($url, $this->getView()->getRequest()->getRequestTarget() . $fragment);
    }

    /** A link for what leaves nothing to come back to here, as a delete does: on to where this one returns. */
    public function along(string $url): string
    {
        $asked = $this->asked();

        return $asked === null ? $url : self::with($url, $asked);
    }

    private function asked(): ?string
    {
        return LocalPath::from($this->getView()->getRequest()->getQuery('redirect'));
    }

    private static function with(string $url, string $return): string
    {
        [$address, $fragment] = explode('#', $url, 2) + [1 => null];

        return $address . (str_contains($address, '?') ? '&' : '?') . 'redirect=' . urlencode($return)
            . ($fragment === null ? '' : '#' . $fragment);
    }
}
