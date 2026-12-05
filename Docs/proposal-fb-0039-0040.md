# FB-0039 and FB-0040 — the practice page a member actually reads

Two reports, four minutes apart on 2026-09-21, from the same reporter, on the morning 1.7.3 shipped
the photo-upload fix:

- **FB-0039** (bug, `page_route` unknown) — *"Public practice view is too limited"*
- **FB-0040** (enhancement, `page_route` `SeasonPractices::view`) — *"Still no way to view the
  practice photo full-screen"*

Both approved. This proposal covers them as one piece of work, because they are one person on one
page: somebody testing the new photo flow, finding they cannot open a photograph, and then looking
at the rest of the page and finding it thin.

## First, a correction to the word "public"

`SeasonPractices::view` is **not** public. `config/permissions.php` has carried
`'role' => '*', 'allowed' => true` on `index`, `view`, `attendanceData` and `practiceTimesData`
since the 2026-09-12 privacy fix — before that the roster JSON named every member at every
practice, with a lane and a link to their photograph, to anyone who asked. "Public" here means *the
member-facing page*, as opposed to `/admin/season/practices`. Nothing below changes who may see the
page. Whether it should be genuinely public is a product decision and is listed as an option, not
done.

## FB-0040 — a full-screen viewer

### What happens today

A photograph reaches the page by one of two paths.

- **A coach, executive or admin** (`PhotoOwners::mayManage()`) gets
  `templates/element/photo_gallery_upload.php`: 96 px thumbnails, drag to reorder, a red delete
  corner. Clicking a thumbnail does nothing at all — it is a `<div>` with a drag handler.
- **Everybody else signed in** gets a plain row of 120 px thumbnails, each wrapped in
  `<a href="/image/content/{id}" target="_blank">`. That is the only "full screen" there is: it
  leaves the page, lands on a bare image in a new tab, and on a phone the way back is the browser's
  back button.

So the reporter is right in both roles, and more right in the one they are probably in: a coach has
no way to enlarge a photograph at all.

### The shape of the fix

A new element, `templates/element/photo_lightbox.php`, rendered once per page. Plain CSS and plain
JavaScript — **no new dependency**. Cropper.js and Leaflet already arrive from a CDN on this page;
a third for an overlay and two arrows is not worth it, and a lightbox is about two hundred lines.

The contract is a data attribute, not a PHP parameter list:

- anything with `data-lightbox-src="<url>"` opens the viewer on click;
- the set it pages through is every `[data-lightbox-src]` inside the nearest
  `[data-lightbox-group]`, read from the DOM **at open time**, so a gallery that was just reordered,
  added to or deleted from stays correct with no bookkeeping;
- an optional `data-lightbox-caption`.

That decouples it from both galleries. The read-only anchors keep their `href`, so with JavaScript
off the page behaves exactly as it does today; the handler calls `preventDefault()` when it runs.
The upload widget gets a new **opt-in** `$lightbox` parameter (default `false`, so the store's
product gallery is untouched), which adds a magnifier button beside the delete corner — a button
rather than the thumbnail itself, because the thumbnail is `draggable` and a click that is really
the start of a drag should not open anything.

**Storage and serving are unchanged.** The lightbox shows the same `/image/content/{id}` URL the
thumbnail already uses, so it still goes through `MediaController::content()` and its sign-in check,
and nginx still streams it with `X-Accel-Redirect`. There is no second endpoint and no second file:
the upload is cropped free-form to at most 2000×2000 and stored once, and the thumbnail is that same
file scaled down by CSS. The browser therefore already holds the full-size bytes when the viewer
opens — full screen costs one repaint and no request.

### Mobile first, because the reporter is poolside

- `100dvh`/`100dvw` (with a `vh` fallback) so the overlay is not cut off by the browser's own
  chrome, which is what `100vh` does on iOS Safari.
- Controls are 44 px touch targets, inset by `env(safe-area-inset-*)` so the close button is not
  under the notch and the caption bar is not under the home indicator.
- Horizontal swipe pages between photographs; the threshold is 50 px and only when the horizontal
  movement beats the vertical, so a scroll is not read as a swipe.
- `object-fit: contain` — a whiteboard is wide, and cropping it to fill the screen would hide the
  end of every set.

### Accessible, because a modal that traps you is worse than no modal

- `role="dialog"`, `aria-modal="true"`, labelled.
- **Esc** closes. **←/→** page. Backdrop click closes; a click on the image does not.
- Focus moves to the close button on open, is trapped inside the dialog while it is open (Tab and
  Shift+Tab cycle the three controls), and is restored to the thumbnail that opened it on close.
- The "2 / 5" counter is `aria-live="polite"`, so paging is announced.
- `<html>` gets `overflow: hidden` while open, so the page behind does not scroll under the finger.
- Neighbouring photographs are pre-fetched with `new Image()`, which costs nothing and makes the
  arrows instant.

## FB-0039 — what the page is missing

The report has no detail beyond its title, so this is an assessment of the page against the four
things a member goes to it for: **schedule, location, coaching, photographs**.

### Quick wins — done in this branch

**1. The coaches have never appeared. This is a bug, not a gap.**

`templates/SeasonPractices/view.php` reads `$practice->coaches`, and the association property is
`club_coaches` — `SeasonPracticesTable` declares `belongsToMany('ClubCoaches')`. `$practice->coaches`
is always null, so `if (!empty($practice->coaches))` is always false and the block never renders. Had
it rendered it would still have been blank: it reads `$coach->first_name`, and a `ClubCoach` row
holds `user_id`, not a name — the coaching screens all go through `$c->user->first_name`. And the
controller's `contain` does not pull `Users` at all. Three faults stacked, and the effect is that
*the one screen a swimmer opens to find out who is coaching has never said*. The list page,
`templates/SeasonPractices/index.php`, has exactly the same bug.

Fixed by containing `ClubCoaches.Users` and reading the association properly, on both screens.

**2. The location is a name and nothing else.**

`Places` carries `location_id` into the HereGeocoding plugin's `locations` table, which holds the
street address and the coordinates, and `templates/element/location_map.php` already renders that as
a Leaflet map — `templates/Meets/view.php` uses it for exactly this. The practice page shows
`$practice->place->name` and stops. A member who has not been to that pool before gets a name.

Fixed by containing `Places.Locations` and adding a Location card to the sidebar: the formatted
address, and the existing map element beneath it when the place is geocoded. No new element, no new
dependency, nothing rendered when there are no coordinates.

**3. The pool's own facts are read and then thrown away.**

`SeasonPracticesController::view()` already loads `place->pool_length` — it uses it to decide whether
the stopwatch defaults to short or long course — and the page never shows it. `lanes` is there too.
"25 m · 6 lanes" is one line and it is the difference between knowing which pool you are walking
into and not.

**4. Which group the practice is for is not on the page.**

`SeasonPractices belongsToMany ClubPracticeGroups` and 24 of those links exist in the reference
club. The coaching screens show them as coloured badges; the member-facing page does not show them
at all, so a swimmer in one group cannot tell from the practice page whether this practice is
theirs. Fixed with the same badge the coaching screens use.

### Options — the maintainer's call, not done

Each of these is a change of what the page is *for*, not a gap in what it already tries to do.

1. **The list page is capped at six.** `findUpcomingPractices()` is `date >= today ORDER BY date
   LIMIT 6`. `/season-practices` therefore shows at most six practices and nothing that has already
   happened — which, since FB-0039's `page_route` is unknown, may well be the whole complaint.
   Options: (a) paginate the full season there and leave the home page on six; (b) add a past/upcoming
   toggle; (c) filter by practice group; (d) leave it. Also affects `PagesController`, which uses the
   same finder for the home page.
2. **Should the page be public for real?** The title says so. Today it is members-only by a
   deliberate decision. Options: (a) leave it; (b) publish a reduced page — date, time, place, group,
   no roster and no photographs — to signed-out visitors; (c) leave the page and reword the
   navigation. (b) is the only one that needs code, and it needs a careful look at what a photograph
   of a whiteboard can contain.
3. **Add to calendar.** A per-practice `.ics` download is small. A subscribable season feed is not:
   a calendar client sends no session, so the URL itself becomes the credential, and that wants
   deciding before it is built.
4. **Practice notes.** A cancelled practice says "This practice has been cancelled." and never why;
   there is no "bring fins" either. That is a new column, an admin field and a migration.
5. **Coach role and biography.** `club_coaches.club_coach_role_id` and the translatable `biography`
   are both there. "Jo Rivers (Head Coach)" is nearly free; a biography on a practice page is a
   layout decision.
6. **Previous/next practice.** Cheap, and it changes how the page is navigated, which is why it is
   here and not above.
7. **A directions link.** Useful on a phone, but the maps are OpenStreetMap tiles today and a
   directions link means naming a provider.
8. **Derivative thumbnails.** The gallery downloads full-size images and scales them in CSS. Six
   photographs of a whiteboard is a few megabytes on a pool-deck connection.
9. **Photo captions.** `content_photos.caption` exists, the lightbox displays it, and nothing
   anywhere sets it.

## Tests

Server-side, which is all there is — there is no JavaScript harness in this repository.

- `ContentPhotosControllerTest` and `MediaControllerTest` already pin who may upload, delete and
  fetch a photograph; the viewer adds no endpoint, so those stay as they are and remain the whole
  permission story.
- A new `PracticeViewDetailsTest` pins what the page renders: the coach's name (which fails against
  `master`), the address, the pool line, the group badge, the lightbox markup present once, a
  `data-lightbox-src` per photograph pointing at `/image/content/{id}` and not at the file path, and
  the gallery wrapped in a `data-lightbox-group`. It also pins that the coach's editing widget is
  wired to the same viewer, and that an anonymous visitor still gets the sign-in redirect.

The viewer's own behaviour — swipe, focus trap, Esc — cannot be tested here and wants five minutes
in a browser and on a phone before it is believed.

## Risks

`templates/element/photo_gallery_upload.php` is shared with the store's product gallery. The
`$lightbox` parameter defaults to `false` and nothing in `/admin/store` passes it, so the store
renders byte-for-byte what it rendered before. That is the one place a change here could reach
somewhere it was not aimed.
