<?php

declare(strict_types=1);

namespace GouveaTech\Core\Exception;

use Throwable;

final class BootstrapException extends ApplicationException
{
    public function __construct(
        public readonly string $phase,
        public readonly ?string $providerId,
        Throwable $previous,
    ) {
        parent::__construct(
            $providerId === null
                ? "Application bootstrap failed during '{$phase}'."
                : "Application bootstrap failed during '{$phase}' for provider '{$providerId}'.",
            0,
            $previous,
        );
    }
}
