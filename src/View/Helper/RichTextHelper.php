<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\Service\Cms\SeasonPackageList;
use App\Service\HtmlSanitizer;
use Cake\View\Helper;

/**
 * Prints what somebody wrote in a rich-text editor.
 *
 * Old text is stored with its tags encoded and has to be decoded to show, which also turns text that
 * only looks like a tag into one. So the cleaning comes after the decoding, here, whatever was or was
 * not cleaned when it was saved.
 */
class RichTextHelper extends Helper
{
    public function html(?string $stored): string
    {
        return (string)HtmlSanitizer::clean(
            html_entity_decode((string)$stored, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        );
    }

    /** The content of one of the club's pages, which may ask for the packages on sale (`{{season.packages}}`). */
    public function page(?string $stored): string
    {
        return (new SeasonPackageList())->inPage($this->html($stored));
    }
}
