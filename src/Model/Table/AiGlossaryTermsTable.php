<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\AiGlossaryTerm;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\Behavior\Translate\EavStrategy;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * The club's terminology, for translation (Docs/ai-assistance.md, section 4.3).
 *
 * @method \App\Model\Entity\AiGlossaryTerm newEmptyEntity()
 * @method \App\Model\Entity\AiGlossaryTerm newEntity(array $data, array $options = [])
 * @method \App\Model\Entity\AiGlossaryTerm get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\AiGlossaryTerm patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\AiGlossaryTerm|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class AiGlossaryTermsTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('ai_glossary_terms');
        $this->setDisplayField('term');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => EavStrategy::class,
            'defaultLocale' => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['term'],
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('notes')
            ->maxLength('notes', 1000)
            ->allowEmptyString('notes');

        return $validator;
    }

    /**
     * Every term, with its wording in every language.
     *
     * @return list<\App\Model\Entity\AiGlossaryTerm>
     */
    public function allWithTranslations(): array
    {
        $terms = [];
        foreach ($this->find('translations')->all() as $term) {
            if ($term instanceof AiGlossaryTerm) {
                $terms[] = $term;
            }
        }

        return $terms;
    }

    /**
     * One term, with its wording in every language.
     *
     * @throws \Cake\Datasource\Exception\RecordNotFoundException
     */
    public function getWithTranslations(int $id): AiGlossaryTerm
    {
        $term = $this->find('translations')->where([$this->aliasField('id') => $id])->first();
        if (!$term instanceof AiGlossaryTerm) {
            throw new RecordNotFoundException(sprintf('No glossary term %d.', $id));
        }

        return $term;
    }

    /**
     * The terms whose wording in `$from` occurs in `$text`, with their wording in `$to`.
     *
     * Whole words, case ignored, longest first so that "heat sheet" is found before "heat". A
     * term with no wording in either language is left out: it can tell the model nothing.
     *
     * @return list<array{source: string, target: string, notes: string}>
     */
    public function occurringIn(string $text, string $from, string $to): array
    {
        $found = [];
        foreach ($this->allWithTranslations() as $term) {
            $source = trim((string)($term->translation($from)->get('term') ?? ''));
            $target = trim((string)($term->translation($to)->get('term') ?? ''));
            if ($source === '' || $target === '') {
                continue;
            }
            $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($source, '/') . '(?![\p{L}\p{N}])/iu';
            if (preg_match($pattern, $text)) {
                $found[] = ['source' => $source, 'target' => $target, 'notes' => trim((string)$term->notes)];
            }
        }
        usort($found, fn(array $a, array $b): int => mb_strlen($b['source']) <=> mb_strlen($a['source']));

        return $found;
    }
}
