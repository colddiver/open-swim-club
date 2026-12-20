<?php
/**
 * Who is going to a meet another club hosts and how they get there, as members say on its public page.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var list<\Cake\Datasource\EntityInterface> $participants
 */
?>
<div class="card">
    <div class="card-header fw-semibold"><?= __('Who’s coming') ?></div>
    <?php
    $going = array_values(array_filter($participants, fn($p) => $meet->has_club_registration || $p->is_attending));
    ?>
    <?php if ($going): ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= __('Member') ?></th>
                    <th scope="col"><?= __('Needs a ride') ?></th>
                    <th scope="col"><?= __('Offers a ride') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($going as $p): ?>
                <tr>
                    <td><?= $p->user ? $this->Html->link(h(trim($p->user->first_name . ' ' . $p->user->last_name)), $this->Back->from('/admin/users/view/' . $p->user_id), ['escapeTitle' => false]) : '—' ?></td>
                    <td><?= $p->is_needing_transportation ? '<i class="bi bi-check-lg text-success"></i>' : '' ?></td>
                    <td><?= $p->is_providing_transportation ? '<i class="bi bi-check-lg text-success"></i>' : '' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <div class="card-body small text-muted">
        <?= $meet->has_club_registration
            ? __('Nobody has asked for or offered a ride yet.')
            : __('Nobody has said they are going yet. Members say so on the meet’s public page.') ?>
    </div>
    <?php endif; ?>
</div>
