<?php
/**
 * The roles somebody held when a report was filed or a failure happened to them, as badges.
 *
 * Labels come from the host's `Feedback.userRoles` and are shown as the host wrote them: they are
 * machine tokens (`coach`, `member`), not prose, and translating them here would be guessing.
 * Renders nothing when nothing was recorded.
 *
 * @var \App\View\AppView $this
 * @var string|null $roles The stored, comma-separated value.
 */
use Feedback\Service\Roles;

$labels = Roles::decode($roles ?? null);
if (!$labels) {
    return;
}
?>
<span class="fb-roles" title="<?= h(__d('feedback', 'Roles at the time')) ?>">
    <?php foreach ($labels as $label): ?>
        <span class="badge fw-normal text-bg-light border"><?= h($label) ?></span>
    <?php endforeach; ?>
</span>
