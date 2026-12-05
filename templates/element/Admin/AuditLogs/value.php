<?php
/**
 * One value from the change history, short enough for a table cell.
 *
 * @var \App\View\AppView $this
 * @var mixed $value
 */
if ($value === null || $value === '') {
    echo '<span class="text-muted">—</span>';
} elseif (is_bool($value)) {
    echo $value ? __('yes') : __('no');
} else {
    $text = is_array($value) ? (string)json_encode($value, JSON_UNESCAPED_UNICODE) : (string)$value;
    echo h(mb_strimwidth($text, 0, 200, '…'));
}
