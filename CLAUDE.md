# phpstan-json-schema-validator

Planung und Entscheidungen: `PLAN.md`.

## Development environment

PHP runs **only** inside the Docker dev container — never invoke `php`, `composer`, or `vendor/bin/*` on the host. Use the Makefile:

- `make qa` — phpunit + phpstan + codestyle (installs dependencies on first run)
- `make install` / `make composer ARGS="..."` — Composer
- `make phpunit` / `make phpstan` / `make codestyle` / `make coverage`
- `make shell` — interactive shell inside the container

The dev container runs the lowest supported PHP version (8.2), image defined in `scripts/docker/php/`.
