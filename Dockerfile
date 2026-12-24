FROM php:8.4-cli-bookworm AS build-tiles
WORKDIR /build
RUN apt-get update && apt-get install -y --no-install-recommends libsqlite3-dev zlib1g-dev \
    && curl -fsSL --retry 3 https://codeload.github.com/felt/tippecanoe/tar.gz/refs/tags/2.79.0 -o source.tgz \
    && echo "b0fd9df49b6efc988288ea48774822c6de19eb48428017f27ee0b3b01d44f05d  source.tgz" | sha256sum -c - \
    && tar xzf source.tgz --strip-components=1 \
    && make -j4 tippecanoe tippecanoe-decode

FROM php:8.4-cli-bookworm AS tiles
COPY --from=build-tiles /build/tippecanoe /build/tippecanoe-decode /usr/local/bin/
RUN tippecanoe --version

FROM tiles AS app
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev \
    && docker-php-ext-install zip && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts
EXPOSE 8000
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/index.php"]
