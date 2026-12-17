<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\Exception\ValidationException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Exceptions\SchemaException;
use Opis\JsonSchema\Validator;

/**
 * Validates the result of json_decode() against a JSON Schema.
 *
 * At runtime both methods return the given data, with one change: JSON numbers
 * without a fractional part (`1.0`) become integers, as JSON Schema treats them
 * as integers. The argument itself is not modified. With the bundled
 * PHPStan extension, PHPStan infers a precise return type from the schema, as
 * long as the schema argument is a constant string.
 */
final readonly class SchemaValidator
{
    private const MAX_ERRORS = 100;

    public function __construct(
        private SchemaLoader $loader = new SchemaLoader(),
        private NumberNormalizer $normalizer = new NumberNormalizer(),
    ) {}

    /**
     * Validates data that was decoded with json_decode() (objects as \stdClass).
     *
     * Use an absolute path (e.g. `__DIR__ . '/user.schema.json'`) so that PHPStan and
     * the runtime find the same file. Relative `$ref`s are resolved relative to the schema file.
     *
     * @throws ValidationException    if the data does not match the schema
     * @throws InvalidSchemaException if the schema cannot be used
     */
    public function validateFile(mixed $data, string $schemaPath): mixed
    {
        $this->loader->loadFile($schemaPath);

        $realPath = (string) \realpath($schemaPath);
        $validator = $this->createValidator();
        $validator->resolver()?->registerPrefix('file:///', '/');

        return $this->validate($validator, $data, 'file://' . $realPath);
    }

    /**
     * Validates data that was decoded with json_decode() (objects as \stdClass).
     *
     * @throws ValidationException    if the data does not match the schema
     * @throws InvalidSchemaException if the schema cannot be used
     */
    public function validateJson(mixed $data, string $schemaJson): mixed
    {
        $schema = $this->loader->loadJson($schemaJson);

        if (! \is_object($schema) && ! \is_bool($schema)) {
            throw new InvalidSchemaException('The schema must be a JSON object or a boolean.');
        }

        return $this->validate($this->createValidator(), $data, $schema);
    }

    private function createValidator(): Validator
    {
        $validator = new Validator();
        $validator->setMaxErrors(self::MAX_ERRORS);

        return $validator;
    }

    private function validate(Validator $validator, mixed $data, object|bool|string $schema): mixed
    {
        $data = $this->normalizer->normalize($data);

        try {
            $result = $validator->validate($data, $schema);
        } catch (SchemaException|\RuntimeException $exception) {
            throw new InvalidSchemaException($exception->getMessage(), 0, $exception);
        }

        $error = $result->error();

        if ($error instanceof \Opis\JsonSchema\Errors\ValidationError) {
            /** @var array<string, list<string>> $errors */
            $errors = (new ErrorFormatter())->formatKeyed($error);

            throw new ValidationException($errors);
        }

        return $data;
    }
}
