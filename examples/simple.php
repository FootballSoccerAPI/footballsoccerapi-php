<?php
declare(strict_types=1);

/**
 * The simple client, start to finish.
 *
 * No classes, no autoloader, nothing installed. If you want to know whether
 * this API has what you need, this is the shortest way to find out.
 *
 *   FSAPI_KEY=your_key php examples/simple.php
 */

require __DIR__ . '/../fsapi-simple.php';

/* ---- recent results ---- */

$matches = fsapi_get('/v1/matches', [
    'country' => 'England',
    'status'  => 'finished',
    'limit'   => 5,
    'sort'    => '-kickoff_utc',
]);

echo "Most recent five in England\n", str_repeat('-', 60), "\n";

foreach ($matches as $m) {
    printf("%s  %-22s %d-%d %-22s\n",
        $m['kickoff_date'],
        $m['home_team_name'], $m['home_goals'], $m['away_goals'], $m['away_team_name']);
}

/* ---- a whole competition-season in one call ---- */

$season = fsapi_get('/v1/leagues/lg_24T9Z0G/seasons/2024/stats');

printf("\n%s %d\n", $season['league_name'], $season['season']);
echo str_repeat('-', 60), "\n";
printf("  %-22s %s\n", 'matches',        number_format($season['matches']));
printf("  %-22s %s\n", 'goals a game',   $season['goals_per_match']);
printf("  %-22s %s%%\n", 'home wins',    $season['home_win_pct']);
printf("  %-22s %s%%\n", 'draws',        $season['draw_pct']);
printf("  %-22s %s km\n", 'average travel', $season['average_travel_km']);

if (!empty($season['common_scorelines'])) {
    printf("  %-22s %s (%s%%)\n", 'commonest score',
        $season['common_scorelines'][0]['score'],
        $season['common_scorelines'][0]['share_pct']);
}

/* ---- and how old the archive is ---- */

$res = fsapi_call('/v1/matches', ['limit' => 1]);
printf("\nArchive as of %s\n", $res['meta']['data_as_of'] ?? 'unknown');
