# Image de développement : PHP 8.3 (pdo_pgsql, intl), Composer 2 et Node 22.
FROM node:22-bookworm-slim AS node

FROM php:8.3-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpq-dev libicu-dev libzip-dev \
        tesseract-ocr tesseract-ocr-fra poppler-utils \
    && docker-php-ext-install pdo_pgsql intl zip pcntl \
    && rm -rf /var/lib/apt/lists/*

# Sans php.ini, PHP reste à 128 Mo : trop peu pour les exports PDF (dompdf).
RUN echo 'memory_limit = 512M' > /usr/local/etc/php/conf.d/memoire.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# Même UID/GID que l'utilisateur de la machine, pour que les fichiers créés
# dans le dossier monté lui appartiennent (Linux).
ARG UID=1000
ARG GID=1000
RUN groupadd -o -g ${GID} app && useradd -o -m -u ${UID} -g app app

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

USER app
WORKDIR /var/www/html
ENTRYPOINT ["entrypoint"]
