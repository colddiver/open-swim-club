<?php
/**
 * The AI translation script and its configuration, once per page (webroot/js/ai-translate.js).
 *
 * translation-row.php asks for it; a form that builds its own language fields does too, after
 * checking that translation is on. The fields it serves carry data-ai-field, data-ai-locale and
 * data-ai-type, inside an element with data-ai-row.
 *
 * @var \App\View\AppView $this
 * @var list<string> $locales The site's languages, the reference first.
 */
?>
<?php if (!$this->get('_aiTranslationScript')):
    $this->set('_aiTranslationScript', true);
    $languageName = fn(string $locale): string => \Locale::getDisplayLanguage($locale, \Cake\I18n\I18n::getLocale()) ?: strtoupper($locale);
    $this->append('script', '<script type="application/json" id="ai-translate-config">' . json_encode([
        'fillUrl' => $this->Url->build('/admin/ai-translations/fill'),
        'updateUrl' => $this->Url->build('/admin/ai-translations/update'),
        'helpUrl' => $this->Url->build('/help/translating-with-ai'),
        'csrf' => (string)$this->getRequest()->getAttribute('csrfToken'),
        'reference' => $locales[0],
        // The language the person works in, which a field is translated from when it has text.
        'preferred' => substr(\Cake\I18n\I18n::getLocale(), 0, 2),
        'languages' => array_combine($locales, array_map($languageName, $locales)),
        'strings' => [
            'formButton' => __('Translate empty fields'),
            'formButtonTitle' => __('Each empty field is translated from a language in which it has text, the one you work in first.'),
            'howItWorks' => __('How this works'),
            'fieldButton' => __('Translate'),
            'fieldTitle' => __('Translate this field from {0}'),
            'confirmReplace' => __('Replace the text in {0} with a new translation from {1}?'),
            'working' => __('Translating…'),
            'filledOne' => __('1 field filled. Review it before saving.'),
            'filledMany' => __('{0} fields filled. Review them before saving.'),
            'nothingEmpty' => __('Every field already has a translation. To replace one, use the Translate button beside it.'),
            'nothingToTranslate' => __('There is nothing to translate yet: write the text in one language first.'),
            'nothingToTranslateField' => __('There is nothing to translate yet: write this field in another language first.'),
            'marker' => __('Machine translation: review before saving'),
            'notice' => __('Some fields were translated by AI. Read them before you save.'),
            'update' => __('Update {0} to match this change'),
            'failed' => __('The translation service did not answer. Try again in a moment, or translate by hand.'),
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>');
    $this->Html->script('ai-translate', ['block' => 'script']);
endif; ?>
