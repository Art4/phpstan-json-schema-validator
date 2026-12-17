<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

/**
 * The target of a `$ref`.
 *
 * @internal
 */
final readonly class ResolvedRef
{
    /**
     * @param mixed          $schema  the schema the reference points to
     * @param MappingContext $context the context to map the target in
     * @param string         $key     identifies the target (document and JSON pointer)
     */
    public function __construct(
        public mixed $schema,
        public MappingContext $context,
        public string $key,
    ) {}
}
