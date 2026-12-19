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

- **100% line coverage from the first line of code, and it stays at 100%.** `make coverage-check` (part of `make qa`) fails on any uncovered line under `src/`. `.coverage-floor` holds the current coverage (ratchet): the gate fails below it, and above it until the floor and the README coverage badge are raised to the real value. No external coverage service is used. Tests need `#[CoversClass]`/`#[CoversNothing]` (`requireCoverageMetadata`).
- **`make qa` must be green locally before every commit.** GitHub Actions (`.github/workflows/ci.yml`) runs the same checks again on a PHP matrix; it does not replace the local run.
- Metric limits in `phpmd.xml` are never raised; fix the code instead.
- Tests call assertions as `$this->assert*()` (Rector enforces it; the matching PHPStan ignore is intentional).

## Git workflow

`main` is protected. Never commit or push on `main`: create a feature branch for every change, push it and open a pull request. Pull request titles and descriptions are written in English, and CI must be green before merging. Releases and merges are the maintainer's decision; do not merge or tag on your own.

## CI (GitHub Actions)

`.github/workflows/ci.yml` runs on pushes to `main`, on pull requests and manually.

- **PHPUnit** on PHP 8.2 to 8.6. PHP 8.7 (not released yet) runs as a canary that may fail without failing the build.
- **Dev tools** run on one version each: PHPStan, PHPMD and the coverage gate on 8.4, PHP-CS-Fixer and Rector on 8.2, plus `composer validate --strict`. PHPMD (pdepend) and PHP-CS-Fixer do not support PHP 8.6 yet, and Xdebug is not available for it.
- The dev container (PHP 8.2, PHPUnit 11) hides problems that only show with newer versions: from PHP 8.4 Composer resolves PHPUnit 13. Keep tests free of PHPUnit deprecations (e.g. `expectExceptionMessage()`), and keep `memory_limit=-1` for the coverage job.
- **Roave BC check** compares against the newest release tag (the image is pinned by digest). Public API changes that break it need a deliberate decision. `roave-bc-check.yaml` ignores only the two unresolvable PHPStan interfaces (phpstan/phpstan ships as a phar). PHPStan is a dev-only dependency (`require-dev` plus `conflict <2.3` and `suggest`), not a runtime requirement.
- Not set up yet: a coverage upload (needs a Codecov token).
- Dependabot proposes updates for the actions and the Composer dev tools monthly.
