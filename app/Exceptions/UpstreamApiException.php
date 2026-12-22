<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * An upstream API (Comic Vine, Marvel, SuperHero, Google Books) failed
 * or was unreachable. Rendered as 502 `{ "error": <public message> }`.
 *
 * The message is safe to show to the client; put internal details
 * (URLs, upstream bodies) in `$previous` or the log, never here.
 */
class UpstreamApiException extends RuntimeException
{
    public function __construct(
        public readonly string $publicMessage,
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 0, $previous);
    }

    /**
     * The HTTP status this exception renders as on api/* requests.
     */
    public function status(): int
    {
        return 502;
    }
}
