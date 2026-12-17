<?php

declare(strict_types=1);

/*
 * Fails unless every executable line under src/ is covered (100% line coverage).
 * Usage: php scripts/check-coverage.php [path/to/clover.xml]
 */

$cloverPath = $argv[1] ?? __DIR__ . '/../build/coverage.xml';

if (! \is_file($cloverPath)) {
    \fwrite(STDERR, \sprintf('error: clover file "%s" not found' . PHP_EOL, $cloverPath));

    exit(1);
}

$xml = \simplexml_load_file($cloverPath);

if ($xml === false) {
    \fwrite(STDERR, \sprintf('error: could not parse clover file "%s"' . PHP_EOL, $cloverPath));

    exit(1);
}

$files = $xml->xpath('//file');

if ($files === null || $files === false || $files === []) {
    \fwrite(STDERR, 'error: clover file contains no covered source files' . PHP_EOL);

    exit(1);
}

$uncovered = [];

foreach ($files as $file) {
    $filePath = (string) $file['name'];

    foreach ($file->line as $line) {
        if ((int) $line['count'] === 0) {
            $uncovered[] = \sprintf('%s:%s', $filePath, $line['num']);
        }
    }
}

if ($uncovered !== []) {
    \fwrite(STDERR, 'Code coverage is not 100%:' . PHP_EOL . '  ' . \implode(PHP_EOL . '  ', $uncovered) . PHP_EOL);

    exit(1);
}

\fwrite(STDOUT, 'Code coverage: 100%' . PHP_EOL);
