<?php

declare(strict_types=1);

namespace GouveaTech\Core\Exception;

use Throwable;

final class ShutdownException extends ApplicationException
{
    /** @param list<Throwable> $failures */
    public function __construct(public readonly array $failures)
    {
        parent::__construct('Application shutdown completed with one or more cleanup failures.', 0, $failures[0] ?? null);
    }
}
