/**
 * The card form: asks this site for a payment, shows Stripe's own fields for it, and sends what is
 * typed to Stripe, which brings the visitor back to the return address.
 *
 * Everything it needs is on the element that templates/element/stripe_form.php prints, so every page
 * that takes a card runs the same script. It is loaded after Stripe's.
 */
(function () {
    'use strict';

    var section = document.getElementById('payment-section');
    if (!section || !section.dataset.key) {
        return;
    }

    var set = section.dataset;
    var buyer = { name: set.buyerName, email: set.buyerEmail };
    var stripe = window.Stripe(set.key);
    var elements = null;

    var loading = document.getElementById('payment-loading');
    var fields = document.getElementById('payment-element');
    var actions = document.getElementById('payment-actions');
    var message = document.getElementById('payment-message');
    var submit = document.getElementById('submit-payment');

    function say(text) {
        message.textContent = text || '';
        message.style.display = text ? '' : 'none';
    }

    var body = new FormData();
    body.append('_csrfToken', set.csrf);
    fetch(set.intentUrl, { method: 'POST', body: body })
        .then(function (response) { return response.json(); })
        .then(function (json) {
            if (json.error) {
                loading.style.display = 'none';
                say(json.error);
                return;
            }
            // Nothing to pay, and the server has completed it already.
            if (json.complete_url) {
                window.location.href = json.complete_url;
                return;
            }
            loading.style.display = 'none';
            elements = stripe.elements({
                clientSecret: json.client_secret,
                locale: set.locale,
                appearance: { theme: 'stripe', variables: { borderRadius: '6px' } }
            });
            elements.create('payment', { defaultValues: { billingDetails: buyer } }).mount(fields);
            fields.style.display = '';
            actions.style.cssText = '';
            submit.disabled = false;
        })
        .catch(function () {
            loading.style.display = 'none';
            say(set.failed);
        });

    submit.addEventListener('click', function () {
        if (!elements) {
            return;
        }
        say('');
        window.oscBusy.button(submit, true);
        stripe.confirmPayment({
            elements: elements,
            confirmParams: { return_url: set.returnUrl, payment_method_data: { billing_details: buyer } }
        }).then(function (result) {
            // On success the browser has left for the return address.
            if (result.error) {
                say(result.error.message);
                window.oscBusy.button(submit, false);
            }
        }).catch(function () {
            say(set.failed);
            window.oscBusy.button(submit, false);
        });
    });
}());
