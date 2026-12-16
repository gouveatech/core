<?php

declare(strict_types=1);

namespace GouveaTech\Core\Module;

use GouveaTech\Core\Provider\ServiceProvider;

/** Explicit module contract. Implementations are supplied by the host application or Composer packages. */
interface Module
{
    public function metadata(): ModuleMetadata;

    /** @return array<string, mixed> */
    public function configuration(): array;

    /** @return list<ServiceProvider> */
    public function providers(): array;
}
