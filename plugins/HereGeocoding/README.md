# HereGeocoding

Address search and storage for Open Swim Club, through the [HERE Geocoding & Search API](https://www.here.com/docs/category/geocoding-search-v7).
A member types an address, picks one of HERE's suggestions, and the form saves a `location_id`. The
address itself is a row in `locations`, shared by everybody who picks the same place.

CakePHP 5. Loaded in `config/plugins.php` as `'HereGeocoding' => []`.

## The table

`locations` holds what is language-independent: `here_id` (unique, null for a typed address),
`result_type`, `house_number`, `postal_code`, `country_code`, `state_code`, `lat`, `lng`, and the
audit columns. The names (`title`, `label`, `country_name`, `state`, `county`, `city`, `district`,
`street`) are translated by `LocationsTable` through the host's `content_translations`, with
`defaultLocale => ''`, so every language, the default one included, is a row there and none of them
is a column. `DESCRIBE locations` will not show them.

On Open Swim Club the host's baseline schema already creates `locations`. The plugin's migrations create the
table and its `state_code` only where they are missing, and their `down()` leaves the table alone:
addresses are data, not scaffolding.

```
bin/cake migrations migrate              # the host first: content_translations
bin/cake migrations migrate -p HereGeocoding
```

## Configuration

| Key | Set by | Meaning |
|---|---|---|
| `Geocoding.here.apikey` | the host's `AppController`, from `site_settings.here_api_key` | The HERE key. Never sent to the browser or logged. |
| `App.configuredLocales` | the host's `AppController` | Languages a new location is looked up in, primary first. |
| `HereGeocoding.searchesPerMinute` | optional, default 60 | Searches and saved addresses one account may ask for in a minute. `0` for no limit. |

## The widget

```php
<?= $this->element('HereGeocoding.autocomplete', [
    'fieldName' => 'location_id',
    'locationId' => $user->location_id,
    'locationTitle' => $user->location?->title,   // raw; the element escapes it
    'showUnit' => true,
]) ?>
```

The element's docblock lists every option. It prints `geocoder_scripts` once per page, which defines
`window.hereGeo`; a page that builds widgets in JavaScript includes that element itself and calls
`window.hereGeo.init(wrapper)`.

What the widget guarantees:
- **The hidden id always matches the text.** Typing clears it. Leaving the box without picking puts
  back the address it held. A save that fails restores it and says why under the box.
- **The browser sends HERE's id and nothing else.** Every language of a new location is looked up
  on the server.
- **Can't find it?** For `type => 'address'` the member can type the address in; that saves a row
  with no `here_id` and no coordinates.
- A pick fires `here:selected` on the wrapper, with `detail.locationId`.

Its words are in the host's catalogue (`resources/locales/fr/default.po`): the plugin uses `__()`
and registers no domain of its own. `bin/cake i18n_gaps` checks them.

## Endpoints

All three require a signed-in member (`config/permissions.php`) and a CSRF token.

| | |
|---|---|
| `GET /here-geocoding/locations/autocomplete?q=…[&country=CAN]` | HERE's suggestions, in the session's language. 429 past the allowance. |
| `POST /here-geocoding/locations/save` `{here_id}` | The location for that id, created on first use. |
| `POST /here-geocoding/locations/save-manual` | A typed address: `street`, `city`, `state`, `postal_code`, `country_code`. |

## Saving a location a member picked

A posted `location_id` is only an id, and locations are shared, so a form must not save just any id.
The endpoints note each location a session picked; the host asks before saving:

```php
use HereGeocoding\Service\HereGeocoderService;

if (!HereGeocoderService::mayUse($this->request->getSession(), $posted, $user->location_id)) {
    $posted = $user->location_id;   // their own, or one they just picked; nothing else
}
```

## What the host uses

`HereGeocoderService` is the way in from host code: `search()`, `lookup()`, `fetchAndSave()`,
`createManualLocation()`, `probe()` (the settings page's key check), and the pair above.
`HereGeocoderComponent` wraps it for controllers. The host also:
- declares `belongsTo('HereGeocoding.Locations')` on `UsersTable` and `PlacesTable`,
- lists and edits locations in `Admin/LocationsController` and `Admin/PlacesController`.

## What the plugin uses of the host

Four things, each in one place; another host supplies its own or changes that line:

- `Controller/AppController` extends the host's `App\Controller\AppController`, for its session, its
  settings and `$this->lang`, the language suggestions come back in.
- `LocationsTable` adds the host's `WhoDidIt` behaviour, which writes `created_by` and `modified_by`.
- `templates/element/autocomplete.php` prints a place's name with the host's `hd()`.
- The names are kept in the host's `content_translations`.

## Tests

`tests/TestCase/Plugin/HereGeocodingAddressTest.php` and `tests/TestCase/Service/HereGeocoderProbeTest.php`
in the host suite. HERE is stood in for with `Client::addMockResponse()`; nothing reaches the network.
