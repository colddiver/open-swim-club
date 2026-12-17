<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper\FormHelper as CakeFormHelper;

/**
 * CakePHP's FormHelper, except that a post link or button to a delete, merge or clean-up action the
 * reader may not use is not drawn (AccessHelper). Loaded in place of Cake's wherever `Form` is
 * asked for.
 *
 * A control also takes `help`: a sentence, in plain text, shown under the field. And a password box is
 * always empty.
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
    public function control(string $fieldName, array $options = []): string
    {
        $help = (string)($options['help'] ?? '');
        unset($options['help']);
        if ($help !== '') {
            $id = ($options['id'] ?? $this->_domId($fieldName)) . '-help';
            $options['aria-describedby'] = $id;
            $options['templateVars']['help'] = '<div class="form-text" id="' . h($id) . '">' . h($help) . '</div>';
        }

        return parent::control($fieldName, $options);
    }

    /**
     * A control takes its value from the record the form is for, and what an account holds under
     * `password` is the hash: it went into the page, and back as the new password with the form.
     *
     * @param string $fieldName The field.
     * @param array<string, mixed> $options Its attributes.
     */
    public function password(string $fieldName, array $options = []): string
    {
        unset($options['val']);

        return (string)parent::__call('password', [$fieldName, ['value' => ''] + $options]);
    }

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
