<?php
/**
 * The running subtotal under the articles of a registration or a group order, and the script that
 * keeps it (webroot/js/osc-variant-picker.js).
 *
 * @var \App\View\AppView $this
 */

use Cake\I18n\I18n;
use Cake\I18n\Number;
?>
<div class="alert alert-secondary py-2 small mb-3" id="store-subtotal-alert">
    <?= __('Store subtotal:') ?>
    <?= $this->Html->tag('strong', $this->Number->currency(0), [
        'id' => 'store-subtotal',
        'data-locale' => str_replace('_', '-', I18n::getLocale()),
        'data-currency' => Number::getDefaultCurrency(),
    ]) ?>
</div>
<?= $this->Html->script('osc-variant-picker', ['defer' => true]) ?>
