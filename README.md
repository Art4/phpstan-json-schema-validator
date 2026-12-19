# phpstan-json-schema-validator

[![CI](https://github.com/Art4/phpstan-json-schema-validator/actions/workflows/ci.yml/badge.svg)](https://github.com/Art4/phpstan-json-schema-validator/actions/workflows/ci.yml)
[![Coverage](https://img.shields.io/badge/coverage-100%25-brightgreen)](.coverage-floor)
[![Latest version](https://img.shields.io/packagist/v/art4/phpstan-json-schema-validator)](https://packagist.org/packages/art4/phpstan-json-schema-validator)
[![PHP version](https://img.shields.io/packagist/dependency-v/art4/phpstan-json-schema-validator/php)](https://packagist.org/packages/art4/phpstan-json-schema-validator)
[![Downloads](https://img.shields.io/packagist/dt/art4/phpstan-json-schema-validator)](https://packagist.org/packages/art4/phpstan-json-schema-validator)
[![License](https://img.shields.io/packagist/l/art4/phpstan-json-schema-validator)](LICENSE)

Typed access to the parts of a JSON document you need: validate the result of `json_decode()` against a JSON Schema, and PHPStan (level 10) knows the type.

```php
use Art4\PhpstanJsonSchemaValidator\SchemaValidator;

$user = (new SchemaValidator())->validateJson(json_decode($json), <<<'JSON'
    {
        "type": "object",
        "properties": {
            "name": {"type": "string", "minLength": 1},
            "age": {"type": "integer"},
            "role": {"enum": ["admin", "user"]},
            "tags": {"type": "array", "items": {"type": "string"}}
        },
        "required": ["name", "role", "tags"]
    }
    JSON);

// PHPStan knows: object{name: non-empty-string, age?: int, role: 'admin'|'user', tags: list<string>}
echo strtoupper($user->name);   // ok
echo $user->doesNotExist;       // PHPStan error: undefined property
```

The schema is the single source of truth: the runtime validates against it, and PHPStan derives the type from the very same schema. It can live inline (as above) or in a file, see [Schema in a file](#schema-in-a-file).

> **Status: early (0.x).** The API and the supported keywords are small on purpose and may change before 1.0, see [PLAN.md](PLAN.md).

## When to use it

**If you can map the JSON onto DTOs or value objects, do that.** A mapping library such as [Valinor](https://github.com/CuyZ/Valinor) gives you objects and static types, and this package is not needed. It is not a competitor to such libraries and does not try to rebuild them (hydration is a [non-goal](#non-goals)).

Use this package when you **cannot or do not want DTOs or a hydrator** and still want PHPStan to know what is in the JSON, or when you **already have a JSON Schema**.

The schema describes **what you need**, not everything the JSON may contain. JSON Schema is open by default: properties that the schema does not mention are allowed, they are simply not part of the type. Describe the few fields you read, and PHPStan knows exactly those.

Two cases are the core:

* **Big payloads, few fields.** Webhooks and third-party APIs (payments, Git hosting, shops) send far more than you use. Describe the fields you read, even deep inside the structure.
* **A schema already exists.** Config and manifest files (SchemaStore), OpenAPI 3.1 components, or contracts shared with a frontend or another service: one document gives the runtime check and the PHP type, with no second model to keep in sync.

```php
// Only what you read: the rest of the (large) event is ignored.
$event = (new SchemaValidator())->validateJson(json_decode($json), <<<'JSON'
    {
        "type": "object",
        "properties": {
            "type": {"const": "invoice.paid"},
            "data": {"type": "object", "properties": {"object": {"type": "object", "properties": {
                "id": {"type": "string"},
                "amount_paid": {"type": "integer", "minimum": 0}
            }, "required": ["id", "amount_paid"]}}, "required": ["object"]}
        },
        "required": ["type", "data"]
    }
    JSON);

// PHPStan: object{type: 'invoice.paid', data: object{object: object{id: string, amount_paid: int<0, max>}}}
echo $event->data->object->id;
```

Also useful for:

* typing legacy code that works with `stdClass` and arrays, without rewriting it to objects,
* fixtures and mock responses in tests that must match the real format,
* stored JSON (database columns, queue messages, cache entries) whose format changes between versions.

If you only need runtime validation without static types, any JSON Schema validator will do; this package adds the PHPStan type on top of the same schema. Where the data is described in PHP types and no schema exists, a mapping library is the simpler choice.

## Installation

```
composer require art4/phpstan-json-schema-validator
```

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) the PHPStan extension is registered automatically. Otherwise add it to your `phpstan.neon`:

```neon
includes:
    - vendor/art4/phpstan-json-schema-validator/extension.neon
```

## Usage

A complete example with an inline schema (a nowdoc keeps it readable). The schema has to be a constant string:

```php
use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\Exception\ValidationException;
use Art4\PhpstanJsonSchemaValidator\SchemaValidator;

function greet(string $json): string
{
    try {
        $user = (new SchemaValidator())->validateJson(
            json_decode($json),                 // mixed
            <<<'JSON'
                {
                    "type": "object",
                    "properties": {
                        "name": {"type": "string", "minLength": 1},
                        "age": {"type": "integer"},
                        "role": {"enum": ["admin", "user"]},
                        "tags": {"type": "array", "items": {"type": "string"}}
                    },
                    "required": ["name", "role", "tags"]
                }
                JSON,
        );
    } catch (ValidationException $e) {
        // The data does not match the schema: errors by JSON pointer.
        // e.g. ['/name' => ['Minimum string length is 1, found 0'], '/role' => ['The data should match one item from enum']]
        return 'Invalid user: ' . implode('; ', array_merge(...array_values($e->getErrors())));
    } catch (InvalidSchemaException $e) {
        // The schema itself is missing, broken or cannot be resolved: a programming error.
        throw $e;
    }

    // From here on PHPStan (level 10) knows the exact type of $user:
    //   object{name: non-empty-string, age?: int, role: 'admin'|'user', tags: list<string>}

    $greeting = 'Hello ' . strtoupper($user->name)        // string
        . ' (' . $user->role . ', ' . count($user->tags) . ' tags)';

    if (isset($user->age)) {                              // optional property
        $greeting .= ', ' . ($user->age + 1) . ' next year';   // int
    }

    return $greeting;
}

echo greet('{"name": "ada", "role": "admin", "tags": ["math"], "age": 36}');
// Hello ADA (admin, 1 tags), 37 next year

echo greet('{"name": "", "role": "root", "tags": "x"}');
// Invalid user: Minimum string length is 1, found 0; ...
```

Without the validator PHPStan cannot know anything about the data, and rejects every access:

```php
$data = json_decode($json);
echo $data->name;               // PHPStan: Cannot access property $name on mixed.
```

With the validator, typos and wrong assumptions are found at analysis time:

```php
echo $user->nmae;               // PHPStan: Access to an undefined property object{name: non-empty-string, ...}::$nmae.
echo $user->age + 1;            // PHPStan: Access to an undefined property ...::$age (it is optional, guard it with isset())
$n = count($user->name);        // PHPStan: Parameter #1 $value of function count expects array|Countable, string given.
```

### Schema in a file

Larger schemas, or schemas shared with other tools, belong in a file. Use `validateFile()` with an absolute path (`__DIR__ . '/…'`, or a string literal that is absolute); paths are never resolved relative to the calling file; relative `$ref`s to other files are resolved:

```php
$user = (new SchemaValidator())->validateFile(
    json_decode($json),
    __DIR__ . '/user.schema.json',
);

// PHPStan: the same type as above, derived from user.schema.json
```

PHPStan's result cache tracks the file: change the schema and the code that uses it is analysed again.

### What PHPStan sees

Put `\PHPStan\dumpType($user);` after the call (or run PHPStan with `--level 10`) to inspect the inferred type. If you see `mixed`, the schema argument is not a constant string, the schema file does not exist, or the schema is broken: the runtime then throws `InvalidSchemaException`, PHPStan just does not narrow the type.

## How it works

* `SchemaValidator::validateFile()` / `validateJson()` validate the data with [opis/json-schema](https://github.com/opis/json-schema) (draft 2020-12 by default) and return the data (type `mixed` at runtime). The only change: JSON numbers without a fractional part (`1.0`) become integers, because JSON Schema treats them as integers. The argument itself is not modified. Invalid data throws a `ValidationException` (errors by JSON pointer), an unusable schema an `InvalidSchemaException`.
* A bundled PHPStan extension reads the same schema while analysing and narrows the return type. It is registered automatically with [phpstan/extension-installer](https://github.com/phpstan/extension-installer), otherwise include `extension.neon`.
* The PHPStan result cache is aware of the schema files (including relative `$ref`s): change a schema and PHPStan re-analyses the files that use it.

## Requirements and conventions

* PHP 8.2+. PHPStan 2.3+ is only needed where you analyse your code, it is not a dependency of this package. At runtime `SchemaValidator` works without PHPStan; the extension is only loaded by PHPStan itself.
* Data must come from `json_decode()` **without** `$associative`: JSON objects are `\stdClass`. Data decoded to arrays is rejected at runtime.
* The schema argument must be a **constant string** for PHPStan: a string literal, `__DIR__ . '/x.json'` (PHPStan itself does not treat `__DIR__` as a constant, the extension resolves it), or a constant expression PHPStan can evaluate. Otherwise the return type stays `mixed`. Use absolute paths for `validateFile()`.
* `validateJson()` takes the schema as JSON string (e.g. a nowdoc), `validateFile()` a path. Relative `$ref`s to other files and local `#/…` pointers are supported; remote and absolute references are not.

## Type mapping

| Schema | PHPStan type |
|---|---|
| `string`, `boolean`, `null` | `string`, `bool`, `null` |
| `string` + `minLength` ≥ 1 | `non-empty-string` |
| `integer` | `int` |
| `integer` + `minimum`/`maximum`/`exclusiveMinimum`/`exclusiveMaximum` | `int<min, max>` |
| `number` | `int\|float` |
| `["string", "null"]` | `string\|null` |
| `enum`, `const` (scalars) | union of literals |
| `array` + `items` | `list<T>` |
| `array` + `minItems` ≥ 1 | `non-empty-list<T>` |
| `array` + `prefixItems` + `items: false` | `array{string, int}` (positions beyond `minItems` are optional) |
| `array` + `prefixItems` + `items: {…}` | `list<A\|B\|…>` |
| `object` + `properties` + `required` | `object{a: T, b?: U}` |
| `anyOf`, `oneOf` | union |
| `allOf` | intersection; object shapes are merged (`object{a: string, b: int}`) |
| `$ref` | resolved; recursion is cut off at the second visit (`mixed`) |
| anything else (`format`, `pattern`, `if/then/else`, `not`, `patternProperties`, …) | **widened**, in the worst case to `mixed` |

The type is never narrower than what the schema guarantees (several keywords of one schema are intersected).

### Strict mode

By default, whatever cannot be expressed as a PHPStan type is widened silently. To be told where the type is less precise than the schema, enable the strict mode in your `phpstan.neon`:

```neon
parameters:
    jsonSchemaValidator:
        strict: true
```

PHPStan then reports, at every `validateFile()`/`validateJson()` call, each schema keyword that is not reflected in the type (`format`, `pattern`, `not`, `if`/`then`/`else`, `maxLength`, numeric bounds on a non-`integer`, references that cannot be resolved, …):

```
The schema uses "format", which is not reflected in the PHPStan type. The type is wider than the schema.
```

### Known gaps

* JSON integers outside of the PHP integer range (beyond ±9.2e18) are decoded by `json_decode()` as floats. A schema may call them `integer`, but the type is `int` regardless. Bound such values in your schema (`minimum`/`maximum`) or avoid them.
* PHPStan stops Xdebug's code coverage while it analyses; the extension is therefore covered by unit tests, and `tests/PHPStan` additionally lets PHPStan analyse real code (`assertType()`).

## Non-goals

* **Hydration.** Mapping the result of `json_decode()` onto objects or DTOs (`validate($data, MyUser::class)`) is not a goal of this package. The result stays plain data (`stdClass` and arrays) described by a PHPStan type. Dedicated mapping libraries already solve this well; validate with this package first and map afterwards if you need objects.
* **Code generation** of classes or type aliases from a schema.
* **Paths relative to the calling file.** `validateFile()` always takes the absolute path you pass.
* **Remote `$ref`s.** Schemas are never fetched over the network.
* **Full JSON Schema coverage in the type.** Keywords that PHPStan types cannot express are widened (see [strict mode](#strict-mode)), never guessed.

## Development

PHP runs only in Docker, never on the host. See [CLAUDE.md](CLAUDE.md).

```
make qa     # phpunit, phpstan level 10, phpmd, rector, php-cs-fixer, 100% coverage gate
            # (GitHub Actions runs the same checks on PHP 8.2 to 8.6)
make shell  # shell in the dev container
```

## License

Copyright (C) 2026 Artur Weigandt

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version. See [LICENSE](LICENSE).
