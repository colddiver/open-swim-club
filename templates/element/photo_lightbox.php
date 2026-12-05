<?php
/**
 * Full-screen photograph viewer.
 *
 * A coach photographs the whiteboard and the practice page shows it at 120 pixels. Enlarging it
 * meant following the thumbnail's own link out of the page onto a bare image in a new tab, and on
 * the phone at the side of the pool the way back was the browser's back button. FB-0040.
 *
 * Rendered once per page, wherever on the page is convenient, and driven entirely by data
 * attributes so it is coupled to neither gallery:
 *
 *   <div data-lightbox-group="practice-photos">
 *     <a href="..." data-lightbox-src="..." data-lightbox-caption="...">…</a>
 *   </div>
 *
 * Anything carrying `data-lightbox-src` opens it. What it pages through is every
 * `[data-lightbox-src]` inside the nearest `[data-lightbox-group]`, collected *at open time* -- so a
 * gallery that has just been reordered, added to or deleted from is right with no bookkeeping. A
 * trigger with no group around it is a set of one.
 *
 * The triggers keep whatever `href` they had, so with JavaScript off the page behaves exactly as it
 * did before this existed; the handler calls preventDefault() when it runs.
 *
 * No new dependency. Cropper.js and Leaflet already come from a CDN on the practice page; a third
 * for an overlay and two arrows is not worth the request.
 *
 * Parameters:
 *   $label — the dialog's accessible name (default 'Photo viewer')
 *
 * @var \App\View\AppView $this
 * @var string|null $label
 */

/*
 * Once per page, however many galleries ask for it.
 *
 * The practice page renders the coach's editing widget *or* the read-only strip, but a page with
 * both would otherwise get two overlays sharing one set of element ids. Same guard as
 * location_map.php uses for Leaflet.
 */
if ($this->getVars()['_photoLightboxRendered'] ?? false) {
    return;
}
$this->set('_photoLightboxRendered', true);

$label ??= __('Photo viewer');

// Whole sentences with placeholders, encoded as JSON rather than escaped into HTML: these are
// assigned to textContent, which does not decode entities, and French is full of apostrophes.
$jsStrCounter = json_encode(__('Photo {0} of {1}'));
$jsStrLabel   = json_encode($label);
?>
<div class="photo-lightbox" id="photoLightbox" role="dialog" aria-modal="true"
     aria-label="<?= h($label) ?>" hidden>

    <img class="photo-lightbox-image" id="photoLightboxImage" src="" alt="">

    <button type="button" class="photo-lightbox-btn photo-lightbox-close" id="photoLightboxClose"
            aria-label="<?= __('Close') ?>">
        <i class="bi bi-x-lg" aria-hidden="true"></i>
    </button>

    <button type="button" class="photo-lightbox-btn photo-lightbox-prev" id="photoLightboxPrev"
            aria-label="<?= __('Previous photo') ?>">
        <i class="bi bi-chevron-left" aria-hidden="true"></i>
    </button>

    <button type="button" class="photo-lightbox-btn photo-lightbox-next" id="photoLightboxNext"
            aria-label="<?= __('Next photo') ?>">
        <i class="bi bi-chevron-right" aria-hidden="true"></i>
    </button>

    <div class="photo-lightbox-bar">
        <span id="photoLightboxCounter" aria-live="polite"></span>
        <span id="photoLightboxCaption"></span>
    </div>
</div>

<?php
$css = <<<'CSS'
/* The viewer sits above Bootstrap's modal layer (1055) -- the practice page opens attendance and
   the stopwatch as modals, and a photograph opened from one must not land underneath it. */
.photo-lightbox {
    position: fixed;
    inset: 0;
    z-index: 1085;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(0, 0, 0, .94);
    /* 100vh is the wrong height on iOS Safari, which counts its own chrome as part of it and cuts
       the bottom off every overlay. dvh is the visible height; vh stays as the fallback. */
    height: 100vh;
    height: 100dvh;
    width: 100vw;
    width: 100dvw;
    overscroll-behavior: contain;
    touch-action: pan-y;
}
.photo-lightbox[hidden] { display: none; }

/* contain, not cover: a whiteboard is wide, and filling the screen would crop the end of every
   set off the picture the coach took it for. */
.photo-lightbox-image {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    user-select: none;
    -webkit-user-drag: none;
}

.photo-lightbox-btn {
    position: absolute;
    /* 44px is the smallest target a thumb hits reliably; these are the only controls there are. */
    min-width: 44px;
    min-height: 44px;
    padding: .5rem .75rem;
    border: 0;
    border-radius: .5rem;
    background: rgba(0, 0, 0, .45);
    color: #fff;
    font-size: 1.25rem;
    line-height: 1;
    cursor: pointer;
}
.photo-lightbox-btn:hover,
.photo-lightbox-btn:focus-visible { background: rgba(255, 255, 255, .22); }
.photo-lightbox-btn:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
.photo-lightbox-btn[hidden] { display: none; }

/* Inset by the safe area, or the close button ends up under the notch and the bar under the home
   indicator on the phone this is for. */
.photo-lightbox-close {
    top: calc(.5rem + env(safe-area-inset-top, 0px));
    right: calc(.5rem + env(safe-area-inset-right, 0px));
}
.photo-lightbox-prev {
    left: calc(.5rem + env(safe-area-inset-left, 0px));
    top: 50%;
    transform: translateY(-50%);
}
.photo-lightbox-next {
    right: calc(.5rem + env(safe-area-inset-right, 0px));
    top: 50%;
    transform: translateY(-50%);
}

.photo-lightbox-bar {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    padding: .5rem 1rem calc(.5rem + env(safe-area-inset-bottom, 0px));
    background: linear-gradient(to top, rgba(0, 0, 0, .65), rgba(0, 0, 0, 0));
    color: #fff;
    font-size: .8125rem;
    text-align: center;
    pointer-events: none;
}
.photo-lightbox-bar span { display: block; }

/* The page behind must not scroll under a finger that is swiping between photographs. */
html.photo-lightbox-open, body.photo-lightbox-open { overflow: hidden; }

/* A thumbnail that opens the viewer should say so on a pointer device. */
[data-lightbox-src] { cursor: zoom-in; }
CSS;
?>
<style><?= $css ?></style>
<?php
$js = <<<JS
(function () {
    'use strict';

    var MSG_COUNTER = {$jsStrCounter};
    var MSG_LABEL   = {$jsStrLabel};

    var root     = document.getElementById('photoLightbox');
    var imageEl  = document.getElementById('photoLightboxImage');
    var closeBtn = document.getElementById('photoLightboxClose');
    var prevBtn  = document.getElementById('photoLightboxPrev');
    var nextBtn  = document.getElementById('photoLightboxNext');
    var counter  = document.getElementById('photoLightboxCounter');
    var caption  = document.getElementById('photoLightboxCaption');
    if (!root) return;

    var items = [];
    var index = 0;
    var opener = null;

    /**
     * The set this trigger belongs to, read now rather than remembered.
     *
     * The coach's gallery is reordered by dragging and added to by uploading, both of which move
     * DOM nodes about without telling anybody. Collecting on every open means the arrows always
     * follow what is on the screen.
     */
    function collect(trigger) {
        var group = trigger.closest('[data-lightbox-group]');
        var nodes = group
            ? group.querySelectorAll('[data-lightbox-src]')
            : [trigger];

        return Array.prototype.map.call(nodes, function (n) {
            return {
                el: n,
                src: n.getAttribute('data-lightbox-src'),
                caption: n.getAttribute('data-lightbox-caption') || ''
            };
        });
    }

    function show(i) {
        if (!items.length) return;
        // Wraps, so the arrows never dead-end on a set of three photographs.
        index = (i + items.length) % items.length;
        var item = items[index];

        imageEl.src = item.src;
        // Nothing here sets a caption yet, and alt="" would announce the photograph as
        // decorative, which on a page whose whole point is the photograph it is not.
        imageEl.alt = item.caption || MSG_LABEL;
        caption.textContent = item.caption;
        // Two numbers and a slash need no catalogue entry; the spoken form below does.
        counter.textContent = items.length > 1 ? (index + 1) + ' / ' + items.length : '';
        root.setAttribute('aria-label', MSG_COUNTER.replace('{0}', index + 1).replace('{1}', items.length));

        var many = items.length > 1;
        prevBtn.hidden = !many;
        nextBtn.hidden = !many;

        preload(index + 1);
        preload(index - 1);
    }

    /** Costs nothing and makes the arrows instant on a pool-deck connection. */
    function preload(i) {
        if (items.length < 2) return;
        var item = items[(i + items.length) % items.length];
        if (item && item.src) { (new Image()).src = item.src; }
    }

    function open(trigger) {
        items = collect(trigger).filter(function (it) { return !!it.src; });
        if (!items.length) return;

        var at = 0;
        for (var i = 0; i < items.length; i++) {
            if (items[i].el === trigger) { at = i; break; }
        }

        opener = trigger;
        root.hidden = false;
        document.documentElement.classList.add('photo-lightbox-open');
        document.body.classList.add('photo-lightbox-open');
        show(at);
        closeBtn.focus();
    }

    function close() {
        root.hidden = true;
        document.documentElement.classList.remove('photo-lightbox-open');
        document.body.classList.remove('photo-lightbox-open');
        // Emptied so a large photograph is not held in memory behind a hidden overlay.
        imageEl.removeAttribute('src');
        // Back where it came from, or the next Tab starts at the top of the document.
        if (opener && typeof opener.focus === 'function') { opener.focus(); }
        opener = null;
        items = [];
    }

    // ── Opening ──────────────────────────────────────────────────────────────
    // Delegated, because the coach's thumbnails are created by JavaScript after this runs.
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest ? e.target.closest('[data-lightbox-src]') : null;
        if (!trigger) return;
        // A modified click is the visitor asking for a new tab; the anchor still has its href.
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
        e.preventDefault();
        open(trigger);
    });

    // ── Controls ─────────────────────────────────────────────────────────────
    closeBtn.addEventListener('click', close);
    prevBtn.addEventListener('click', function () { show(index - 1); });
    nextBtn.addEventListener('click', function () { show(index + 1); });

    // The backdrop closes; the photograph itself does not, or every attempt to look closely at a
    // set written in marker would shut the viewer.
    root.addEventListener('click', function (e) {
        if (e.target === root) close();
    });

    document.addEventListener('keydown', function (e) {
        if (root.hidden) return;

        if (e.key === 'Escape') { e.preventDefault(); close(); return; }
        if (e.key === 'ArrowLeft')  { e.preventDefault(); show(index - 1); return; }
        if (e.key === 'ArrowRight') { e.preventDefault(); show(index + 1); return; }

        /*
         * Tab stays inside the dialog.
         *
         * There are only ever three controls and the hidden ones are `hidden`, so the cycle is
         * built from whichever are visible rather than from a query that would hand focus to a
         * button nobody can see.
         */
        if (e.key !== 'Tab') return;
        var focusable = [prevBtn, nextBtn, closeBtn].filter(function (b) { return !b.hidden; });
        if (!focusable.length) return;
        var at = focusable.indexOf(document.activeElement);
        var next = e.shiftKey ? at - 1 : at + 1;
        if (at === -1) { next = e.shiftKey ? focusable.length - 1 : 0; }
        e.preventDefault();
        focusable[(next + focusable.length) % focusable.length].focus();
    });

    // ── Swipe ────────────────────────────────────────────────────────────────
    var touchX = null;
    var touchY = null;

    root.addEventListener('touchstart', function (e) {
        if (e.touches.length !== 1) { touchX = null; return; }
        touchX = e.touches[0].clientX;
        touchY = e.touches[0].clientY;
    }, { passive: true });

    root.addEventListener('touchend', function (e) {
        if (touchX === null || !e.changedTouches.length) return;
        var dx = e.changedTouches[0].clientX - touchX;
        var dy = e.changedTouches[0].clientY - touchY;
        touchX = null;
        // Horizontal, and decisively so: a thumb sliding down the screen is not a swipe sideways.
        if (Math.abs(dx) < 50 || Math.abs(dx) <= Math.abs(dy)) return;
        show(dx < 0 ? index + 1 : index - 1);
    }, { passive: true });
}());
JS;
$this->Html->scriptBlock($js, ['block' => true]);
