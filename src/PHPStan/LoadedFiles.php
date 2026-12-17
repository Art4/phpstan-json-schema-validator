<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

/**
 * Collects the schema files the mapper has read (or tried to read) while it maps one schema.
 *
 * PHPStan needs them as dependencies of the analysed file: when one of them
 * changes, the cached analysis result is outdated.
 *
 * @internal
 */
final class LoadedFiles
{
    /**
     * @var array<string, true>
     */
    private array $paths = [];

    public function add(string $path): void
    {
        $this->paths[$path] = true;
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return \array_map(\strval(...), \array_keys($this->paths));
    }
}
