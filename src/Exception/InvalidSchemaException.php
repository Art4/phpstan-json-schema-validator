<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Exception;

/**
 * The schema is missing, not valid JSON, not a valid JSON Schema or cannot be resolved.
 */
final class InvalidSchemaException extends \RuntimeException {}
