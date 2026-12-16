<?php

declare(strict_types=1);

namespace GouveaTech\CoreIntegrationDemo\Service;

use GouveaTech\Multitenant\Tenant;
use GouveaTech\Multitenant\TenantContext;
use GouveaTech\Multitenant\TenantId;
use GouveaTech\Multitenant\TenantScope;

final class MultitenantDemoService
{
    public function activeTenantId(): string
    {
        $tenant = new Tenant(TenantId::fromText('synthetic-tenant'));
        $context = new TenantContext($tenant);
        $tenantScope = new TenantScope();

        return $tenantScope->run($context, static fn (TenantContext $active): string => $active->tenantId()->value());
    }
}
