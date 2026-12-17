<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth\Staff;
use App\Service\HtmlSanitizer;

/**
 * What a code editor may save (widgets, widget templates, theme blocks).
 *
 * This markup is printed on every page as it is, so whoever writes it can run script for whoever is
 * signed in, superusers included. Executives use the editors for the site's content; only a
 * superuser's code is kept as typed. The wording it names is dealt with when it is filled in
 * (SiteTokens::expand()), whoever wrote it.
 */
trait CodeEditorTrait
{
    /**
     * The markup to store, saying so when something was taken out of it.
     */
    private function _codeToStore(string $posted, string $stored): string
    {
        if (Staff::isSuperuser($this->request->getAttribute('identity'))) {
            return $posted;
        }
        // Saved without a change: what a superuser wrote in it stays.
        if (str_replace("\r\n", "\n", $posted) === str_replace("\r\n", "\n", $stored)) {
            return $posted;
        }
        $clean = HtmlSanitizer::cleanCode($posted);
        if (!HtmlSanitizer::sameMeaning($posted, $clean)) {
            $this->Flash->warning(
                __('Scripts, forms, styles and comments can only be saved by a superuser, so they were removed.'),
            );
        }

        return $clean;
    }
}
