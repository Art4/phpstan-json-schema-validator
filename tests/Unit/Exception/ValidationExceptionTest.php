<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\Unit\Exception;

use Art4\PhpstanJsonSchemaValidator\Exception\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ValidationException::class)]
final class ValidationExceptionTest extends TestCase
{
    public function testItExposesTheErrorsAndListsThemInTheMessage(): void
    {
        $errors = [
            '/name' => ['Too short', 'Wrong type'],
            '/age' => ['Not an integer'],
        ];

        $exception = new ValidationException($errors);

        $this->assertSame($errors, $exception->getErrors());
        $this->assertSame(
            'The data does not match the JSON schema. /name: Too short, Wrong type; /age: Not an integer',
            $exception->getMessage(),
        );
    }
}
