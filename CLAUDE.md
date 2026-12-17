# phpstan-json-schema-validator

Plan, decisions and implementation status: `PLAN.md`. Usage: `README.md`.

Everything in this repository (docs, comments, commit messages) is written in English.

## Development environment

PHP runs **only** inside the Docker dev container — never invoke `php`, `composer`, or `vendor/bin/*` on the host. Use the Makefile:

- `make qa` — phpunit + phpstan (level 10) + phpmd + rector (dry-run) + codestyle + 100% coverage gate (installs dependencies on first run)
- `make install` / `make composer ARGS="..."` — Composer
- `make phpunit` / `make phpstan` / `make phpmd` / `make rector` / `make refactor` / `make codestyle` / `make coverage` / `make coverage-check`
- `make shell` — interactive shell inside the container

The dev container runs the lowest supported PHP version (8.2), image defined in `scripts/docker/php/`.

## Quality rules

- **100% line coverage from the first line of code, and it stays at 100%.** `make coverage-check` (part of `make qa`) fails on any uncovered line under `src/`. Tests need `#[CoversClass]`/`#[CoversNothing]` (`requireCoverageMetadata`).
- **No Git forge and no CI.** Everything must be green locally with `make qa` before a commit.
- Metric limits in `phpmd.xml` are never raised; fix the code instead.
- Tests call assertions as `$this->assert*()` (Rector enforces it; the matching PHPStan ignore is intentional).
