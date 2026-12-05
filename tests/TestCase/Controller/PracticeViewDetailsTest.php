<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What the member-facing practice page actually says, and how a photograph opens.
 *
 * FB-0039 ("public practice view is too limited") and FB-0040 ("still no way to view the practice
 * photo full-screen"), four minutes apart from the same reporter.
 *
 * The coach assertions are the ones worth having: the page has always contained `ClubCoaches` and
 * has always read `$practice->coaches`, which is not the association's property, so the one screen
 * a swimmer opens to find out who is coaching has never said. Nothing failed, nothing logged, and
 * a missing block looks exactly like a practice with no coach assigned. These fail against master.
 *
 * The viewer's own behaviour -- swipe, focus trap, Esc -- is JavaScript and there is no harness for
 * it here. What can be pinned is that every thumbnail is wired to it, that the wiring names the
 * members-only `/image/content/{id}` route rather than the file on disk, and that the dialog is
 * rendered exactly once however the gallery above it was drawn.
 */
class PracticeViewDetailsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9741;
    private const PLACE = 9741;
    private const LOCATION = 9741;
    private const PRACTICE = 9741;
    private const GROUP = 9741;
    private const PHOTO_A = 9741;
    private const PHOTO_B = 9742;
    private const MEMBER = '9b741000-0000-4000-8000-000000000001';
    private const COACH = '9b741000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);

        $conn->insert('locations', [
            'id' => self::LOCATION,
            'house_number' => '120',
            'postal_code' => 'B3H 4R2',
            'lat' => 44.636500,
            'lng' => -63.591000,
        ]);
        // Every geographic name on a location is translated rather than columned, so the address
        // the page prints lives here and not in `locations`.
        $conn->insert('content_translations', [
            'locale' => 'en', 'model' => 'Locations', 'foreign_key' => self::LOCATION,
            'field' => 'label', 'content' => '120 Pinehaven Road, Riverbend NS',
        ]);

        $conn->insert('places', [
            'id' => self::PLACE,
            'location_id' => self::LOCATION,
            'lanes' => 6,
            'pool_length' => 25,
            'pool_length_unit' => 'm',
            'is_used_for_season_practices' => 1,
            'is_used_for_club_events' => 0,
        ]);
        /*
         * Dated forward from today, not written down.
         *
         * `findUpcomingPractices()` is `date >= CURDATE()`, so a practice on a fixed day drops off
         * the list the morning after and takes the list assertion with it -- silently, since an
         * empty list renders perfectly well.
         */
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+90 days')),
        ]);
        $conn->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => date('Y-m-d', strtotime('+3 days')),
            'start_time' => '07:10:00', 'end_time' => '08:10:00',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);

        $conn->insert('club_practice_groups', ['id' => self::GROUP, 'sort_order' => 1, 'color' => '#1b6ec2']);
        $conn->insert('content_translations', [
            'locale' => 'en', 'model' => 'ClubPracticeGroups', 'foreign_key' => self::GROUP,
            'field' => 'name', 'content' => 'Riverbend Seniors',
        ]);
        $conn->insert('club_practice_groups_season_practices', [
            'club_practice_group_id' => self::GROUP, 'season_practice_id' => self::PRACTICE,
        ]);

        $this->person(self::MEMBER, 'Ordinary', 'Member');
        $this->person(self::COACH, 'Rosamund', 'Pell');
        $conn->insert('club_coaches', [
            'user_id' => self::COACH, 'season_id' => self::SEASON, 'fee_type' => 'hourly',
        ]);
        $conn->insert('club_coaches_season_practices', [
            'club_coach_id' => $this->coachId(), 'season_practice_id' => self::PRACTICE,
        ]);

        foreach ([self::PHOTO_A => 0, self::PHOTO_B => 1] as $id => $order) {
            $conn->insert('content_photos', [
                'id' => $id, 'model' => 'SeasonPractices', 'foreign_key' => (string)self::PRACTICE,
                'file_path' => '/files/practice_photos/' . self::PRACTICE . '/board-' . $id . '.jpg',
                'display_order' => $order,
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    // ── FB-0039: what the page says ──────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testThePageNamesWhoIsCoaching(): void
    {
        $this->signIn(self::MEMBER);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseContains('Rosamund Pell');
    }

    #[WithoutErrorHandler]
    public function testTheListNamesWhoIsCoachingToo(): void
    {
        // The same mistake, in the same words, on the screen the swimmer reaches this one from.
        $this->signIn(self::MEMBER);
        $this->get('/season-practices');

        $this->assertResponseOk();
        $this->assertResponseContains('Rosamund');
    }

    #[WithoutErrorHandler]
    public function testThePageSaysWhichPoolAndWhichGroup(): void
    {
        $this->signIn(self::MEMBER);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseContains('25 m');
        $this->assertResponseContains('6 lanes');
        $this->assertResponseContains('Riverbend Seniors');
    }

    #[WithoutErrorHandler]
    public function testThePageSaysWhereThePoolIs(): void
    {
        $this->signIn(self::MEMBER);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseContains('120 Pinehaven Road, Riverbend NS');
    }

    // ── FB-0040: the full-screen viewer ──────────────────────────────────────

    #[WithoutErrorHandler]
    public function testEveryPhotographOpensTheViewer(): void
    {
        $this->signIn(self::MEMBER);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseContains('id="photoLightbox"');
        $this->assertResponseContains('data-lightbox-group="practice-photos"');
        $this->assertResponseContains('data-lightbox-src="/image/content/' . self::PHOTO_A . '"');
        $this->assertResponseContains('data-lightbox-src="/image/content/' . self::PHOTO_B . '"');
    }

    #[WithoutErrorHandler]
    public function testFullScreenStillGoesThroughTheSignInCheck(): void
    {
        /*
         * The viewer shows the same URL the thumbnail does, which is the route
         * `MediaController::content()` guards -- not the file under webroot, which nginx marks
         * internal and will not serve. Naming the path on disk anywhere on this page would be a
         * way round both. The upload widget builds its own thumbnails from the same `url`.
         */
        $this->signIn(self::MEMBER);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseNotContains('/files/practice_photos/');
    }

    #[WithoutErrorHandler]
    public function testAnonymousVisitorsReachNeitherThePageNorTheWiring(): void
    {
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertRedirectContains('/login');
        $this->assertResponseNotContains('data-lightbox-src');
    }

    #[WithoutErrorHandler]
    public function testTheCoachsEditingGalleryIsWiredToTheSameViewer(): void
    {
        // A coach gets the upload widget instead of the read-only strip, and had no way to enlarge
        // a photograph at all: its thumbnails are divs with a drag handler. The magnifier's own
        // `data-lightbox-src` is set by the widget's script as each thumbnail is built.
        $this->signIn(self::COACH);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseContains('id="photoLightbox"');
        $this->assertResponseContains('gallery-view-btn');
        $this->assertResponseContains('data-lightbox-group=');
        $this->assertResponseContains("viewBtn.setAttribute('data-lightbox-src', filePath)");
    }

    #[WithoutErrorHandler]
    public function testTheViewerIsRenderedOnce(): void
    {
        // Two overlays would share one set of element ids, and the second would win every lookup.
        $this->signIn(self::MEMBER);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertSame(1, substr_count((string)$this->_response->getBody(), 'id="photoLightbox"'));
    }

    // ── FB-0036: a step before the delete corner ─────────────────────────────

    /**
     * The delete corner is not reachable until somebody says they are managing.
     *
     * "The button to remove a photo should not be so easy to trigger (perhaps add another step
     * like a manage photos button before you can reach the delete button). In its current
     * implementation, users are likely going to click on the photo to view it full screen but
     * will instead hit the delete button." A 22-pixel red X in the corner of a 96-pixel thumbnail,
     * on a phone, at the side of a pool.
     *
     * The gallery still renders the buttons -- the thumbnails are cloned from a <template> as
     * photographs arrive, so the gate is a class on the widget and a rule in the stylesheet rather
     * than markup that is absent. What is pinned here is that the page opens in the gated state
     * and carries the way out of it.
     */
    #[WithoutErrorHandler]
    public function testTheDeleteCornersAreOutOfReachUntilTheCoachSaysOtherwise(): void
    {
        $this->signIn(self::COACH);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseContains('_manageBtn', 'the extra step exists');
        $this->assertResponseContains('Manage photos');
        $this->assertResponseContains(
            'photo-gallery-upload-widget pg-viewing',
            'and the gallery opens gated rather than open',
        );
        $this->assertResponseContains(
            '.pg-viewing .gallery-delete-btn { display: none; }',
            'which is what puts the delete corners out of reach',
        );
    }

    /**
     * And the magnifier is not gated with it.
     *
     * The whole complaint was that the reachable button was the destructive one. Enlarging a
     * photograph is what a reader came to do, so it stays one tap away while deleting takes two.
     */
    #[WithoutErrorHandler]
    public function testEnlargingAPhotographStillTakesOneTap(): void
    {
        $this->signIn(self::COACH);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseContains('gallery-view-btn');
        $this->assertResponseNotContains('.pg-viewing .gallery-view-btn');
    }

    #[WithoutErrorHandler]
    public function testAMemberWhoCannotDeleteIsNotOfferedTheStep(): void
    {
        // A read-only strip has no delete corner to gate, so a "Manage photos" button there would
        // be a control that does nothing.
        $this->signIn(self::MEMBER);
        $this->get('/season-practices/view/' . self::PRACTICE);

        $this->assertResponseOk();
        $this->assertResponseNotContains('Manage photos');
        $this->assertResponseNotContains('gallery-delete-btn');
    }

    // ── Fixtures ─────────────────────────────────────────────────────────────

    private function signIn(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
    }

    private function coachId(): int
    {
        return (int)ConnectionManager::get('test')
            ->execute("SELECT id FROM club_coaches WHERE user_id = '" . self::COACH . "'")
            ->fetchAll('assoc')[0]['id'];
    }

    private function person(string $id, string $first, string $last): void
    {
        ConnectionManager::get('test')->insert('users', [
            'id' => $id, 'username' => strtolower($first) . '-9741',
            'email' => strtolower($first) . '-9741@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => $first, 'last_name' => $last,
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM club_coaches_season_practices WHERE season_practice_id = ' . self::PRACTICE);
        $conn->execute('DELETE FROM club_practice_groups_season_practices WHERE season_practice_id = ' . self::PRACTICE);
        $conn->execute("DELETE FROM content_photos WHERE model = 'SeasonPractices' AND foreign_key = '" . self::PRACTICE . "'");
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_coaches WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_practice_groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM content_translations WHERE model = 'ClubPracticeGroups' AND foreign_key = " . self::GROUP);
        $conn->execute("DELETE FROM content_translations WHERE model = 'Locations' AND foreign_key = " . self::LOCATION);
        $conn->execute("DELETE FROM users WHERE id IN ('" . self::MEMBER . "', '" . self::COACH . "')");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute('DELETE FROM locations WHERE id = ' . self::LOCATION);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
