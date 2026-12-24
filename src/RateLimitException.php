<?php
declare(strict_types=1);

namespace FootballSoccerApi;

/** Too many calls. $retryAfter is the API's own figure, in seconds. */
final class RateLimitException extends ApiException
{
    public int $retryAfter = 1;
}
