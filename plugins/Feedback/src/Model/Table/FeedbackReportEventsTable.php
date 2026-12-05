<?php
declare(strict_types=1);

namespace Feedback\Model\Table;

use Cake\ORM\Table;

/**
 * The triage trail.
 *
 * Same reasoning as the deployment activity log: a status that changed with no record of who or
 * why is an argument waiting to happen.
 *
 * @property \Feedback\Model\Table\FeedbackReportsTable&\Cake\ORM\Association\BelongsTo $FeedbackReports
 * @method \Feedback\Model\Entity\FeedbackReportEvent newEmptyEntity()
 * @method \Feedback\Model\Entity\FeedbackReportEvent newEntity(array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackReportEvent> newEntities(array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReportEvent get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Feedback\Model\Entity\FeedbackReportEvent findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReportEvent patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackReportEvent> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReportEvent|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackReportEvent saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReportEvent>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReportEvent>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReportEvent>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReportEvent> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReportEvent>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReportEvent>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackReportEvent>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackReportEvent> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class FeedbackReportEventsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('feedback_report_events');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');

        $this->belongsTo('FeedbackReports', [
            'className' => 'Feedback.FeedbackReports',
            'foreignKey' => 'report_id',
            'joinType' => 'INNER',
        ]);
    }
}
