# Plan: JSON Schema validated `json_decode()` values with PHPStan level 10

## Goal

A PHP library that takes the result of `json_decode(): mixed`, validates it against a JSON Schema and returns something PHPStan (level 10) knows the content of. It is a proof of concept first and stays small.

## Status

**The PoC works and phase 2 is complete** (`make qa` is green, 100% line coverage). Verified in a separate consumer project (Composer path repository, extension-installer, PHPStan level 10): PHPStan knows the type, reports invented properties, plain `json_decode()` without the validator stays `mixed`, and changing a schema invalidates the result cache. Usage and limits: `README.md`.

## Core problem

The JSON Schema only exists at runtime, PHPStan needs the type at analysis time. The schema therefore has to serve both: validate at runtime, provide the type statically.

## Approach

A PHPStan extension (`DynamicMethodReturnTypeExtension`) reads, at analysis time, the same schema that is validated at runtime and computes the return type from it, e.g. `object{name: string, age?: int}`. At runtime the methods return `mixed`. Without the extension installed the type stays `mixed`, which degrades gracefully.

Rejected alternatives: code generation of DTOs (exists already, e.g. swaggest), a PHP DSL with generics (not real JSON Schema), the reverse direction à la Valinor (does not solve the case of a given schema).

## Does it exist already?

After two web searches: no, no extension was found that reads a JSON Schema and derives the type of the validated data from it. The search is no proof that nothing exists.

- [PHPStan discussion #5688](https://github.com/phpstan/phpstan/discussions/5688): exactly this problem. The maintainer recommended a class per endpoint and a generic `Validator<T>`, not a schema-to-type extension.
- [amiut/phpstan-type-utilities](https://packagist.org/packages/amiut/phpstan-type-utilities): experimental, derives array shapes from PHPDoc, but does not turn a schema into the data type.
- [PHPStan issue #11752](https://github.com/phpstan/phpstan/issues/11752): `json-string` type, only a proposal.
- The mechanism is provided by [dynamic return type extensions](https://phpstan.org/developing-extensions/dynamic-return-type-extensions).

## Decisions

| # | Topic | Decision |
|---|---|---|
| Q1 | Data shape | `stdClass` only (`json_decode($json)` without `assoc`), type as object shape. Array mode later or never. |
| Q2 | Schema source | File path or JSON string (e.g. nowdoc). In both cases the argument must be constant for PHPStan, otherwise `mixed`. |
| Q3 | PHPStan | Only `phpstan/phpstan ^2.1`, developed against the current version (2.3.7 at the time). |
| Q4 | Keywords that cannot be mapped | Lenient: silently widen to the coarser type, no PHPStan error. A strict mode comes later. |
| Q5 | Package layout | One Composer package with the extension, internally separated into runtime and `PHPStan/`. `phpstan/phpstan` stays `require-dev`, registered via `extra.phpstan.includes` / extension-installer. |
| Q6 | Validator backend | `opis/json-schema ^2.6`, draft 2020-12 as default. |
| Q8 | `integer` and `1.0` | **Resolved in phase 2.** `NumberNormalizer` turns floats without a fractional part that fit into a PHP integer into `int` *before* validation; the normalized copy is validated and returned (the argument is not modified). `integer` maps to `int`, `enum`/`const` literals are normalized the same way. Remaining gap: JSON integers beyond the PHP integer range arrive as floats. |
| Q9 | API | `final class SchemaValidator` in namespace `Art4\PhpstanJsonSchemaValidator` with two instance methods: `validateFile(mixed $data, string $schemaPath): mixed` and `validateJson(mixed $data, string $schemaJson): mixed`. Two methods so that nothing has to guess whether a string is a path or JSON. |
| Q10 | Errors | `ValidationException` for invalid data (all errors with JSON pointer path and message), `InvalidSchemaException` for a missing or broken schema. On success the data is returned, with integral floats normalized to `int` (see Q8). |
| Q11 | PoC keyword scope | `type` (also as list, e.g. `["string","null"]`), `properties` with `required`, `items`, `enum`, `const`, `anyOf`, `oneOf`, local `$ref`. Everything else is widened. |
| Q12 | `$ref` | Relative file refs (relative to the schema) and local `#/…`. No remote refs. |
| Q13 | Tests | Consistency-oriented tests per keyword plus `assertType()` tests that let PHPStan analyse real code. |
| Q14 | Order | TDD from the inside out: `SchemaTypeMapper`, then `SchemaValidator`, then the extension. One commit per step, `make qa` green before every commit. |
| Q15 | Language | Everything in the repository (docs, comments, commit messages) is in English. |

## Mapping schema to type (PoC)

| Schema | PHPStan type |
|---|---|
| `string` / `boolean` / `null` | `string` / `bool` / `null` |
| `integer` | `int` (see Q8) |
| `number` | `int\|float` |
| `type` as list | union of the single types |
| `enum` / `const` | union of literals |
| `array` + `items` | `list<T>` |
| `object` + `properties` + `required` | `object{a: T, b?: U}` |
| `anyOf` / `oneOf` | union |
| local and relative `$ref` | resolved |
| `allOf` | intersection, object shapes merged |
| `minimum`/`maximum` (+ exclusive) on `integer` | `int<min, max>` |
| `minLength` / `minItems` ≥ 1 | `non-empty-string` / `non-empty-list<T>` |
| `prefixItems` + `items: false` | list shape `array{string, int}` |
| everything else (`format`, `pattern`, `if/then/else`, `not`, …) | widened to the base type |

## Ground rules

1. **Soundness:** the type must never be narrower than what the validation guarantees. When in doubt, widen. The only known exception is Q8 (JSON integers beyond the PHP integer range).
2. **Open objects:** without `additionalProperties: false`, extra keys are allowed. Object shapes are open, which was confirmed against PHPStan 2.3.7.
3. **`default`** is not applied, an optional field stays optional.

## Quality rules

- PHP only runs in Docker (`make …`), never on the host.
- 100% line coverage from the first line of code, permanently (`make coverage-check`).
- `make qa` must be green locally before every commit. GitHub Actions additionally runs the checks on a PHP matrix (8.2 to 8.6, 8.7 as canary).
- Details in `CLAUDE.md`.

## Verified facts (previously open)

1. **Result cache:** PHPStan 2.3 offers `DependencyTracker::trackFileDependency()` (in the `Scope` parameter of dynamic return type extensions). The extension reports every schema file it read, including files pulled in via `$ref` and files that do not exist. Changing a schema invalidates the cache; verified in the consumer project.
2. **Coverage of the extension:** while PHPStan analyses, Xdebug coverage is stopped (`xdebug_code_coverage_started()` is `false`, presumably because of fibers). Type tests via `TypeInferenceTestCase` therefore do **not** count towards the coverage gate. Solution: the extension is additionally unit-tested directly with a stubbed `Scope` (100% coverage); `tests/PHPStan/data` stays as end-to-end proof (`#[CoversNothing]`).
3. **Object shapes:** `object{name: string, age?: int}` with optional properties and keys like `foo-bar` work in PHPStan 2.3.7. Numeric property names (PHP turns them into int keys) are widened to `stdClass`.
4. **`__DIR__`:** PHPStan deliberately does **not** treat `__DIR__` as a constant string (only `literal-string`). `__DIR__ . '/x.json'` would otherwise never be resolvable, so the extension evaluates `__DIR__` and `.` concatenations from the syntax tree itself (`SchemaArgumentResolver`). A variable or constant built from `__DIR__` is still not resolvable (return type `mixed`).
5. **Mount point trap:** in Docker nothing may be mounted at `/lib` (symlink to `/usr/lib` in the image).

## Implementation

| File | Purpose |
|---|---|
| `src/SchemaValidator.php` | runtime API (`validateFile`, `validateJson`), Opis backend |
| `src/SchemaLoader.php` | read a schema from a file or a string (`stdClass`) |
| `src/NumberNormalizer.php` | integral floats to `int` (Q8), used by the validator and for literals in the mapper |
| `src/Exception/` | `ValidationException`, `InvalidSchemaException` |
| `src/PHPStan/SchemaTypeMapper.php` | schema to PHPStan type (core) |
| `src/PHPStan/RefResolver.php`, `MappingContext.php`, `ResolvedRef.php`, `LoadedFiles.php` | `$ref` resolution, recursion guard, file dependencies |
| `src/PHPStan/TypeFactory.php`, `RefinedTypeFactory.php`, `ShapeFactory.php`, `IntegerBounds.php` | encapsulate PHPStan's static type API (PHPMD coupling limit); ranges, non-empty types, lists, tuples, object shape merging |
| `src/PHPStan/UnmappedKeywords.php`, `UnmappedKeywordDetector.php`, `UnmappedKeywordsRule.php` | strict mode: collect, detect and report what the type does not reflect |
| `src/PHPStan/SchemaArgumentResolver.php` | resolve the schema argument (`__DIR__`, concatenation, named arguments) |
| `src/PHPStan/SchemaValidatorReturnTypeExtension.php` | dynamic return type extension, reports file dependencies |
| `extension.neon` | service registration, loaded by the extension-installer via `composer.json` (`extra.phpstan.includes`) |

## Positioning (decided 2026-12-19)

- JSON Schema stays the only description language. Describing the expected JSON with PHPStan types instead (as mapping libraries do) was considered and rejected: it needs a runtime validator for PHPDoc types, which already exists elsewhere, and loses the language-independent, shared schema.
- The library is aimed at **open schemas**: the schema lists only what the code reads, unknown properties are allowed and not part of the type. The README states the use cases and names the alternatives (mappers such as Valinor).
- Decision rule (README, "When to use it"): if the JSON can be mapped onto DTOs or value objects, a mapping library such as Valinor is the right tool and this package is out of scope. It targets projects that cannot or do not want DTOs or a hydrator, and projects that already have a JSON Schema. It is explicitly not a competitor to mapping libraries.
- Valinor as an internal runtime backend was examined and rejected (2026-12-19, tested with Valinor 2.8.1): it validates only what PHP types express (`pattern`, `format`, `not`, `if/then/else` would no longer be enforced at runtime), works on associative arrays only (not on the `stdClass` from `json_decode()`, not on `object{}` shapes) and rejects extra keys unless `allowSuperfluousKeys()` is set. Opis stays the backend, so the full schema is enforced.
- PHPStan is a development-only dependency (`require-dev`, `conflict <2.3`, `suggest`); one package contains both the runtime and the extension.

## Non-goals

- **Hydration** (mapping the `json_decode()` result onto objects or DTOs, e.g. `validate($data, MyUser::class)`): decided 2026-12-19. Dedicated mapping libraries already solve it; this package only validates and types plain data.
- Code generation of classes or type aliases from a schema.
- Paths relative to the calling file: `validateFile()` takes the absolute path as given, nothing is resolved against the caller.
- Remote `$ref`s (schemas are never fetched over the network).
- Full JSON Schema coverage in the type: what PHPStan cannot express is widened.

## Phase 2 and later

- **Phase 2:**
  1. ~~Normalization of integral floats to `int` (Q8)~~ done.
  2. ~~`allOf` (intersection; object shapes are merged because PHPStan's own intersection of two shapes is `never`)~~ done.
  3. ~~`int<min,max>` from `minimum`/`maximum`/`exclusiveMinimum`/`exclusiveMaximum`~~ done.
  4. ~~`non-empty-string` / `non-empty-list` from `minLength`/`minItems`~~ done.
  5. ~~`prefixItems` as list shape (`items: false`) or `list<A|B>`~~ done.
  6. ~~Strict mode (Q4)~~ done: `jsonSchemaValidator.strict` (default `false`) enables `UnmappedKeywordsRule`, which reports every keyword (or unresolvable `$ref`) that is not reflected in the type.
- **Decided against (2026-12-19):** resolving schema paths relative to the calling file. The library always takes the absolute path the caller passes (`__DIR__ . '/x.json'`); relative paths are not interpreted.
- **Idea:** make variables and constants built from `__DIR__` resolvable (currently `mixed`).
- **Later:** recursive schemas, array mode, type alias or stub export (`@phpstan-import-type`); remote refs deliberately not.
