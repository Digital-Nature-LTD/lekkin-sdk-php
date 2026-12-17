# LEKKIN SDK for PHP

A typed client for the LEKKIN public API (`/v1`): read a club's teams, squads,
fixtures, results and facilities, and add players, record availability, submit
results and book facilities, from your own website or systems.

The client is **generated from the API's OpenAPI spec**: one method per
operation, with PHPDoc array shapes for every request and response, so PHPStan,
Psalm and your editor check what you send and read. PHP 8.1+.

> **Server-side only.** An API key acts for the club. Keep it out of anything
> a browser can see.

## Install

The package isn't on Packagist yet (see [Publishing](#publishing)). Until it
is, install it from GitHub:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/Digital-Nature-LTD/lekkin-sdk-php" }
    ]
}
```

```bash
composer require lekkin/sdk:^2.4
```

It talks HTTP through any **PSR-18 client**. If you already have one (Guzzle,
Symfony HttpClient with `nyholm/psr7`, …) it is found automatically; otherwise
add one:

```bash
composer require guzzlehttp/guzzle
```

## Authentication

Every request carries one of the club's API keys as a bearer token. A club
admin creates an integration in LEKKIN's Developers app, gives it the
permissions it needs, and issues a key. A key can only do what its integration
was given, at its own club.

```php
use Lekkin\Sdk\Lekkin;

$lekkin = new Lekkin(getenv('LEKKIN_API_KEY'));
```

## Sandbox and live

The key decides which API you talk to:

| Key | API | Base URL |
|---|---|---|
| `lk_live_…` | live | `https://api.lekkin.app` |
| `lk_test_…` | sandbox | `https://api.sandbox.lekkin.app` |

A key only works in its own environment, so the client picks the base URL from
the key's prefix. Two options override it:

```php
use Lekkin\Sdk\Environment;

// Say which environment you mean; naming the one the key does not belong to throws.
new Lekkin($apiKey, Environment::Sandbox);

// Any other URL: a local API, a proxy, a test stub.
new Lekkin($apiKey, baseUrl: 'http://localhost:8080');
```

Pass `httpClient:` (and `requestFactory:` / `streamFactory:`) to choose the
PSR-18 client yourself, e.g. one with a timeout or logging.

The sandbox holds a copy of your club with made-up data: teams, squads,
fixtures (some with results) and a pitch or court with bookings. It plays your
club's sport, so a netball club's copy has netball teams, scores and a court.

## Calling the API

Every `/v1` operation is a method named by its `operationId`. Path parameters
are its arguments in order; a request body is an array; query parameters are an
array last. Each method returns the decoded response body.

### Clubs

```php
$club = $lekkin->getClub($clubId);
echo $club['name'], ' ', $club['colours']['primary'];
```

`sport` (on a club and on each team) is `football`, `netball` or `rugby_union`.
More sports may be added, so treat a value you don't know as a sport your site
doesn't show yet rather than an error.

### Teams and squads

```php
$teams = $lekkin->listTeams($clubId)['items'];
$squad = $lekkin->listSquad($clubId, $teams[0]['id'])['items'];
// A player is a name and a squad number.
```

### Fixtures and results

```php
$fixtures = $lekkin->listFixtures($clubId, [
    'teamId' => $teamId,
    'status' => 'scheduled',
    'from' => '2026-10-01T00:00:00Z',
])['items'];
$fixture = $lekkin->getFixture($clubId, $fixtureId);

$lekkin->putResult($clubId, $fixtureId, ['homeScore' => 3, 'awayScore' => 1]);

// Rugby union: each side's tries, which a league's try bonus counts.
$lekkin->putResult($clubId, $fixtureId, ['homeScore' => 24, 'awayScore' => 17, 'homeTries' => 4, 'awayTries' => 2]);
```

A rugby result also carries `homeTries` and `awayTries`, and `awardedTo` for a
walkover (the side awarded the match, recorded 0–0). They are `null` in other
sports, or when not recorded.

In a league that gives a bonus for fielding a full side (the RFU's 15 at women's
Level 5 and below), send `homePlayersFielded` and `awayPlayersFielded` for a side
whose team sheet isn't in LEKKIN. A side's team sheet counts first. Both are `null`
when not given.

### Availability

```php
$lekkin->setAvailability($clubId, $fixtureId, $personId, [
    'status' => 'unavailable',
    'note' => 'On holiday',
]);
```

### Players

```php
$lekkin->addPlayer($clubId, [
    'teamId' => $teamId,
    'player' => ['givenName' => 'Sam', 'familyName' => 'Patel', 'squadNumber' => 9],
    'guardian' => ['givenName' => 'Priya', 'familyName' => 'Patel', 'email' => 'priya@example.com'],
]);
```

Give each person a `givenName` and `familyName`. Add `displayName` only if they're known by another name (`'displayName' => 'Ronaldinho'`). A `displayName` on its own still works, as before: it is taken as the full name and split on its first space.

A `squadNumber` another current member of that team already wears is refused: `409` with `code` `number-taken` and the team's `takenNumbers` in the body, and nobody is added. Choose another number, or leave it off.

### Facilities and bookings

```php
$facilities = $lekkin->listFacilities($clubId)['items'];
// Each facility carries 'media' (its photos and videos, in the club's order) and 'venueMedia'
// (its ground's). A photo has 'url' and 'thumbUrl'; a video has 'youtubeId', to embed
// from https://www.youtube-nocookie.com/embed/<youtubeId>.
$days = $lekkin->facilityFreeBusy($clubId, $facilityId, ['from' => '2026-10-12', 'to' => '2026-10-18'])['days'];
$bookings = $lekkin->listFacilityBookings($clubId, $facilityId, ['from' => '2026-10-12'])['items'];

// A facility is booked by the SLOT: each day lists the facility's booking slots,
// free or taken. Book one free slot, its start and end exactly.
$slot = current(array_filter($days[0]['slots'], fn ($s) => $s['free']));
$booking = $lekkin->bookFacility($clubId, $facilityId, [
    'onDate' => $days[0]['date'],
    'startsAt' => $slot['startsAt'],
    'endsAt' => $slot['endsAt'],
]);
```

A time that isn't one of the facility's slots is refused with a `400`, and a taken slot with a `409`. A booking that runs to midnight ends at `24:00` (never a start); read it as the end of that day, which is 00:00 on the next. Slots are set by the club (each set of hours has its own length and a gap between slots), so read them rather than assuming hours.

**A flexible facility** has no slots: it is open for a window and booked at a start and length the hirer chooses, within the club's rules (a shortest and longest booking, the lengths offered, the mark starts snap to, and a gap kept between bookings). Its days carry `flexible['lengths']`: each length it offers, with the start times still free.

```php
$day = $days[0];
if ($day['flexible'] !== null) {
    $hour = current(array_filter($day['flexible']['lengths'], fn ($l) => $l['lengthMinutes'] === 60));
    $startsAt = $hour['startsAt'][0] ?? null; // e.g. '09:30:00'
    // endsAt is startsAt plus the length; book it as above.
}
```

For a facility let by slots, `flexible` is `null`.

**The same slot every week**, as a hirer asks through the club's own booking widget: a request the club approves or declines, never a booking yet. Every week is checked first; one that isn't a slot is a `400`, one already taken a `409`, each naming the week.

```php
$asked = $lekkin->requestWeeklyFacility($clubId, $facilityId, [
    'fromDate' => '2026-11-07', // the weekday every week falls on
    'toDate' => '2026-12-19',
    'startsAt' => '10:00',
    'endsAt' => '11:00',
    'name' => 'Walking Football Group',
    'email' => 'organiser@example.com',
]);
// $asked['weeks'], $asked['totalPence'], and $asked['linkUrl']: the hirer's own
// page, where they save a card or Direct Debit (each week is taken automatically),
// withdraw, or cancel weeks.
if ($asked['paymentRequired']) {
    // The club needs a way to pay first: the request reaches it only once the
    // hirer saves one at linkUrl, and lapses after 48 hours. Send them there now.
}
```

Every method carries the spec's summary as its PHPDoc. `$lekkin->call('getClub',
['clubId' => $clubId])` is the same call by name.

## Errors

Any status outside 2xx throws a `Lekkin\Sdk\LekkinException`: `getStatus()`
(also `getCode()`) is the HTTP status, `getMessage()` the API's own sentence,
`getError()` the HTTP reason, `getApiCode()` a code where the API needs to tell
reasons apart (e.g. `not_enabled` when the club has not turned API access on),
and `getBody()` the decoded body.

```php
use Lekkin\Sdk\LekkinException;

try {
    $lekkin->bookFacility($clubId, $facilityId, $slot);
} catch (LekkinException $e) {
    if ($e->getStatus() === 409) {
        // the slot is taken
    }
    throw $e;
}
```

What the statuses mean: `401` no key, an unknown or revoked key, or a key from
the other environment; `403` the key may not do this here, or API access is not
enabled; `400` a request the API refused (e.g. booking outside a facility's open
hours); `402` the club lacks the add-on the operation needs (facility booking);
`409` a conflict (the slot is taken, or the squad number is, `number-taken`). A network failure throws the PSR-18
client's own `ClientExceptionInterface`.

## The `/v1` compatibility promise

`/v1` is a separate, curated set of routes kept stable for outside systems,
which cannot be redeployed when LEKKIN changes its mind. Within `/v1`:

- a published response shape only **grows**: new fields and new operations may
  appear, so ignore keys you do not know;
- nothing is removed or retyped; a change like that is a new API version
  (`/v2`), and `/v1` keeps working.

## Versions

Every `2.x` release talks to `/v1`, and versions follow semantic versioning:

- a **minor** release follows the `/v1` spec growing (a new operation or
  field);
- a **patch** release fixes the client or its packaging;
- a **major** release changes the client in a way that can break your code.
  `2.0.0` was one: pitches became facilities, and their methods were renamed.

As the spec only grows, upgrading within a major version never breaks your
code. A new API version (`/v2`) would be a new major version of this package.

## Development

```bash
composer install
composer analyse   # PHPStan over src/
composer test      # PHPUnit, against a local stub server (php -S), never a real API
```

`tests/TypesTest.php` runs PHPStan over `tests/types/misuse.php` and checks it
flags exactly the misuses marked there, so the generated shapes stay strict.

The spec is committed in `spec/openapi.json`; everything in `src/Generated/` is
derived from it by `scripts/generate.php`. To pick up a new version of the API:

```bash
composer update-spec   # fetches https://api.lekkin.app/v1/openapi.json and regenerates
# or from another API:
LEKKIN_SPEC_URL=https://api.lekkin.local/v1/openapi.json composer update-spec
```

Then read the diff and release per [Versions](#versions). CI fails if
`src/Generated/` does not match the committed spec, so never edit it by hand.

## Publishing

Packagist reads this repository through its GitHub integration, so there is no
release job and no secret here:

1. Merge the change, and bump nothing: `composer.json` has no `version` on
   purpose, because Packagist takes it from the tag.
2. Tag the merge commit `v<version>` (see [Versions](#versions)) and push the
   tag.
3. Packagist picks the tag up within minutes. Check the new version shows on
   [Packagist](https://packagist.org/packages/lekkin/sdk).

It isn't on Packagist yet: the first release waits for the package to be
submitted there.

## Licence

MIT. See [LICENSE](LICENSE).
