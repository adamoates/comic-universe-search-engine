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
     * Wrap a transport failure without leaking secrets into the logs.
     *
     * Connection errors quote the full request URL, and upstream keys travel
     * in the query string (api_key, apikey, hash, key). Keep only a redacted
     * copy of the message and do not chain the original exception.
     */
    public static function fromTransportFailure(string $publicMessage, Throwable $e): static
    {
        $safe = preg_replace('/\?\S*/', '?[redacted]', $e->getMessage()) ?? 'transport failure';

        return new static($publicMessage, new RuntimeException(class_basename($e).': '.$safe));
    }

    /**
     * The HTTP status this exception renders as on api/* requests.
     */
    public function status(): int
    {
        return 502;
    }
}
