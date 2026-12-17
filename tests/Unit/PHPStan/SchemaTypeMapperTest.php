<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\Unit\PHPStan;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\NumberNormalizer;
use Art4\PhpstanJsonSchemaValidator\PHPStan\LoadedFiles;
use Art4\PhpstanJsonSchemaValidator\PHPStan\MappingContext;
use Art4\PhpstanJsonSchemaValidator\PHPStan\RefResolver;
use Art4\PhpstanJsonSchemaValidator\PHPStan\ResolvedRef;
use Art4\PhpstanJsonSchemaValidator\PHPStan\SchemaTypeMapper;
use Art4\PhpstanJsonSchemaValidator\PHPStan\ShapeFactory;
use Art4\PhpstanJsonSchemaValidator\PHPStan\TypeFactory;
use Art4\PhpstanJsonSchemaValidator\SchemaLoader;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\VerbosityLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(SchemaTypeMapper::class)]
#[UsesClass(NumberNormalizer::class)]
#[CoversClass(LoadedFiles::class)]
#[CoversClass(MappingContext::class)]
#[CoversClass(RefResolver::class)]
#[CoversClass(ResolvedRef::class)]
#[CoversClass(ShapeFactory::class)]
#[CoversClass(TypeFactory::class)]
#[UsesClass(SchemaLoader::class)]
#[UsesClass(InvalidSchemaException::class)]
final class SchemaTypeMapperTest extends PHPStanTestCase
{
    private const SCHEMAS = __DIR__ . '/../../fixtures/schemas';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideSchemas(): iterable
    {
        // primitives
        yield 'string' => ['{"type": "string"}', 'string'];
        yield 'integer' => ['{"type": "integer"}', 'int'];
        yield 'number' => ['{"type": "number"}', 'float|int'];
        yield 'boolean' => ['{"type": "boolean"}', 'bool'];
        yield 'null' => ['{"type": "null"}', 'null'];
        yield 'type list' => ['{"type": ["string", "null"]}', 'string|null'];
        yield 'unknown type' => ['{"type": "nonsense"}', 'mixed'];
        yield 'type list with unknown entry' => ['{"type": ["string", 1]}', 'mixed'];
        yield 'empty type list' => ['{"type": []}', 'mixed'];
        yield 'type of wrong kind' => ['{"type": 1}', 'mixed'];

        // schemas without a usable type
        yield 'empty schema' => ['{}', 'mixed'];
        yield 'true schema' => ['true', 'mixed'];
        yield 'false schema' => ['false', 'mixed'];
        yield 'unmapped keywords are ignored' => ['{"type": "string", "format": "email", "pattern": "^a"}', 'string'];
        yield 'properties without type' => ['{"properties": {"a": {"type": "string"}}}', 'mixed'];

        // enum and const
        yield 'enum' => ['{"enum": ["a", "b", 1, null, true, 1.5]}', "1|1.5|'a'|'b'|true|null"];
        yield 'enum with non-scalar' => ['{"enum": ["a", [1]]}', 'mixed'];
        yield 'empty enum' => ['{"enum": []}', 'mixed'];
        yield 'enum of wrong kind' => ['{"enum": "a"}', 'mixed'];
        yield 'const string' => ['{"const": "a"}', "'a'"];
        yield 'const int' => ['{"const": 5}', '5'];
        yield 'const float without a fraction is an integer' => ['{"const": 2.0}', '2'];
        yield 'const float with a fraction' => ['{"const": 2.5}', '2.5'];
        yield 'enum with floats without a fraction' => ['{"enum": [1.0, 2.5, 3]}', '1|2.5|3'];
        yield 'const object' => ['{"const": {"a": 1}}', 'mixed'];
        yield 'type and enum' => ['{"type": "string", "enum": ["a", "b"]}', "'a'|'b'"];

    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideStructureSchemas(): iterable
    {
        // arrays
        yield 'array' => ['{"type": "array"}', 'list'];
        yield 'array of strings' => ['{"type": "array", "items": {"type": "string"}}', 'list<string>'];
        yield 'array of arrays' => ['{"type": "array", "items": {"type": "array", "items": {"type": "integer"}}}', 'list<list<int>>'];
        yield 'array with prefixItems' => ['{"type": "array", "prefixItems": [{"type": "string"}], "items": {"type": "integer"}}', 'list'];
        yield 'array with tuple items' => ['{"type": "array", "items": [{"type": "string"}]}', 'list'];

        // objects
        yield 'object' => ['{"type": "object"}', 'stdClass'];
        yield 'object with required and optional properties' => [
            '{"type": "object", "properties": {"name": {"type": "string"}, "age": {"type": "integer"}}, "required": ["name"]}',
            'object{name: string, age?: int}',
        ];
        yield 'object with required property without schema' => [
            '{"type": "object", "properties": {"a": {"type": "string"}}, "required": ["a", "b", 1]}',
            'object{a: string, b: mixed}',
        ];
        yield 'object with only required' => ['{"type": "object", "required": ["a"]}', 'object{a: mixed}'];
        yield 'nested object' => [
            '{"type": "object", "properties": {"tags": {"type": "array", "items": {"type": "string"}}, "owner": {"type": "object", "properties": {"id": {"type": "integer"}}, "required": ["id"]}}, "required": ["tags", "owner"]}',
            'object{tags: list<string>, owner: object{id: int}}',
        ];
        yield 'object with property that is not an identifier' => [
            '{"type": "object", "properties": {"foo-bar": {"type": "string"}}, "required": ["foo-bar"]}',
            'object{foo-bar: string}',
        ];
        yield 'object with numeric property name' => [
            '{"type": "object", "properties": {"0": {"type": "string"}}, "required": ["0"]}',
            'stdClass',
        ];
        yield 'object with nullable property' => [
            '{"type": "object", "properties": {"a": {"type": ["string", "null"]}}, "required": ["a"]}',
            'object{a: string|null}',
        ];

        // alternatives
        yield 'anyOf' => ['{"anyOf": [{"type": "string"}, {"type": "integer"}]}', 'int|string'];
        yield 'oneOf' => ['{"oneOf": [{"type": "string"}, {"type": "null"}]}', 'string|null'];
        yield 'oneOf with an unmapped branch' => ['{"oneOf": [{"type": "string"}, {}]}', 'mixed'];
        yield 'empty anyOf' => ['{"anyOf": []}', 'mixed'];
        yield 'anyOf of wrong kind' => ['{"anyOf": "x"}', 'mixed'];
        yield 'type and anyOf are intersected' => ['{"type": ["string", "integer"], "anyOf": [{"type": "string"}, {"type": "boolean"}]}', 'string'];

    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRefSchemas(): iterable
    {
        // local refs
        yield 'local ref' => ['{"$defs": {"s": {"type": "string"}}, "$ref": "#/$defs/s"}', 'string'];
        yield 'local ref in property' => [
            '{"$defs": {"s": {"type": "string"}}, "type": "object", "properties": {"a": {"$ref": "#/$defs/s"}}, "required": ["a"]}',
            'object{a: string}',
        ];
        yield 'ref to root' => ['{"type": "string", "properties": {"a": {"$ref": "#"}}}', 'string'];
        yield 'ref with escaped pointer' => ['{"$defs": {"a/b~c": {"type": "integer"}}, "$ref": "#/$defs/a~1b~0c"}', 'int'];
        yield 'ref with percent encoded pointer' => ['{"$defs": {"a b": {"type": "integer"}}, "$ref": "#/$defs/a%20b"}', 'int'];
        yield 'ref into a list' => ['{"anyOf": [{"type": "string"}, {"$ref": "#/anyOf/0"}]}', 'string'];
        yield 'recursive ref is cut off' => [
            '{"$defs": {"node": {"type": "object", "properties": {"next": {"$ref": "#/$defs/node"}}, "required": ["next"]}}, "$ref": "#/$defs/node"}',
            'object{next: mixed}',
        ];

        // refs that cannot be resolved
        yield 'ref that is not a string' => ['{"$ref": 1}', 'mixed'];
        yield 'missing pointer target' => ['{"$ref": "#/$defs/missing"}', 'mixed'];
        yield 'pointer into a scalar' => ['{"type": "string", "$ref": "#/type/x"}', 'string'];
        yield 'pointer into a list with a non-numeric index' => ['{"anyOf": [{"type": "string"}], "$ref": "#/anyOf/x"}', 'string'];
        yield 'anchor ref' => ['{"$ref": "#foo"}', 'mixed'];
        yield 'remote ref' => ['{"$ref": "https://example.com/schema.json"}', 'mixed'];
        yield 'absolute path ref' => ['{"$ref": "/etc/schema.json"}', 'mixed'];
        yield 'file ref in inline schema' => ['{"$ref": "other.json"}', 'mixed'];
    }

    #[DataProvider('provideSchemas')]
    #[DataProvider('provideStructureSchemas')]
    #[DataProvider('provideRefSchemas')]
    public function testMapJson(string $schema, string $expected): void
    {
        $type = (new SchemaTypeMapper())->mapJson($schema);

        $this->assertSame($expected, $type->describe(VerbosityLevel::precise()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideSchemaFiles(): iterable
    {
        yield 'plain file' => ['person.json', 'object{name: string, age?: int}'];
        yield 'relative file refs' => ['refs/main.json', 'object{name: string, age?: int}'];
        yield 'recursive file' => ['refs/recursive.json', 'object{value: string, children?: list<object{value: string, children?: list}>}'];
        yield 'ref to a missing file' => ['unresolved-ref.json', 'mixed'];
    }

    #[DataProvider('provideSchemaFiles')]
    public function testMapFile(string $file, string $expected): void
    {
        $type = (new SchemaTypeMapper())->mapFile(self::SCHEMAS . '/' . $file);

        $this->assertSame($expected, $type->describe(VerbosityLevel::precise()));
    }

    public function testMapFileThrowsForMissingFile(): void
    {
        $this->expectException(InvalidSchemaException::class);

        (new SchemaTypeMapper())->mapFile(self::SCHEMAS . '/does-not-exist.json');
    }

    public function testMapJsonThrowsForBrokenJson(): void
    {
        $this->expectException(InvalidSchemaException::class);

        (new SchemaTypeMapper())->mapJson('{');
    }
}
