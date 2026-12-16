<?php

declare(strict_types=1);

namespace GouveaTech\CoreIntegrationDemo\Service;

use GouveaTech\Validator\Validator;

final class ValidatorDemoService
{
    public function samplePasses(): bool
    {
        return Validator::make(
            ['name' => 'Demo', 'age' => 27],
            ['name' => 'required|string|max:40', 'age' => 'required|integer|min:18'],
        )->validate()->passes();
    }
}
