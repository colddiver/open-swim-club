<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\RecordSetsTable;
use App\Model\Table\SwimRecordsTable;
use App\Service\AuditTrail;
use App\Service\Swim\MsoService;
use App\Service\Swim\SwimServiceRegistry;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
use RuntimeException;
use Throwable;

class RecordsController extends AppController
{
    /**
     * Tables this controller reaches for, held as properties so its actions can read
     * `$this->Thing` rather than fetching one each time.
     *
     * Declared rather than conjured: PHP 8.2 deprecates creating a property that was never
     * declared, and in debug mode CakePHP renders each deprecation into the page before any header
     * is sent -- which then makes every redirect from the controller fail with "headers already
     * sent". The assignments themselves are unchanged.
     */
    protected RecordSetsTable $RecordSets;
    protected SwimRecordsTable $SwimRecords;

    public function initialize(): void
    {
        parent::initialize();
        $this->RecordSets  = $this->fetchTable('RecordSets');
        $this->SwimRecords = $this->fetchTable('SwimRecords');
    }

    /**
     * Index — list all available regions with fetch status.
     */
    public function index(): void
    {
        $regions = MsoService::REGIONS;

        // Load existing record sets keyed by "regionId_gender"
        $sets = $this->RecordSets->find()
            ->where(['service_identifier' => 'mso'])
            ->all()
            ->combine(fn($rs) => $rs->region_id . '_' . $rs->gender, fn($rs) => $rs)
            ->toArray();

        // Count records per set
        $setCounts = [];
        if (!empty($sets)) {
            $setIds = array_map(fn($rs) => $rs->id, $sets);
            $rows = $this->SwimRecords->unhydratedFind()
                ->select(fn(SelectQuery $q) => ['record_set_id', 'cnt' => $q->func()->count('*')])
                ->where(['record_set_id IN' => $setIds])
                ->groupBy('record_set_id')
                ->all()->toList();
            foreach ($rows as $row) {
                $setCounts[$row['record_set_id']] = (int)$row['cnt'];
            }
        }

        $this->set(compact('regions', 'sets', 'setCounts'));
        $this->set('title', __('Swimming Records'));
    }

    /**
     * Fetch records for one region + gender from MSO, replace existing.
     * POST /admin/swim/records/fetch
     */
    public function fetch(): ?Response
    {
        $this->request->allowMethod('post');

        $regionId = (string)$this->request->getData('region_id');
        $gender   = $this->request->getData('gender');

        $regionDef = MsoService::REGIONS[$regionId] ?? null;
        if ($regionDef === null || !in_array($gender, ['M', 'F'], true)) {
            $this->Flash->error(__('Invalid region or gender.'));

            return $this->redirect(['action' => 'index']);
        }

        try {
            $service = SwimServiceRegistry::get('mso');
            assert($service instanceof MsoService);
            $records = $service->fetchRecords($gender, $regionId);
            if ($records === []) {
                // Every region has records: an empty page is one that changed, or an error page.
                throw new RuntimeException(__('the service’s page has no records on it. Those here were kept.'));
            }

            $rows = [];
            foreach ($records as $r) {
                $rows[] = [
                    'is_current'         => $r->isCurrent,
                    'min_age'            => $r->minAge,
                    'max_age'            => $r->maxAge,
                    'distance'           => $r->distance,
                    'stroke'             => $r->stroke,
                    'course'             => $r->course,
                    'holder_name'        => $r->holderName,
                    'holder_club'        => $r->holderClub,
                    'holder_external_id' => $r->holderExternalId,
                    'meet_name'          => $r->meetName,
                    'time'               => $r->time,
                    'record_date'        => $r->recordDate,
                    'record_year'        => $r->recordYear,
                ];
            }

            // The old list goes only with the new one in its place.
            $this->RecordSets->getConnection()->transactional(
                function () use ($regionDef, $gender, $regionId, $rows): void {
                    $key = ['service_identifier' => 'mso', 'region_id' => $regionId, 'gender' => $gender];
                    $set = $this->RecordSets->find()->where($key)->first() ?? $this->RecordSets->newEmptyEntity();
                    $set->patch($key + [
                        'last_fetched' => new DateTime(),
                        'region_name' => $regionDef['name'],
                        'country' => $regionDef['country'],
                        'province' => $regionDef['province'],
                        'record_category' => $regionDef['category'],
                    ], ['guard' => false]);
                    $this->RecordSets->saveOrFail($set);

                    $id = $set->get('id');
                    // Change History has the set, not its rows.
                    $this->SwimRecords->deleteAll(['record_set_id' => $id]);
                    $entities = $this->SwimRecords->newEntities(
                        array_map(fn(array $row): array => ['record_set_id' => $id] + $row, $rows),
                    );
                    // A record set is replaced wholesale; the trail keeps the set, not its rows.
                    AuditTrail::silenced(fn() => $this->SwimRecords->saveManyOrFail($entities));
                },
            );

            $this->Flash->success(__('{0} records fetched for {1} ({2}).', count($records), $regionDef['name'], $gender));
        } catch (Throwable $e) {
            $this->Flash->error(__('Fetch failed: {0}', $e->getMessage()));
        }

        return $this->redirect(['action' => 'view', $regionId, $gender]);
    }

    /**
     * View records for a given region + gender.
     */
    public function view(string $regionId, string $gender): ?Response
    {
        $regionDef = MsoService::REGIONS[$regionId] ?? null;
        if ($regionDef === null || !in_array($gender, ['M', 'F'], true)) {
            $this->Flash->error(__('Invalid region or gender.'));

            return $this->redirect(['action' => 'index']);
        }

        $set = $this->RecordSets->find()
            ->where(['service_identifier' => 'mso', 'region_id' => $regionId, 'gender' => $gender])
            ->first();

        $currentRecords  = [];
        $historyRecords  = [];
        if ($set) {
            $all = $this->SwimRecords->find()
                ->where(['record_set_id' => $set->id])
                ->orderBy([
                    'distance' => 'ASC', 'stroke' => 'ASC', 'course' => 'ASC', 'min_age' => 'ASC', 'time' => 'ASC',
                ])
                ->all()->toList();

            foreach ($all as $rec) {
                $eventKey = $rec->distance . 'm ' . $rec->stroke;
                if ($rec->is_current) {
                    $currentRecords[$rec->course][$eventKey][$rec->min_age] = $rec;
                } else {
                    $historyRecords[$rec->course][$eventKey][$rec->min_age][] = $rec;
                }
            }
        }
        $records = $currentRecords; // kept for template compatibility

        $courses  = ['SCM' => 'Short Course (SC)', 'LCM' => 'Long Course (LC)'];
        $genderLabel = $gender === 'M' ? __('Men') : __('Women');

        $this->set(compact(
            'set',
            'records',
            'historyRecords',
            'regionDef',
            'regionId',
            'gender',
            'genderLabel',
            'courses',
        ));
        $this->set('title', __('Records: {0} — {1} ({2})', $regionDef['name'], $genderLabel, $gender));

        return null;
    }
}
