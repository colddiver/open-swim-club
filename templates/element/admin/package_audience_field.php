<?php
/**
 * Who a package is for. Three answers, so not a switch: one that is for anybody came out of a switch
 * as one for returning swimmers.
 *
 * @var \App\View\AppView $this
 */
echo $this->Form->control('is_for_new_swimmers', [
    'type' => 'select',
    'label' => __('Available To'),
    'options' => ['1' => __('New members'), '0' => __('Returning members')],
    'empty' => __('All members'),
    'help' => __('New members pay the governing-body registration fee; returning members are already registered for this swim year. A swimmer is only offered the packages that are for them.'),
]);
