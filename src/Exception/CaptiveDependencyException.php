<?php

declare(strict_types=1);

namespace GouveaTech\Core\Exception;

/** Raised when a singleton resolution attempts to retain a scoped service. */
final class CaptiveDependencyException extends ContainerException
{
}
