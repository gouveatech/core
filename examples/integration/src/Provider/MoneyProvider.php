<?php

declare(strict_types=1);

namespace GouveaTech\CoreIntegrationDemo\Provider;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\CoreIntegrationDemo\Service\MoneyDemoService;

final class MoneyProvider implements ServiceProvider
{
    public function id(): string { return 'integration.money'; }
    public function dependencies(): array { return []; }
    public function register(Container $container, ConfigRepository $configuration): void { $container->autowire(MoneyDemoService::class); }
    public function boot(Application $application): void {}
    public function shutdown(Application $application): void {}
}
