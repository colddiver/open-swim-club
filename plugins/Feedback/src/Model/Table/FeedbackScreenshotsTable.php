<?php
declare(strict_types=1);

namespace Feedback\Model\Table;

use Cake\ORM\Table;

/**
 * FeedbackScreenshots Model
 *
 * @property \Feedback\Model\Table\FeedbackReportsTable&\Cake\ORM\Association\BelongsTo $FeedbackReports
 * @method \Feedback\Model\Entity\FeedbackScreenshot newEmptyEntity()
 * @method \Feedback\Model\Entity\FeedbackScreenshot newEntity(array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackScreenshot> newEntities(array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackScreenshot get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Feedback\Model\Entity\FeedbackScreenshot findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackScreenshot patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\Feedback\Model\Entity\FeedbackScreenshot> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackScreenshot|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \Feedback\Model\Entity\FeedbackScreenshot saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackScreenshot>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackScreenshot>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackScreenshot>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackScreenshot> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackScreenshot>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackScreenshot>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\Feedback\Model\Entity\FeedbackScreenshot>|\Cake\Datasource\ResultSetInterface<\Feedback\Model\Entity\FeedbackScreenshot> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class FeedbackScreenshotsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('feedback_screenshots');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');

        $this->belongsTo('FeedbackReports', [
            'className' => 'Feedback.FeedbackReports',
            'foreignKey' => 'report_id',
            'joinType' => 'INNER',
        ]);
    }
}
