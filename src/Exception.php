<?php
declare(strict_types=1);

namespace FootballSoccerApi;

/**
 * Errors that explain themselves.
 *
 * The API never sends a bare status code — a refusal names the plan it needs,
 * a rate limit says how long to wait, a bad id says which one. Throwing a
 * plain Exception would discard all of that and leave the caller holding a
 * number, having to re-read a response they no longer have.
 */
class ApiException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $code,
        string $message,
        public readonly ?string $requestId = null,
        public readonly array $body = []
    ) {
        parent::__construct($message, $status);
    }
}

/** The endpoint exists; your plan does not reach it. */
final class PlanRequiredException extends ApiException
{
    public function yourPlan(): ?string   { return $this->body['your_plan']   ?? null; }
    public function needsPlan(): ?string  { return $this->body['needs_plan']  ?? null; }
    public function upgradeUrl(): ?string { return $this->body['upgrade_url'] ?? null; }
}

/**
 * Too many calls this minute.
 *
 * The wait comes from the response rather than being guessed, so you can sleep
 * exactly as long as you need to instead of backing off blindly.
 */
final class RateLimitException extends ApiException
{
    public int $retryAfter = 1;
}

final class NotFoundException extends ApiException
{
}

/** Something answered that was not the API — a proxy, or a challenge page. */
final class TransportException extends ApiException
{
}
