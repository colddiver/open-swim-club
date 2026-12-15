<?php
declare(strict_types=1);

namespace App\Controller\Admin\Email;

use App\Controller\AppController;
use App\Service\Ai\AiSettings;
use App\Service\Email\CampaignCheck;
use App\Service\RequestThrottle;
use Cake\Http\Response;
use Cake\I18n\Date;

/**
 * Club events and extra practices that group emails announced and the calendar does not have (Docs/ai-assistance.md,
 * section 5.4): the follow-up list, its decisions, and the scan of sent campaigns that fills it.
 *
 * The same list shows in the season manager's events tab, for that season's dates, and the admin
 * screens carry a setup issue while it is not empty. Each entry is decided once: created (the
 * events screen's form, prefilled), linked to an event already there, or dismissed with a reason.
 */
class AnnouncedEventsController extends AppController
{
    /** How many sent campaigns one press of *Scan* reads: each is a call to the model. */
    private const SCAN_BATCH = 5;

    /** How far back the scan button looks. The command can go further. */
    private const SCAN_DAYS = 180;

    public function index(): void
    {
        $check = new CampaignCheck();
        $this->set('announced', $check->outstanding());
        $this->set('canScan', AiSettings::load()->isEnabled('extraction'));
        $this->set('unread', count($check->unread(Date::today()->subDays(self::SCAN_DAYS))));
    }

    /**
     * It is this event, or this practice: one already in the calendar.
     */
    public function link(int $id): ?Response
    {
        $this->request->allowMethod('post');
        $practiceId = (int)$this->request->getData('season_practice_id');
        $ok = (new CampaignCheck())->decideLater($id, [
            'decision' => 'linked',
            'club_event_id' => (int)$this->request->getData('club_event_id'),
            'season_practice_id' => $practiceId,
        ], $this->userId());
        if (!$ok) {
            $this->Flash->error(__('That could not be recorded. It may have been decided already.'));
        } elseif ($practiceId > 0) {
            $this->Flash->success(__('Recorded: the email announced that practice.'));
        } else {
            $this->Flash->success(__('Linked. The event shows the email that announced it.'));
        }

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
    }

    /**
     * Not one to create: not a club event, someone else's, or later.
     */
    public function dismiss(int $id): ?Response
    {
        $this->request->allowMethod('post');
        $ok = (new CampaignCheck())->decideLater($id, [
            'decision' => 'dismissed',
            'reason' => (string)$this->request->getData('reason'),
        ], $this->userId());
        $ok
            ? $this->Flash->success(__('Dismissed.'))
            : $this->Flash->error(__('That could not be recorded. It may have been decided already.'));

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
    }

    /**
     * Read a few sent campaigns nobody has looked at yet.
     */
    public function scan(): ?Response
    {
        $this->request->allowMethod('post');
        $userId = $this->userId();
        if (!AiSettings::load()->isEnabled('extraction')) {
            $this->Flash->error(__('No model is connected for reading documents.'));
        } elseif (RequestThrottle::forAi()->hit($this->request, $userId)) {
            $this->Flash->error(
                __('Too many requests to the model in a short time. Wait a few minutes, then try again.'),
            );
        } else {
            $result = (new CampaignCheck())->scan(Date::today()->subDays(self::SCAN_DAYS), self::SCAN_BATCH, $userId);
            // phpcs:ignore Generic.Files.LineLength.TooLong
            $message = __('{0} sent email(s) read; {1} club event(s) or extra practice(s) found that may need creating. {2} left to read.', $result['read'], $result['found'], $result['left']);
            if ($result['failed'] > 0) {
                $retry = __('The model did not answer for {0}; they will be read next time.', $result['failed']);
                $message .= ' ' . $retry;
                if ($result['error'] !== null) {
                    $message .= ' ' . __('It said: {0} (AI assistance › Run log has every call.)', $result['error']);
                }
                $this->Flash->warning($message);
            } else {
                $this->Flash->success($message);
            }
        }

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
    }

    private function userId(): ?string
    {
        $id = $this->request->getAttribute('identity')?->get('id');

        return $id !== null ? (string)$id : null;
    }
}
