<?php

declare(strict_types=1);

use GouveaTech\Core\Environment\Environment;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

header('Content-Type: application/json');
echo json_encode([
    'request_header' => $_SERVER['HTTP_X_GT_CORE_PROBE'] ?? null,
    'environment_value' => Environment::fromProcess()->get('HTTP_X_GT_CORE_PROBE'),
], JSON_THROW_ON_ERROR);
