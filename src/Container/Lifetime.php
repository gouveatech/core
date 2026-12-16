<?php

declare(strict_types=1);

namespace GouveaTech\Core\Container;

/** Controls how a container definition is instantiated and retained. */
enum Lifetime: string
{
    case TRANSIENT = 'transient';
    case SINGLETON = 'singleton';
    case SCOPED = 'scoped';
}
