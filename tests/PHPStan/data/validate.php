<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\PHPStan\Data;

use Art4\PhpstanJsonSchemaValidator\SchemaValidator;

use function PHPStan\Testing\assertType;

/**
 * @param non-empty-string $dynamicPath
 */
function check(mixed $data, string $dynamicPath): void
{
    $validator = new SchemaValidator();
    // schema from a file
    assertType('object{name: string, age?: int}', $validator->validateFile($data, __DIR__ . '/../../fixtures/schemas/person.json'));
    assertType('object{name: string, age?: int}', $validator->validateFile($data, __DIR__ . '/../../fixtures/schemas/refs/main.json'));
    assertType('object{name: string, age?: int}', $validator->validateFile(schemaPath: __DIR__ . '/../../fixtures/schemas/person.json', data: $data));

    // schema as JSON string
    assertType('list<string>', $validator->validateJson($data, '{"type": "array", "items": {"type": "string"}}'));
    assertType('int|string', $validator->validateJson($data, '{"anyOf": [{"type": "string"}, {"type": "integer"}]}'));
    assertType('object{id: int, tags: list<string>}', $validator->validateJson(
        $data,
        <<<'JSON'
            {
                "type": "object",
                "properties": {
                    "id": {"type": "integer"},
                    "tags": {"type": "array", "items": {"type": "string"}}
                },
                "required": ["id", "tags"]
            }
            JSON,
    ));

    // the schema is not narrowable
    assertType('mixed', $validator->validateFile($data, $dynamicPath));
    assertType('mixed', $validator->validateFile($data, __DIR__ . $dynamicPath));
    assertType('mixed', $validator->validateFile($data, __DIR__ . '/../../fixtures/schemas/does-not-exist.json'));
    assertType('mixed', $validator->validateFile($data, __DIR__ . '/../../fixtures/schemas/broken.json'));
    assertType('mixed', $validator->validateJson($data, '{'));
    assertType('mixed', $validator->validateJson($data, '{"type": "nonsense"}'));
    assertType('mixed', $validator->validateJson($data, '{}'));
    assertType('mixed', $validator->validateJson(schemaJson: '{}', data: $data));
    assertType('mixed', $validator->validateJson($data, schemaJson: '{}'));
}

/**
 * @param '{"type": "string"}'|'{"type": "integer"}' $schema
 */
function checkUnion(mixed $data, string $schema): void
{
    assertType('int|string', (new SchemaValidator())->validateJson($data, $schema));
}
