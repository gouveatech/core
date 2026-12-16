<?php

declare(strict_types=1);

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\CoreIntegrationDemo\DemoModule;
use GouveaTech\CoreIntegrationDemo\Service\MoneyDemoService;
use GouveaTech\CoreIntegrationDemo\Service\MultitenantDemoService;
use GouveaTech\CoreIntegrationDemo\Service\QrCodeDemoService;
use GouveaTech\CoreIntegrationDemo\Service\ValidatorDemoService;

require dirname(__DIR__) . '/vendor/autoload.php';

$application = new Application(new ConfigRepository(['app' => ['name' => 'gt-core-cli-demo']]));
$application->addModule(new DemoModule());
$application->boot();

$application->run(WorkUnitType::CLI_COMMAND, static function () use ($application): void {
    $container = $application->container();
    echo 'validator=' . ($container->get(ValidatorDemoService::class)->samplePasses() ? 'passes' : 'fails') . PHP_EOL;
    echo 'money_brl=' . $container->get(MoneyDemoService::class)->total() . PHP_EOL;
    echo 'tenant=' . $container->get(MultitenantDemoService::class)->activeTenantId() . PHP_EOL;
    echo 'qrcode=' . $container->get(QrCodeDemoService::class)->svgPrefix() . PHP_EOL;
    echo 'config=' . $application->configuration()->get('app.name') . PHP_EOL;
});

$application->shutdown();
