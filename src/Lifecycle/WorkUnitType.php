<?php

declare(strict_types=1);

namespace GouveaTech\Core\Lifecycle;

/** Common execution boundaries supported by the kernel. */
enum WorkUnitType: string
{
    case HTTP_REQUEST = 'http_request';
    case CLI_COMMAND = 'cli_command';
    case JOB = 'job';
    case WORKER = 'worker';
    case TEST = 'test';
    case FIBER = 'fiber';
    case CUSTOM = 'custom';
}
