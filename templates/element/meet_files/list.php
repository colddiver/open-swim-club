<?php
/**
 * The host's files a meet holds: each current file, a link to it, and what can be done with it. A
 * file that looks like a new version of another asks whether it replaces it.
 *
 * Inside another form (the meet's editor), pass `block`: the buttons' forms go into that block, to
 * be fetched after the outer form's end, since a form inside a form is dropped by the browser.
 *
 * @var \App\View\AppView $this
 * @var int $meetId
 * @var list<\App\Model\Entity\MeetFile> $meetFiles  MeetFiles::current()
 * @var list<\App\Model\Entity\MeetFile> $pastFiles  MeetFiles::history(), or none
 * @var string|null $block
 */
use App\Model\Table\MeetFilesTable;

$block ??= null;
$pastFiles ??= [];
$post = function (string $title, string $action, int $fileId, string $class, ?string $confirm = null) use ($meetId, $block): string {
    $options = ['class' => 'btn btn-sm ' . $class];
    if ($block !== null) {
        $options['block'] = $block;
    }
    if ($confirm !== null) {
        $options['confirm'] = $confirm;
    }

    return $this->Form->postLink(
        $title,
        ['prefix' => 'Admin/Meet', 'controller' => 'EntryFiles', 'action' => $action, $meetId, $fileId],
        $options,
    );
};
$when = fn(\App\Model\Entity\MeetFile $f): string => $f->created?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT]) ?? '';
$size = fn(int $bytes): string => \Cake\I18n\Number::toReadableSize($bytes);
?>
<?php if ($meetFiles === []): ?>
<p class="small text-muted mb-0"><?= __('No file from the host yet.') ?></p>
<?php else: ?>
<ul class="list-group list-group-flush small mb-0" id="meet-files">
    <?php foreach ($meetFiles as $file): ?>
    <li class="list-group-item px-0">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <i class="bi <?= $file->kind === MeetFilesTable::EVENTS ? 'bi-list-ol' : 'bi-file-earmark-text' ?>" aria-hidden="true"></i>
            <span class="badge text-bg-light border"><?= $file->kind === MeetFilesTable::EVENTS ? h(__('Events file')) : h(__('Document')) ?></span>
            <?php if ($file->url() !== null): ?>
            <?= $this->Html->link($file->name, $file->url(), ['target' => '_blank', 'rel' => 'noopener', 'class' => 'fw-semibold']) ?>
            <?php else: ?>
            <span class="fw-semibold"><?= h($file->name) ?></span>
            <?php endif; ?>
            <span class="text-muted"><?= h($size($file->size)) ?> · <?= h(__('uploaded {0}', $when($file))) ?><?= $file->creator !== null ? ' · ' . h(trim($file->creator->first_name . ' ' . $file->creator->last_name)) : '' ?></span>
            <span class="ms-auto"><?= $post(
                __('Delete'),
                'removeFile',
                $file->id,
                'btn-outline-danger py-0',
                $file->kind === MeetFilesTable::EVENTS
                    ? __('Delete {0}? The events it brought stay with the meet.', $file->name)
                    : __('Delete {0}?', $file->name),
            ) ?></span>
        </div>
        <?php if ($file->suggests_replacing !== null): ?>
        <div class="alert alert-warning py-2 px-3 mt-2 mb-0 d-flex align-items-center gap-2 flex-wrap">
            <span><?= __('This looks like a new version of {0}. Does it replace it? A meet over several days can have a file for each day.', '<strong>' . h($file->suggests_replacing->name) . '</strong>') ?></span>
            <span class="ms-auto d-flex gap-2">
                <?= $post(__('Replace it'), 'replaceFile', $file->id, 'btn-warning py-0') ?>
                <?= $post(__('Keep both'), 'keepBothFiles', $file->id, 'btn-outline-secondary py-0') ?>
            </span>
        </div>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if ($pastFiles !== []): ?>
<details class="small mt-2">
    <summary class="text-muted"><?= __('Earlier files ({0}): uploading one of them again is refused.', count($pastFiles)) ?></summary>
    <ul class="list-unstyled mb-0 mt-1 text-muted">
        <?php foreach ($pastFiles as $file): ?>
        <li><?= h($file->name) ?> · <?= h(__('uploaded {0}', $when($file))) ?> · <?= $file->status === MeetFilesTable::REPLACED ? h(__('replaced by a newer version')) : h(__('deleted')) ?></li>
        <?php endforeach; ?>
    </ul>
</details>
<?php endif; ?>
