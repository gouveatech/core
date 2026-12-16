<?php

declare(strict_types=1);

namespace GouveaTech\Core\Provider;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;

/** A provider explicitly registers services, then boots after every provider has registered. */
interface ServiceProvider
{
    public function id(): string;

    /** @return list<string> provider IDs that must register and boot first */
    public function dependencies(): array;

    public function register(Container $container, ConfigRepository $configuration): void;

    public function boot(Application $application): void;

    public function shutdown(Application $application): void;
}
