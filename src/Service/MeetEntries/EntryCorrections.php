<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Model\Entity\Meet;
use App\Service\MeetRuleEngineService;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * A swimmer correcting the events and seed times the club entered for them, from their payment link.
 *
 * The club decides whether they may (a site setting, off unless somebody turns it on): in a children's club
 * the coach chooses what is swum. They may until they pay, and no later than the meet takes changes.
 */
final class EntryCorrections
{
    use LocatorAwareTrait;

    /** The site setting: `1` when swimmers may correct what the club entered. */
    public const SETTING = 'meet_entries_swimmers_may_correct';

    public function areAllowed(): bool
    {
        return ($this->fetchTable('SiteSettings')->findAsKeyValue()[self::SETTING] ?? '0') === '1';
    }

    /** The last moment for a correction: the meet's deadline for changes, or for registering, or its start. */
    public static function until(Meet $meet): ?DateTime
    {
        return $meet->registration_change_deadline ?? $meet->registration_deadline ?? $meet->start_datetime;
    }

    public function mayCorrect(EntityInterface $registration, EntityInterface $swimmer, Meet $meet): bool
    {
        $until = self::until($meet);

        return $this->areAllowed()
            && $swimmer->get('user_id') !== null
            && AdminEntries::isClubs($registration)
            && $registration->get('registration_status') === 'confirmed'
            && $registration->get('payment_status') === 'pending'
            && ($until === null || !$until->isPast());
    }

    /**
     * Make the entries what the swimmer says, and what they owe follow them.
     *
     * The amount moves by what the events added or taken away cost, so one the club set by hand keeps the
     * difference it was given.
     *
     * @param array<int, int|null> $wanted Seed times by meet session event id.
     * @return list<string> Why nothing was saved; empty when it was.
     */
    public function save(EntityInterface $registration, EntityInterface $swimmer, Meet $meet, array $wanted): array
    {
        $closed = __('These entries can no longer be changed here. Ask the club.');
        if (!$this->mayCorrect($registration, $swimmer, $meet)) {
            return [$closed];
        }
        $entries = new AdminEntries($meet);
        $offered = [];
        $before = [];
        $theirs = [];
        foreach ($entries->form((string)$swimmer->get('user_id'))['sessions'] as $session) {
            foreach ($session['events'] as $event) {
                if ($event['theirs']) {
                    $theirs[] = $event['id'];
                    continue;
                }
                $offered[$event['id']] = true;
                if ($event['chosen']) {
                    $before[$event['id']] = true;
                }
            }
        }
        $wanted = array_intersect_key($wanted, $offered);
        if ($wanted === []) {
            return [__('Keep at least one event. To withdraw from the meet, ask the club.')];
        }
        // What the club chose may break a rule on purpose; a seed time can be corrected all the same.
        if (array_diff_key($wanted, $before) !== [] || array_diff_key($before, $wanted) !== []) {
            $problems = (new MeetRuleEngineService())
                ->validate((int)$meet->id, 0, [...array_keys($wanted), ...$theirs], []);
            if ($problems !== []) {
                return array_values($problems);
            }
        }
        $payments = new ClubEntryPayments();
        // A card form opened for the old amount would take money the site then refuses.
        if (!$payments->endIntent($registration)) {
            return [__('A card payment for these entries is under way. Look again in a few minutes.')];
        }

        $registrations = $this->fetchTable('MeetSwimmerRegistrations');
        $isSaved = $registrations->getConnection()->transactional(
            function () use (
                $registrations,
                $registration,
                $swimmer,
                $meet,
                $entries,
                $payments,
                $wanted,
                $before,
            ): bool {
                $locked = $registrations->find()
                    ->where(['MeetSwimmerRegistrations.id' => $registration->get('id')])
                    ->epilog('FOR UPDATE')
                    ->firstOrFail();
                // Or a card payment was opened in the meantime, for the amount as it was.
                $isPaying = (string)$locked->get('provider_payment_reference') !== '';
                if ($isPaying || !$this->mayCorrect($locked, $swimmer, $meet)) {
                    return false;
                }
                $entries->save((string)$swimmer->get('user_id'), $wanted);
                $now = $registrations->get($locked->get('id'));
                $owed = round(max(0.0, (float)$now->get('total_amount')
                    + $payments->suggested($meet, count($wanted))
                    - $payments->suggested($meet, count($before))), 2);
                $data = (array)json_decode((string)$now->get('wizard_data'), true);
                $now->patch([
                    'total_amount' => $owed,
                    'payment_status' => $owed > 0 ? 'pending' : 'not_required',
                    'wizard_data' => json_encode(['corrected_at' => gmdate('c')] + $data),
                ]);
                $registrations->saveOrFail($now);

                return true;
            },
        );

        return $isSaved ? [] : [$closed];
    }

    /** When the swimmer last corrected what the club entered, in the club's time; null if they did not. */
    public static function correctedAt(EntityInterface $registration): ?DateTime
    {
        $data = json_decode((string)$registration->get('wizard_data'), true);
        $when = is_array($data) ? ($data['corrected_at'] ?? null) : null;

        return is_string($when) ? (new DateTime($when))->setTimezone(date_default_timezone_get()) : null;
    }
}
