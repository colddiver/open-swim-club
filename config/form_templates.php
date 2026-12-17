<?php
/**
 * Bootstrap 5 form templates for CakePHP's FormHelper.
 * Loaded globally in AppView so all Form->control() calls get Bootstrap classes
 * without needing explicit 'class' options in every view.
 */
return [
    // Wraps the entire control (label + input + error)
    'inputContainer'         => '<div class="mb-3 {{type}}{{required}}">{{content}}{{help}}</div>',
    'inputContainerError'    => '<div class="mb-3 {{type}}{{required}} is-invalid">{{content}}{{error}}{{help}}</div>',

    // Labels — {{attrs}} carries the `for` attribute (and `required` class when CakePHP adds it)
    'label'                  => '<label class="form-label" {{attrs}}>{{text}}</label>',

    // Standard text/number/email/date/etc. inputs
    'input'                  => '<input class="form-control" type="{{type}}" name="{{name}}" {{attrs}}/>',
    'inputSubmit'            => '<input type="{{type}}" {{attrs}}/>',
    'textarea'               => '<textarea class="form-control" name="{{name}}" {{attrs}}>{{value}}</textarea>',

    // Select
    // NOTE: the class is baked in here, and {{attrs}} appends whatever else the
    // caller passed -- so a 'class' option on a select control renders as a
    // SECOND class attribute and the browser keeps only this one. Style a select
    // from the outside, or key JavaScript off its name or its form, never off a
    // class handed to Form->control().
    'select'                 => '<select class="form-select" name="{{name}}" {{attrs}}>{{content}}</select>',
    'selectMultiple'         => '<select class="form-select" name="{{name}}[]" multiple="multiple" {{attrs}}>{{content}}</select>',

    // Checkbox — Bootstrap 5 requires input + label inside a .form-check div.
    // checkboxFormGroup:  wraps the checkbox+hidden+label in .form-check (used by Form->control())
    // checkboxWrapper:    same wrapper used by multicheckbox / radio items
    // checkboxContainer:  outer mb-3 div
    // nestingLabel:       form-check-label used for the label inside checkbox/radio wrappers
    'checkbox'               => '<input type="checkbox" class="form-check-input" name="{{name}}" value="{{value}}" {{attrs}}/>',
    'checkboxFormGroup'      => '<div class="form-check">{{input}}{{label}}</div>',
    'checkboxWrapper'        => '<div class="form-check">{{input}}{{label}}</div>',
    'checkboxContainer'      => '<div class="mb-3 {{required}}">{{content}}</div>',
    'checkboxContainerError' => '<div class="mb-3 {{required}} is-invalid">{{content}}{{error}}</div>',

    // Radio — same fix: input before label, container has no form-check
    'radio'                  => '<input type="radio" class="form-check-input" name="{{name}}" value="{{value}}" {{attrs}}/>',
    'radioWrapper'           => '<div class="form-check">{{input}}{{label}}</div>',
    'radioContainer'         => '<div class="mb-3 {{required}}">{{content}}</div>',

    // nestingLabel is used by CakePHP for labels inside checkbox/radio wrappers
    'nestingLabel'           => '<label class="form-check-label" {{attrs}}>{{text}}</label>',

    /*
     * Validation error.
     *
     * `d-block` is doing real work here. Bootstrap only reveals `.invalid-feedback` when it sits
     * beside a control carrying `.is-invalid` — and nothing here ever puts it on a control.
     * `inputContainerError` below puts it on the wrapping div, where Bootstrap does not look, and
     * the `errorClass` CakePHP adds to the control arrives as a *second* `class` attribute that
     * the browser discards in favour of the first.
     *
     * So every validation message in this application rendered into the page and was invisible.
     * Somebody filled in the feedback form, was told "the report could not be saved — see the
     * notes below", and there were no notes below: the note was there, in `display: none`.
     *
     * Forcing it visible is one word and fixes every form at once. Both layouts load Bootstrap, so
     * it needs no stylesheet of its own — which matters, because webroot/css has been shadowed by
     * a volume mount before now.
     *
     * `inputError` used to sit here. CakePHP has no such template — it only swaps the *container*
     * template for `{type}ContainerError` — so it was never rendered by anything.
     */
    'error'                  => '<div class="invalid-feedback d-block">{{content}}</div>',

    // File
    'file'                   => '<input class="form-control" type="file" name="{{name}}" {{attrs}}/>',
];
