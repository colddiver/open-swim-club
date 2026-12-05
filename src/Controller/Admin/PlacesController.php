<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Service\DuplicatePlaces;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;

/**
 * Places Controller
 *
 * @property \App\Model\Table\PlacesTable $Places
 */
class PlacesController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
    }

    public function index(): void
    {
        $placeTypes = $this->fetchTable('PlaceTypes')
            ->find('translations')
            ->orderBy(['PlaceTypes_name_translation.content' => 'ASC'])
            ->all();

        $places = $this->Places->find('translations')
            ->contain(['PlaceTypes', 'Locations'])
            ->orderBy(['Places_name_translation.content' => 'ASC'])
            ->all();

        $locations = $this->fetchTable('HereGeocoding.Locations')
            ->find('translations')
            ->orderBy(['Locations.id' => 'DESC'])
            ->all();

        // Count places per location. Translate joins content_translations, and
        // WhoDidIt joins users twice if it is ever enabled for this table — users
        // also has a location_id, so an unqualified column would be ambiguous.
        // Every column is alias-qualified so this holds either way; the joins
        // match at most one row each, leaving COUNT(*) unaffected.
        $countQuery = $this->Places->unhydratedFind();
        $placeCountByLocation = $countQuery
            ->select(['Places.location_id', 'cnt' => $countQuery->func()->count('*')])
            ->where(['Places.location_id IS NOT' => null])
            ->groupBy('Places.location_id')
            ->all()
            ->combine('location_id', 'cnt')
            ->map(fn($cnt) => (int)$cnt)
            ->toArray();

        $this->set(compact('placeTypes', 'places', 'locations', 'placeCountByLocation'));
    }

    public function view($id = null)
    {
        $place = $this->Places->find('translations')
            ->contain(['PlaceTypes', 'Locations', 'SwimCourses'])
            ->where(['Places.id' => $id])
            ->firstOrFail();

        $this->set('place', $place);
    }

    public function add()
    {
        $place = $this->Places->newEmptyEntity();
        if ($this->request->is('post')) {
            $place = $this->Places->patchEntity($place, $this->request->getData(), [
                'associated' => ['SwimCourses'],
            ]);

            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $place->created_by  = $userId;
            $place->modified_by = $userId;

            if ($this->Places->save($place)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $courses    = $this->Places->SwimCourses->find('translations')->find('list', keyField: 'id', valueField: 'name')->toArray();
        $placeTypes = $this->Places->PlaceTypes->find('list', keyField: 'id', valueField: 'name')->toArray();
        $this->set(compact('place', 'courses', 'placeTypes'));
    }

    public function edit($id = null)
    {
        $place = $this->Places->find('translations')
            ->contain(['Locations', 'SwimCourses'])
            ->where(['Places.id' => $id])
            ->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $place = $this->Places->patchEntity($place, $this->request->getData(), [
                'associated' => ['SwimCourses'],
            ]);

            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $place->modified_by = $userId;

            if ($this->Places->save($place)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $courses    = $this->Places->SwimCourses->find('translations')->find('list', keyField: 'id', valueField: 'name')->toArray();
        $placeTypes = $this->Places->PlaceTypes->find('list', keyField: 'id', valueField: 'name')->toArray();
        $this->set(compact('place', 'courses', 'placeTypes'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $place = $this->Places->get($id);
        if ($this->Places->delete($place)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }

    /**
     * AJAX typeahead: search places by name.
     * GET /admin/places/autocomplete.json?q=...
     */
    public function autocomplete(): \Cake\Http\Response
    {
        $this->request->allowMethod(['get']);
        $q = trim((string)$this->request->getQuery('q'));

        $usage = (string)$this->request->getQuery('usage');

        $results = [];
        if (strlen($q) >= 1) {
            $query = $this->Places->find('translations')
                ->contain(['SwimCourses', 'Locations'])
                ->orderBy(['Places_name_translation.content' => 'ASC']);
            /*
             * A usage no longer removes places from the list; it orders them.
             *
             * It used to filter, and that is what made the season wizard the worst place in the
             * application for creating a duplicate pool: its picker shows only places marked for
             * season practices, so a pool the club already had but had never marked simply was not
             * there. The honest response to an empty search is to create one, which is how the same
             * water ended up recorded twice.
             *
             * The ones already marked come first, and the rest follow saying what they are missing,
             * so the reader can take one instead of inventing it.
             */
            $rows = $query->all();

            foreach ($rows as $f) {
                if ($q === '' || self::matches($f, $q)) {
                    $courses = array_map(fn($c) => ['id' => $c->id, 'name' => $c->name], $f->swim_courses ?? []);
                    $where = $f->get('location');
                    $results[] = [
                        'id'               => $f->id,
                        'name'             => $f->name,
                        'place_type_id' => $f->place_type_id,
                        'pool_length'      => $f->pool_length,
                        'pool_length_unit' => $f->pool_length_unit,
                        'lanes'            => $f->lanes,
                        'location_label'   => self::addressOf($where),
                        'city'             => $where?->city,
                        'state'            => $where?->state,
                        'for_practices'    => (bool)$f->get('is_used_for_season_practices'),
                        'for_events'       => (bool)$f->get('is_used_for_club_events'),
                        'swim_courses'     => $courses,
                    ];
                }
            }
        }

        // What the caller asked for first, the rest after. Stable within each group: the query
        // already ordered by name.
        if ($usage === 'practices' || $usage === 'events') {
            $key = $usage === 'practices' ? 'for_practices' : 'for_events';
            /** @var list<array<string, mixed>> $results */
            usort($results, fn(array $a, array $b): int => ($b[$key] <=> $a[$key]));
        }

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode($results));
    }

    /**
     * The fullest address a location can give, with the venue's own name taken off the front.
     *
     * A geocoded location carries two renderings. For a street result they are the same thing. For
     * a point of interest -- which is how a pool is usually found, by typing its name -- `title` is
     * only the name, "Canada Games Centre", and the street is in `label`: "Canada Games Centre, 26
     * Thomas Raddall Dr, Halifax, NS B3S 0E2, Canada". The suggestion list read `title`, so exactly
     * the places whose name says least about where they are showed no address at all.
     *
     * The leading name is dropped when it is there, because the line beside it already says it and
     * a reader choosing between two pools wants the street.
     *
     * @param \Cake\Datasource\EntityInterface|null $location The place's location, if it has one.
     */
    public static function addressOf(?EntityInterface $location): ?string
    {
        if ($location === null) {
            return null;
        }

        $label = trim((string)($location->get('label') ?? ''));
        $title = trim((string)($location->get('title') ?? ''));
        if ($label === '') {
            return $title !== '' ? $title : null;
        }

        if ($title !== '' && str_starts_with($label, $title . ', ')) {
            $label = substr($label, strlen($title) + 2);
        }

        return $label !== '' ? $label : ($title !== '' ? $title : null);
    }

    /**
     * Does this place answer to what somebody typed?
     *
     * The name alone was not enough, and the reason is in the data: a pool is called Dalplex or the
     * Canada Games Centre, and neither name says Halifax. A registrar looking for "the Halifax
     * one" -- which is how people actually hold this -- had nothing to type. So the town, the
     * province and the full address line are searched as well as the name, and the province is
     * matched on its code too, because somebody typing "NS" means Nova Scotia.
     *
     * Matched in PHP rather than in SQL. Every field here is a translated value living in
     * content_translations, so doing it in the query means four more joins for a table holding
     * fewer rows than a season has practices; this reads the handful that exist and looks at them.
     * Revisit if a club ever records hundreds of venues.
     *
     * @param \Cake\Datasource\EntityInterface $place The place, with its location contained.
     */
    private static function matches(EntityInterface $place, string $q): bool
    {
        $location = $place->get('location');
        $haystacks = [
            (string)$place->get('name'),
            (string)($location?->get('city') ?? ''),
            (string)($location?->get('state') ?? ''),
            (string)($location?->get('state_code') ?? ''),
            (string)($location?->get('title') ?? ''),
            // The fuller rendering, which for a point of interest is the only one with a street in
            // it -- so "Gottingen" finds Centennial Pool.
            (string)($location?->get('label') ?? ''),
        ];

        foreach ($haystacks as $haystack) {
            if ($haystack !== '' && mb_stripos($haystack, $q) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Quick-add a place via AJAX (used by wizards).
     * POST /admin/places/quick-add
     */
    public function quickAdd(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $data = $this->request->getData();

        // Unless somebody has looked at what already exists and said go ahead, check first. The
        // modal re-posts with `confirm` once it has shown them; see App\Service\DuplicatePlaces
        // for what counts as alike and why neither test is a refusal.
        if (!$this->request->getData('confirm')) {
            $duplicates = (new DuplicatePlaces())->like(
                array_map(
                    fn(array $t): string => (string)($t['name'] ?? ''),
                    (array)($data['_translations'] ?? []),
                ),
                ($data['location_id'] ?? '') !== '' ? (int)$data['location_id'] : null,
            );
            if ($duplicates) {
                return $this->response
                    ->withType('application/json')
                    ->withStatus(409)
                    ->withStringBody(json_encode(['success' => false, 'duplicates' => $duplicates]));
            }
        }

        // Extract swim_course_ids from checkbox array if present
        $swimCourseIds = array_filter(array_map('intval', (array)($data['swim_course_ids'] ?? [])));
        unset($data['swim_course_ids']);

        if (!empty($swimCourseIds)) {
            $data['swim_courses'] = ['_ids' => $swimCourseIds];
        }

        $place = $this->Places->newEntity($data, ['associated' => ['SwimCourses']]);
        $userId   = $this->request->getAttribute('identity')?->id ?? null;
        $place->set('created_by',  $userId, ['guard' => false]);
        $place->set('modified_by', $userId, ['guard' => false]);

        $this->response = $this->response->withType('application/json');

        if ($this->Places->save($place)) {
            // Reload with translations so $saved->name is populated via the EAV virtual field
            $saved = $this->Places->find('translations')
                ->contain(['SwimCourses'])
                ->where(['Places.id' => $place->id])
                ->firstOrFail();
            $courses = array_map(fn($c) => ['id' => $c->id, 'name' => $c->name], $saved->swim_courses ?? []);
            return $this->response->withStringBody(json_encode([
                'success'          => true,
                'id'               => $saved->id,
                'name'             => $saved->name,
                'place_type_id' => $saved->place_type_id,
                'pool_length'      => $saved->pool_length,
                'pool_length_unit' => $saved->pool_length_unit,
                'lanes'            => $saved->lanes,
                'swim_courses'     => $courses,
            ]));
        }

        return $this->response->withStatus(422)->withStringBody(json_encode([
            'success' => false,
            'errors'  => $place->getErrors(),
        ]));
    }

    /**
     * What the club already has that looks like the place being described.
     *
     * Asked the moment an address is chosen, which is the first instant it can be answered: the
     * geocoder has just written a location and its coordinates, and that is what the proximity test
     * needs. Before this the question was only asked on save, so somebody could find the pool's
     * website, count its lanes and measure it, press the button, and only then be told the pool was
     * already in the list. The work was already wasted by the time the warning arrived.
     *
     * Read-only and idempotent, so it is a GET.
     *
     * GET /admin/places/possible-duplicates?location_id=…&name[]=…
     */
    public function possibleDuplicates(): Response
    {
        $this->request->allowMethod(['get']);

        $locationId = (string)$this->request->getQuery('location_id');
        $names = array_map('strval', (array)$this->request->getQuery('name', []));

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode([
                'duplicates' => (new DuplicatePlaces())->like(
                    $names,
                    $locationId !== '' ? (int)$locationId : null,
                ),
            ]));
    }

    /**
     * Mark an existing place as one this kind of screen may offer.
     *
     * The remedy for the commonest duplicate there is. The season wizard's picker lists only places
     * marked for season practices, so a pool the club already has but never marked is invisible
     * there -- and creating one is the only move the screen appears to offer. It is not the right
     * move: the pool exists, it is missing a tick. This sets the tick and hands the place back, so
     * "use the one you already have" is a single press.
     *
     * POST /admin/places/adopt-for-usage
     */
    public function adoptForUsage(): Response
    {
        $this->request->allowMethod(['post']);
        $this->response = $this->response->withType('application/json');

        $place = $this->Places->find('translations')
            ->contain(['SwimCourses'])
            ->where(['Places.id' => (int)$this->request->getData('id')])
            ->first();

        if ($place === null) {
            return $this->response->withStatus(404)
                ->withStringBody(json_encode(['success' => false]));
        }

        $usage = (string)$this->request->getData('usage');
        $field = match ($usage) {
            'practices' => 'is_used_for_season_practices',
            'events' => 'is_used_for_club_events',
            default => null,
        };
        if ($field !== null && !$place->get($field)) {
            $place->set($field, true);
            $place->set('modified_by', $this->request->getAttribute('identity')?->id, ['guard' => false]);
            $this->Places->save($place, ['checkRules' => false]);
        }

        $courses = array_map(fn($c) => ['id' => $c->id, 'name' => $c->name], $place->swim_courses ?? []);

        return $this->response->withStringBody(json_encode([
            'success' => true,
            'id' => $place->get('id'),
            'name' => $place->get('name'),
            'place_type_id' => $place->get('place_type_id'),
            'pool_length' => $place->get('pool_length'),
            'pool_length_unit' => $place->get('pool_length_unit'),
            'lanes' => $place->get('lanes'),
            'swim_courses' => $courses,
        ]));
    }

    /**
     * Quick-add a place type via AJAX (used by the quick-add modal).
     * POST /admin/places/quick-add-type
     */
    public function quickAddType(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $data = $this->request->getData();
        $placeTypesTable = $this->fetchTable('PlaceTypes');
        $placeType = $placeTypesTable->newEntity($data);
        $userId = $this->request->getAttribute('identity')?->id ?? null;
        $placeType->set('created_by', $userId, ['guard' => false]);
        $placeType->set('modified_by', $userId, ['guard' => false]);
        $this->response = $this->response->withType('application/json');
        if ($placeTypesTable->save($placeType)) {
            $saved = $placeTypesTable->find('translations')
                ->where(['PlaceTypes.id' => $placeType->id])
                ->firstOrFail();
            return $this->response->withStringBody(json_encode([
                'success' => true,
                'id'      => $saved->id,
                'name'    => $saved->name,
            ]));
        }
        return $this->response->withStatus(422)->withStringBody(json_encode([
            'success' => false,
            'errors'  => $placeType->getErrors(),
        ]));
    }
}
