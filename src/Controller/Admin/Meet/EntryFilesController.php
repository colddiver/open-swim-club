<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Lib\Sdif\SdifReader;
use App\Model\Entity\Meet;
use App\Model\Entity\MeetFile;
use App\Model\Table\MeetFilesTable;
use App\Service\Ai\AiSettings;
use App\Service\AuditTrail;
use App\Service\MeetEntries\AdminEntries;
use App\Service\MeetEntries\ClubEntryExport;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\EnteredEvents;
use App\Service\MeetEntries\EntryCorrections;
use App\Service\MeetEntries\HostedEntriesImport;
use App\Service\MeetEntries\MeetDetailsFromFile;
use App\Service\MeetEntries\MeetEventsImport;
use App\Service\MeetEntries\MeetFiles;
use App\Service\MeetEntries\MeetMatches;
use App\Service\MeetEntries\MeetPackage;
use App\Service\MeetEntries\PendingEventsFiles;
use App\Service\MeetEntries\TestMeets;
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

        $files = new MeetFiles();
        $this->set([
            'meet' => $meet,
            'meetFiles' => $files->current($meetId),
            'pastFiles' => $files->history($meetId),
            'differences' => $this->differences($meet),
            'plan' => $export->plan(),
            'events' => (new EnteredEvents())->ofMeet($meetId),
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
     * The host's files, as many as were chosen at once: events files, documents, zips holding
     * either. Each events file is read into the meet; each is kept with the meet (MeetFiles), unless
     * the meet already had it. A file that looks like a new version of one the meet has is kept
     * beside it, for the person to say whether it replaces it, on the list of files.
     */
    public function importEvents(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        $meet = $this->fetchTable('Meets')->get($meetId);
        assert($meet instanceof Meet);
        $uploads = $this->uploads('files');
        if ($uploads === []) {
            $this->Flash->error(__('Choose the host’s files first: the events file, the meet package, or both.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }
        $this->receive($meet, $uploads);

        return $this->redirect(['action' => 'index', $meetId]);
    }

    /** A newer file takes the older one's place; the older copy is deleted. */
    public function replaceFile(int $meetId, int $fileId): ?Response
    {
        $this->request->allowMethod(['post']);
        $files = new MeetFiles();
        $file = $files->find($meetId, $fileId) ?? throw new NotFoundException();
        $older = $file->suggests_replacing_id !== null ? $files->find($meetId, $file->suggests_replacing_id) : null;
        $files->replace($file);
        if ($older !== null) {
            $this->Flash->success(__('{0} replaces {1}, which is deleted.', $file->name, $older->name));
        }

        return $this->redirect($this->back($meetId));
    }

    /** The newer file is another file, not a new version: both stay. */
    public function keepBothFiles(int $meetId, int $fileId): ?Response
    {
        $this->request->allowMethod(['post']);
        $files = new MeetFiles();
        $files->keepBoth($files->find($meetId, $fileId) ?? throw new NotFoundException());
        $this->Flash->success(__('Both files are kept.'));

        return $this->redirect($this->back($meetId));
    }

    /** A file is no longer the meet's: deleted, and remembered so it is not taken again. */
    public function removeFile(int $meetId, int $fileId): ?Response
    {
        $this->request->allowMethod(['post']);
        $files = new MeetFiles();
        $file = $files->find($meetId, $fileId) ?? throw new NotFoundException();
        $files->remove($file);
        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        $kept = __('{0} is deleted. The events it brought stay: remove one on the meet’s events if it should go.', $file->name);
        $this->Flash->success($file->kind === MeetFilesTable::EVENTS ? $kept : __('{0} is deleted.', $file->name));

        return $this->redirect($this->back($meetId));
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
     * The swimmers the meet has, and the members the club may enter itself: choosing one opens their entries.
     */
    public function entries(int $meetId): ?Response
    {
        $meet = $this->meetForNav($meetId);
        $entries = new AdminEntries($meet);
        $chosen = (string)$this->request->getQuery('user_id');
        if ($chosen !== '') {
            return $this->redirect($this->_keepingReturn(['action' => 'swimmer', $meetId, $chosen]));
        }
        $payments = new ClubEntryPayments();
        $this->set([
            'meet' => $meet,
            'entered' => $entries->entered(),
            'members' => $entries->members(),
            'mayCorrect' => (new EntryCorrections())->areAllowed(),
            'owing' => $payments->owing($meetId),
            'payments' => $payments,
            'emailIsOn' => $payments->emailIsOn(),
            'title' => __('Enter a swimmer yourself'),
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
        if (!$entries->mayEnter($userId)) {
            $this->Flash->error(__(
                'The club can only enter a member whose registration is complete for the season of the meet.',
            ));

            return $this->redirect(['action' => 'entries', $meetId]);
        }

        if ($this->request->is('post')) {
            [$wanted, $unreadable] = AdminEntries::read($this->request->getData('events'));
            if ($unreadable) {
                $this->Flash->error(__(
                    'Nothing was saved: {0} is not a time. Write it as 1:02.34, 32.10, or NT for none.',
                    implode(', ', $unreadable),
                ));

                return $this->redirect($this->_keepingReturn(['action' => 'swimmer', $meetId, $userId]));
            }
            $amountText = trim(str_replace(',', '.', (string)$this->request->getData('amount')));
            if ($amountText !== '' && !is_numeric($amountText)) {
                $this->Flash->error(__('Nothing was saved: {0} is not an amount.', $amountText));

                return $this->redirect($this->_keepingReturn(['action' => 'swimmer', $meetId, $userId]));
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

            return $this->redirect($this->_safeRedirect(['action' => 'entries', $meetId]));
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
            'title' => __('Enter a swimmer yourself'),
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

        return $this->redirect($this->_safeRedirect(['action' => 'entries', $meetId]));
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
            'paying' => $this->Flash->warning(__(
                'What the swimmer owes was not changed: a card payment is under way. Look again in a few minutes.',
            )),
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
        $pending = new PendingEventsFiles($this->request->getSession());
        [$items, $ignored] = $this->openUploads($this->uploads('files'));
        $events = array_values(array_filter($items, fn(array $i): bool => $i['kind'] === MeetFilesTable::EVENTS));
        if ($events === []) {
            $this->Flash->error($items === []
                ? __('Choose the host’s files first: the events file, the meet package, or both.')
                : __('Choose the events file (.ev3 or .hyv) as well: the meet is found, or made, from it.'));

            return $this->redirect(['action' => 'start']);
        }
        $held = [];
        $token = null;
        foreach ($items as $item) {
            $put = $pending->put($item['name'], $item['bytes']);
            $held[] = ['kind' => $item['kind'], 'token' => $put];
            if ($token === null && $item['kind'] === MeetFilesTable::EVENTS) {
                $token = $put;
            }
        }
        if ($pending->read($token) === null) {
            $this->Flash->error(__('{0}: no event in it could be read.', $events[0]['name']));

            return $this->redirect(['action' => 'start']);
        }
        $this->request->getSession()->write(self::START_KEY . '.' . $token, [
            'files' => $held,
            'ignored' => $ignored,
            'test' => $this->request->getData('kind') === 'test',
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
        // A test meet is always a new one: the real meet, if it is here, is never touched.
        $isTest = (bool)($held['test'] ?? false);
        $candidates = $isTest ? [] : (new MeetMatches())->candidates($proposal, $file);

        if (!$isTest && !$this->request->is('post')) {
            $names = [];
            foreach ((array)($held['files'] ?? []) as $f) {
                if ($f['token'] !== $token) {
                    $names[] = (string)($pending->bytes($f['token'])['name'] ?? '');
                }
            }
            $documentName = $names !== [] ? implode(', ', $names) : null;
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

        $choice = $isTest ? 'new' : (string)$this->request->getData('meet');
        $locales = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];
        if ($isTest) {
            $meet = $details->create($proposal, $locales, true, true);
            // phpcs:ignore Generic.Files.LineLength.TooLong
            $this->Flash->success(__('The test meet {0} is made from the host’s file. Only the club’s executives see it and can register for it, and its payments go to the card processor’s sandbox.', $meet->name));
        } elseif ($choice === 'new') {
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

        $session->delete(self::START_KEY . '.' . $token);
        $items = [];
        foreach ((array)($held['files'] ?? []) as $f) {
            $bytes = $pending->bytes($f['token']);
            if ($f['token'] !== $token) {
                $pending->forget($f['token']);
            }
            if ($bytes !== null) {
                $items[] = ['kind' => $f['kind'], 'name' => $bytes['name'], 'bytes' => $bytes['bytes']];
            }
        }
        $pending->forget($token);
        $this->receiveItems($meet, $items);
        $meet = $this->meetForNav((int)$meet->id);

        // A meet made from the file opens in its manager; Entry Files first, where the two still differ.
        return $this->redirect($choice === 'new' && $this->differences($meet) === []
            ? ['controller' => 'Meets', 'action' => 'manage', $meet->id]
            : ['action' => 'index', $meet->id]);
    }

    /**
     * The files posted under a name, one or many, that arrived whole.
     *
     * @return list<\Psr\Http\Message\UploadedFileInterface>
     */
    private function uploads(string $field): array
    {
        $posted = $this->request->getData($field) ?? [];
        $posted = is_array($posted) ? $posted : [$posted];

        return array_values(array_filter(
            $posted,
            fn($u): bool => $u instanceof UploadedFileInterface && $u->getError() === UPLOAD_ERR_OK,
        ));
    }

    /**
     * Take the host's files for a meet: read each events file into it, keep every file with it,
     * and say what happened to each.
     *
     * @param list<\Psr\Http\Message\UploadedFileInterface> $uploads
     * @return int How many files were new to the meet.
     */
    private function receive(Meet $meet, array $uploads): int
    {
        return $this->receiveItems($meet, $this->openUploads($uploads)[0]);
    }

    /**
     * What each upload holds that is the meet's (MeetPackage::open), every file of every zip; a
     * file that cannot be used is named in a message.
     *
     * @param list<\Psr\Http\Message\UploadedFileInterface> $uploads
     * @return array{0: list<array{kind: string, name: string, bytes: string}>, 1: list<string>} The files, and what was left aside.
     */
    private function openUploads(array $uploads): array
    {
        $items = [];
        $ignored = [];
        foreach ($uploads as $upload) {
            $name = (string)$upload->getClientFilename();
            try {
                $package = MeetPackage::open((string)$upload->getStream(), $name);
            } catch (RuntimeException $e) {
                $this->Flash->error(__('{0}: {1}', $name, $e->getMessage()));
                continue;
            }
            array_push($items, ...$package['files']);
            array_push($ignored, ...$package['ignored']);
        }
        if ($ignored !== []) {
            $names = implode(', ', $ignored);
            $this->Flash->info(__('Left aside, as neither an events file nor a document: {0}', $names));
        }

        return [$items, $ignored];
    }

    /**
     * Read each events file into the meet and keep every file with it, saying what became of each.
     *
     * @param list<array{kind: string, name: string, bytes: string}> $items
     * @return int How many files were new to the meet.
     */
    private function receiveItems(Meet $meet, array $items): int
    {
        $pending = new PendingEventsFiles($this->request->getSession());
        $files = new MeetFiles();
        $kept = 0;
        $compare = null;
        foreach ($items as $item) {
            $token = null;
            $read = null;
            if ($item['kind'] === MeetFilesTable::EVENTS) {
                $token = $pending->put($item['name'], $item['bytes']);
                $read = $pending->read($token);
                if ($read === null) {
                    $this->Flash->error(__('{0}: no event in it could be read.', $item['name']));
                    $pending->forget($token);
                    continue;
                }
                $proposal = (new MeetDetailsFromFile())->proposal($read);
                if (!MeetMatches::datesFit($meet, $proposal)) {
                    $pending->forget($token);
                    $this->Flash->error($this->otherDates($meet, $proposal));
                    continue;
                }
            }
            $result = $files->add((int)$meet->id, $item['kind'], $item['name'], $item['bytes']);
            if ($result['duplicate'] !== null) {
                if ($token !== null) {
                    $pending->forget($token);
                }
                $this->Flash->warning($this->alreadyHad($item['name'], $result['duplicate']));
                continue;
            }
            $kept++;
            if ($read !== null) {
                $summary = MeetEventsImport::summary($read, (new MeetEventsImport($meet))->apply($read));
                $this->Flash->success(__('{0}: {1}', $item['name'], $summary['done']));
                foreach ($summary['warnings'] as $warning) {
                    $this->Flash->warning($warning);
                }
                if ($compare !== null) {
                    $pending->forget($compare);
                }
                $compare = $token;
            } else {
                $this->Flash->success(__('{0} is kept with the meet.', $item['name']));
            }
            if ($result['suggests'] !== null) {
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $this->Flash->warning(__('{0} looks like a new version of {1}. Say whether it replaces it in the list of the host’s files: both are kept until you do.', $item['name'], $result['suggests']->name));
            }
        }
        if ($compare !== null) {
            $pending->endComparison((int)$meet->id);
            $pending->compareLater((int)$meet->id, $compare);
        }
        $hint = $kept > 0 ? $this->readItInTheEditor($meet) : '';
        if ($hint !== '') {
            $this->Flash->info($hint);
        }

        return $kept;
    }

    /** Why a file was not taken: the meet had it already, under this name, since this date. */
    private function alreadyHad(string $name, MeetFile $earlier): string
    {
        $when = $earlier->created?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT]) ?? '';

        return match ($earlier->status) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            MeetFilesTable::CURRENT => __('{0} is not taken: it is the same file as {1}, uploaded {2}.', $name, $earlier->name, $when),
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            MeetFilesTable::REPLACED => __('{0} is not taken: it is the same file as {1}, uploaded {2} and since replaced by a newer version.', $name, $earlier->name, $when),
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            default => __('{0} is not taken: it is the same file as {1}, uploaded {2} and since deleted.', $name, $earlier->name, $when),
        };
    }

    /**
     * What the host's file, read last, still says differently from the meet. Nothing, and it is let go.
     *
     * @return list<array<string, mixed>>
     */
    private function differences(Meet $meet): array
    {
        $pending = new PendingEventsFiles($this->request->getSession());
        $file = $pending->read($pending->comparisonFor((int)$meet->id));
        if ($file === null) {
            return [];
        }
        $details = new MeetDetailsFromFile();
        $differences = $details->differences($meet, $details->proposal($file));
        if ($differences === []) {
            $pending->endComparison((int)$meet->id);
        }

        return $differences;
    }

    /** Back to the page that sent the request (the meet's editor or Entry Files), or Entry Files. */
    private function back(int $meetId): string
    {
        $referer = $this->referer(['action' => 'index', $meetId], true);

        return str_starts_with($referer, '/admin/') ? $referer : '/admin/meet/entry-files/index/' . $meetId;
    }

    /** Where the meet's document is read by a model, in a sentence, when one is connected. */
    private function readItInTheEditor(Meet $meet): string
    {
        $documents = (new MeetFiles())->current((int)$meet->id, MeetFilesTable::DOCUMENT);
        if ($documents === [] || !AiSettings::load()->isEnabled('extraction')) {
            return '';
        }

        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        $hint = __('To have its details read from the meet document, open the meet’s editor and choose “Read the meet document with AI” on its first step.');

        return $hint;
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
            $summary = AuditTrail::silenced(fn() => (new HostedEntriesImport($meet))->apply($file));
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

    /**
     * End a test meet: it is deleted with everything attached to it (TestMeets::end()). A real
     * meet is refused, whatever is posted.
     */
    public function endTest(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        $meet = $this->fetchTable('Meets')->get($meetId);
        assert($meet instanceof Meet);
        if (!$meet->is_test) {
            $this->Flash->error(__('That meet is not a test meet, so it is not ended this way.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }
        (new TestMeets())->end($meet);
        $this->Flash->success(__('The test is over: the test meet and everything attached to it are deleted.'));

        return $this->redirect(['action' => 'start']);
    }

    /**
     * Make a test meet the real one: its rehearsal's swimmers, entries and payments go, its setup stays
     * (TestMeets::goLive()). A real meet is refused, whatever is posted.
     */
    public function goLive(int $meetId): ?Response
    {
        $this->request->allowMethod(['post']);
        $meet = $this->fetchTable('Meets')->get($meetId);
        assert($meet instanceof Meet);
        if (!$meet->is_test) {
            $this->Flash->error(__('That meet is not a test meet, so it is already real.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }
        (new TestMeets())->goLive($meet);
        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        $this->Flash->success(__('This is now the real meet. Its test swimmers, entries and payments are gone, and it is not published yet: check it over, then publish it when members may register.'));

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
     * record, on the Season Manager's governing-body screen. And not for a member of two bodies: the
     * number is one's, nothing here says whose, and on the other it would go into that one's files.
     */
    private function fillMemberRegistration(string $userId, int $meetId, string $number): void
    {
        $meet = $this->fetchTable('Meets')->get($meetId);
        $day = $meet->get('start_datetime')?->format('Y-m-d') ?? date('Y-m-d');

        $theirs = $this->fetchTable('ClubGoverningBodyRegistrations')->find()
            ->contain(['ClubGoverningBodyYears'])
            ->innerJoinWith('ClubGoverningBodyYears', fn($q) => $q->where([
                'ClubGoverningBodyYears.start_date <=' => $day,
                'ClubGoverningBodyYears.end_date >=' => $day,
            ]))
            ->where(['ClubGoverningBodyRegistrations.user_id' => $userId])
            ->all();
        $bodies = $theirs->extract('club_governing_body_year.club_governing_body_id')->toList();
        if (count(array_unique($bodies)) > 1) {
            return;
        }
        $registration = $theirs->filter(
            fn($row): bool => trim((string)$row->get('registration_number')) === '',
        )->first();
        if ($registration !== null) {
            $registration->set('registration_number', $number);
            $this->fetchTable('ClubGoverningBodyRegistrations')->save($registration);
        }
    }
}
