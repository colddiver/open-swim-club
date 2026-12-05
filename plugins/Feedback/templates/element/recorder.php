<?php
/**
 * The browser-side recorder: what the console and the network showed, for a report to carry.
 *
 * Rendered first in the host's <head> — before anything that could fail or make a request — and
 * guarded there with `elementExists`, the same way as the trigger. Only for somebody signed in,
 * since nobody else can file a report, and not on the plugin's own pages, which are not what a
 * report is about. See `webroot/js/console-recorder.js`.
 *
 * @var \Cake\View\View $this
 */
$request = $this->getRequest();
if ($request->getParam('plugin') === 'Feedback' || $request->getAttribute('identity') === null) {
    return;
}

echo $this->Html->script('Feedback.console-recorder');
