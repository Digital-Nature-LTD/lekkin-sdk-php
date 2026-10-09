<?php

declare(strict_types=1);

namespace Lekkin\Sdk;

use RuntimeException;

/**
 * The API answered with an error status. `getStatus()` is the HTTP status,
 * `getMessage()` the API's own sentence, and `getApiCode()` (when present)
 * tells reasons apart, e.g. `not_enabled` on a 403 from a club without API
 * access.
 */
final class LekkinException extends RuntimeException
{
    private readonly string $error;
    private readonly ?string $apiCode;

    public function __construct(
        private readonly int $status,
        private readonly mixed $body,
        string $reasonPhrase = '',
    ) {
        $message = is_array($body) && is_string($body['message'] ?? null) ? $body['message'] : null;
        parent::__construct($message ?? ($reasonPhrase !== '' ? $reasonPhrase : "Request failed with status $status"), $status);
        $this->error = is_array($body) && is_string($body['error'] ?? null) ? $body['error'] : $reasonPhrase;
        $this->apiCode = is_array($body) && is_string($body['code'] ?? null) ? $body['code'] : null;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** The HTTP reason, e.g. "Conflict". */
    public function getError(): string
    {
        return $this->error;
    }

    /** The API's reason code, when it gives one (e.g. `not_enabled`). */
    public function getApiCode(): ?string
    {
        return $this->apiCode;
    }

    /** The decoded response body, or the raw text when it was not JSON. */
    public function getBody(): mixed
    {
        return $this->body;
    }
}
