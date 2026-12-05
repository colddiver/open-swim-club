<?php
declare(strict_types=1);

namespace Feedback\Model\Table;

use Cake\ORM\Table;

/**
 * Each time the same problem happened again.
 *
 * A table rather than only a counter on the report, because *who* and *when* is the difference
 * between an edge case one person found and something everybody hits on Monday morning.
 *
 * @property \Feedback\Model\Table\FeedbackReportsTable&\Cake\ORM\Association\BelongsTo $FeedbackReports
 * @method \Feedback\Model\Entity\FeedbackReportOccurrence newEmptyEntity()
 * @method \Feedback\Model\Entity\FeedbackReportOccurrence newEntity(array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackReportOccurrence> newEntities(array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReportOccurrence get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Feedback\Model\Entity\FeedbackReportOccurrence findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReportOccurrence patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackReportOccurrence> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReportOccurrence|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReportOccurrence saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReportOccurrence>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReportOccurrence>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReportOccurrence>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReportOccurrence> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReportOccurrence>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReportOccurrence>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReportOccurrence>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReportOccurrence> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class FeedbackReportOccurrencesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('feedback_report_occurrences');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');

        $this->belongsTo('FeedbackReports', [
            'className' => 'Feedback.FeedbackReports',
            'foreignKey' => 'report_id',
            'joinType' => 'INNER',
        ]);
    }
}
