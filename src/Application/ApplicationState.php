<?php

declare(strict_types=1);

namespace GouveaTech\Core\Application;

/** Externally visible lifecycle state. */
enum ApplicationState: string
{
    case CREATED = 'created';
    case BOOTSTRAPPING = 'bootstrapping';
    case RUNNING = 'running';
    case STOPPING = 'stopping';
    case STOPPED = 'stopped';
    case FAILED = 'failed';
}
