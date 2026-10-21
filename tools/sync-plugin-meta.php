<?php

declare(strict_types=1);

// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CLI execution path check.
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(run_sync_plugin_meta($argv));
}

/**
 * @param array<int, string> $argv
 */
function run_sync_plugin_meta(array $argv): int
{
    $root = dirname(__DIR__);
    $plugin_meta = load_plugin_meta($root . DIRECTORY_SEPARATOR . 'plugin-meta.json');
    $check_only = in_array('--check', $argv, true);

    $updates = array(
        update_file(
            $root . DIRECTORY_SEPARATOR . $plugin_meta['bootstrapFile'],
            sync_plugin_header(
                read_file($root . DIRECTORY_SEPARATOR . $plugin_meta['bootstrapFile']),
                $plugin_meta
            ),
            $check_only
        ),
        update_file(
            $root . DIRECTORY_SEPARATOR . 'readme.txt',
            sync_wporg_readme(
                read_file($root . DIRECTORY_SEPARATOR . 'readme.txt'),
                $plugin_meta
            ),
            $check_only
        ),
    );

    $php = $plugin_meta['requiresPhp'];
    if (preg_match('/^[0-9]+\\.[0-9]+$/', $php) !== 1) {
        throw new RuntimeException('Invalid requiresPhp in plugin-meta.json.');
    }

    $composer_path = $root . DIRECTORY_SEPARATOR . 'composer.json';
    $composer_contents = read_file($composer_path);
    $composer = json_decode($composer_contents, true);
    if (!is_array($composer)) {
        throw new RuntimeException('Invalid composer.json.');
    }

    $composer['require']['php'] = '^' . $php;
    $composer['config']['platform']['php'] = $php . '.0';
    $expected_composer = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($expected_composer)) {
        throw new RuntimeException('Failed to encode composer.json.');
    }
    $updates[] = update_file($composer_path, $expected_composer . "\n", $check_only);

    $lock = json_decode(read_file($root . DIRECTORY_SEPARATOR . 'composer.lock'), true);
    if (!is_array($lock)
        || ($lock['platform']['php'] ?? null) !== '^' . $php
        || ($lock['platform-overrides']['php'] ?? null) !== $php . '.0'
    ) {
        throw new RuntimeException('Composer lock PHP requirements are out of sync. Run composer update --lock.');
    }

    $changed_files = array_values(array_filter($updates));

    if ($check_only && $changed_files !== array()) {
        fwrite(STDERR, "Plugin metadata is out of sync:\n");
        foreach ($changed_files as $changed_file) {
            fwrite(STDERR, ' - ' . $changed_file . "\n");
        }

        return 1;
    }

    if ($check_only) {
        fwrite(STDOUT, "Plugin metadata is in sync.\n");
        return 0;
    }

    if ($changed_files === array()) {
        fwrite(STDOUT, "No metadata changes were needed.\n");
        return 0;
    }

    fwrite(STDOUT, "Synchronized plugin metadata:\n");
    foreach ($changed_files as $changed_file) {
        fwrite(STDOUT, ' - ' . $changed_file . "\n");
    }

    return 0;
}

/**
 * @return array<string, string>
 */
function load_plugin_meta(string $file_path): array
{
    $decoded = json_decode(read_file($file_path), true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Failed to parse plugin-meta.json.');
    }

    $required_keys = array(
        'pluginName',
        'projectName',
        'description',
        'pluginUri',
        'bootstrapFile',
        'slug',
        'textDomain',
        'version',
        'requiresAtLeast',
        'testedUpTo',
        'requiresPhp',
        'author',
        'authorUri',
        'license',
        'licenseUri',
        'wporgContributor',
    );

    foreach ($required_keys as $required_key) {
        if (!isset($decoded[$required_key]) || !is_string($decoded[$required_key]) || $decoded[$required_key] === '') {
            throw new RuntimeException('Missing plugin metadata key: ' . $required_key);
        }
    }

    /** @var array<string, string> $decoded */
    return $decoded;
}

function read_file(string $file_path): string
{
    $contents = file_get_contents($file_path);
    if (!is_string($contents)) {
        throw new RuntimeException('Failed to read file: ' . $file_path);
    }

    return $contents;
}

function update_file(string $file_path, string $expected_contents, bool $check_only): ?string
{
    $current_contents = read_file($file_path);
    if ($current_contents === $expected_contents) {
        return null;
    }

    if (!$check_only) {
        file_put_contents($file_path, $expected_contents);
    }

    return basename($file_path);
}

/**
 * @param array<string, string> $meta
 */
function sync_plugin_header(string $contents, array $meta): string
{
    $contents = ensure_plugin_header_line(
        $contents,
        'Plugin URI',
        $meta['pluginUri'],
        'Plugin Name'
    );
    $contents = ensure_plugin_header_line(
        $contents,
        'Author URI',
        $meta['authorUri'],
        'Author'
    );

    $replacements = array(
        'Plugin Name' => $meta['pluginName'],
        'Plugin URI' => $meta['pluginUri'],
        'Description' => $meta['description'],
        'Version' => $meta['version'],
        'Requires at least' => $meta['requiresAtLeast'],
        'Requires PHP' => $meta['requiresPhp'],
        'Author' => $meta['author'],
        'Author URI' => $meta['authorUri'],
        'License' => $meta['license'],
        'License URI' => $meta['licenseUri'],
        'Text Domain' => $meta['textDomain'],
    );

    foreach ($replacements as $label => $value) {
        $contents = replace_header_line($contents, $label, $value, 'plugin header');
    }

    return $contents;
}

function ensure_plugin_header_line(string $contents, string $label, string $value, string $insert_after_label): string
{
    $pattern = '/^([ \t\*#@]*' . preg_quote($label, '/') . ':\s*).+$/m';
    if (preg_match($pattern, $contents) === 1) {
        return $contents;
    }

    $insert_after_pattern = '/^([ \t\*#@]*' . preg_quote($insert_after_label, '/') . ':\s*.+)$/m';
    if (preg_match($insert_after_pattern, $contents) !== 1) {
        throw new RuntimeException('Failed to insert ' . $label . ' in plugin header.');
    }

    $updated = preg_replace(
        $insert_after_pattern,
        '${1}' . "\n" . ' * ' . $label . ': ' . $value,
        $contents,
        1
    );

    if (!is_string($updated)) {
        throw new RuntimeException('Failed to insert ' . $label . ' in plugin header.');
    }

    return $updated;
}

/**
 * @param array<string, string> $meta
 */
function sync_wporg_readme(string $contents, array $meta): string
{
    $replacements = array(
        'Contributors' => $meta['wporgContributor'],
        'Requires at least' => $meta['requiresAtLeast'],
        'Tested up to' => $meta['testedUpTo'],
        'Requires PHP' => $meta['requiresPhp'],
        'Stable tag' => $meta['version'],
        'License' => normalize_wporg_license($meta['license']),
        'License URI' => $meta['licenseUri'],
    );

    foreach ($replacements as $label => $value) {
        $contents = replace_header_line($contents, $label, $value, 'readme.txt');
    }

    return $contents;
}

function normalize_wporg_license(string $license): string
{
    if ($license === 'GPL-2.0-or-later') {
        return 'GPLv2 or later';
    }

    return $license;
}

function replace_header_line(string $contents, string $label, string $value, string $context): string
{
    $pattern = '/^([ \t\*#@]*' . preg_quote($label, '/') . ':\s*).+$/m';
    if (preg_match($pattern, $contents) !== 1) {
        throw new RuntimeException('Failed to update ' . $label . ' in ' . $context . '.');
    }

    $replacement = '${1}' . $value;
    $updated = preg_replace($pattern, $replacement, $contents, 1);

    if (!is_string($updated)) {
        throw new RuntimeException('Failed to update ' . $label . ' in ' . $context . '.');
    }

    return $updated;
}
