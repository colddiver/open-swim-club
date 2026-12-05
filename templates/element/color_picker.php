<?php
/**
 * Reusable Pickr colour-picker initialisation script.
 *
 * Variables (passed via $this->element('color_picker', [...])):
 *   string $pickrElId  — id of the Pickr button element      (default: 'color-pickr')
 *   string $inputId    — id of the hidden value <input>       (default: 'color-value')
 *   string $displayId  — id of the display <span>             (default: 'color-display')
 *   bool   $lazyInit   — defer init until modal shown.bs.modal (default: false)
 *   string $modalId    — Bootstrap modal id (required when lazyInit=true)
 */
$pickrElId = $pickrElId ?? 'color-pickr';
$inputId   = $inputId   ?? 'color-value';
$displayId = $displayId ?? 'color-display';
$lazyInit  = $lazyInit  ?? false;
$modalId   = $modalId   ?? '';
?>
<script>
(function () {
<?php if ($lazyInit && $modalId): ?>
    var modalEl = document.getElementById('<?= h($modalId) ?>');
    var pickrEl = document.getElementById('<?= h($pickrElId) ?>');
    if (!modalEl || !pickrEl) return;

    var pickrInstance = null;
    modalEl.addEventListener('shown.bs.modal', function () {
        if (pickrInstance) return;
        var colorInput   = document.getElementById('<?= h($inputId) ?>');
        var colorDisplay = document.getElementById('<?= h($displayId) ?>');
        pickrInstance = Pickr.create({
            el: pickrEl,
            theme: 'nano',
            default: colorInput ? colorInput.value || '#000000' : '#000000',
            components: { preview: true, opacity: true, hue: true,
                interaction: { hex: true, rgba: true, input: true, save: true } }
        });
        pickrInstance.on('save', function (color) {
            var hex = color.toHEXA().toString();
            if (colorInput)   colorInput.value = hex;
            if (colorDisplay) colorDisplay.textContent = hex;
            pickrInstance.hide();
        });
        pickrInstance.on('change', function (color) {
            var hex = color.toHEXA().toString();
            if (colorInput)   colorInput.value = hex;
            if (colorDisplay) colorDisplay.textContent = hex;
        });
    });
<?php else: ?>
    var colorInput   = document.getElementById('<?= h($inputId) ?>');
    var colorDisplay = document.getElementById('<?= h($displayId) ?>');
    if (!colorInput) return;

    var pickr = Pickr.create({
        el: '#<?= h($pickrElId) ?>',
        theme: 'nano',
        default: colorInput.value || '#000000',
        components: { preview: true, opacity: true, hue: true,
            interaction: { hex: true, rgba: true, input: true, save: true } }
    });
    pickr.on('save', function (color) {
        var hex = color.toHEXA().toString();
        colorInput.value = hex;
        colorDisplay.textContent = hex;
        pickr.hide();
    });
    pickr.on('change', function (color) {
        var hex = color.toHEXA().toString();
        colorInput.value = hex;
        colorDisplay.textContent = hex;
    });
<?php endif; ?>
}());
</script>
