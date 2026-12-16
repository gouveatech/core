<?php

declare(strict_types=1);

namespace GouveaTech\Core\Exception;

use Psr\Container\NotFoundExceptionInterface;

/** Raised when a requested container entry is unknown. */
final class NotFoundException extends ContainerException implements NotFoundExceptionInterface
{
}
