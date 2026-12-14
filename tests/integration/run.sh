#!/usr/bin/env bash
set -euo pipefail

: "${WP_TEST_DB_HOST:?Use an isolated disposable MySQL service}"
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
site="$(mktemp -d)"
trap 'rm -rf "$site"' EXIT
wp_site() { wp --path="$site" "$@"; }

wp_site core download
wp_site config create --dbname=wordpress --dbuser=wordpress --dbpass=integration --dbhost="$WP_TEST_DB_HOST" --dbprefix=marklane_test_
wp_site core install --url=http://localhost --title="Marklane integration" --admin_user=integration --admin_password=integration-test-only --admin_email=integration@example.test --skip-email
wp_site plugin install "$root/dist/marklane.zip" --activate
wp_site eval-file "$root/tests/integration/import.php" --user=integration
wp_site plugin install polylang --activate
wp_site eval-file "$root/tests/integration/polylang.php" --user=integration
wp_site eval-file "$root/tests/integration/translations.php" --user=integration
