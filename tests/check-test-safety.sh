#!/usr/bin/env bash

set -euo pipefail

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
config_cache="${project_root}/bootstrap/cache/config.php"
output_file="$(mktemp)"

cleanup() {
    rm -f "${config_cache}" "${output_file}"
}

trap cleanup EXIT INT TERM

if [[ -e "${config_cache}" ]]; then
    printf 'Refusing to replace existing Laravel configuration cache. Run php artisan config:clear first.\n' >&2
    exit 1
fi

printf '%s\n' '<?php return []; // Synthetic test-safety cache; contains no environment values.' > "${config_cache}"

set +e
php "${project_root}/artisan" test \
    "${project_root}/tests/Unit/ExampleTest.php" \
    --filter test_that_true_is_true > "${output_file}" 2>&1
status=$?
set -e

if [[ ${status} -eq 0 ]]; then
    printf 'Test safety check failed: PHPUnit accepted a cached configuration.\n' >&2
    cat "${output_file}" >&2
    exit 1
fi

if ! grep -Fq 'PurelyDesk tests were stopped to protect a non-test database.' "${output_file}"; then
    printf 'Test safety check failed: expected protection message was not emitted.\n' >&2
    cat "${output_file}" >&2
    exit 1
fi

if ! grep -Fq 'Laravel configuration cache exists at bootstrap/cache/config.php.' "${output_file}"; then
    printf 'Test safety check failed: config cache was not identified as the cause.\n' >&2
    cat "${output_file}" >&2
    exit 1
fi

cleanup
trap - EXIT INT TERM

test ! -e "${config_cache}"
printf 'Test database safety check passed: cached configuration was rejected before Laravel booted.\n'
