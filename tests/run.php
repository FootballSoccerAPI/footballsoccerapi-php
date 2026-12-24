<?php
// php tests/run.php   No key, no network, nothing to install: a small made-up API answers on this machine.
declare(strict_types=1);

use FootballSoccerApi\{ApiException, Client, NotFoundException, PlanRequiredException, RateLimitException, TransportException};

require __DIR__ . '/../src/autoload.php';

$bad = 0;
function check(string $what, bool $ok, string $more = ''): void
{
    global $bad;
    $bad += (int) !$ok;
    echo $ok ? 'ok    ' : 'BAD   ', $what, $ok ? '' : "  $more", "\n";
}
/** What the made-up API should answer to each call in turn: [status, body, headers]. */
function answers(array ...$list): void
{
    global $dir;
    file_put_contents("$dir/answers.json", json_encode($list));
    file_put_contents("$dir/calls.log", '');
}
function calls(): array
{
    global $dir;
    return array_map(fn($l) => json_decode($l, true), file("$dir/calls.log", FILE_IGNORE_NEW_LINES));
}
$dir = sys_get_temp_dir() . '/client-test-' . bin2hex(random_bytes(4));
mkdir($dir);
file_put_contents("$dir/api.php", <<<'API'
<?php
$list = json_decode(file_get_contents(__DIR__ . '/answers.json'), true);
$n = count(file(__DIR__ . '/calls.log'));
file_put_contents(__DIR__ . '/calls.log', json_encode(['uri' => $_SERVER['REQUEST_URI'], 'key' => $_SERVER['HTTP_X_API_KEY'] ?? '']) . "\n", FILE_APPEND);
[$status, $body, $headers] = $list[min($n, count($list) - 1)] + [200, '', []];
http_response_code($status);
header('Content-Type: application/json');
foreach ($headers as $h) {
    header($h);
}
echo is_string($body) ? $body : json_encode($body);
API);
$port = random_int(20000, 60000);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$dir/api.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}
$ok = fn(mixed $data, array $meta = []): array => [200, ['data' => $data, 'meta' => $meta], []];
$no = fn(int $status, string $code, array $more = [], array $headers = []): array => [$status, ['error' => ['code' => $code, 'message' => 'Made-up reason.'] + $more, 'meta' => ['request_id' => 'req_1']], $headers];
$api = new Client('test-key', "http://127.0.0.1:$port");

answers($ok([['match_id' => 'mt_1']], ['total' => 1]));
$r = $api->matches(['country' => 'England', 'season' => null, 'full' => true]);
check('data and meta both come back', $r['data'][0]['match_id'] === 'mt_1' && $r['meta']['total'] === 1 && $api->meta()['total'] === 1);
check('the key goes in the header, empty filters are left out', calls()[0] === ['uri' => '/v1/matches?country=England&full=true', 'key' => 'test-key'], json_encode(calls()));

$paths = ['match' => ['mt_1'], 'matchStatistics' => ['mt_1'], 'matchLineups' => ['mt_1'], 'resultsYesterday' => [], 'resultsLatest' => [], 'fixturesUpcoming' => [], 'teams' => [], 'team' => ['tm_1'], 'teamForm' => ['tm_1'],
    'teamStats' => ['tm_1'], 'teamMatchStats' => ['tm_1'], 'headToHead' => ['tm_1', 'tm_2'], 'distance' => ['tm_1', 'tm_2'], 'leagues' => [], 'leagueSeasonStats' => ['lg_1', 2025], 'standings' => ['lg_1', 2025], 'countries' => [], 'grounds' => [], 'live' => []];
$want = ['/v1/matches/mt_1', '/v1/matches/mt_1/statistics', '/v1/matches/mt_1/lineups', '/v1/results/yesterday', '/v1/results/latest', '/v1/fixtures/upcoming', '/v1/teams', '/v1/teams/tm_1', '/v1/teams/tm_1/form', '/v1/teams/tm_1/stats',
    '/v1/teams/tm_1/match-stats', '/v1/teams/tm_1/head-to-head/tm_2', '/v1/teams/tm_1/distance/tm_2', '/v1/leagues', '/v1/leagues/lg_1/seasons/2025/stats', '/v1/standings/lg_1/2025', '/v1/countries', '/v1/grounds', '/v1/live'];
answers($ok([]));
foreach ($paths as $name => $args) {
    $api->$name(...$args);
}
check('every method calls its own endpoint', array_column(calls(), 'uri') === $want, json_encode(array_column(calls(), 'uri')));

answers($ok([['n' => 1], ['n' => 2]], ['next_cursor' => 'abc']), $ok([['n' => 3]], ['next_cursor' => null]));
check('a walk goes through every page', array_column(iterator_to_array($api->walkMatches(['season' => 2025]), false), 'n') === [1, 2, 3] && str_contains(calls()[1]['uri'], 'cursor=abc'));

answers($ok([['x' => 1]]));
check('sixty ids go as two calls', count($api->matchesByIds(array_map(fn($i) => "mt_$i", range(1, 60)))) === 2 && count(calls()) === 2);

$thrown = function (callable $f): ?ApiException {
    try {
        $f();
    } catch (ApiException $e) {
        return $e;
    }
    return null;
};
answers($no(403, 'plan_required', ['needs_plan' => 'live', 'your_plan' => 'free', 'upgrade_url' => 'https://footballsoccerapi.com/pricing']));
$e = $thrown(fn() => $api->live());
check('a plan that does not reach', $e instanceof PlanRequiredException && $e->needsPlan() === 'live' && $e->yourPlan() === 'free' && $e->errorCode === 'plan_required' && $e->status === 403 && $e->requestId === 'req_1');
answers($no(404, 'not_found'));
check('an id nobody holds', $thrown(fn() => $api->match('mt_0')) instanceof NotFoundException);
answers($no(401, 'unknown_key'));
$e = $thrown(fn() => $api->countries());
check('any other refusal', $e !== null && get_class($e) === ApiException::class && $e->getMessage() === 'Made-up reason.');
answers($no(429, 'rate_limited', [], ['Retry-After: 1']), $ok(['fine' => 1]));
check('a short wait is waited for, and the answer comes back', $api->countries()['data'] === ['fine' => 1] && count(calls()) === 2);
answers($no(429, 'rate_limited', [], ['Retry-After: 1']));
$e = $thrown(fn() => $api->countries());
check('tried once more, not for ever', $e instanceof RateLimitException && count(calls()) === 2);
answers($no(429, 'day_spent', [], ['Retry-After: 30000']));
$e = $thrown(fn() => $api->countries());
check('a spent day is not waited for', $e instanceof RateLimitException && $e->retryAfter === 30000 && count(calls()) === 1);
answers([502, '<html>', []]);
check('an answer that is not the API', $thrown(fn() => $api->countries()) instanceof TransportException);
check('no connection at all', $thrown(fn() => (new Client('k', 'http://127.0.0.1:1'))->countries()) instanceof TransportException);
try {
    new Client(getenv('NO_SUCH_VARIABLE_HERE'));
    check('a missing key is said plainly', false);
} catch (InvalidArgumentException $e) {
    check('a missing key is said plainly', str_contains($e->getMessage(), 'free key'));
}

proc_terminate($server);
array_map('unlink', glob("$dir/*"));
rmdir($dir);
echo $bad ? "$bad did not pass\n" : "all passed\n";
exit($bad ? 1 : 0);
