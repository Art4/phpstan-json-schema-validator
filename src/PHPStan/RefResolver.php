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

    /**
     * Resolves the reference. One that cannot be resolved, or leads back to a target that is being mapped,
     * becomes the schema `true` (accepts anything) and is noted as not reflected in the type.
     */
    public function resolve(mixed $ref, MappingContext $context): ResolvedRef
    {
        $resolved = \is_string($ref) ? $this->tryResolve($ref, $context) : null;

        if ($resolved instanceof ResolvedRef) {
            return $resolved;
        }

        $context->unmapped->add('$ref ' . (\is_string($ref) ? $ref : \get_debug_type($ref)));

        return new ResolvedRef(true, $context, '');
    }

    private function tryResolve(string $ref, MappingContext $context): ?ResolvedRef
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

        // A reference that leads back to a target that is being mapped would never end.
        if (\in_array($key, $context->visiting, true)) {
            return null;
        }

        return new ResolvedRef($target, new MappingContext($document->root, $document->directory, $document->documentId, $context->loadedFiles, $context->unmapped, [...$context->visiting, $key]), $key);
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

        return new MappingContext($schema, \dirname($realPath), $realPath, $context->loadedFiles, $context->unmapped, $context->visiting);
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
