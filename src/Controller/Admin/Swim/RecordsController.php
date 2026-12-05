<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\RecordSetsTable;
use App\Model\Table\SwimRecordsTable;
use App\Service\AuditTrail;
use App\Service\Swim\MsoService;
use Cake\Http\Response;
use Cake\ORM\Query\SelectQuery;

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

        $regionId = $this->request->getData('region_id');
        $gender   = $this->request->getData('gender');

        $regionDef = MsoService::REGIONS[$regionId] ?? null;
        if ($regionDef === null || !in_array($gender, ['M', 'F'], true)) {
            $this->Flash->error(__('Invalid region or gender.'));

            return $this->redirect(['action' => 'index']);
        }

        try {
            $service = new MsoService();
            $records = $service->fetchRecords($gender, $regionId);

            // Upsert the record set
            $set = $this->RecordSets->findOrCreate(
                ['service_identifier' => 'mso', 'region_id' => $regionId, 'gender' => $gender],
                function ($entity) use ($regionDef, $gender, $regionId) {
                    $entity->service_identifier = 'mso';
                    $entity->region_id          = $regionId;
                    $entity->gender             = $gender;
                    $entity->region_name        = $regionDef['name'];
                    $entity->country            = $regionDef['country'];
                    $entity->province           = $regionDef['province'];
                    $entity->record_category    = $regionDef['category'];
                }
            );
            $set->last_fetched  = new \DateTimeImmutable();
            $set->region_name   = $regionDef['name'];
            $set->country       = $regionDef['country'];
            $set->province      = $regionDef['province'];
            $set->record_category = $regionDef['category'];
            $this->RecordSets->save($set);

            // Replace all records for this set
            $this->SwimRecords->deleteAll(['record_set_id' => $set->id]);

            $rows = [];
            foreach ($records as $r) {
                $rows[] = [
                    'record_set_id'      => $set->id,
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

            if (!empty($rows)) {
                $entities = $this->SwimRecords->newEntities($rows);
                // A record set is replaced wholesale; the trail keeps the set, not its rows.
                AuditTrail::silenced(fn() => $this->SwimRecords->saveManyOrFail($entities));
            }

            $this->Flash->success(__('{0} records fetched for {1} ({2}).', count($records), $regionDef['name'], $gender));
        } catch (\Throwable $e) {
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
