<?php

declare(strict_types=1);

namespace GouveaTech\CoreIntegrationDemo;

use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Module\ModuleMetadata;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\CoreIntegrationDemo\Provider\MoneyProvider;
use GouveaTech\CoreIntegrationDemo\Provider\MultitenantProvider;
use GouveaTech\CoreIntegrationDemo\Provider\QrCodeProvider;
use GouveaTech\CoreIntegrationDemo\Provider\ValidatorProvider;

/** Demonstration module that explicitly declares its integrations. */
final class DemoModule implements Module
{
    public function metadata(): ModuleMetadata
    {
        return new ModuleMetadata('gouveatech.integration-demo', '0.1.0', [], '^0.1.0');
    }

    public function configuration(): array
    {
        return ['demo' => ['label' => 'synthetic-cli-demo']];
    }

    public function providers(): array
    {
        return [
            new ValidatorProvider(),
            new MoneyProvider(),
            new MultitenantProvider(),
            new QrCodeProvider(),
        ];
    }
}
