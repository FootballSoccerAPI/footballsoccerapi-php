<?php
declare(strict_types=1);

namespace FootballSoccerApi;

/**
 * Any answer that is not a success, with everything the API said about it.
 *
 * Branch on $errorCode, which is stable. getMessage() is written for people and may be reworded.
 */
class ApiException extends \RuntimeException
{
    /** @param array<string,mixed> $body the API's own error object */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?string $requestId = null,
        public readonly array $body = []
    ) {
        parent::__construct($message, $status);
    }
}
