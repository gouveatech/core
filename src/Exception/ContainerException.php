<?php

declare(strict_types=1);

namespace GouveaTech\Core\Exception;

use Psr\Container\ContainerExceptionInterface;
use RuntimeException;

/** Base exception for container resolution failures. */
class ContainerException extends RuntimeException implements ContainerExceptionInterface
{
}
