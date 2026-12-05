<?php
/**
 * The manual's own styles, and why they are not in site.css.
 *
 * They were, and production never saw them. `webroot/css` is a mounted volume on that deployment,
 * so the image's `site.css` is shadowed by whatever copy the mount holds — one frozen in March,
 * as it turned out, which is why the figures arrived as black boxes: an SVG `<rect>` whose `fill`
 * comes from a stylesheet rule is black when the rule never loads.
 *
 * That mount is a deployment problem and wants fixing on its own account — it has been swallowing
 * every `site.css` change since April. But this feature should not have depended on it. The
 * figures are inlined SVG, drawn by this feature and used nowhere else, and their styling belongs
 * with them: it ships in the template, it cannot be shadowed, and it arrives with the page that
 * needs it.
 *
 * Emitted into the `css` block, so it lands in the document head with the rest of the styles.
 *
 * @var \App\View\AppView $this
 */
?>
<?php $this->start('css'); ?>
<style>

/* ── Help topics ──────────────────────────────────────────────────────────── */
/*
 * The manual (/help). Prose to be read once and followed, so it is set at a
 * comfortable measure and given more room between steps than the rest of the site.
 */
.help-topic { max-width: 46rem; }
.help-topic h1 { margin-bottom: .75rem; }
.help-topic h2 { margin-top: 2rem; margin-bottom: .75rem; font-size: 1.35rem; }
.help-topic h3 { margin-top: 1.5rem; margin-bottom: .5rem; font-size: 1.1rem; }
.help-topic ol > li,
.help-topic ul > li { margin-bottom: .4rem; }
.help-topic ol { padding-left: 1.3rem; }
.help-topic blockquote {
    border-left: 4px solid var(--club-secondary, #ffd700);
    background: var(--bs-secondary-bg, #f2f2f2);
    padding: .75rem 1rem;
    margin: 1.25rem 0;
    border-radius: .25rem;
}
.help-topic blockquote > :last-child { margin-bottom: 0; }
/*
 * CommonMark's table extension emits a bare <table>, so it needs its own rules — Bootstrap's
 * `.table` class is never applied to Markdown output. Scrollable on its own, because a two-column
 * table of prose is wider than a phone.
 */
.help-topic table {
    width: 100%;
    border-collapse: collapse;
    margin: 1.25rem 0;
    font-size: .95rem;
    display: block;
    overflow-x: auto;
}
.help-topic table th,
.help-topic table td {
    border: 1px solid var(--bs-border-color, #dee2e6);
    padding: .5rem .7rem;
    text-align: left;
    vertical-align: top;
}
.help-topic table th { background: var(--bs-secondary-bg, #f2f2f2); font-weight: 600; }
.help-topic table tr:nth-child(even) td { background: var(--bs-secondary-bg, #f8f9fa); }

.help-topic code {
    background: var(--bs-secondary-bg, #f2f2f2);
    padding: .1em .35em;
    border-radius: .2rem;
}

/*
 * Figures are schematics of the application's own screens, drawn rather than
 * photographed — a screenshot of this application shows real members and real
 * money, and this manual ships to every club that installs it.
 *
 * Inlined rather than linked, so the drawing inherits these colours and follows
 * the theme instead of being a picture of somebody else's.
 */
.help-figure { margin: 1.5rem 0; }
.help-figure svg { width: 100%; height: auto; display: block; }
.help-figure figcaption {
    font-size: .875rem;
    color: var(--bs-secondary-color, #6c757d);
    margin-top: .5rem;
}

/* Chrome: the panels, bars and boxes a screen is drawn out of. */
.hf-panel   { fill: var(--bs-body-bg, #fff); stroke: var(--bs-border-color, #dee2e6); stroke-width: 1.5; }
.hf-bar     { fill: var(--bs-secondary-bg, #f2f2f2); stroke: var(--bs-border-color, #dee2e6); stroke-width: 1; }
.hf-field   { fill: var(--bs-body-bg, #fff); stroke: var(--bs-border-color, #dee2e6); stroke-width: 1; }
.hf-tab     { fill: none; stroke: none; }
.hf-tab-on  { fill: var(--bs-body-bg, #fff); stroke: var(--bs-border-color, #dee2e6); stroke-width: 1.5; }
.hf-btn     { fill: var(--bs-body-bg, #fff); stroke: var(--bs-secondary-color, #6c757d); stroke-width: 1.5; }
.hf-btn-cta { fill: var(--club-primary, #003366); stroke: none; }
/*
 * A figure names the same colour the screen does. The attendance button really is green and the
 * stopwatch really is blue, so a drawing that made them both navy would be teaching the wrong
 * landmark to somebody scanning the page for one of them.
 */
.hf-btn-ok    { fill: var(--bs-success, #198754); stroke: none; }
.hf-btn-info  { fill: var(--bs-primary, #0d6efd); stroke: none; }
.hf-btn-quiet { fill: var(--bs-body-bg, #fff); stroke: var(--bs-secondary-color, #6c757d); stroke-width: 1.2; }
.hf-pool      { fill: #ddeeff; stroke: none; }
.hf-lane    { fill: var(--bs-secondary-bg, #f2f2f2); stroke: var(--bs-border-color, #dee2e6); stroke-width: 1; }
.hf-chip    { fill: var(--club-secondary, #ffd700); stroke: none; }

/* Text. Sizes are in user units and scale with the figure. */
.hf-t       { fill: var(--bs-body-color, #212529); font-size: 13px; font-family: inherit; }
.hf-t-sm    { fill: var(--bs-body-color, #212529); font-size: 11px; font-family: inherit; }
.hf-t-mut   { fill: var(--bs-secondary-color, #6c757d); font-size: 11px; font-family: inherit; }
.hf-t-cta   { fill: var(--club-primary-text, #fff); font-size: 13px; font-family: inherit; }
.hf-t-chip  { fill: var(--club-secondary-text, #000); font-size: 11px; font-family: inherit; }
.hf-t-b     { font-weight: 600; }

/* Callouts — the circled numbers that tie a drawing to the numbered steps. */
.hf-call    { fill: var(--club-primary, #003366); stroke: var(--bs-body-bg, #fff); stroke-width: 2; }
.hf-call-t  { fill: var(--club-primary-text, #fff); font-size: 12px; font-weight: 700; font-family: inherit; }
</style>
<?php $this->end(); ?>
