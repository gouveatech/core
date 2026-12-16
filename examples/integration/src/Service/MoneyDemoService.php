<?php

declare(strict_types=1);

namespace GouveaTech\CoreIntegrationDemo\Service;

use GouveaTech\Money\Money;

final class MoneyDemoService
{
    public function total(): string
    {
        return Money::of('19.90', 'BRL')->multiplyByInteger(2)->decimal();
    }
}
