<?php
declare(strict_types=1);

namespace App\Service\Ai\Drafting;

/**
 * One screen a writing aid drafts on (Docs/ai-assistance.md, section 8): the fields it fills in
 * every language, what the text is for, and the rules the draft is held to.
 *
 * Declared in code (Surfaces), never by the page: the page only sends the author's notes and the
 * current text of these fields, so what reaches the model is a property of the surface.
 */
final class Surface
{
    /**
     * @param string $name Its key in the request and in the run log.
     * @param string $purpose What the text is, for the model, in English.
     * @param array<string, array{type: string, maxlength: int|null, label: string}> $fields By field
     *   name; type is text, textarea or rich (HTML).
     * @param array<string, string>|null $tokens The {{tokens}} a draft may use, with what each
     *   stands for; null when tokens have nothing to do with the text, and then none may appear.
     * @param bool $keepTokens Every token in a field's current text must be in its draft.
     * @param bool $image The record's picture is sent (RecordImages), so the category's model must
     *   read images, and the surface needs a saved record.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $purpose,
        public readonly array $fields,
        public readonly ?array $tokens = null,
        public readonly bool $keepTokens = false,
        public readonly bool $image = false,
    ) {
    }
}
