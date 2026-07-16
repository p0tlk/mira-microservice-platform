<?php

declare(strict_types=1);

use App\Kernel;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

/*
 * @param array<string, mixed> $context
 */
return static function (array $context): Kernel {
    $environment = $context['APP_ENV'] ?? 'prod';
    $debug = $context['APP_DEBUG'] ?? false;

    return new Kernel(
        is_string($environment) && '' !== $environment ? $environment : 'prod',
        filter_var($debug, FILTER_VALIDATE_BOOL),
    );
};
