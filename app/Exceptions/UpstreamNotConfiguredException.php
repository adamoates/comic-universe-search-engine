<?php

namespace App\Exceptions;

/**
 * An upstream API key or base URL is missing from the environment,
 * so the request can never succeed. Rendered as 503.
 */
class UpstreamNotConfiguredException extends UpstreamApiException
{
    public function status(): int
    {
        return 503;
    }
}
