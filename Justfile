set dotenv-load := false

mago := "vendor/bin/mago"

validate:
    composer validate --strict --no-check-publish

test:
    vendor/bin/phpunit --configuration phpunit.xml

lint:
    {{mago}} --config mago.toml lint

analyze:
    {{mago}} --config mago.toml analyze

format:
    {{mago}} --config mago.toml format

format-check:
    {{mago}} --config mago.toml format --check

test-corpus:
    {{mago}} --workspace tests/corpus analyze --minimum-report-level warning --minimum-fail-level warning
    cd tests/corpus && ../../{{mago}} --config queries.toml analyze --minimum-report-level warning --minimum-fail-level warning
    cd tests/corpus && ../../{{mago}} --config rules.toml analyze --minimum-report-level warning --minimum-fail-level warning

check: validate format-check test lint analyze test-corpus

sync-patches stubs laravel:
    php bin/sync-patches.php {{stubs}} {{laravel}}

docs:
    uv run zensical serve
