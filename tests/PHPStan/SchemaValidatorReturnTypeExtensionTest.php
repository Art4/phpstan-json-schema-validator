<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\PHPStan;

use PHPStan\Testing\TypeInferenceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * End-to-end test: lets PHPStan itself analyse tests/PHPStan/data and checks the assertType() calls.
 *
 * PHPStan stops Xdebug's code coverage while it analyses, so this test cannot
 * contribute to the coverage; the extension is covered by its unit test.
 */
#[CoversNothing]
final class SchemaValidatorReturnTypeExtensionTest extends TypeInferenceTestCase
{
    /**
     * @return iterable<string, mixed[]>
     */
    public static function provideTypeAssertions(): iterable
    {
        yield from self::gatherAssertTypes(__DIR__ . '/data/validate.php');
    }

    #[DataProvider('provideTypeAssertions')]
    public function testTypeAssertions(string $assertType, string $file, mixed ...$args): void
    {
        $this->assertFileAsserts($assertType, $file, ...$args);
    }

    /**
     * @return list<string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../../extension.neon'];
    }
}
