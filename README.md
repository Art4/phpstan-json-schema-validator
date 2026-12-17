# phpstan-json-schema-validator

Validate the result of `json_decode()` against a JSON Schema — and let PHPStan (level 10) know what is inside.

```php
use Art4\PhpstanJsonSchemaValidator\SchemaValidator;

$user = (new SchemaValidator())->validateFile(
    json_decode($json),
    __DIR__ . '/user.schema.json',
);

// PHPStan knows: object{name: string, age?: int, role: 'admin'|'user', tags: list<string>}
echo strtoupper($user->name);   // ok
echo $user->doesNotExist;       // PHPStan error: undefined property
```

`user.schema.json` is the single source of truth: the runtime validates against it, and PHPStan derives the type from the very same file.

> **Status: proof of concept.** The API and the supported keywords are small on purpose, see [PLAN.md](PLAN.md).

## Installation

```
composer require art4/phpstan-json-schema-validator
```

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) the PHPStan extension is registered automatically. Otherwise add it to your `phpstan.neon`:

```neon
includes:
    - vendor/art4/phpstan-json-schema-validator/extension.neon
```

## How it works

* `SchemaValidator::validateFile()` / `validateJson()` validate the data with [opis/json-schema](https://github.com/opis/json-schema) (draft 2020-12 by default) and return the data **unchanged** (type `mixed` at runtime). Invalid data throws a `ValidationException` (errors by JSON pointer), an unusable schema an `InvalidSchemaException`.
* A bundled PHPStan extension reads the same schema while analysing and narrows the return type. It is registered automatically with [phpstan/extension-installer](https://github.com/phpstan/extension-installer), otherwise include `extension.neon`.
* The PHPStan result cache is aware of the schema files (including relative `$ref`s): change a schema and PHPStan re-analyses the files that use it.

## Requirements and conventions

* PHP 8.2+, PHPStan 2.x.
* Data must come from `json_decode()` **without** `$associative`: JSON objects are `\stdClass`. Data decoded to arrays is rejected at runtime.
* The schema argument must be a **constant string** for PHPStan: a string literal, `__DIR__ . '/x.json'` (PHPStan itself does not treat `__DIR__` as a constant, the extension resolves it), or a constant expression PHPStan can evaluate. Otherwise the return type stays `mixed`. Use absolute paths for `validateFile()`.
* `validateJson()` takes the schema as JSON string (e.g. a nowdoc), `validateFile()` a path. Relative `$ref`s to other files and local `#/…` pointers are supported; remote and absolute references are not.

## Type mapping

| Schema | PHPStan type |
|---|---|
| `string`, `boolean`, `null` | `string`, `bool`, `null` |
| `integer`, `number` | `int`, `int\|float` |
| `["string", "null"]` | `string\|null` |
| `enum`, `const` (scalars) | union of literals |
| `array` + `items` | `list<T>` |
| `object` + `properties` + `required` | `object{a: T, b?: U}` |
| `anyOf`, `oneOf` | union |
| `$ref` | resolved; recursion is cut off at the second visit (`mixed`) |
| anything else (`format`, `pattern`, `allOf`, `if/then/else`, `not`, `prefixItems`, …) | **widened**, in the worst case to `mixed` |

The type is never narrower than what the schema guarantees (several keywords of one schema are intersected).

### Known gaps

* JSON Schema treats `1.0` as an `integer`, but `json_decode('1.0')` returns a float. The type for `integer` is `int` regardless (a test documents it). Planned: normalize after validation.
* PHPStan stops Xdebug's code coverage while it analyses; the extension is therefore covered by unit tests, and `tests/PHPStan` additionally lets PHPStan analyse real code (`assertType()`).

## Development

PHP runs only in Docker, never on the host. See [CLAUDE.md](CLAUDE.md).

```
make qa     # phpunit, phpstan level 10, phpmd, rector, php-cs-fixer, 100% coverage gate
make shell  # shell in the dev container
```

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
