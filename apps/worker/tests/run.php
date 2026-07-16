<?php

declare(strict_types=1);

use function App\Tests\Unit\ecsJsonFormatterTests;
use function App\Tests\Unit\failureTransportSerializerTests;
use function App\Tests\Unit\jobHandlerTests;
use function App\Tests\Unit\progressUpdateActionTests;
use function App\Tests\Unit\rejectDecodingFailedMessageRetryStrategyTests;
use function App\Tests\Unit\reportJobFailureHandlerTests;
use function App\Tests\Unit\reportJobMessageDecodingFailedExceptionTests;
use function App\Tests\Unit\reportJobMetricsTests;
use function App\Tests\Unit\reportJobTransportSerializerTests;
use function App\Tests\Unit\reportServiceTests;
use function App\Tests\Unit\reportTests;
use function App\Tests\Unit\websiteProcessorHandlerTests;
use function App\Tests\Unit\workerMetricsListenerTests;

require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/Unit/EcsJsonFormatterTest.php';
require __DIR__.'/Unit/FailureTransportSerializerTest.php';
require __DIR__.'/Unit/JobHandlerTest.php';
require __DIR__.'/Unit/ReportJobFailureHandlerTest.php';
require __DIR__.'/Unit/ReportServiceTest.php';
require __DIR__.'/Unit/ProgressUpdateActionTest.php';
require __DIR__.'/Unit/ReportJobMetricsTest.php';
require __DIR__.'/Unit/ReportJobMessageDecodingFailedExceptionTest.php';
require __DIR__.'/Unit/ReportJobTransportSerializerTest.php';
require __DIR__.'/Unit/RejectDecodingFailedMessageRetryStrategyTest.php';
require __DIR__.'/Unit/ReportTest.php';
require __DIR__.'/Unit/WebsiteProcessorHandlerTest.php';
require __DIR__.'/Unit/WorkerMetricsListenerTest.php';

/** @var array<string, callable(): void> $tests */
$tests = [
    ...ecsJsonFormatterTests(),
    ...failureTransportSerializerTests(),
    ...jobHandlerTests(),
    ...reportJobFailureHandlerTests(),
    ...reportServiceTests(),
    ...progressUpdateActionTests(),
    ...reportJobMetricsTests(),
    ...reportJobMessageDecodingFailedExceptionTests(),
    ...reportJobTransportSerializerTests(),
    ...rejectDecodingFailedMessageRetryStrategyTests(),
    ...reportTests(),
    ...websiteProcessorHandlerTests(),
    ...workerMetricsListenerTests(),
];

$failures = 0;

foreach ($tests as $name => $test) {
    try {
        $test();
        echo '.';
    } catch (Throwable $throwable) {
        ++$failures;
        echo PHP_EOL.'FAIL: '.$name.PHP_EOL;
        echo $throwable::class.': '.$throwable->getMessage().PHP_EOL;
    }
}

echo PHP_EOL;

if (0 !== $failures) {
    exit(1);
}

echo sprintf('OK (%d tests)', count($tests)).PHP_EOL;
