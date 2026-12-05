/*
 * escHtml — the one function every string-built piece of HTML has to go through.
 *
 * A member can put anything at all in their own name, and the screens that assemble HTML from
 * record data with `innerHTML` were doing so unescaped in three places -- so a name containing a
 * script ran with whichever administrator opened the swimmer-linking screen next. Eight templates
 * each carried a private copy of this function; the three that were missing it are the three
 * that were exploitable. One shared definition, loaded before any template script runs.
 *
 * Escapes the five characters that matter in text and in double-quoted attributes. Anything
 * bound for an attribute must still be double-quoted by the caller.
 */
(function (global) {
    'use strict';

    var MAP = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

    global.escHtml = function (value) {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value).replace(/[&<>"']/g, function (c) { return MAP[c]; });
    };
})(window);
