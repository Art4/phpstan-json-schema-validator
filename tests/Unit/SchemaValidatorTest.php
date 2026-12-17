<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\Unit;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\Exception\ValidationException;
use Art4\PhpstanJsonSchemaValidator\NumberNormalizer;
use Art4\PhpstanJsonSchemaValidator\SchemaLoader;
use Art4\PhpstanJsonSchemaValidator\SchemaValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaValidator::class)]
#[UsesClass(NumberNormalizer::class)]
#[UsesClass(SchemaLoader::class)]
#[UsesClass(InvalidSchemaException::class)]
#[UsesClass(ValidationException::class)]
final class SchemaValidatorTest extends TestCase
{
    private const SCHEMAS = __DIR__ . '/../fixtures/schemas';

    public function testValidateFileReturnsTheData(): void
    {
        $data = \json_decode('{"name": "Ada", "age": 36}');

        $result = (new SchemaValidator())->validateFile($data, self::SCHEMAS . '/person.json');

        $this->assertEquals($data, $result);
    }

    public function testValidateFileThrowsForInvalidData(): void
    {
        $data = \json_decode('{"name": "A", "age": "old"}');

        try {
            (new SchemaValidator())->validateFile($data, self::SCHEMAS . '/person.json');
            $this->fail('A ValidationException was expected.');
        } catch (ValidationException $validationException) {
            $this->assertSame(['/name', '/age'], \array_keys($validationException->getErrors()));
            $this->assertStringContainsString('/name: ', $validationException->getMessage());
            $this->assertStringContainsString('/age: ', $validationException->getMessage());
        }
    }

    public function testValidateFileResolvesRelativeRefs(): void
    {
        $validator = new SchemaValidator();
        $valid = \json_decode('{"name": "Ada", "age": 36}');

        $this->assertEquals($valid, $validator->validateFile($valid, self::SCHEMAS . '/refs/main.json'));

        $this->expectException(ValidationException::class);

        $validator->validateFile(\json_decode('{"name": "Ada", "age": "x"}'), self::SCHEMAS . '/refs/main.json');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnusableSchemaFiles(): iterable
    {
        yield 'missing file' => [self::SCHEMAS . '/does-not-exist.json'];
        yield 'broken json' => [self::SCHEMAS . '/broken.json'];
        yield 'invalid keyword' => [self::SCHEMAS . '/invalid-keyword.json'];
        yield 'unresolved ref' => [self::SCHEMAS . '/unresolved-ref.json'];
    }

    #[DataProvider('provideUnusableSchemaFiles')]
    public function testValidateFileThrowsForUnusableSchemas(string $path): void
    {
        $this->expectException(InvalidSchemaException::class);

        (new SchemaValidator())->validateFile(1, $path);
    }

    public function testValidateJsonReturnsTheData(): void
    {
        $data = \json_decode('["a", "b"]');

        $result = (new SchemaValidator())->validateJson($data, '{"type": "array", "items": {"type": "string"}}');

        $this->assertSame($data, $result);
    }

    public function testValidateJsonAcceptsABooleanSchema(): void
    {
        $this->assertSame(1, (new SchemaValidator())->validateJson(1, 'true'));
    }

    public function testValidateJsonThrowsForInvalidData(): void
    {
        $this->expectException(ValidationException::class);

        (new SchemaValidator())->validateJson(1, '{"type": "string"}');
    }

    public function testValidateJsonResolvesLocalRefs(): void
    {
        $schema = '{"$defs": {"s": {"type": "string"}}, "type": "array", "items": {"$ref": "#/$defs/s"}}';

        $this->expectException(ValidationException::class);

        (new SchemaValidator())->validateJson([1], $schema);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnusableSchemas(): iterable
    {
        yield 'broken json' => ['{'];
        yield 'not an object or boolean' => ['"https://example.com/schema"'];
        yield 'invalid keyword' => ['{"type": "nonsense"}'];
    }

    #[DataProvider('provideUnusableSchemas')]
    public function testValidateJsonThrowsForUnusableSchemas(string $schema): void
    {
        $this->expectException(InvalidSchemaException::class);

        (new SchemaValidator())->validateJson(1, $schema);
    }

    public function testDataFromJsonDecodeWithAssocIsRejected(): void
    {
        $this->expectException(ValidationException::class);

        (new SchemaValidator())->validateJson(\json_decode('{}', true), '{"type": "object"}');
    }

    public function testAnIntegralFloatIsAnIntegerAndComesBackAsInt(): void
    {
        $result = (new SchemaValidator())->validateJson(\json_decode('1.0'), '{"type": "integer"}');

        $this->assertSame(1, $result);
    }

    public function testNumbersAreNormalizedInsideStructuresAndTheArgumentIsNotModified(): void
    {
        $data = \json_decode('{"id": 5.0, "ratio": 0.5, "tags": [1.0]}');

        $result = (new SchemaValidator())->validateJson($data, '{"type": "object"}');

        $this->assertEquals(\json_decode('{"id": 5, "ratio": 0.5, "tags": [1]}'), $result);
        $this->assertIsFloat($data->id);
    }

    public function testAFloatWithAFractionIsNotAnInteger(): void
    {
        $this->expectException(ValidationException::class);

        (new SchemaValidator())->validateJson(\json_decode('1.5'), '{"type": "integer"}');
    }
}
