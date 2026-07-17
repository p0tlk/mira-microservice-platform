<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Identical\FlipTypeControlToUseExclusiveTypeRector;
use Rector\CodingStyle\Rector\Catch_\CatchExceptionNameMatchingTypeRector;
use Rector\Config\RectorConfig;
use Rector\Symfony\CodeQuality\Rector\Class_\ControllerMethodInjectionToConstructorRector;

$rectorConfig = RectorConfig::configure()
    ->withPaths([
        __DIR__.'/bin/console',
        __DIR__.'/config',
        __DIR__.'/public/index.php',
        __DIR__.'/rector.php',
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withSkip([
        // Generated/reference files should not be rewritten by Rector.
        __DIR__.'/config/reference.php',
        __DIR__.'/tests/_support/_generated',
        ControllerMethodInjectionToConstructorRector::class,
        FlipTypeControlToUseExclusiveTypeRector::class,
        CatchExceptionNameMatchingTypeRector::class => [
            __DIR__.'/src/Handler/Failure/ReportJobFailureHandler.php',
        ],
    ])

    // Use the PHP version declared in composer.json.
    ->withPhpSets()

    // Keep framework upgrade rules aligned with installed Composer versions.
    ->withComposerBased(
        twig: true,
        doctrine: true,
        phpunit: true,
        symfony: true,
    )

    // Conservative quality sets that fit this Symfony API project.
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        earlyReturn: true,
        phpunitCodeQuality: true,
        doctrineCodeQuality: true,
        symfonyCodeQuality: true,
        symfonyConfigs: true,
    )
    ->withImportNames(
        importNames: true,
        importDocBlockNames: true,
        importShortClasses: true,
        removeUnusedImports: true,
    )
    ->reportUnusedSkips()
    ->withCache(__DIR__.'/var/cache/rector')
    ->withParallel(timeoutSeconds: 300);

$containerXml = __DIR__.'/var/cache/dev/App_KernelDevDebugContainer.xml';

if (is_file($containerXml)) {
    $rectorConfig->withSymfonyContainerXml($containerXml);
}

return $rectorConfig;
