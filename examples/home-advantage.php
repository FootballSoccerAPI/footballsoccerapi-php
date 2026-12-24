<?php
declare(strict_types=1);

/**
 * Does home advantage differ by country?
 *
 * A real question with a real answer, in forty lines and five calls. This is
 * the study on the Lab page, reproduced here so you can check the figure
 * rather than take our word for it, which is the point of publishing it.
 *
 * Needs the Archive plan.
 *
 *   FSAPI_KEY=your_key php examples/home-advantage.php
 */

require __DIR__ . '/../src/autoload.php';

use FootballSoccerApi\Client;
use FootballSoccerApi\ApiException;

$api    = new Client((string) getenv('FSAPI_KEY'));
$season = 2024;

/* Ids come from /v1/leagues. Fill these in from your own call rather than
   trusting a list in an example that may have aged. */
$competitions = [
    'lg_24T9Z0G' => 'England, Premier League',
];

$rows = [];

foreach ($competitions as $id => $name) {
    try {
        $d = $api->leagueSeasonStats($id, $season)['data'];

        $rows[] = [
            'name'    => $name,
            'home'    => (float) $d['home_win_pct'],
            'draw'    => (float) $d['draw_pct'],
            'away'    => (float) $d['away_win_pct'],
            'goals'   => (float) $d['goals_per_match'],
            'travel'  => $d['average_travel_km'],
            'matches' => (int) $d['matches'],
        ];
    } catch (ApiException $e) {
        // A competition we do not hold for that season is a gap, not a failure.
        fprintf(STDERR, "skipped %s: %s\n", $name, $e->getMessage());
    }
}

usort($rows, static fn(array $a, array $b): int => $b['home'] <=> $a['home']);

printf("Home advantage, %d/%02d\n\n", $season, ($season + 1) % 100);
printf("%-30s %7s %7s %7s %7s %8s %9s\n",
    'competition', 'home%', 'draw%', 'away%', 'goals', 'travel', 'matches');
echo str_repeat('-', 80), "\n";

foreach ($rows as $r) {
    printf("%-30s %7.1f %7.1f %7.1f %7.2f %8s %9d\n",
        $r['name'], $r['home'], $r['draw'], $r['away'], $r['goals'],
        $r['travel'] !== null ? (int) $r['travel'] : '-', $r['matches']);
}

/* The ranking is not the interesting part. If home advantage were a fact about
   football it would be the same everywhere, it is not, and the travel column
   is one of the reasons worth testing. */
if (count($rows) > 1) {
    printf("\n%.1f points between the strongest and weakest home advantage.\n",
        $rows[0]['home'] - $rows[count($rows) - 1]['home']);
}
