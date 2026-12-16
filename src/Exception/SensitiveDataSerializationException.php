<?php

declare(strict_types=1);

namespace GouveaTech\Core\Exception;

use RuntimeException;

/** Sensitive runtime state cannot be serialized safely. */
final class SensitiveDataSerializationException extends RuntimeException
{
}
