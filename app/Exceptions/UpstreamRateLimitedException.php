<?php

namespace App\Exceptions;

/**
 * The upstream API answered with 429. Rendered as 429.
 */
class UpstreamRateLimitedException extends UpstreamApiException
{
    public function status(): int
    {
        return 429;
    }
}
