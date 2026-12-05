<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Lib\Hytek\MeetEventsFile;
use App\Lib\Sdif\SdifReader;
use App\Model\Entity\Meet;
use App\Service\MeetEntries\ClubEntryExport;
use App\Service\MeetEntries\HostedEntriesImport;
use App\Service\MeetEntries\MeetEventsImport;
use Cake\Http\Response;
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

    public function index(int $meetId): ?Response
    {
        $export = ClubEntryExport::forMeet($meetId);
        $meet = $this->meetForNav($meetId);
        $settings = $this->fetchTable('SiteSettings')->findAsKeyValue();
        $identity = $this->request->getAttribute('identity');

        $this->set([
            'meet' => $meet,
            'plan' => $export->plan(),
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

    /** The host's meet events file (.zip, .ev3 or .hyv), read into this meet's sessions and events. */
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

        try {
            $file = MeetEventsFile::read((string)$upload->getStream(), (string)$upload->getClientFilename());
        } catch (RuntimeException $e) {
            $this->Flash->error($e->getMessage());

            return $this->redirect(['action' => 'index', $meetId]);
        }
        $result = (new MeetEventsImport($meet))->apply($file);

        $this->Flash->success(__(
            'Read {0} events from the host’s file: {1} added, {2} updated, {3} already right.',
            count($file['events']),
            $result['added'],
            $result['updated'],
            $result['unchanged'],
        ));
        if ($result['conflicts']) {
            $this->Flash->warning(__(
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                'Not changed, because members have entered them and the file describes a different event: {0}. Check the meet package.',
                implode(', ', $result['conflicts']),
            ));
        }
        if ($result['notInFile']) {
            $this->Flash->warning(__(
                'This meet has events the host’s file does not: {0}. They were left as they are.',
                implode(', ', $result['notInFile']),
            ));
        }
        if ($result['skipped']) {
            $this->Flash->warning(__(
                'These events could not be read and were skipped: {0}.',
                implode(', ', $result['skipped']),
            ));
        }

        return $this->redirect(['action' => 'index', $meetId]);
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
        $teamName = trim((string)$this->request->getData('team_name')) ?: $this->ownClubName();
        $body = $export->file(
            ['code' => $teamCode, 'name' => $teamName, 'short' => mb_substr($teamName, 0, 16)],
            [
                'name' => trim((string)$this->request->getData('contact_name')),
                'phone' => trim((string)$this->request->getData('contact_phone')),
            ],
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
