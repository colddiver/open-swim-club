<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The club's own terminology, sent with each translation request that contains it
 * (Docs/ai-assistance.md, section 4.3): "meet" is « compétition » here, "practice group" is
 * « groupe d'entraînement ».
 *
 * The term itself is translated through the Translate behaviour, like every other translated
 * field, so it has no column: one row is one term, its wording in each language lives in
 * content_translations. `notes` tells the model (and the next administrator) when the term
 * applies.
 */
class AiGlossaryTerms extends BaseMigration
{
    public function change(): void
    {
        $this->table('ai_glossary_terms')
            ->addColumn('notes', 'text', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('created_by', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified_by', 'uuid', ['null' => true, 'default' => null])
            ->create();
    }
}
