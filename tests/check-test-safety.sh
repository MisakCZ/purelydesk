#!/usr/bin/env bash

set -euo pipefail

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
scratch="$(mktemp -d)"
trap 'rm -rf -- "${scratch}"' EXIT

# All test cases run in a disposable application tree, never against a
# real environment file, cache, database, or external service.
mkdir -p "$scratch/bootstrap/cache"
cp -- "$project_root/"{artisan,composer.json,phpunit.xml} "$scratch/"
cp -R -- "$project_root/"{config,routes,tests} "$scratch/"
cp -- "$project_root/bootstrap/"{app.php,providers.php} "$scratch/bootstrap/"
ln -s -- "$project_root/vendor" "$scratch/vendor"
cd "$scratch"

# Guard ordering is observable: if providers are loaded for a rejected
# configuration, this marker would be written.
cp -- bootstrap/providers.php providers.original
cat > bootstrap/providers.php <<'PHP'
<?php
file_put_contents(dirname(__DIR__).'/providers-loaded', 'unexpected for rejected configuration');
return [];
PHP

run_rejected() {
    local expected="$1"
    shift
    local status=0
    rm -f -- providers-loaded
    "$@" > output 2>&1 || status=$?
    if [[ "$status" == 0 ]] ||
        ! grep -Fq 'PurelyDesk tests were stopped to protect a non-test database.' output ||
        ! grep -Fq -- "$expected" output ||
        [[ -e providers-loaded ]]; then
        printf 'Safety preflight did not reject before loading providers (%s).\n' "$expected" >&2
        cat output >&2
        return 1
    fi
}

environment=(env -u APP_CONFIG_CACHE -u APP_ENV -u DB_CONNECTION -u DB_DATABASE -u DB_URL)
artisan=("${PHP_BINARY:-php}" artisan test --list-tests)
composer_cmd=(composer test -- --list-tests)
printf '%s\n' '<?php return ["immutable test marker"];' > bootstrap/cache/config.php
cp -- bootstrap/cache/config.php noncache-copy
for entry in artisan composer_cmd; do
    declare -n cmd="$entry"
    run_rejected 'A Laravel configuration cache exists.' "${environment[@]}" "${cmd[@]}"
    cmp -- noncache-copy bootstrap/cache/config.php
done
rm -- bootstrap/cache/config.php

printf '%s\n' '<?php return ["immutable alternate test marker"];' > alternate.php
cp -- alternate.php alternate-copy
for name in .env .env.testing; do
    printf 'APP_CONFIG_CACHE="%s/alternate.php"\n' "$scratch" > "$name"
    run_rejected "APP_CONFIG_CACHE must not be defined in $name." "${environment[@]}" "${artisan[@]}"
    run_rejected "APP_CONFIG_CACHE must be unset in the test process." "${environment[@]}" APP_CONFIG_CACHE="$scratch/alternate.php" "${composer_cmd[@]}"
    cmp -- alternate-copy alternate.php
    rm -- "$name"
done
printf 'APP_CONFIG_CACHE=""\n' > .env.testing
run_rejected 'APP_CONFIG_CACHE must not be defined in .env.testing.' "${environment[@]}" "${composer_cmd[@]}"
printf 'APP_CONFIG_CACHE="%s/alternate.php"\n' "$scratch" > .env
run_rejected 'APP_CONFIG_CACHE must not be defined in .env.' "${environment[@]}" "${artisan[@]}"
cmp -- alternate-copy alternate.php
rm -- .env .env.testing

run_rejected 'Use the testing environment for this command.' "${environment[@]}" "${PHP_BINARY:-php}" artisan --env production test --list-tests
run_rejected 'DB_CONNECTION must have the isolated test value.' "${environment[@]}" DB_CONNECTION=mysql "${artisan[@]}"
run_rejected 'DB_DATABASE must have the isolated test value.' "${environment[@]}" DB_DATABASE=synthetic.sqlite "${artisan[@]}"
run_rejected 'DB_URL must have the isolated test value.' "${environment[@]}" DB_URL=synthetic "${composer_cmd[@]}"

cp -- config/database.php database.original
printf '%s\n' '<?php return ["default" => "sqlite", "connections" => ["sqlite" => ["driver" => "sqlite", "database" => "unused.sqlite"]]];' > config/database.php
run_rejected 'Loaded Laravel configuration must use the in-memory SQLite test database.' "${environment[@]}" "${artisan[@]}"
mv -- database.original config/database.php
mv -- providers.original bootstrap/providers.php
"${environment[@]}" "${artisan[@]}" > output
"${environment[@]}" "${composer_cmd[@]}" > output
printf 'Test safety passed: 13 refusals, both cache files preserved, both entry points accepted the safe setup.\n'
