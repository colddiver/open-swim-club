/**
 * Works out the answer App\Service\BrowserPuzzle asks for, while the person fills in the form.
 *
 *   <form data-puzzle="<puzzle>" data-zeros="4"> with a hidden input named form_answer
 *
 * A form sent before the answer is ready waits for it, with a spinner on its button. The hash is
 * written out here because the browser's own only answers later, one at a time, which is far slower
 * over tens of thousands, and not at all on a site without https.
 */
(function () {
    'use strict';

    var K = [], START = [];

    // The constants of SHA-256: the fractions of the square and cube roots of the first primes.
    (function () {
        function fraction(x) {
            return ((x - Math.floor(x)) * 4294967296) | 0;
        }
        for (var n = 2; K.length < 64; n++) {
            var prime = true;
            for (var d = 2; d * d <= n; d++) {
                if (n % d === 0) {
                    prime = false;
                    break;
                }
            }
            if (prime) {
                if (START.length < 8) {
                    START.push(fraction(Math.pow(n, 1 / 2)));
                }
                K.push(fraction(Math.pow(n, 1 / 3)));
            }
        }
    })();

    var w = new Int32Array(64);

    function turn(x, by) {
        return (x >>> by) | (x << (32 - by));
    }

    /** The first 32 bits of the hash of a short text (one block: up to 55 plain characters). */
    function firstBits(text) {
        var i, s0, s1, t1, t2;
        w.fill(0, 0, 16);
        for (i = 0; i < text.length; i++) {
            w[i >> 2] |= text.charCodeAt(i) << (24 - (i % 4) * 8);
        }
        w[i >> 2] |= 0x80 << (24 - (i % 4) * 8);
        w[15] = text.length * 8;
        for (i = 16; i < 64; i++) {
            s0 = turn(w[i - 15], 7) ^ turn(w[i - 15], 18) ^ (w[i - 15] >>> 3);
            s1 = turn(w[i - 2], 17) ^ turn(w[i - 2], 19) ^ (w[i - 2] >>> 10);
            w[i] = (w[i - 16] + s0 + w[i - 7] + s1) | 0;
        }
        var a = START[0], b = START[1], c = START[2], d = START[3];
        var e = START[4], f = START[5], g = START[6], h = START[7];
        for (i = 0; i < 64; i++) {
            t1 = (h + (turn(e, 6) ^ turn(e, 11) ^ turn(e, 25)) + ((e & f) ^ (~e & g)) + K[i] + w[i]) | 0;
            t2 = ((turn(a, 2) ^ turn(a, 13) ^ turn(a, 22)) + ((a & b) ^ (a & c) ^ (b & c))) | 0;
            h = g;
            g = f;
            f = e;
            e = (d + t1) | 0;
            d = c;
            c = b;
            b = a;
            a = (t1 + t2) | 0;
        }
        return (a + START[0]) >>> 0;
    }

    function start(form) {
        var question = form.dataset.puzzle.split('.')[0];
        var shift = 32 - 4 * Number(form.dataset.zeros);
        var field = form.querySelector('[name="form_answer"]');
        var waiting = null;
        var answer = 0;

        // A little at a time, so that typing never stutters.
        function work() {
            for (var end = answer + 3000; answer < end; answer++) {
                if (firstBits(question + ':' + answer) >>> shift === 0) {
                    field.value = String(answer);
                    if (waiting) {
                        form.submit();
                    }
                    return;
                }
            }
            window.setTimeout(work, 0);
        }

        form.addEventListener('submit', function (e) {
            if (field.value === '') {
                e.preventDefault();
                waiting = e.submitter || form.querySelector('[type="submit"]');
                window.oscBusy.button(waiting, true);
            }
        });
        work();
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form[data-puzzle]').forEach(start);
    });
})();
