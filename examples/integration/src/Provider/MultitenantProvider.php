<?php

declare(strict_types=1);

namespace GouveaTech\CoreIntegrationDemo\Provider;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\CoreIntegrationDemo\Service\MultitenantDemoService;

final class MultitenantProvider implements ServiceProvider
{
    public function id(): string { return 'integration.multitenant'; }
    public function dependencies(): array { return []; }
    public function register(Container $container, ConfigRepository $configuration): void { $container->autowire(MultitenantDemoService::class); }
    public function boot(Application $application): void {}
    public function shutdown(Application $application): void {}
}
