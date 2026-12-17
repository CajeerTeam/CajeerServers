<?php
declare(strict_types=1);

namespace Cajeer\Servers\AI;

use RuntimeException;

/** Deliberately excludes response bodies to prevent remote error echoing a private prompt. */
final class OpenAIHttpException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly int $retryAfter = 0,
    ) {
        parent::__construct('OpenAI API returned HTTP ' . $httpStatus . '.');
    }

    public function definitelyUnbilled(): bool
    {
        return in_array($this->httpStatus, [400, 401, 403, 404, 408, 413, 422, 429], true);
    }
}
