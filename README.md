# Football API for PHP

The official PHP client for the **[Football Soccer API](https://footballsoccerapi.com)**: football results since 2012, live scores, fixtures, league tables, lineups and team statistics from 158 countries.

```sh
composer require footballsoccerapi/client
```

```php
require 'vendor/autoload.php';

$api = new FootballSoccerApi\Client(getenv('FSAPI_KEY'));

foreach ($api->resultsYesterday(['country' => 'England'])['data'] as $m) {
    echo "{$m['home_team_name']} {$m['home_goals']}-{$m['away_goals']} {$m['away_team_name']}\n";
}
```

PHP 8.1 or newer, with curl and json. Nothing else is installed.

No Composer? There are two ways to use it without: one file with three functions, or the full client with its own autoloader.

---

## The simple one

One file, three functions, no classes. Copy `fsapi-simple.php` next to your script.

```php
require 'fsapi-simple.php';

$matches = fsapi_get('/v1/matches', [
    'country' => 'England',
    'status'  => 'finished',
    'limit'   => 5,
]);

foreach ($matches as $m) {
    printf("%s %d-%d %s\n",
        $m['home_team_name'], $m['home_goals'], $m['away_goals'], $m['away_team_name']);
}
```

That is the whole thing. Three functions:

| | |
|---|---|
| `fsapi_get($path, $params)` | the data |
| `fsapi_call($path, $params)` | the data **and** the meta |
| `fsapi_walk($path, $params)` | every row, paging for you |

Use this for a script, a cron job, or working out whether the data is what you need. Use the full
client below if you are building something that has to keep working.

---

## Your API key

A [free key](https://footballsoccerapi.com/free-key) takes a minute and needs no card. It reads yesterday, as one whole day, at 50 calls a day. [The plans](https://footballsoccerapi.com/pricing) add league tables, live scores, fixtures ahead and every season since 2012.

Keep the key out of your code. Put it in the environment, and give `getenv()` the **name** of the variable, not the key itself:

```bash
export FSAPI_KEY="the key from your account"
php your-script.php
```

```php
$api = new Client(getenv('FSAPI_KEY'));
```

---

## The full client

Same data, more handled for you. With Composer, load `vendor/autoload.php`. Without it, copy `src` and load its own autoloader:

```php
require 'src/autoload.php';

use FootballSoccerApi\Client;

$api = new Client(getenv('FSAPI_KEY'));

$res = $api->matches(['country' => 'England', 'status' => 'finished', 'limit' => 5]);

foreach ($res['data'] as $m) {
    printf("%s %d-%d %s\n",
        $m['home_team_name'], $m['home_goals'], $m['away_goals'], $m['away_team_name']);
}
```

### Errors that explain themselves

The API never sends a bare status code, and neither does this.

```php
use FootballSoccerApi\{PlanRequiredException, RateLimitException};

try {
    $api->live();
} catch (PlanRequiredException $e) {
    printf("Needs %s, you have %s, %s\n", $e->needsPlan(), $e->yourPlan(), $e->upgradeUrl());
} catch (RateLimitException $e) {
    printf("Wait %d seconds\n", $e->retryAfter);
}
```

Every one of them is an `ApiException`, with `$e->status`, `$e->errorCode` (stable, so branch on it) and `$e->requestId`.

Rate limits are retried once by default using the API's own figure, because guessing a backoff
when the response tells you the answer is worse for both sides. Pass `retryOnRateLimit: false` to
handle it yourself.

A response that is not JSON throws a `TransportException` saying so, rather than a confusing parse
error, that means something between you and the API answered, usually a proxy or a challenge
page, and knowing which layer failed saves an hour.

### Walking large sets

The cursor pages by sort position rather than offset, so the ten-thousandth page is as quick as
the first and a match arriving mid-walk cannot shift the boundary and make you skip a row.

```php
foreach ($api->walkMatches(['league_id' => 'lg_24T9Z0G', 'season' => 2024]) as $match) {
    // every match in the season, one at a time, memory flat
}
```

### Batching

Fifty ids in one request instead of fifty requests. Longer lists are chunked rather than refused.

```php
$matches = $api->matchesByIds(['mt_0CXSZRJ', 'mt_087EP2A', /* ... */]);
```

Each id costs one call against your rate limit, the same as fetching them separately. What
batching saves is round trips, not quota, on a slow connection or from a serverless function that
is still often the difference between a page that loads and one that times out.

### The meta comes back with the data

```php
$res = $api->matches(['season' => 2024]);

$res['data'];               // the matches
$res['meta']['total'];      // how many matched
$res['meta']['data_as_of']; // when the archive was last rebuilt
```

A client that stripped the meta to hand you a bare array would be throwing away the part that
stops a figure being quoted without its base.

---

## Examples

```bash
php examples/simple.php            # the simple client, start to finish
php examples/quickstart.php        # recent results
php examples/walk-a-season.php     # walk a season with the cursor
php examples/home-advantage.php    # does home advantage differ by country?
```

`quickstart.php` runs on a free key. The others read a whole season, so they need the Archive plan.

---

## Ids

Ids carry their type, `mt_` for a match, `lg_` for a competition, `tm_` for a club, `vn_` for a
ground. A club id passed where a competition belongs fails loudly instead of quietly returning the
wrong thing, and raw integers are refused.

## What is in the archive

Matches from July 2012 onwards across more than 900 competitions, with goals, cards, corners, shots, possession, lineups, formations, referees and grounds where the competition publishes them. [Live counts are on the coverage page](https://footballsoccerapi.com/documentation/coverage).

Coverage varies by competition, and **every competition and season publishes its own fill rate per
field**. That is the figure to build against rather than an archive-wide average, a field can be
near complete in one competition and absent from another.

A field we do not hold comes back as `null` rather than vanishing from the response, so nothing on
your side changes as coverage grows.

## Documentation

- [Every endpoint](https://footballsoccerapi.com/documentation)
- [OpenAPI spec](https://footballsoccerapi.com/v1/openapi.json) and
  [Postman collection](https://footballsoccerapi.com/v1/postman.json), both generated from the same
  registry as the documentation so they cannot drift from it
- [Status](https://footballsoccerapi.com/status)
- [Support](https://footballsoccerapi.com/support), a person reads every ticket

## Licence

MIT, see [LICENSE](LICENSE). The data is under the [API's terms](https://footballsoccerapi.com/terms).
