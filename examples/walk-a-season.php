<?php
declare(strict_types=1);

/**
 * Walking a whole season with the cursor.
 *
 * The cursor pages by sort position rather than offset, so this stays quick to
 * the end and a match arriving mid-walk cannot shift the boundary and make you
 * skip a row. Use it rather than counting pages yourself.
 *
 *   FSAPI_KEY=your_key php examples/walk-a-season.php
 */

require __DIR__ . '/../src/autoload.php';

use FootballSoccerApi\Client;

$api = new Client((string) getenv('FSAPI_KEY'));

$matches = 0;
$goals = 0;
$homeWins = 0;

foreach ($api->walkMatches([
    'league_id' => 'lg_24T9Z0G',   // Premier League
    'season'    => 2024,
    'status'    => 'finished',
]) as $m) {
    $matches++;
    $goals += (int) $m['home_goals'] + (int) $m['away_goals'];
    if (($m['full_time_result'] ?? null) === 'home') {
        $homeWins++;
    }
}

printf("%d matches, %d goals\n", $matches, $goals);
printf("%.2f a game, home won %.1f%%\n", $goals / max(1, $matches), $homeWins / max(1, $matches) * 100);

/* The same answer in one request, if the summary was all you wanted. Worth
   knowing before writing the loop. */
$one = $api->leagueSeasonStats('lg_24T9Z0G', 2024);
printf("\nOr in one call: %.2f a game, home %.1f%%\n",
    $one['data']['goals_per_match'], $one['data']['home_win_pct']);
