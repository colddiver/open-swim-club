<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Lib\Sdif\SdifReader;
use App\Lib\SwimTime;
use App\Model\Entity\Meet;
use App\Service\MeetEntries\AdminEntries;
use App\Service\MeetEntries\ClubEntryExport;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\HostedEntriesImport;
use App\Service\MeetEntries\MeetDetailsFromFile;
use App\Service\MeetEntries\MeetEventsImport;
use App\Service\MeetEntries\MeetMatches;
use App\Service\MeetEntries\MeetPackage;
use App\Service\MeetEntries\PendingEventsFiles;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\I18n\Number;
use DateTimeInterface;
use IntlDateFormatter;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * The files swimming clubs exchange about a meet, so the club needs no other software to do it.
 *
 * For a meet somebody else hosts: the host's meet events file read in, so the meet has the host's
 * events under the host's numbers; and the entry file the club sends to whoever collects the
 * meet's entries, built from the registrations members completed here, with every swimmer the
 * receiver would refuse listed before the file is made, and a place to fix them.
 *
 * For a meet the club hosts: the entry files other clubs send, read into the meet.
 */
class EntryFilesController extends AppController
{
    /** What a registration number can look like: digits and letters, nothing else. */
    private const ID_PATTERN = '/^[A-Za-z0-9]{1,20}$/';

    /** Where an uploaded entry file waits between its preview and the import. */
    private const PENDING_KEY = 'EntryFiles.pending';

    /** Where a package read on the start page waits to be told which meet it is for. */
    private const START_KEY = 'EntryFiles.start';

    public function index(int $meetId): ?Response
    {
        $export = ClubEntryExport::forMeet($meetId);
        $meet = $this->meetForNav($meetId);
        $settings = $this->fetchTable('SiteSettings')->findAsKeyValue();
        $identity = $this->request->getAttribute('identity');

        // What the host's file, read last, still says differently from the meet.
        $pending = new PendingEventsFiles($this->request->getSession());
        $file = $pending->read($pending->comparisonFor($meetId));
        $details = new MeetDetailsFromFile();
        $differences = $file !== null ? $details->differences($meet, $details->proposal($file)) : [];
        if ($file !== null && $differences === []) {
            $pending->endComparison($meetId);
        }

        $this->set([
            'meet' => $meet,
            'differences' => $differences,
            'plan' => $export->plan(),
            'owing' => (new ClubEntryPayments())->owing($meetId),
            'teamCode' => (string)($settings[ClubEntryExport::TEAM_CODE_SETTING] ?? $this->ownClubCode()),
            'teamName' => $this->ownClubName(),
            'contactName' => trim((string)$identity?->get('first_name') . ' ' . (string)$identity?->get('last_name')),
            'contactPhone' => (string)($identity?->get('phone') ?? ''),
            'title' => __('Entry Files'),
        ]);

        return null;
    }

    /**
     * Save the registration numbers typed in on the entry-file page.
     *
     * Onto the meet swimmer, which is where the file reads them first; and for a member, onto their
     * governing-body registration for the season of the meet too, when that row exists without one,
     * so the next meet does not ask again.
     */
    public function saveIds(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        $swimmers = $this->fetchTable('MeetSwimmers');
        $saved = 0;
        $refused = [];

        foreach ((array)$this->request->getData('ids') as $swimmerId => $value) {
            $value = strtoupper(trim((string)$value));
            if ($value === '') {
                continue;
            }
            $swimmer = $swimmers->find()->where(['id' => (string)$swimmerId, 'meet_id' => $meetId])->first();
            if ($swimmer === null) {
                continue;
            }
            if (preg_match(self::ID_PATTERN, $value) !== 1) {
                $refused[] = trim($swimmer->get('first_name') . ' ' . $swimmer->get('last_name'));
                continue;
            }
            $swimmer->set('registration_number', $value);
            if ($swimmers->save($swimmer)) {
                $saved++;
                if ($swimmer->get('user_id') !== null) {
                    $this->fillMemberRegistration((string)$swimmer->get('user_id'), $meetId, $value);
                }
            }
        }

        if ($saved > 0) {
            $this->Flash->success(__n('Saved {0} ID.', 'Saved {0} IDs.', $saved, $saved));
        }
        if ($refused) {
            $this->Flash->error(__(
                'An ID is letters and digits only. Not saved for: {0}',
                implode(', ', $refused),
            ));
        }

        return $this->redirect(['action' => 'index', $meetId]);
    }

    /**
     * The host's meet package (the zip, a bare .ev3 or .hyv, `.txt` or not): its events read into
     * this meet's sessions and events, and the rest of what it says about the meet kept for the page
     * to compare, field by field.
     */
    public function importEvents(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        $meet = $this->fetchTable('Meets')->get($meetId);
        assert($meet instanceof Meet);
        $upload = $this->request->getData('events_file');
        if (!$upload instanceof UploadedFileInterface || $upload->getError() !== UPLOAD_ERR_OK) {
            $this->Flash->error(__('Choose the meet events file from the meet package first.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }

        $pending = new PendingEventsFiles($this->request->getSession());
        try {
            [$token, $file] = $this->readPackage($upload, $pending);
        } catch (RuntimeException $e) {
            $this->Flash->error($e->getMessage());

            return $this->redirect(['action' => 'index', $meetId]);
        }
        $proposal = (new MeetDetailsFromFile())->proposal($file);
        if (!MeetMatches::datesFit($meet, $proposal)) {
            $pending->forget($token);
            $this->Flash->error($this->otherDates($meet, $proposal));

            return $this->redirect(['action' => 'index', $meetId]);
        }

        $summary = MeetEventsImport::summary($file, (new MeetEventsImport($meet))->apply($file));
        $this->Flash->success($summary['done']);
        foreach ($summary['warnings'] as $warning) {
            $this->Flash->warning($warning);
        }
        $pending->endComparison($meetId);
        $pending->compareLater($meetId, $token);

        return $this->redirect(['action' => 'index', $meetId]);
    }

    /** Make the meet what the host's file says, in the fields ticked. */
    public function applyDetails(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        $pending = new PendingEventsFiles($this->request->getSession());
        $file = $pending->read($pending->comparisonFor($meetId));
        if ($file === null) {
            $this->Flash->error(__('That comparison has expired. Read the file again.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }
        $meet = $this->fetchTable('Meets')->get($meetId);
        assert($meet instanceof Meet);
        $fields = array_values(array_filter((array)$this->request->getData('fields'), 'is_string'));
        $details = new MeetDetailsFromFile();
        $locales = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];
        $changed = $details->apply($meet, $details->proposal($file), $fields, $locales);
        $pending->endComparison($meetId);

        if ($changed) {
            $this->Flash->success(__('The meet now says what the host’s file says in {0} fields.', count($changed)));
        } else {
            $this->Flash->info(__('Nothing was changed.'));
        }

        return $this->redirect(['action' => 'index', $meetId]);
    }

    /** Leave the meet as it is. */
    public function dismissDetails(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        (new PendingEventsFiles($this->request->getSession()))->endComparison($meetId);

        return $this->redirect(['action' => 'index', $meetId]);
    }

    /**
     * The swimmers the meet has, and a search for members the club enters itself.
     */
    public function entries(int $meetId): ?Response
    {
        $meet = $this->meetForNav($meetId);
        $entries = new AdminEntries($meet);
        $search = trim((string)$this->request->getQuery('q'));
        $payments = new ClubEntryPayments();
        $this->set([
            'meet' => $meet,
            'entered' => $entries->entered(),
            'search' => $search,
            'members' => $search !== '' ? $entries->members($search) : [],
            'owing' => $payments->owing($meetId),
            'payments' => $payments,
            'emailIsOn' => $payments->emailIsOn(),
            'title' => __('Swimmers the club enters'),
        ]);

        return null;
    }

    /**
     * One member's entries, as the club makes them: the events they can swim, each with a seed
     * time, and what the member owes the club for them. Saved as a registration of the club's.
     */
    public function swimmer(int $meetId, string $userId): ?Response
    {
        if (preg_match('/^[0-9a-f-]{36}$/', $userId) !== 1) {
            throw new NotFoundException();
        }
        $meet = $this->meetForNav($meetId);
        $entries = new AdminEntries($meet);

        if ($this->request->is('post')) {
            $wanted = [];
            $unreadable = [];
            foreach ((array)$this->request->getData('events') as $eventId => $row) {
                if (!is_array($row) || empty($row['entered'])) {
                    continue;
                }
                $text = trim((string)($row['seed'] ?? ''));
                $seed = SwimTime::parse($text);
                if ($text !== '' && $seed === null && !in_array(strtoupper($text), ['NT', 'NS'], true)) {
                    $unreadable[] = $text;
                    continue;
                }
                $wanted[(int)$eventId] = $seed;
            }
            if ($unreadable) {
                $this->Flash->error(__(
                    'Nothing was saved: {0} is not a time. Write it as 1:02.34, 32.10, or NT for none.',
                    implode(', ', $unreadable),
                ));

                return $this->redirect(['action' => 'swimmer', $meetId, $userId]);
            }
            $amountText = trim(str_replace(',', '.', (string)$this->request->getData('amount')));
            if ($amountText !== '' && !is_numeric($amountText)) {
                $this->Flash->error(__('Nothing was saved: {0} is not an amount.', $amountText));

                return $this->redirect(['action' => 'swimmer', $meetId, $userId]);
            }
            $result = $entries->save($userId, $wanted);
            $this->Flash->success(__n(
                'Saved: {0} event entered.',
                'Saved: {0} events entered.',
                count($wanted),
                count($wanted),
            ));
            foreach ($result['warnings'] as $warning) {
                $this->Flash->warning(__('The meet’s rules say: {0}', $warning));
            }
            if ($result['registration'] !== null) {
                $payments = new ClubEntryPayments();
                $amount = $amountText === '' ? $payments->suggested($meet, count($wanted)) : (float)$amountText;
                $paid = $payments->apply(
                    $result['registration'],
                    (string)$this->request->getData('payment'),
                    $amount,
                    (string)$this->request->getData('method'),
                    $this->request->getAttribute('identity')?->get('id'),
                );
                $this->flashPayment($paid, $result['registration'], $payments);
            }

            return $this->redirect(['action' => 'entries', $meetId]);
        }

        $payments = new ClubEntryPayments();
        $this->set($entries->form($userId) + [
            'meet' => $meet,
            'fees' => [
                // [base and late fees, each event]: the form keeps the amount in step as boxes are ticked.
                'host' => [
                    $payments->hostFees($meet, 0),
                    $payments->hostFees($meet, 1) - $payments->hostFees($meet, 0),
                ],
                'percent' => (float)($meet->club_charge_percent ?? 0),
                'fixed' => (float)($meet->club_charge_fixed ?? 0),
            ],
            'payments' => $payments,
            'emailIsOn' => $payments->emailIsOn(),
            'title' => __('Swimmers the club enters'),
        ]);

        return null;
    }

    /**
     * The club's charge on the entries it makes for the meet, on top of the host's fees.
     */
    public function charge(int $meetId): ?Response
    {
        $this->request->allowMethod('post');
        $meet = $this->meetForNav($meetId);
        $values = [];
        foreach (['club_charge_percent', 'club_charge_fixed'] as $field) {
            $text = trim(str_replace(',', '.', (string)$this->request->getData($field)));
            if ($text !== '' && (!is_numeric($text) || (float)$text < 0)) {
                $this->Flash->error(__('Nothing was saved: {0} is not an amount.', $text));

                return $this->redirect(['action' => 'entries', $meetId]);
            }
            $values[$field] = $text === '' ? null : round((float)$text, 2);
        }
        $meets = $this->fetchTable('Meets');
        $meets->saveOrFail($meets->patchEntity($meets->get($meet->id), $values));
        $this->Flash->success(__(
            'The club’s charge is saved. It applies to amounts set from now on; what members already owe is unchanged.',
        ));

        return $this->redirect(['action' => 'entries', $meetId]);
    }

    /**
     * Email a member the link to pay for the club's entries again.
     */
    public function requestPayment(int $meetId, string $registrationId): ?Response
    {
        $this->request->allowMethod('post');
        $this->meetForNav($meetId);
        $registration = $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $meetId]))
            ->where(['MeetSwimmerRegistrations.id' => $registrationId])
            ->first();
        if ($registration === null || !AdminEntries::isClubs($registration)) {
            throw new NotFoundException();
        }
        $payments = new ClubEntryPayments();
        if ($registration->get('payment_status') !== 'pending') {
            $this->Flash->error(__('This swimmer owes nothing: there is no link to send.'));
        } elseif ($payments->request($registration, $this->request->getAttribute('identity')?->get('id'))) {
            $this->Flash->success(__('The payment link was emailed again.'));
        } else {
            $this->Flash->warning(__(
                'No email went: payment emails are off, or the swimmer has no address. Send the link yourself: {0}',
                (string)$payments->payUrl($registration),
            ));
        }

        return $this->redirect(['action' => 'entries', $meetId]);
    }

    /**
     * Say what became of the payment when the club's entries were saved.
     *
     * @param array{state: string, emailed: bool} $paid
     */
    private function flashPayment(array $paid, EntityInterface $registration, ClubEntryPayments $payments): void
    {
        $amount = Number::currency((float)$registration->get('total_amount'));
        match ($paid['state']) {
            'already_paid' => $this->Flash->info(__(
                'Already paid ({0}): the payment is unchanged. A refund is made from Payments.',
                $amount,
            )),
            'paid' => $this->Flash->success(__('Recorded as paid to the club: {0}.', $amount)),
            'owed' => $paid['emailed']
                ? $this->Flash->success(__('The swimmer was emailed a link to pay {0}.', $amount))
                : $this->Flash->info(__(
                    'The swimmer owes {0}. Their payment link: {1}',
                    $amount,
                    (string)$payments->payUrl($registration),
                )),
            default => null,
        };
    }

    /**
     * Enter a meet in a hurry, from nothing but the host's package: the meet that is already here
     * for it, or a new one made from the file, with the host's events, and then this page.
     *
     * For the club that never set the meet up, or set it up without the host's events, and has a
     * deadline coming. The package is read here; match() asks which meet it is for.
     */
    public function start(): ?Response
    {
        $this->set('title', __('Enter a meet from its package'));
        if (!$this->request->is('post')) {
            return null;
        }
        $upload = $this->request->getData('meet_package');
        $pending = new PendingEventsFiles($this->request->getSession());
        try {
            [$token, , $package] = $this->readPackage($upload, $pending);
        } catch (RuntimeException $e) {
            $this->Flash->error($e->getMessage());

            return $this->redirect(['action' => 'start']);
        }
        $document = $package['document'];
        $this->request->getSession()->write(self::START_KEY . '.' . $token, [
            'document' => $document !== null ? $pending->put($document['name'], $document['bytes']) : null,
            'ignored' => $package['ignored'],
        ]);

        return $this->redirect(['action' => 'match', $token]);
    }

    /**
     * Which meet the package read on the start page is for: one already here on its dates, or a new
     * one. The meets are offered, best first, with the reasons; the person chooses.
     */
    public function match(string $token): ?Response
    {
        $session = $this->request->getSession();
        $pending = new PendingEventsFiles($session);
        $file = $pending->read($token);
        $held = $session->read(self::START_KEY . '.' . $token);
        if ($file === null || !is_array($held)) {
            $this->Flash->error(__('That package is no longer here. Choose it again.'));

            return $this->redirect(['action' => 'start']);
        }
        $details = new MeetDetailsFromFile();
        $proposal = $details->proposal($file);
        $candidates = (new MeetMatches())->candidates($proposal, $file);

        if (!$this->request->is('post')) {
            $documentName = $pending->bytes($held['document'] ?? null)['name'] ?? null;
            $this->set([
                'token' => $token,
                'proposal' => $proposal,
                'candidates' => $candidates,
                'chosen' => ($candidates[0]['score'] ?? 0) >= MeetMatches::LIKELY
                    ? (string)$candidates[0]['meet']->id
                    : 'new',
                'documentName' => $documentName,
                'ignored' => (array)($held['ignored'] ?? []),
                'title' => __('Enter a meet from its package'),
            ]);

            return null;
        }

        $choice = (string)$this->request->getData('meet');
        $locales = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];
        if ($choice === 'new') {
            $meet = $details->create($proposal, $locales, (bool)$this->request->getData('publish'));
            $this->Flash->success(__('The meet {0} is made from the host’s file.', $meet->name));
        } else {
            $meet = null;
            foreach ($candidates as $candidate) {
                if ((string)$candidate['meet']->id === $choice) {
                    $meet = $this->fetchTable('Meets')->get($candidate['meet']->id);
                }
            }
            if (!$meet instanceof Meet) {
                $this->Flash->error(__('Choose one of the meets offered, or a new one.'));

                return $this->redirect(['action' => 'match', $token]);
            }
        }

        $this->attachDocument($meet, $pending, $held['document'] ?? null);
        $session->delete(self::START_KEY . '.' . $token);
        $summary = MeetEventsImport::summary($file, (new MeetEventsImport($meet))->apply($file));
        $this->Flash->success($summary['done']);
        foreach ($summary['warnings'] as $warning) {
            $this->Flash->warning($warning);
        }
        $pending->endComparison((int)$meet->id);
        if ($details->differences($this->fetchTable('Meets')->get($meet->id), $proposal) === []) {
            $pending->forget($token);
        } else {
            $pending->compareLater((int)$meet->id, $token);
        }

        return $this->redirect(['action' => 'index', $meet->id]);
    }

    /**
     * The package uploaded, opened, and its events file kept: [token, file, package].
     *
     * @return array{
     *     0: string,
     *     1: array{meet: array<string, mixed>, events: list<array<string, mixed>>, format: string},
     *     2: array{document: array{name: string, extension: string, bytes: string}|null, ignored: list<string>},
     * }
     * @throws \RuntimeException With a message for the person, when there is nothing to use.
     */
    private function readPackage(mixed $upload, PendingEventsFiles $pending): array
    {
        if (!$upload instanceof UploadedFileInterface || $upload->getError() !== UPLOAD_ERR_OK) {
            throw new RuntimeException(__('Choose the meet events file from the meet package first.'));
        }
        $package = MeetPackage::open((string)$upload->getStream(), (string)$upload->getClientFilename());
        if ($package['events'] === null) {
            throw new RuntimeException(__('That has no meet events file (.ev3 or .hyv) in it.'));
        }
        $token = $pending->put($package['events']['name'], $package['events']['bytes']);
        $file = $pending->read($token) ?? throw new RuntimeException(__('No event in that file could be read.'));

        return [$token, $file, $package];
    }

    /** The package's document, as the meet's own, unless the meet has one already. */
    private function attachDocument(Meet $meet, PendingEventsFiles $pending, ?string $token): void
    {
        $document = $pending->bytes($token);
        $pending->forget($token);
        if ($document === null || (string)$meet->get('meet_package_file') !== '') {
            return;
        }
        $extension = strtolower(pathinfo($document['name'], PATHINFO_EXTENSION));
        $stored = MeetPackage::storeDocument($document['name'], $extension, $document['bytes']);
        if ($stored === null) {
            return;
        }
        $meet->set('meet_package_dir', $stored[0]);
        $meet->set('meet_package_file', $stored[1]);
        $this->fetchTable('Meets')->saveOrFail($meet);
        $this->Flash->info(__('The meet document {0} is attached.', $stored[1]));
    }

    /**
     * Why a file was not read into a meet: its dates are another meet's.
     *
     * @param array<string, mixed> $proposal
     */
    private function otherDates(Meet $meet, array $proposal): string
    {
        $span = function (Date|DateTimeInterface|null $from, Date|DateTimeInterface|null $to): string {
            $a = $from !== null ? (new Date($from->format('Y-m-d')))->i18nFormat(IntlDateFormatter::LONG) : '—';
            $b = $to !== null ? (new Date($to->format('Y-m-d')))->i18nFormat(IntlDateFormatter::LONG) : $a;

            return $a === $b ? $a : $a . ' – ' . $b;
        };

        // phpcs:disable Generic.Files.LineLength.TooLong -- one translatable sentence

        return __(
            'That file is for {0}, on {1}; this meet is on {2}, so nothing was read into it. If the host moved the meet, change its dates first. If it is another meet, enter it from its package.',
            $proposal['name'],
            $span($proposal['start'], $proposal['end'] ?? $proposal['start']),
            $span($meet->start_datetime, $meet->end_datetime ?? $meet->start_datetime),
        );
        // phpcs:enable
    }

    /**
     * Entries from other clubs for a meet the club hosts -- one club's file, or the entry system's for all of
     * them. Shows what importing would do; nothing is written until it is confirmed.
     */
    public function previewEntries(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        $meet = $this->fetchTable('Meets')->get($meetId);
        assert($meet instanceof Meet);
        $upload = $this->request->getData('entries_file');
        if (!$upload instanceof UploadedFileInterface || $upload->getError() !== UPLOAD_ERR_OK) {
            $this->Flash->error(__('Choose the entry file first.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }
        $bytes = (string)$upload->getStream();
        $name = (string)$upload->getClientFilename();
        try {
            $file = SdifReader::read($bytes, $name);
        } catch (RuntimeException $e) {
            $this->Flash->error($e->getMessage());

            return $this->redirect(['action' => 'index', $meetId]);
        }

        // Held on disk rather than in the session: it can be a few hundred kilobytes.
        $path = self::pendingDir() . bin2hex(random_bytes(16)) . '.sd3';
        file_put_contents($path, $bytes);
        $this->request->getSession()->write(self::PENDING_KEY, ['meet' => $meetId, 'path' => $path, 'name' => $name]);

        $this->set([
            'meet' => $this->meetForNav($meetId),
            'fileName' => $name,
            'fileMeet' => $file['meet'],
            'summary' => (new HostedEntriesImport($meet))->preview($file),
            'title' => __('Entry Files'),
        ]);

        return null;
    }

    /** The import the preview showed. */
    public function applyEntries(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        $pending = (array)$this->request->getSession()->consume(self::PENDING_KEY);
        $path = (string)($pending['path'] ?? '');
        $usable = (int)($pending['meet'] ?? 0) === $meetId
            && $path !== ''
            && is_file($path)
            && dirname($path) . DS === self::pendingDir();
        if (!$usable) {
            $this->Flash->error(__('That preview has expired. Choose the file again.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }
        $meet = $this->fetchTable('Meets')->get($meetId);
        assert($meet instanceof Meet);
        try {
            $file = SdifReader::read((string)file_get_contents($path), (string)$pending['name']);
            $summary = (new HostedEntriesImport($meet))->apply($file);
        } catch (RuntimeException $e) {
            $this->Flash->error($e->getMessage());

            return $this->redirect(['action' => 'index', $meetId]);
        } finally {
            unlink($path);
        }

        $this->Flash->success(__(
            'Imported {0} entries for {1} swimmers from {2} clubs.',
            array_sum(array_column($summary, 'entries')),
            array_sum(array_column($summary, 'swimmers')),
            count($summary),
        ));

        return $this->redirect(['action' => 'index', $meetId]);
    }

    /** The entry file, for the club to send to whoever collects the meet's entries. */
    public function download(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        $teamCode = (string)preg_replace('/[^A-Za-z0-9]/', '', (string)$this->request->getData('team_code'));
        $teamCode = strtoupper($teamCode);
        if (strlen($teamCode) < 3 || strlen($teamCode) > 6) {
            $this->Flash->error(
                __('The team code is the club’s code in entry files: three to six letters and digits.'),
            );

            return $this->redirect(['action' => 'index', $meetId]);
        }
        $this->rememberTeamCode($teamCode);

        $export = ClubEntryExport::forMeet($meetId);
        // The swimmers ticked on the page. A form that sent no list (an older page) gets the default.
        $include = null;
        if ($this->request->getData('choose') !== null) {
            $include = array_values(array_filter(
                array_map('strval', (array)$this->request->getData('include')),
                fn(string $id): bool => $id !== '',
            ));
            if ($export->plan($include)['swimmers'] === []) {
                $this->Flash->error(__('Tick at least one swimmer to put in the file.'));

                return $this->redirect(['action' => 'index', $meetId]);
            }
        }
        $teamName = trim((string)$this->request->getData('team_name')) ?: $this->ownClubName();
        $body = $export->file(
            ['code' => $teamCode, 'name' => $teamName, 'short' => mb_substr($teamName, 0, 16)],
            [
                'name' => trim((string)$this->request->getData('contact_name')),
                'phone' => trim((string)$this->request->getData('contact_phone')),
            ],
            null,
            $include,
        );

        return $this->response
            ->withType('text/plain')
            ->withCharset('windows-1252')
            ->withStringBody($body)
            ->withDownload($export->fileName());
    }

    /** The folder pending imports wait in; files older than a day are cleared on the way. */
    private static function pendingDir(): string
    {
        $dir = TMP . 'entry_imports' . DS;
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        foreach (glob($dir . '*.sd3') ?: [] as $old) {
            if (filemtime($old) < time() - 86400) {
                unlink($old);
            }
        }

        return $dir;
    }

    private function meetForNav(int $meetId): Meet
    {
        $meet = $this->fetchTable('Meets')->find('translations')->where(['Meets.id' => $meetId])->firstOrFail();
        assert($meet instanceof Meet);

        return $meet;
    }

    private function ownClubCode(): string
    {
        $codes = $this->fetchTable('SwimServiceClubs')->ownClubCodes();

        return (string)($codes[0] ?? '');
    }

    private function ownClubName(): string
    {
        $club = $this->fetchTable('SwimServiceClubs')->find()
            ->where(['is_own_club' => true, 'club_name IS NOT' => null])
            ->first();

        return (string)($club?->get('club_name') ?? '');
    }

    private function rememberTeamCode(string $code): void
    {
        $settings = $this->fetchTable('SiteSettings');
        $row = $settings->find()->where(['setting_key' => ClubEntryExport::TEAM_CODE_SETTING])->first()
            ?? $settings->newEntity(['setting_key' => ClubEntryExport::TEAM_CODE_SETTING]);
        $row->set('setting_value', $code);
        $settings->save($row);
    }

    /**
     * Put a member's registration number on their governing-body registration for the meet's season, when that
     * registration exists and has none. Never creates one: being registered is the registrar's to
     * record, on the Season Manager's governing-body screen.
     */
    private function fillMemberRegistration(string $userId, int $meetId, string $number): void
    {
        $meet = $this->fetchTable('Meets')->get($meetId);
        $day = $meet->get('start_datetime')?->format('Y-m-d') ?? date('Y-m-d');

        $registration = $this->fetchTable('ClubGoverningBodyRegistrations')->find()
            ->innerJoinWith('ClubGoverningBodyYears', fn($q) => $q->where([
                'ClubGoverningBodyYears.start_date <=' => $day,
                'ClubGoverningBodyYears.end_date >=' => $day,
            ]))
            ->where([
                'ClubGoverningBodyRegistrations.user_id' => $userId,
                'OR' => [
                    'ClubGoverningBodyRegistrations.registration_number IS' => null,
                    'ClubGoverningBodyRegistrations.registration_number' => '',
                ],
            ])
            ->first();
        if ($registration !== null) {
            $registration->set('registration_number', $number);
            $this->fetchTable('ClubGoverningBodyRegistrations')->save($registration);
        }
    }
}
