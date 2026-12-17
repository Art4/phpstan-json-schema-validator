FROM php:8.2-cli

COPY scripts/docker/php/install-tools.sh /usr/local/bin/phpstan-json-schema-validator-install-tools.sh
RUN sh /usr/local/bin/phpstan-json-schema-validator-install-tools.sh

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
