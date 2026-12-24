PORT ?= 8000

.PHONY: start docker test

start:
	composer install --no-interaction
	@test -s data/parcels.db && test -s data/jicin.mbtiles || php bin/import.php
	php -S 127.0.0.1:$(PORT) -t public public/index.php

docker:
	mkdir -p data
	docker compose build api
	@test -s data/parcels.db && test -s data/jicin.mbtiles || docker compose run --rm --user "$$(id -u):$$(id -g)" import
	PORT=$(PORT) docker compose up --no-build api

test:
	composer test
