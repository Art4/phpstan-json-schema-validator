<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

/**
 * Knows which keywords restrict valid data without having a counterpart in a PHPStan type.
 *
 * @internal
 */
final readonly class UnmappedKeywordDetector
{
    /**
     * Keywords that are never part of the type.
     */
    private const UNMAPPED_KEYWORDS = [
        'format', 'pattern', 'not', 'if', 'then', 'else', 'dependentSchemas', 'dependentRequired', 'dependencies',
        'patternProperties', 'propertyNames', 'unevaluatedProperties', 'unevaluatedItems', 'contains',
        'minContains', 'maxContains', 'uniqueItems', 'multipleOf', 'maxLength', 'maxItems', 'minProperties',
        'maxProperties',
    ];

    /**
     * Numeric bounds only become part of the type for `integer`.
     */
    private const BOUND_KEYWORDS = ['minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum'];

    /**
     * @param \stdClass $schema the schema the keyword belongs to
     */
    public function isUnmapped(string $keyword, \stdClass $schema): bool
    {
        return \in_array($keyword, self::UNMAPPED_KEYWORDS, true)
            || (\in_array($keyword, self::BOUND_KEYWORDS, true) && ! $this->isIntegerSchema($schema));
    }

    private function isIntegerSchema(\stdClass $schema): bool
    {
        $type = $schema->type ?? null;

        return $type === 'integer' || (\is_array($type) && \in_array('integer', $type, true));
    }
}
