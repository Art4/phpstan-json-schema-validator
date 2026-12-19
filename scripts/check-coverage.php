<?php

declare(strict_types=1);

/*
 * Coverage gate with a ratchet. `.coverage-floor` holds the current line coverage in percent.
 *   - below the floor:  fails and lists the uncovered lines
 *   - above the floor:  fails and asks to raise the floor, so the file always states the real value
 *   - the README coverage badge must show the floor value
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
$total = 0;

foreach ($files as $file) {
    $filePath = (string) $file['name'];

    foreach ($file->line as $line) {
        ++$total;

        if ((int) $line['count'] === 0) {
            $uncovered[] = \sprintf('%s:%s', $filePath, $line['num']);
        }
    }
}

// Rounded down, so that a value below 100 is never shown as 100.
$coverage = $total === 0 ? 0.0 : \floor((($total - \count($uncovered)) / $total) * 10000) / 100;
$floor = (float) \trim((string) \file_get_contents(__DIR__ . '/../.coverage-floor'));
$label = \rtrim(\rtrim(\number_format($coverage, 2, '.', ''), '0'), '.');

if ($coverage < $floor) {
    \fwrite(STDERR, \sprintf('Code coverage is %s%%, the floor is %s%%. Uncovered lines:', $label, $floor) . PHP_EOL . '  ' . \implode(PHP_EOL . '  ', $uncovered) . PHP_EOL);

    exit(1);
}

if ($coverage > $floor) {
    \fwrite(STDERR, \sprintf('Code coverage is %s%%, above the floor of %s%%. Raise .coverage-floor to %s and update the README badge.', $label, $floor, $label) . PHP_EOL);

    exit(1);
}

$readme = (string) \file_get_contents(__DIR__ . '/../README.md');

if (! \str_contains($readme, \sprintf('badge/coverage-%s%%25-', $label))) {
    \fwrite(STDERR, \sprintf('The README coverage badge does not show %s%%. Update it (badge/coverage-%s%%25-<color>).', $label, $label) . PHP_EOL);

    exit(1);
}

\fwrite(STDOUT, \sprintf('Code coverage: %s%% (floor %s%%)', $label, $floor) . PHP_EOL);
