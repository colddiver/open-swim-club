<?php
declare(strict_types=1);

namespace App\Service\Ai\Drafting;

use App\Service\Cms\BlockOwner;

/**
 * One code editor that *Edit with AI* works in (Docs/ai-assistance.md, section 8): what its code is
 * for, and the rules a change to it is held to. Declared in code (CodeSurfaces), never by the page.
 */
final class CodeSurface
{
    /**
     * @param string $name Its key in the request and in the run log.
     * @param string $purpose What the code is, for the model, in English.
     * @param array<string, string> $tokens The {{tokens}} the code may use, with what each stands for.
     * @param string $language `html` or `css`.
     * @param \App\Service\Cms\BlockOwner|null $owner The block new wording belongs to; null where the
     *   text is written straight into the code.
     * @param bool $cleaned Whether the editor cleans what anybody but a superuser saves
     *   (CodeEditorTrait), so the change is shown as it would be stored.
     * @param list<string> $required The tokens the code cannot do without.
     * @param string|null $background Code the change builds on and cannot alter.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $purpose,
        public readonly array $tokens,
        public readonly string $language = 'html',
        public readonly ?BlockOwner $owner = null,
        public readonly bool $cleaned = false,
        public readonly array $required = [],
        public readonly ?string $background = null,
    ) {
    }
}
