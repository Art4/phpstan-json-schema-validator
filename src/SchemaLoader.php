<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;

/**
 * Reads a JSON Schema from a file or a string.
 *
 * JSON objects are decoded to \stdClass, like json_decode() does by default.
 */
final class SchemaLoader
{
    /**
     * @throws InvalidSchemaException
     */
    public function loadFile(string $path): mixed
    {
        $json = \is_file($path) && \is_readable($path) ? \file_get_contents($path) : false;

        if ($json === false) {
            throw new InvalidSchemaException(\sprintf('The schema file "%s" cannot be read.', $path));
        }

        return $this->loadJson($json);
    }

    /**
     * @throws InvalidSchemaException
     */
    public function loadJson(string $json): mixed
    {
        try {
            return \json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $jsonException) {
            throw new InvalidSchemaException('The schema is not valid JSON: ' . $jsonException->getMessage(), 0, $jsonException);
        }
    }
}
