<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\Unit;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\SchemaLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaLoader::class)]
final class SchemaLoaderTest extends TestCase
{
    public function testLoadFileDecodesObjectsToStdClass(): void
    {
        $schema = (new SchemaLoader())->loadFile(__DIR__ . '/../fixtures/schemas/shared/age.json');

        $this->assertEquals((object) ['type' => 'integer'], $schema);
    }

    public function testLoadFileThrowsForMissingFile(): void
    {
        try {
            (new SchemaLoader())->loadFile(__DIR__ . '/does-not-exist.json');
            $this->fail('An InvalidSchemaException was expected.');
        } catch (\RuntimeException $runtimeException) {
            $this->assertInstanceOf(InvalidSchemaException::class, $runtimeException);
            $this->assertStringContainsString('does-not-exist.json" cannot be read', $runtimeException->getMessage());
        }
    }

    public function testLoadFileThrowsForDirectory(): void
    {
        $this->expectException(InvalidSchemaException::class);

        (new SchemaLoader())->loadFile(__DIR__);
    }

    public function testLoadFileThrowsForInvalidJson(): void
    {
        try {
            (new SchemaLoader())->loadFile(__DIR__ . '/../fixtures/schemas/broken.json');
            $this->fail('An InvalidSchemaException was expected.');
        } catch (\RuntimeException $runtimeException) {
            $this->assertInstanceOf(InvalidSchemaException::class, $runtimeException);
            $this->assertStringContainsString('not valid JSON', $runtimeException->getMessage());
        }
    }

    public function testLoadJsonDecodesObjectsToStdClass(): void
    {
        $schema = (new SchemaLoader())->loadJson('{"type": "string"}');

        $this->assertEquals((object) ['type' => 'string'], $schema);
    }

    public function testLoadJsonThrowsForInvalidJson(): void
    {
        $this->expectException(InvalidSchemaException::class);

        (new SchemaLoader())->loadJson('{');
    }
}
