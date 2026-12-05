<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailTemplate $template
 * @var string[] $configuredLocales
 * @var string[] $cmsTokens
 */
$this->assign('title', __('New Email Template'));
$isEdit        = false;
$monacoBase    = $this->Url->build('/monaco-editor/min/vs', ['fullBase' => false]);
$csrfToken     = $this->request->getAttribute('csrfToken');
$formAction    = $this->Url->build(['action' => 'add']);
?>

<?= $this->element('Admin/Email/Templates/template_form', compact(
    'template', 'configuredLocales', 'cmsTokens', 'isEdit', 'monacoBase', 'csrfToken', 'formAction'
)) ?>
