<?php
declare(strict_types=1);

namespace FootballSoccerApi;

/**
 * The client for footballsoccerapi.com.
 *
 * One dependency: curl, which PHP already has. No Composer packages, nothing
 * to keep in step with a framework, and it will still work in five years.
 *
 * Every method returns the decoded response with its meta intact, because the
 * meta is where the API says how old the data is and how much of it there was.
 * Stripping it to hand back a bare array would throw away the part that stops
 * somebody quoting a figure without knowing its base.
 */
final class Client
{
    public const VERSION = '1.0.0';

    private string $key;
    private string $base;
    private bool $retryOnRateLimit;
    private int $timeout;

    /** @var array<string,mixed> The meta from the last response. */
    private array $lastMeta = [];

    public function __construct(
        string|false|null $apiKey,
        string $baseUrl = 'https://api.footballsoccerapi.com',
        bool $retryOnRateLimit = true,
        int $timeoutSeconds = 20
    ) {
        /* Catch the mistake everyone makes once: getenv() takes the NAME of an
           environment variable, so passing the key itself finds nothing and
           returns false. Saying so here is cheaper than the reader working it
           out from "a key is required". */
        if ((string) $apiKey === '') {
            throw new \InvalidArgumentException(
                'An API key is required and none was given. If you used getenv(), pass the '
                . 'variable NAME rather than the key itself: getenv("FSAPI_KEY"), not '
                . 'getenv("fsa_live_..."). A free key takes a minute and needs no card: '
                . 'https://footballsoccerapi.com/free-key'
            );
        }

        $this->key              = (string) $apiKey;
        $this->base             = rtrim($baseUrl, '/');
        $this->retryOnRateLimit = $retryOnRateLimit;
        $this->timeout          = $timeoutSeconds;
    }

    /* ------------------------------------------------------------------ core */

    /**
     * One request.
     *
     * @param  array<string,mixed> $params
     * @return array{data:mixed,meta:array<string,mixed>}
     */
    public function request(string $path, array $params = []): array
    {
        return $this->ask($path, $params, $this->retryOnRateLimit);
    }

    /**
     * @param  array<string,mixed> $params
     * @return array{data:mixed,meta:array<string,mixed>}
     */
    private function ask(string $path, array $params, bool $retry): array
    {
        $clean = [];
        foreach ($params as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $clean[$k] = is_bool($v) ? ($v ? 'true' : 'false') : $v;
        }

        $url = $this->base . '/' . ltrim($path, '/')
             . ($clean ? '?' . http_build_query($clean) : '');

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_HTTPHEADER     => [
                'X-API-Key: ' . $this->key,
                'Accept: application/json',
                'User-Agent: footballsoccerapi-php/' . self::VERSION,
            ],
        ]);

        $raw      = curl_exec($ch);
        $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $err      = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new TransportException(0, 'connection_failed',
                'Could not reach the API: ' . $err);
        }

        $headers = $this->parseHeaders(substr((string) $raw, 0, $headSize));
        $body    = substr((string) $raw, $headSize);

        $json = json_decode($body, true);

        /* A non-JSON body means something in front of the API answered rather
           than the API itself, a proxy, or a challenge page. Saying so saves
           an hour spent debugging the wrong layer. */
        if (!is_array($json)) {
            throw new TransportException($status, 'unexpected_response',
                'The API returned ' . $status . ' without a JSON body. Something between '
                . 'you and it may have intercepted the request.');
        }

        if ($status >= 400) {
            $wait = max(1, (int) ($headers['retry-after'] ?? 1));

            /* Tried once more after a short wait, using the API's own figure.
               A day's allowance that is spent asks for hours, so that is not waited for. */
            if ($status === 429 && $retry && $wait <= 60) {
                sleep($wait);
                return $this->ask($path, $params, false);
            }
            $this->throwFor($status, $json, $wait);
        }

        $this->lastMeta = $json['meta'] ?? [];

        return ['data' => $json['data'] ?? null, 'meta' => $this->lastMeta];
    }

    /** @param array<string,mixed> $json */
    private function throwFor(int $status, array $json, int $wait): never
    {
        $e    = $json['error'] ?? [];
        $id   = $json['meta']['request_id'] ?? null;
        $msg  = (string) ($e['message'] ?? 'Request failed with ' . $status);
        $code = (string) ($e['code'] ?? 'unknown');

        if ($status === 429) {
            $ex = new RateLimitException($status, $code, $msg, $id, $e);
            $ex->retryAfter = $wait;
            throw $ex;
        }

        if ($status === 403 && isset($e['needs_plan'])) {
            throw new PlanRequiredException($status, $code, $msg, $id, $e);
        }
        if ($status === 404) {
            throw new NotFoundException($status, $code, $msg, $id, $e);
        }

        throw new ApiException($status, $code, $msg, $id, $e);
    }

    /** @return array<string,string> */
    private function parseHeaders(string $raw): array
    {
        $out = [];
        foreach (explode("\n", $raw) as $line) {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $out[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
        }
        return $out;
    }

    /** The meta from the last response: how old the data is, how many rows. */
    public function meta(): array
    {
        return $this->lastMeta;
    }

    /* --------------------------------------------------------------- matches */

    public function matches(array $filters = []): array
    {
        return $this->request('/v1/matches', $filters);
    }

    public function match(string $matchId): array
    {
        return $this->request('/v1/matches/' . $matchId);
    }

    /**
     * Several matches in one request.
     *
     * Chunked to fifty because that is the limit, so a longer list is handled
     * rather than refused. Each id costs one call against your rate limit:
     * what batching saves is round trips, not quota.
     *
     * @param  string[] $matchIds
     * @return array<int,array<string,mixed>>
     */
    public function matchesByIds(array $matchIds, array $filters = []): array
    {
        $out = [];

        foreach (array_chunk(array_values($matchIds), 50) as $chunk) {
            $res = $this->matches($filters + ['ids' => implode('-', $chunk), 'limit' => 50]);
            foreach ((array) $res['data'] as $row) {
                $out[] = $row;
            }
        }

        return $out;
    }

    public function matchStatistics(string $matchId): array
    {
        return $this->request('/v1/matches/' . $matchId . '/statistics');
    }

    public function matchLineups(string $matchId): array
    {
        return $this->request('/v1/matches/' . $matchId . '/lineups');
    }

    /**
     * Every match matching the filters, one at a time.
     *
     * Uses the cursor rather than page numbers. A cursor pages by sort
     * position, so the ten-thousandth page is as quick as the first and a
     * match arriving mid-walk cannot shift the boundary and make you skip a
     * row, which counting pages yourself will eventually do.
     *
     * @return \Generator<int,array<string,mixed>>
     */
    public function walkMatches(array $filters = []): \Generator
    {
        $cursor = null;

        do {
            $res = $this->matches($filters + ['limit' => $filters['limit'] ?? 100]
                                  + ($cursor !== null ? ['cursor' => $cursor] : []));

            foreach ((array) $res['data'] as $row) {
                yield $row;
            }

            $cursor = $res['meta']['next_cursor'] ?? null;
        } while ($cursor !== null && $cursor !== '');
    }

    /** Every result of yesterday. The main call of a free key. */
    public function resultsYesterday(array $params = []): array
    {
        return $this->request('/v1/results/yesterday', $params);
    }

    /** The latest results your plan reads. */
    public function resultsLatest(array $params = []): array
    {
        return $this->request('/v1/results/latest', $params);
    }

    /** What is still to be played. */
    public function fixturesUpcoming(array $params = []): array
    {
        return $this->request('/v1/fixtures/upcoming', $params);
    }

    /* ----------------------------------------------------------------- clubs */

    /** Find a club by name, in any spelling. */
    public function teams(array $params = []): array
    {
        return $this->request('/v1/teams', $params);
    }


    public function team(string $teamId): array
    {
        return $this->request('/v1/teams/' . $teamId);
    }

    public function teamForm(string $teamId, array $params = []): array
    {
        return $this->request('/v1/teams/' . $teamId . '/form', $params);
    }

    public function teamStats(string $teamId, array $params = []): array
    {
        return $this->request('/v1/teams/' . $teamId . '/stats', $params);
    }

    /** Shots, possession, corners, cards, and every formation used. */
    public function teamMatchStats(string $teamId, array $params = []): array
    {
        return $this->request('/v1/teams/' . $teamId . '/match-stats', $params);
    }

    public function headToHead(string $teamId, string $opponentId, array $params = []): array
    {
        return $this->request('/v1/teams/' . $teamId . '/head-to-head/' . $opponentId, $params);
    }

    /** How far one club travels to another, as the crow flies. */
    public function distance(string $teamId, string $opponentId): array
    {
        return $this->request('/v1/teams/' . $teamId . '/distance/' . $opponentId);
    }

    /* ---------------------------------------------------- competitions, more */

    public function leagues(array $params = []): array
    {
        return $this->request('/v1/leagues', $params);
    }

    /** A competition-season summarised in one call. */
    public function leagueSeasonStats(string $leagueId, int $season): array
    {
        return $this->request('/v1/leagues/' . $leagueId . '/seasons/' . $season . '/stats');
    }

    public function standings(string $leagueId, int $season): array
    {
        return $this->request('/v1/standings/' . $leagueId . '/' . $season);
    }

    public function countries(array $params = []): array
    {
        return $this->request('/v1/countries', $params);
    }

    /** Grounds, with capacity and playing surface. */
    public function grounds(array $params = []): array
    {
        return $this->request('/v1/grounds', $params);
    }

    /** In play now. The meta says how far behind the feed is. */
    public function live(array $params = []): array
    {
        return $this->request('/v1/live', $params);
    }
}
