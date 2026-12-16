<?php

declare(strict_types=1);

namespace GouveaTech\Core\Container;

/** A service that owns a resource the container should close at the end of its lifetime. */
interface DisposableInterface
{
    public function close(): void;
}
