<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\SchemaLoader;

/**
 * Resolves `$ref`s: JSON pointers into the current document (`#/$defs/a`) and
 * relative file paths (`other.json`, `../other.json#/$defs/a`).
 *
 * Everything else (remote URLs, absolute paths, anchors, files next to an
 * inline schema) cannot be resolved; the caller then falls back to `mixed`.
 *
 * @internal
 */
final readonly class RefResolver
{
    public function __construct(private SchemaLoader $loader) {}

    public function resolve(string $ref, MappingContext $context): ?ResolvedRef
    {
        [$file, $fragment] = \explode('#', $ref, 2) + [1 => ''];

        $document = $file === '' ? $context : $this->loadDocument($file, $context);

        if (! $document instanceof MappingContext) {
            return null;
        }

        $target = $this->followPointer($document->root, $fragment);

        if ($target === null) {
            return null;
        }

        $key = $document->documentId . '#' . $fragment;

        return new ResolvedRef($target, new MappingContext($document->root, $document->directory, $document->documentId, $context->loadedFiles, [...$context->visiting, $key]), $key);
    }

    private function loadDocument(string $file, MappingContext $context): ?MappingContext
    {
        if ($context->directory === null || \preg_match('~^([a-z][a-z0-9+.-]*:|/)~i', $file) === 1) {
            return null;
        }

        $path = $context->directory . '/' . $file;
        $context->loadedFiles->add($path);

        try {
            $schema = $this->loader->loadFile($path);
        } catch (InvalidSchemaException) {
            return null;
        }

        $realPath = (string) \realpath($path);

        return new MappingContext($schema, \dirname($realPath), $realPath, $context->loadedFiles, $context->visiting);
    }

    private function followPointer(mixed $node, string $fragment): mixed
    {
        if ($fragment === '') {
            return $node;
        }

        if ($fragment[0] !== '/') {
            return null;
        }

        foreach (\explode('/', \substr($fragment, 1)) as $segment) {
            $node = $this->step($node, \str_replace(['~1', '~0'], ['/', '~'], \rawurldecode($segment)));
        }

        return $node;
    }

    private function step(mixed $node, string $key): mixed
    {
        if ($node instanceof \stdClass) {
            return $node->{$key} ?? null;
        }

        if (\is_array($node) && \ctype_digit($key)) {
            return $node[(int) $key] ?? null;
        }

        return null;
    }
}
