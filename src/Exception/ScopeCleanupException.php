<?php

declare(strict_types=1);

namespace GouveaTech\Core\Exception;

use RuntimeException;
use Throwable;

/** Raised when cleanup failed after a unit of work, preserving its original failure as previous. */
final class ScopeCleanupException extends RuntimeException
{
    /** @param list<Throwable> $cleanupFailures */
    public function __construct(
        public readonly ?Throwable $workFailure,
        public readonly array $cleanupFailures,
    ) {
        parent::__construct(
            $workFailure === null
                ? 'One or more execution-scope cleanup actions failed.'
                : 'The unit of work failed and one or more cleanup actions also failed.',
            0,
            $workFailure ?? ($cleanupFailures[0] ?? null),
        );
    }
}
