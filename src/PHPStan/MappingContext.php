<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

/**
 * The schema document that is currently mapped and the `$ref`s that led to it.
 *
 * @internal
 */
final readonly class MappingContext
{
    /**
     * @param mixed        $root      the decoded root schema, the target of `#` references
     * @param string|null  $directory the directory of the schema file, null for an inline schema
     * @param string       $documentId identifies the document (file path or "inline")
     * @param LoadedFiles  $loadedFiles collects the schema files that are read
     * @param UnmappedKeywords $unmapped collects what cannot be reflected in the type
     * @param list<string> $visiting  keys of the `$ref` targets that are currently being mapped
     */
    public function __construct(
        public mixed $root,
        public ?string $directory,
        public string $documentId,
        public LoadedFiles $loadedFiles,
        public UnmappedKeywords $unmapped,
        public array $visiting = [],
    ) {}
}
