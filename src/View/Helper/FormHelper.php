<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper\FormHelper as CakeFormHelper;

/**
 * CakePHP's FormHelper, except that a post link or button to a delete, merge or clean-up action the
 * reader may not use is not drawn (AccessHelper). Loaded in place of Cake's wherever `Form` is
 * asked for.
 *
 * @property \App\View\Helper\AccessHelper $Access
 */
class FormHelper extends CakeFormHelper
{
    /**
     * @var array<string>
     */
    protected array $helpers = ['Url', 'Html', 'Access'];

    /**
     * @inheritDoc
     */
    public function postLink(string $title, array|string|null $url = null, array $options = []): string
    {
        if (!$this->Access->shows($url ?? $title)) {
            return '';
        }

        return parent::postLink($title, $url, $options);
    }

    /**
     * @inheritDoc
     */
    public function postButton(string $title, array|string $url, array $options = []): string
    {
        if (!$this->Access->shows($url)) {
            return '';
        }

        return parent::postButton($title, $url, $options);
    }
}
