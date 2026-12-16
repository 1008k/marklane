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

# Check the installed distribution before adding optional integration dependencies.
wp_site plugin install plugin-check --activate
# Plugin Check detects runtime mode from the first two CLI arguments.
results="$(wp plugin check marklane --path="$site" --require="$site/wp-content/plugins/plugin-check/cli.php" --ignore-codes=mismatched_plugin_name --format=strict-json --fields=file,line,column,type,code,message,docs --no-color)"
printf '%s\n' "$results"

# Plugin Check reports findings in its output, not necessarily its exit status.
# Match the former action: fail on errors, retain warnings in the log.
printf '%s\n' "$results" | php -r '
    $output = trim(stream_get_contents(STDIN));
    if ($output === "Success: Checks complete. No errors found.") {
        exit(0);
    }
    $findings = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($findings) || !array_is_list($findings)) {
        fwrite(STDERR, "Unexpected Plugin Check output.\n");
        exit(1);
    }
    foreach ($findings as $finding) {
        if (!in_array($finding["type"] ?? null, array("ERROR", "WARNING"), true)) {
            fwrite(STDERR, "Unexpected Plugin Check finding type.\n");
            exit(1);
        }
        if ($finding["type"] === "ERROR") {
            fwrite(STDERR, "Plugin Check reported errors.\n");
            exit(1);
        }
    }
'
wp_site plugin deactivate plugin-check

wp_site eval-file "$root/tests/integration/import.php" --user=integration
wp_site plugin install polylang --activate
wp_site eval-file "$root/tests/integration/polylang.php" --user=integration
wp_site eval-file "$root/tests/integration/translations.php" --user=integration
