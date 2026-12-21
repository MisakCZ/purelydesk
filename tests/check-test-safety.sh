#!/usr/bin/env bash

set -euo pipefail

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
config_cache="${project_root}/bootstrap/cache/config.php"

if [[ -e "${config_cache}" || -L "${config_cache}" ]]; then
    printf 'Refusing to modify existing Laravel configuration cache. Use an isolated checkout.\n' >&2
    exit 1
fi

scratch="$(mktemp -d)"
trap 'rm -rf -- "${scratch}"' EXIT

# Keep all fixtures outside the real checkout. Only PHPUnit's preflight is
# exercised in the scratch tree; Laravel can never boot from these fixtures.
mkdir -p "${scratch}/tests" "${scratch}/bootstrap/cache" "${scratch}/vendor"
cp "${project_root}/tests/bootstrap.php" "${scratch}/tests/bootstrap.php"
printf '%s\n' '<?php' > "${scratch}/vendor/autoload.php"

check_rejection() {
    local expected="$1"
    shift
    local status=0
    "$@" > "${scratch}/output" 2>&1 || status=$?
    if [[ "${status}" != 86 ]] ||
        ! grep -Fxq 'PurelyDesk tests were stopped to protect a non-test database.' "${scratch}/output" ||
        ! grep -Fxq -- "- ${expected}" "${scratch}/output"; then
        printf 'Safety preflight did not reject the unsafe test configuration as expected.\n' >&2
        cat "${scratch}/output" >&2
        return 1
    fi
}

environment=(env -u APP_CONFIG_CACHE APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL=)
preflight=("${PHP_BINARY:-php}" "${scratch}/tests/bootstrap.php")

printf '%s\n' '<?php return [];' > "${scratch}/bootstrap/cache/config.php"
check_rejection 'Laravel configuration cache exists at bootstrap/cache/config.php.' "${environment[@]}" "${preflight[@]}"
rm -- "${scratch}/bootstrap/cache/config.php"

check_rejection 'APP_CONFIG_CACHE must be unset for tests.' "${environment[@]}" APP_CONFIG_CACHE="${scratch}/alternate.php" "${preflight[@]}"
check_rejection 'DB_CONNECTION must be sqlite; process value is mysql.' "${environment[@]}" DB_CONNECTION=mysql "${preflight[@]}"
check_rejection 'DB_DATABASE must be :memory:; process value is test.sqlite.' "${environment[@]}" DB_DATABASE=test.sqlite "${preflight[@]}"
check_rejection 'DB_URL must be empty for tests.' "${environment[@]}" DB_URL=synthetic "${preflight[@]}"
"${environment[@]}" "${preflight[@]}"
printf 'Test database safety check passed: five invalid cases were rejected and the safe configuration was accepted.\n'
