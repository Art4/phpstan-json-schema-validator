<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Exception;

/**
 * The data does not match the schema.
 */
final class ValidationException extends \RuntimeException
{
    /**
     * @param array<string, list<string>> $errors error messages keyed by the JSON pointer of the invalid data
     */
    public function __construct(private readonly array $errors)
    {
        $lines = [];

        foreach ($errors as $pointer => $messages) {
            $lines[] = $pointer . ': ' . \implode(', ', $messages);
        }

        parent::__construct('The data does not match the JSON schema. ' . \implode('; ', $lines));
    }

    /**
     * @return array<string, list<string>> error messages keyed by the JSON pointer of the invalid data
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
