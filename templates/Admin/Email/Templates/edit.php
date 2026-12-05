<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailTemplate $template
 * @var string[] $configuredLocales
 * @var string[] $cmsTokens
 */
$this->assign('title', __('Edit Template: {0}', h($template->name)));
$isEdit        = true;
$monacoBase    = $this->Url->build('/monaco-editor/min/vs', ['fullBase' => false]);
$csrfToken     = $this->request->getAttribute('csrfToken');
$formAction    = $this->Url->build(['action' => 'edit', $template->id]);
?>

<?= $this->element('Admin/Email/Templates/template_form', compact(
    'template', 'configuredLocales', 'cmsTokens', 'isEdit', 'monacoBase', 'csrfToken', 'formAction'
)) ?>
