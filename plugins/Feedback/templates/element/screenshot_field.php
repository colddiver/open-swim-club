<?php
/**
 * Attaching a picture of the problem.
 *
 * ## Paste is the primary route, and it is advertised
 *
 * Full automation runs into a timing problem: by the time somebody is on this form, the page they
 * are reporting about is gone. `getDisplayMedia()` would capture *this* form, so it does not solve
 * the problem it appears to solve. Pressing PrtScn before clicking the link and Ctrl+V here does,
 * costs two keystrokes, and needs no library and no permission prompt.
 *
 * Nobody discovers a paste target that is not advertised, so the box says so in as many words.
 *
 * ## Surviving a validation failure
 *
 * The images ride along as hidden fields, which means the server has to put them back when it
 * redisplays the form. It did not, so pasting a screenshot and then being told to write a longer
 * description lost the screenshot without a word — and this form asks for more detail readily.
 * People filled the words in, submitted again, and the report saved with no picture, which is
 * exactly what "I pasted one and it is not showing" looks like from the other side.
 *
 * @var \App\View\AppView $this
 */
// Written by the script below, never by FormHelper, so FormProtection could never have hashed them.
$this->Form->unlockField('pasted');

/*
 * Only well-formed image data URLs are echoed back, and at most six. This value goes straight into
 * an attribute, so it is checked with the same expression the controller uses to decide what to
 * store rather than trusted because it came from us a moment ago.
 */
$restored = [];
foreach ((array)$this->getRequest()->getData('pasted') as $dataUrl) {
    if (is_string($dataUrl) && preg_match('~^data:image/[a-z]+;base64,[A-Za-z0-9+/=]+$~i', $dataUrl)) {
        $restored[] = $dataUrl;
    }
    if (count($restored) >= 6) {
        break;
    }
}
?>
<div class="mb-3" id="fb-shots">
    <label class="form-label" for="fb-shot-file">
        <?= __d('feedback', 'A picture of the problem (optional)') ?>
    </label>

    <?php /*
     * The button first, the paste box second.
     *
     * This was the other way round, and the paste box told a phone to press Ctrl+V and use PrtScn
     * -- keys it does not have. Choosing a picture is the only route a phone has, so it leads, and
     * the desktop shortcut is offered underneath for the people who can use it.
     */ ?>
    <label for="fb-shot-file" class="btn btn-outline-secondary w-100 py-3">
        <i class="bi bi-image me-1" aria-hidden="true"></i>
        <?= __d('feedback', 'Choose a picture, or take one') ?>
    </label>

    <div class="border border-2 border-dashed rounded bg-body-tertiary text-center p-2 mt-2 d-none d-md-block"
         id="fb-paste-target" tabindex="0" style="cursor:text;border-style:dashed !important;">
        <p class="small text-muted mb-0">
            <?= __d('feedback', 'On a computer you can take a screenshot and press Ctrl+V here — PrtScn on Windows, Command-Shift-4 on a Mac.') ?>
        </p>
    </div>

    <div id="fb-shot-previews" class="d-flex flex-wrap gap-2 mt-2">
        <?php foreach ($restored as $dataUrl): ?>
            <div class="fb-shot text-center">
                <input type="hidden" name="pasted[]" value="<?= h($dataUrl) ?>">
                <img src="<?= h($dataUrl) ?>" class="img-thumbnail d-block"
                     alt="<?= h(__d('feedback', 'Attached screenshot')) ?>" style="max-width:260px;">
                <button type="button" class="btn btn-link btn-sm fb-shot-remove">
                    <?= __d('feedback', 'Remove') ?>
                </button>
            </div>
        <?php endforeach; ?>
    </div>
    <div id="fb-shot-error" class="small text-danger mt-1" role="alert" hidden></div>

    <?php /*
     * `image/*`, not a list of three types. A phone's picture is very often HEIC, which this list
     * excluded -- and the server cannot read HEIC either, because there is no Imagick here and GD
     * does not decode it. Both problems are solved in the browser below, which turns whatever was
     * chosen into a JPEG, so the narrow filter was only ever hiding photographs from the picker.
     *
     * Visually hidden rather than removed: the label above is the button, and the input still has
     * to exist for it to open.
     */ ?>
    <input type="file" name="screenshots[]" accept="image/*" multiple
           class="visually-hidden" id="fb-shot-file">
    <p class="small text-muted mt-1 mb-0">
        <?= __d('feedback', 'Up to 5 MB each. Administrators handling your report can see these.') ?>
    </p>
</div>

<script>
(function () {
    'use strict';

    var target = document.getElementById('fb-paste-target');
    var previews = document.getElementById('fb-shot-previews');
    var form = target && target.closest('form');
    if (!target || !form) { return; }

    // Anything the server put back after a failed submission counts towards the limit.
    var count = previews.querySelectorAll('.fb-shot').length;

    // A picture that cannot be attached says so. It used to vanish: the chooser is cleared at once,
    // so a photo the browser could not read left nothing behind to explain it.
    var errorBox = document.getElementById('fb-shot-error');
    function say(message) {
        if (!errorBox) { return; }
        errorBox.textContent = message;
        errorBox.hidden = !message;
    }
    var unreadable = <?= json_encode(__d('feedback', 'That picture could not be read here. Try a screenshot of it, or a JPEG or PNG.')) ?>;

    function attach(dataUrl) {
        if (count >= 6) {
            say(<?= json_encode(__d('feedback', 'Six pictures is the most one report can carry.')) ?>);
            return;
        }
        count++;
        say('');

        /*
         * Hidden field and preview live in the same wrapper, inside the form. They used to be
         * separated — the input appended to the form, the preview to the list — which worked until
         * the server redisplayed the form and had to reproduce the pairing. One node is one thing
         * to render, to remove, and to count.
         */
        var wrap = document.createElement('div');
        wrap.className = 'fb-shot text-center';

        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'pasted[]';
        hidden.value = dataUrl;

        var img = document.createElement('img');
        img.src = dataUrl;
        img.alt = <?= json_encode(__d('feedback', 'Attached screenshot')) ?>;
        img.className = 'img-thumbnail d-block';
        img.style.maxWidth = '260px';

        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-link btn-sm fb-shot-remove';
        remove.textContent = <?= json_encode(__d('feedback', 'Remove')) ?>;

        wrap.appendChild(hidden);
        wrap.appendChild(img);
        wrap.appendChild(remove);
        previews.appendChild(wrap);
    }

    // Delegated, so it works for the ones the server rendered as well as the ones pasted here.
    previews.addEventListener('click', function (event) {
        var btn = event.target.closest('.fb-shot-remove');
        if (!btn) { return; }
        var wrap = btn.closest('.fb-shot');
        if (wrap) { wrap.parentNode.removeChild(wrap); count--; }
    });

    /*
     * A chosen file becomes a JPEG here, in the browser, before it is sent.
     *
     * Two things were wrong with sending the file itself. A picture from a phone's library is
     * commonly HEIC, which the server cannot read -- there is no Imagick in the image and GD does
     * not decode it -- so it arrived and was rejected, which is what "the photo did not upload"
     * looks like from the other end. And a file input cannot be repopulated, so being told the
     * description was too short silently dropped the picture, on the device least able to redo it.
     *
     * Drawing it through a canvas fixes both. The browser already decodes HEIC on the phones that
     * produce it; what comes out the other side is a JPEG data URL, which travels in the same
     * hidden field a paste does, survives a redisplay, and needs nothing of the server.
     */
    var MAX_EDGE = 1600;

    function fromFile(file) {
        if (!file) { return; }
        // An empty type is tried rather than refused: some desktops report a HEIC that way, and
        // whether the browser can draw it is the only test that matters.
        if (file.type !== '' && file.type.indexOf('image/') !== 0) {
            say(unreadable);
            return;
        }

        var url = URL.createObjectURL(file);
        var img = new Image();
        img.onload = function () {
            // Phone photographs are far larger than anything useful for reading a screen, and a
            // 12-megapixel original is a slow upload on the connection a phone usually has.
            var scale = Math.min(1, MAX_EDGE / Math.max(img.width, img.height));
            var canvas = document.createElement('canvas');
            canvas.width = Math.round(img.width * scale);
            canvas.height = Math.round(img.height * scale);
            canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
            URL.revokeObjectURL(url);
            try {
                attach(canvas.toDataURL('image/jpeg', 0.85));
            } catch (e) {
                // Nothing else carries the file: the form sends pictures as data URLs only.
                say(unreadable);
            }
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            say(unreadable);
        };
        img.src = url;
    }

    var fileInput = document.getElementById('fb-shot-file');
    if (fileInput) {
        fileInput.addEventListener('change', function () {
            var files = Array.prototype.slice.call(this.files || []);
            files.forEach(fromFile);
            // Cleared so the same picture is not also sent as a file and attached twice.
            this.value = '';
        });
    }

    // Listening on the document, not just the box: people press Ctrl+V wherever the cursor happens
    // to be, and refusing the paste because the wrong element had focus would look like a bug.
    document.addEventListener('paste', function (event) {
        var items = (event.clipboardData || {}).items || [];
        for (var i = 0; i < items.length; i++) {
            if (items[i].type.indexOf('image/') !== 0) { continue; }
            var file = items[i].getAsFile();
            if (!file) { continue; }
            var reader = new FileReader();
            reader.onload = function (e) { attach(e.target.result); };
            reader.readAsDataURL(file);
            event.preventDefault();
            return;
        }
    });
})();
</script>
