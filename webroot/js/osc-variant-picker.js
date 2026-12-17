/**
 * Choosing articles in a registration or a group order: ticking a variant opens its quantity, and the
 * subtotal follows. The cards are templates/element/meet_registration/product_card.php; the subtotal
 * is #store-subtotal, with `data-locale` and `data-currency`.
 */
(function () {
    'use strict';

    var subtotal = document.getElementById('store-subtotal');

    function quantity(box) {
        var wrapper = document.getElementById(box.dataset.qtyId);

        return wrapper ? wrapper.querySelector('.variant-qty') : null;
    }

    function update() {
        if (!subtotal) {
            return;
        }
        var total = 0;
        document.querySelectorAll('.variant-cb:checked').forEach(function (box) {
            var input = quantity(box);
            total += (parseFloat(box.dataset.price) || 0) * (input ? parseInt(input.value, 10) || 1 : 1);
        });
        subtotal.textContent = total.toLocaleString(subtotal.dataset.locale, {
            style: 'currency', currency: subtotal.dataset.currency
        });
    }

    document.querySelectorAll('.variant-cb').forEach(function (box) {
        box.addEventListener('change', function () {
            var wrapper = document.getElementById(box.dataset.qtyId);
            var input = quantity(box);
            if (wrapper) {
                wrapper.classList.toggle('d-none', !box.checked);
            }
            // One to begin with; none when it is unticked, which the server leaves out.
            if (input && (!box.checked || (parseInt(input.value, 10) || 0) < 1)) {
                input.value = box.checked ? 1 : 0;
            }
            update();
        });
    });
    document.querySelectorAll('.variant-qty').forEach(function (input) {
        input.addEventListener('input', update);
    });

    update();
}());
