<?php

declare(strict_types=1);

namespace GouveaTech\CoreIntegrationDemo\Service;

use GouveaTech\QrCode\QrCode;

final class QrCodeDemoService
{
    public function svgPrefix(): string
    {
        return substr(QrCode::encode('https://example.test/demo')->toSvg(), 0, 4);
    }
}
