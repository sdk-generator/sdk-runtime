#!/usr/bin/env bash
set -euo pipefail

find src tests ci api.php test.php -type f -name '*.php' -print0 | xargs -0 php -l
composer dump-autoload --optimize --strict-psr --strict-ambiguous

if [[ "$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')" == 8.5 ]]; then
  php vendor/bin/phpstan analyse --no-progress --memory-limit=768M
  php vendor/bin/phpstan analyse --level=8 --no-progress --memory-limit=768M tests
fi

options=()
if [[ "${1:-}" == "--coverage" ]]; then
  mkdir -p coverage
  options+=(--coverage-text --coverage-clover coverage/clover.xml)
fi
php vendor/bin/phpunit -c phpunit.xml "${options[@]}"
