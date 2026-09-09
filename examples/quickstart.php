<?php
declare(strict_types=1);

/**
 * The shortest useful thing: recent results, and what the market thought.
 *
 * Runs on a free key. No card, no trial clock.
 *
 *   FSAPI_KEY=your_key php examples/quickstart.php
 */

require __DIR__ . '/../src/autoload.php';

use FootballSoccerApi\Client;

$api = new Client((string) getenv('FSAPI_KEY'));

$res = $api->matches([
    'country' => 'England',
    'status'  => 'finished',
    'limit'   => 5,
    'sort'    => '-kickoff_utc',
]);

printf("%s matches match those filters. The five most recent:\n\n",
    number_format((int) ($res['meta']['total'] ?? 0)));

foreach ($res['data'] as $m) {
    $price = $m['betfair']['home_kickoff_price'] ?? null;

    printf("%s  %s %d-%d %s  (%s)%s\n",
        $m['kickoff_date'],
        $m['home_team_name'], $m['home_goals'], $m['away_goals'], $m['away_team_name'],
        $m['league_name'],
        $price !== null ? sprintf('  home was %.2f', $price) : '  no price held');
}

// Every response says how old it is. Worth reading rather than assuming live.
printf("\nArchive as of %s\n", $res['meta']['data_as_of'] ?? 'unknown');
