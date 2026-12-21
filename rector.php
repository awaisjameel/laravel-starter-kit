<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\ArrayDimFetch\EnvVariableToEnvHelperRector;
use RectorLaravel\Rector\ArrayDimFetch\ServerVariableToRequestFacadeRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/bootstrap/providers.php',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/public',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withImportNames(
        removeUnusedImports: true,
    )
    ->withComposerBased(
        phpunit: true,
        laravel: true,
        pest: true,
    )
    ->withCache(
        cacheDirectory: __DIR__.'/storage/framework/cache/rector',
    )
    ->withSkip([
        __DIR__.'/config/database.php',
        // Module discovery runs from bootstrap/app.php before the container,
        // facades, or a request exist, so it must read the raw environment.
        EnvVariableToEnvHelperRector::class => [__DIR__.'/app/Modules/Shared/Support/ModuleRegistry.php'],
        ServerVariableToRequestFacadeRector::class => [__DIR__.'/app/Modules/Shared/Support/ModuleRegistry.php'],
    ])
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        typeDeclarationDocblocks: true,
        privatization: true,
        phpunitCodeQuality: true,
        phpunitNarrowAsserts: true,
        laravelCodeQuality: true,
        laravelCollection: true,
        laravelTypeDeclarations: true,
        laravelTesting: true,
    )
    ->withPhpSets();
