<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var array $stats
 * @var array<int, array<string, mixed>> $warnings
 * @var list<\App\Model\Entity\User> $waiting
 * @var bool $overflow
 * @var list<\App\Model\Entity\User> $stalled
 * @var bool $stalledOverflow
 * @var array<int, array<string, mixed>> $guestMatches
 */
$this->assign('title', __('{0}: {1}', __('Season Manager'), hd($season->name)));
$surplusClass = $stats['surplus'] >= 0 ? 'text-success' : 'text-danger';
$surplusIcon  = $stats['surplus'] >= 0 ? 'bi-graph-up-arrow' : 'bi-graph-down-arrow';
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'manage']) ?>

<?php
/*
 * What still needs doing, before the numbers.
 *
 * The counting cards below say what the season *is*; these say what is wrong with it, and each one
 * carries the action rather than leaving the reader to work it out. A registration refunded without
 * a rebate reads as unpaid for ever, and nothing on this page used to say so.
 */
/*
 * Accounts that cannot sign in, above the season's own warnings.
 *
 * Not a season warning, because it is not about this season: a stranded account belongs to the club
 * and would read the same on every season's overview. It keeps its own card for that reason.
 */
?>
<?= $this->element('Admin/unconfirmed_accounts_card') ?>
<?= $this->element('Admin/stalled_registrations_card') ?>
<?php
if ($warnings):
    $problems = array_values(array_filter($warnings, fn($w) => $w['severity'] === 'problem'));
    ?>
<div class="row g-3 mb-1">
    <div class="col-12">
        <h2 class="h6 text-uppercase text-muted mb-0">
            <i class="bi bi-exclamation-triangle-fill text-warning me-1" aria-hidden="true"></i>
            <?= $problems
                ? __('To look at: {0}, of which problems: {1}', count($warnings), count($problems))
                : __n('{0} thing waiting', '{0} things waiting', count($warnings), count($warnings)) ?>
        </h2>
    </div>
    <?php foreach ($warnings as $warning):
        $isProblem = $warning['severity'] === 'problem'; ?>
    <div class="col-md-6">
        <div class="card h-100 <?= $isProblem ? 'border-warning' : '' ?>">
            <div class="card-body">
                <div class="d-flex align-items-start gap-2 mb-2">
                    <i class="bi <?= $isProblem ? 'bi-exclamation-triangle-fill text-warning' : 'bi-list-check text-secondary' ?> fs-5"
                       aria-hidden="true"></i>
                    <div class="flex-grow-1">
                        <span class="fw-semibold"><?= h($warning['title']) ?></span>
                        <span class="badge <?= $isProblem ? 'text-bg-warning' : 'text-bg-secondary' ?> ms-1">
                            <?= $warning['count'] ?>
                        </span>
                    </div>
                </div>

                <p class="small text-muted mb-2"><?= h($warning['detail']) ?></p>

                <?php if (!empty($warning['names'])): ?>
                <p class="small mb-2">
                    <?= h(implode(', ', $warning['names'])) ?><?php
                    if ($warning['more'] > 0) {
                        echo ' ' . h(__('and {0} more', $warning['more']));
                    } ?>
                </p>
                <?php endif; ?>

                <p class="small mb-0"><strong><?= __('What to do:') ?></strong> <?= h($warning['action']) ?></p>
            </div>
            <?php if ($warning['url'] || !empty($warning['ids'])): ?>
            <div class="card-footer bg-white d-flex flex-wrap gap-2">
                <?php if ($warning['url']): ?>
                <?= $this->Html->link(
                    __('Go there'),
                    $warning['url'],
                    ['class' => 'btn btn-sm ' . ($isProblem ? 'btn-warning' : 'btn-outline-secondary')],
                ) ?>
                <?php endif; ?>
                <?php
                /*
                 * The one warning a registrar cannot act on alone.
                 *
                 * What is missing -- an address, a date of birth -- is not on any screen here; it is
                 * in the member's own head. So this hands the asking back to them: it clears the
                 * confirmation stamp, which holds them on their account page at their next sign-in,
                 * and sends a note saying why before that happens.
                 *
                 * Emitted inline rather than deferred to a block: this page carries no form of its
                 * own, so there is nothing for the postLink's own form to be nested inside. A block
                 * here would need a fetch nobody would remember to add, and the button would
                 * silently do nothing.
                 */
                ?>
                <?php if ($warning['key'] === 'missing-details' && !empty($warning['ids'])): ?>
                    <?= $this->Form->postLink(
                        '<i class="bi bi-envelope me-1" aria-hidden="true"></i>'
                            . __n(
                                'Ask them to fill it in',
                                'Ask all {0} to fill it in',
                                count($warning['ids']),
                                count($warning['ids']),
                            ),
                        [
                            'prefix' => 'Admin/Season',
                            'controller' => 'SeasonManager',
                            'action' => 'askToConfirmDetails',
                            $season->id,
                        ],
                        [
                            'class' => 'btn btn-sm btn-outline-primary',
                            'escapeTitle' => false,
                            'data' => ['user_ids' => $warning['ids']],
                            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                            'confirm' => __('Email them and ask them to check their details? They will be held on their account page at their next sign-in until they have.'),
                        ],
                    ) ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<hr class="my-4">
<?php endif; ?>

<?php
/*
 * Guest attendance belonging to somebody who has since registered.
 *
 * Guest rows are a name a coach typed at the side of the pool, and usually just a first name. Some
 * belong to a swimmer who tried the club and registered afterwards; others belong to a member the
 * coach knew by their first name and wrote down as a guest. Either way the attendance counts
 * towards nobody until it is moved -- not their package allowance, not their swimmer page.
 *
 * Nobody goes looking for it, so it is offered here rather than waiting to be noticed on a tab
 * about a week that is long over. Where a name fits more than one member all of them are shown:
 * choosing between two Davids is the reader's job, not this screen's.
 */
if ($guestMatches): ?>
<div id="guest-attendance" class="card mb-4">
    <div class="card-header">
        <span class="fw-semibold">
            <i class="bi bi-person-check me-1" aria-hidden="true"></i>
            <?= __('Guest attendance that belongs to a member') ?>
            <span class="badge text-bg-secondary ms-1"><?= count($guestMatches) ?></span>
        </span>
    </div>
    <div class="card-body pb-0">
        <p class="small text-muted">
            <?= __('These guests share a name with somebody registered for this season. Moving the '
                . 'attendance across counts it towards their package allowance and puts it on '
                . 'their swimmer page; the lane comes with it.') ?>
        </p>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Practice') ?></th>
                    <th><?= __('Entered as') ?></th>
                    <th><?= __('Looks like') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php
            /*
             * How a name was matched, said plainly.
             *
             * A coach types what they need to remember somebody by, which is usually a first name.
             * "Brielle" is a perfectly good match and also a guess, and the reader is the only one
             * who can tell which -- so the basis is on the row rather than implied by its presence.
             */
            $why = [
                'exact' => null,
                'close' => __('spelled differently'),
                'first_initial' => __('first name and initial'),
                'first_exact' => __('first name only'),
                'first_prefix' => __('shortened first name'),
            ];
            ?>
            <?php foreach ($guestMatches as $match): ?>
                <?php $rows = count($match['candidates']); ?>
                <?php foreach ($match['candidates'] as $i => $candidate): ?>
                <tr>
                    <?php if ($i === 0): ?>
                    <td class="text-nowrap" <?= $rows > 1 ? 'rowspan="' . $rows . '"' : '' ?>>
                        <?= $this->Html->link(
                            h(\Cake\I18n\Date::parse($match['date'])->i18nFormat(\IntlDateFormatter::MEDIUM)),
                            '/season-practices/view/' . $match['practice_id'],
                            ['escapeTitle' => false],
                        ) ?>
                        <?php if ($match['lane'] !== null): ?>
                        <span class="badge text-bg-light border ms-1"><?= __('Lane {0}', $match['lane']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td <?= $rows > 1 ? 'rowspan="' . $rows . '"' : '' ?>>
                        <?= h($match['guest_name']) ?>
                        <?php if ($rows > 1): ?>
                        <div class="small text-muted"><?= __('{0} possible matches', $rows) ?></div>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
                    <td>
                        <?= h($candidate['member_name']) ?>
                        <?php if ($why[$candidate['level']] ?? null): ?>
                        <span class="badge text-bg-warning fw-normal ms-1"><?= h($why[$candidate['level']]) ?></span>
                        <?php endif; ?>
                        <?php
                        // What makes this one plausible beyond the name: the story of a swimmer who
                        // tried the club and joined, or somebody plainly swimming here already.
                        $reasons = [];
                        if ($candidate['registered_after']) {
                            $reasons[] = __('registered after this practice');
                        }
                        if ($candidate['other_attendances'] > 0) {
                            $reasons[] = __(
                                '{0} other practice(s) as a member',
                                $candidate['other_attendances'],
                            );
                        }
                        ?>
                        <?php if ($reasons): ?>
                        <div class="small text-muted"><?= h(implode(' · ', $reasons)) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?= $this->Form->postLink(
                            '<i class="bi bi-arrow-right-circle me-1"></i>' . __('Move it across'),
                            '/admin/season/season-manager/convert-guest-attendance/' . $season->id,
                            [
                                'class' => 'btn btn-sm btn-primary',
                                'escapeTitle' => false,
                                'data' => [
                                    'guest_id' => $match['guest_id'],
                                    'membership_id' => $candidate['membership_id'],
                                ],
                                'confirm' => $rows > 1
                                    ? __(
                                        'Move this attendance to {0}?',
                                        $candidate['member_name'],
                                    )
                                    : false,
                            ],
                        ) ?>
                        <?php if ($i === 0): ?>
                        <?= $this->Form->postLink(
                            $rows > 1 ? __('None of these') : __('Not the same person'),
                            '/admin/season/season-manager/dismiss-guest-match/' . $season->id,
                            [
                                'class' => 'btn btn-sm btn-outline-secondary',
                                'data' => ['guest_id' => $match['guest_id']],
                            ],
                        ) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="row g-3">

    <?php /* ── Registrations ── */ ?>
    <div class="col-md-4">
        <a href="/admin/season/season-manager/registrations/<?= $season->id ?>" class="text-decoration-none">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2">
                        <i class="bi bi-people-fill fs-3 text-primary me-3"></i>
                        <div>
                            <div class="fs-2 fw-bold"><?= $stats['totalMembers'] ?></div>
                            <div class="text-muted small"><?= __('Members') ?></div>
                        </div>
                    </div>
                    <div class="text-muted small">
                        <?= __('{0} paid', $stats['paidMembers']) ?> &middot;
                        <?= __('{0} unpaid', $stats['totalMembers'] - $stats['paidMembers']) ?>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <?php /* ── Practices ── */ ?>
    <div class="col-md-4">
        <a href="/admin/season/season-manager/practices/<?= $season->id ?>" class="text-decoration-none">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2">
                        <i class="bi bi-calendar3 fs-3 text-info me-3"></i>
                        <div>
                            <div class="fs-2 fw-bold"><?= $stats['totalPractices'] ?></div>
                            <div class="text-muted small"><?= __('Practices') ?></div>
                        </div>
                    </div>
                    <?php if ($stats['futurePracticesNoCoach'] > 0): ?>
                    <div class="text-warning small">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <?= __n(
                            '{0} future practice with no coach',
                            '{0} future practices with no coach',
                            $stats['futurePracticesNoCoach'],
                            $stats['futurePracticesNoCoach'],
                        ) ?>
                    </div>
                    <?php else: ?>
                    <div class="text-success small"><i class="bi bi-check-circle me-1"></i><?= __('All future practices have coaches') ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </a>
    </div>

    <?php /* ── Finances ── */ ?>
    <div class="col-md-4">
        <a href="/admin/season/season-manager/finances/<?= $season->id ?>" class="text-decoration-none">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2">
                        <i class="bi bi-cash-stack fs-3 <?= $surplusClass ?> me-3"></i>
                        <div>
                            <div class="fs-2 fw-bold <?= $surplusClass ?>">
                                <?= ($stats['surplus'] > 0 ? '+' : '') . $this->Number->currency($stats['surplus'], null, ['places' => 0]) ?>
                            </div>
                            <div class="text-muted small"><?= __('Surplus / Deficit') ?></div>
                        </div>
                    </div>
                    <div class="text-muted small">
                        <?= __('{0} revenue', $this->Number->currency($stats['revenueTotal'], null, ['places' => 0])) ?> &middot;
                        <?= __('{0} expenses', $this->Number->currency($stats['expenseTotal'], null, ['places' => 0])) ?>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <?php /* ── Coaches ── */ ?>
    <div class="col-md-4">
        <a href="/admin/season/season-manager/roles/<?= $season->id ?>#coaches" class="text-decoration-none">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center">
                    <i class="bi bi-person-badge fs-3 text-secondary me-3"></i>
                    <div>
                        <div class="fs-2 fw-bold"><?= $stats['totalCoaches'] ?></div>
                        <div class="text-muted small"><?= __('Coaches') ?></div>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <?php /* ── Executives ── */ ?>
    <div class="col-md-4">
        <a href="/admin/season/season-manager/roles/<?= $season->id ?>#executives" class="text-decoration-none">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center">
                    <i class="bi bi-briefcase fs-3 text-secondary me-3"></i>
                    <div>
                        <div class="fs-2 fw-bold"><?= $stats['totalExecutives'] ?></div>
                        <div class="text-muted small"><?= __('Executives') ?></div>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <?php /* ── Events ── */ ?>
    <div class="col-md-4">
        <a href="/admin/season/season-manager/events/<?= $season->id ?>" class="text-decoration-none">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center">
                    <i class="bi bi-calendar-event fs-3 text-secondary me-3"></i>
                    <div>
                        <div class="text-muted small"><?= __('Events') ?></div>
                    </div>
                </div>
            </div>
        </a>
    </div>

</div>
