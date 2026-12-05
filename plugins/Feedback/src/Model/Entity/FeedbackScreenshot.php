<?php
declare(strict_types=1);

namespace Feedback\Model\Entity;

use Cake\ORM\Entity;

/**
 * FeedbackScreenshot Entity
 *
 * @property int $id
 * @property int $report_id
 * @property string $filename
 * @property string $mime_type
 * @property int $byte_size
 * @property int|null $width
 * @property int|null $height
 * @property string|null $capture_method
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $created
 * @property \Feedback\Model\Entity\FeedbackReport $feedback_report
 */
class FeedbackScreenshot extends Entity
{
    // The stored-image metadata a screenshot save sets (audit finding F14): what the store returns
    // (filename, type, size, dimensions) plus the row it belongs to and who captured it. No
    // wildcard, so a form post cannot set anything else.
    protected array $_accessible = [
        'report_id' => true,
        'filename' => true,
        'mime_type' => true,
        'byte_size' => true,
        'width' => true,
        'height' => true,
        'capture_method' => true,
        'created_by' => true,
    ];
}
