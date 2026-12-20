<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper\HtmlHelper as CakeHtmlHelper;

/**
 * CakePHP's HtmlHelper, except that a link to a delete, merge or clean-up page the reader may not
 * use is not drawn (AccessHelper). Loaded in place of Cake's wherever `Html` is asked for.
 *
 * @property \App\View\Helper\AccessHelper $Access
 */
class HtmlHelper extends CakeHtmlHelper
{
    /**
     * @var array<string>
     */
    protected array $helpers = ['Url', 'Access'];

    /**
     * @inheritDoc
     */
    public function link(array|string|null $title, array|string|null $url = null, array $options = []): string
    {
        // A name nobody has filled in yet. The link must still be there, to go and fill it in.
        $title ??= '—';
        if (!$this->Access->shows($url ?? $title)) {
            return '';
        }

        return parent::link($title, $url, $options);
    }
}
