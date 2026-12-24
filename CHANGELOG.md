# Changelog

## 1.0.0

- The first release on Packagist: `composer require footballsoccerapi/client`.
- Errors now arrive as the exceptions the README describes. Before, any error stopped the script.
- `$e->errorCode` holds the API's own code.
- A call that was retried after a rate limit now gives back its answer.
- `walkMatches()` asks for 100 rows at a time, which is the most the API gives.
- New: `resultsYesterday()`, `resultsLatest()`, `fixturesUpcoming()` and `teams()`.
