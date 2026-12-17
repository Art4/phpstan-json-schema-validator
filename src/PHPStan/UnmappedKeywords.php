<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

/**
 * Collects what the mapper could not reflect in the type of a schema: keywords that PHPStan
 * has no type for (`format`, `pattern`, ...) and references it could not resolve.
 *
 * The type is then wider than the schema; the strict mode reports it.
 *
 * @internal
 */
final class UnmappedKeywords
{
    /**
     * @var array<string, true>
     */
    private array $entries = [];

    public function add(string $entry): void
    {
        $this->entries[$entry] = true;
    }

    /**
     * @return list<string> every entry once, in the order it was found
     */
    public function all(): array
    {
        return \array_map(\strval(...), \array_keys($this->entries));
    }
}
