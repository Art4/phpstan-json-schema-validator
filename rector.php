<?php

declare(strict_types=1);

return \Rector\Config\RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withPhpSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        earlyReturn: true,
        instanceOf: true,
        phpunitCodeQuality: true,
        phpunitNarrowAsserts: true,
    )
    ->withComposerBased(
        phpunit: true,
    )
    ->withSkip([
        // Type inference test data: argument order and names are part of what is tested.
        __DIR__ . '/tests/PHPStan/data',
    ])
;
