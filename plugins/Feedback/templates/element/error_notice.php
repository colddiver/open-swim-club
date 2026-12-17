<?php
/**
 * What the error page says once the failure has been recorded.
 *
 * The stock error page is a dead end: it tells somebody that something went wrong and gives them
 * nothing to do about it, so most people close the tab and the fault is never reported.
 *
 * The trace already says *where*. Only the person can say **what they were trying to do**, and that
 * sentence is usually what makes a bug reproducible — so the page asks for exactly that, and for
 * nothing else.
 *
 * Renders nothing when nothing was captured, which is the case for a 404 on a page nobody was
 * signed in for, and for every failure when capture is switched off.
 *
 * @var \App\View\AppView $this
 */
$reportId = \Feedback\Error\CrashCapture::lastReportId();
if ($reportId === null) {
    return;
}

$reference = 'FB-' . str_pad((string)$reportId, 4, '0', STR_PAD_LEFT);
?>
<div class="alert alert-info mt-4 text-start">
    <h2 class="h5 mt-0">
        <?= __d('feedback', 'This has been reported automatically. Reference {0}.', $reference) ?>
    </h2>
    <p>
        <?= __d(
            'feedback',
            'The error itself was recorded. What we do not know is what you were trying to do — and '
                . 'that is usually the part that lets somebody reproduce it.',
        ) ?>
    </p>
    <p class="mb-0">
        <?= $this->Html->link(
            __d('feedback', 'Tell us what you were doing'),
            [
                'plugin' => 'Feedback', 'prefix' => false, 'controller' => 'Reports',
                'action' => 'add', 'bug',
                '?' => ['from' => $this->getRequest()->getRequestTarget(), 'about' => \Feedback\Service\AboutLink::make(
                    (int)$reportId,
                    \Feedback\Service\Access::userId($this->getRequest()->getAttribute('identity')),
                )],
            ],
            // The page's console and requests travel with the answer — see `recorder.php`.
            ['class' => 'btn btn-primary', 'data-feedback-capture' => true],
        ) ?>
    </p>
</div>
