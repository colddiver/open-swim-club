<?php
/**
 * The Feedback plugin's console recorder, first thing in every layout's <head>.
 *
 * It has to load before any other script, so it sees what they do: the errors they throw, the
 * console lines they write, the requests they make. Clicking "Report a problem" then hands that to
 * the form, which shows it and offers to attach it. See plugins/Feedback/README.md and the
 * plugin's own `element/recorder.php`, which decides who gets it (signed-in people, not on the
 * plugin's pages).
 *
 * Guarded like `feedback_trigger.php`, so removing the plugin leaves the layouts working.
 *
 * @var \App\View\AppView $this
 */

use Cake\Core\Plugin;

if (Plugin::isLoaded('Feedback') && $this->elementExists('Feedback.recorder')) {
    echo $this->element('Feedback.recorder');
}
