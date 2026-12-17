<?php
/**
 * The date and time pickers (webroot/js/osc-pickers.js), with their words.
 *
 * @var \App\View\AppView $this
 */
echo $this->element('script_text', ['words' => [
    'Select date…' => __('Select date…'),
    'Select time…' => __('Select time…'),
    'Select date & time…' => __('Select date & time…'),
    'Date' => __('Date'),
    'Time' => __('Time'),
    'Month' => __('Month'),
    'Year' => __('Year'),
    'Hour' => __('Hour'),
    'Minute' => __('Minute'),
    'Clear' => __('Clear'),
    'OK' => __('OK'),
]]);
echo $this->Html->script('osc-pickers');
