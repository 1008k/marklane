<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dist_root = $root . DIRECTORY_SEPARATOR . 'dist';
$variants = resolve_build_variants($argv, $root, $dist_root);

require_once $root . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'sync-plugin-meta.php';
if (run_sync_plugin_meta(array('sync-plugin-meta.php')) !== 0) {
    throw new RuntimeException('Failed to synchronize plugin metadata.');
}

foreach ($variants as $variant) {
    build_distribution_variant($root, $variant);
}

if (class_exists(ZipArchive::class)) {
    exit(0);
}

fwrite(STDOUT, "ZipArchive is not available, so the ZIP files were not created.\n");
fwrite(STDOUT, "Use the GitHub release workflow or an external archiver to generate the distributable ZIP artifacts.\n");
exit(0);

/**
 * @return array<string, string>
 */
function load_build_meta(string $file_path): array
{
    $decoded = json_decode(build_read_file($file_path), true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Failed to parse plugin-meta.json.');
    }

    foreach (array('slug', 'bootstrapFile') as $required_key) {
        if (!isset($decoded[$required_key]) || !is_string($decoded[$required_key]) || $decoded[$required_key] === '') {
            throw new RuntimeException('Missing plugin metadata key: ' . $required_key);
        }
    }

    /** @var array<string, string> $decoded */
    return $decoded;
}

function build_read_file(string $file_path): string
{
    $contents = file_get_contents($file_path);
    if (!is_string($contents)) {
        throw new RuntimeException('Failed to read file: ' . $file_path);
    }

    return $contents;
}

function recreate_directory(string $directory): void
{
    if (is_dir($directory)) {
        delete_directory($directory);
    }

    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException('Failed to create directory: ' . $directory);
    }
}

function delete_file_if_exists(string $file_path): void
{
    if (!file_exists($file_path)) {
        return;
    }

    if (!unlink($file_path)) {
        throw new RuntimeException('Failed to remove file: ' . $file_path);
    }
}

function delete_directory(string $directory): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if ($item->isDir()) {
            if (!rmdir($item->getPathname())) {
                throw new RuntimeException('Failed to remove directory: ' . $item->getPathname());
            }

            continue;
        }

        if (!unlink($item->getPathname())) {
            throw new RuntimeException('Failed to remove file: ' . $item->getPathname());
        }
    }

    if (!rmdir($directory)) {
        throw new RuntimeException('Failed to remove directory: ' . $directory);
    }
}

function copy_file(string $source, string $destination): void
{
    $destination_directory = dirname($destination);
    if (!is_dir($destination_directory) && !mkdir($destination_directory, 0777, true) && !is_dir($destination_directory)) {
        throw new RuntimeException('Failed to create directory: ' . $destination_directory);
    }

    if (!copy($source, $destination)) {
        throw new RuntimeException('Failed to copy file: ' . $source);
    }
}

function copy_directory(string $source, string $destination, string $root_relative_path = '', array $skip_prefixes = array()): void
{
    if (!is_dir($destination) && !mkdir($destination, 0777, true) && !is_dir($destination)) {
        throw new RuntimeException('Failed to create directory: ' . $destination);
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        $target_path = $destination . DIRECTORY_SEPARATOR . $iterator->getSubPathName();
        $relative_path = trim($root_relative_path . '/' . str_replace(DIRECTORY_SEPARATOR, '/', $iterator->getSubPathName()), '/');

        if (should_skip_distribution_path($relative_path, $skip_prefixes)) {
            continue;
        }

        if ($item->isDir()) {
            if (!is_dir($target_path) && !mkdir($target_path, 0777, true) && !is_dir($target_path)) {
                throw new RuntimeException('Failed to create directory: ' . $target_path);
            }

            continue;
        }

        if (!copy($item->getPathname(), $target_path)) {
            throw new RuntimeException('Failed to copy file: ' . $item->getPathname());
        }
    }

    remove_empty_directories($destination);
}

function should_skip_distribution_path(string $relative_path, array $skip_prefixes = array()): bool
{
    if (str_starts_with(basename($relative_path), '.')) {
        return true;
    }

    if (str_starts_with($relative_path, 'vendor/bin/')) {
        return true;
    }

    if (str_starts_with($relative_path, 'vendor/')) {
        $segments = explode('/', $relative_path);
        foreach ($segments as $segment) {
            if (in_array($segment, array('test', 'tests', 'doc', 'docs', 'example', 'examples', 'benchmark', 'benchmarks', '.github'), true)) {
                return true;
            }
        }

        $basename = strtolower(basename($relative_path));
        if (in_array($basename, array('composer.json', '.editorconfig', '.gitattributes', '.gitignore', 'makefile'), true)
            || str_starts_with($basename, 'phpunit.xml')
            || pathinfo($basename, PATHINFO_EXTENSION) === 'md') {
            return true;
        }
    }

    foreach ($skip_prefixes as $prefix) {
        if (str_starts_with($relative_path, $prefix)) {
            return true;
        }
    }

    return false;
}

function remove_empty_directories(string $directory): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if (!$item->isDir()) {
            continue;
        }

        $children = new FilesystemIterator($item->getPathname(), FilesystemIterator::SKIP_DOTS);
        if ($children->valid()) {
            continue;
        }

        if (!rmdir($item->getPathname())) {
            throw new RuntimeException('Failed to remove empty directory: ' . $item->getPathname());
        }
    }
}

function create_zip_archive(string $source_directory, string $zip_path, string $root_folder_name): void
{
    $zip = new ZipArchive();
    if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Failed to create ZIP archive: ' . $zip_path);
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source_directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        $local_path = $root_folder_name . '/' . str_replace(DIRECTORY_SEPARATOR, '/', $iterator->getSubPathName());

        if ($item->isDir()) {
            $zip->addEmptyDir($local_path);
            continue;
        }

        $zip->addFile($item->getPathname(), $local_path);
    }

    $zip->close();
}

/**
 * @return array<int, array{name: string, plugin_slug: string, source_dir: string, dist_dir: string, zip_path: string, skip_prefixes: array<int, string>, files_to_copy: array<int, string>, directories_to_copy: array<int, string>, readme_source: string}>
 */
function resolve_build_variants(array $argv, string $root, string $dist_root): array
{
    $requested = 'marklane';
    $plugin_meta = load_build_meta($root . DIRECTORY_SEPARATOR . 'plugin-meta.json');

    foreach ($argv as $argument) {
        if (str_starts_with($argument, '--variant=')) {
            $requested = substr($argument, strlen('--variant='));
        }
    }

    $variants = array(
        'marklane' => array(
            'name' => 'marklane',
            'plugin_slug' => $plugin_meta['slug'],
            'source_dir' => $root,
            'dist_dir' => $dist_root . DIRECTORY_SEPARATOR . $plugin_meta['slug'],
            'zip_path' => $dist_root . DIRECTORY_SEPARATOR . $plugin_meta['slug'] . '.zip',
            'skip_prefixes' => array(),
            'files_to_copy' => array(
                'LICENSE',
                $plugin_meta['bootstrapFile'],
                'assets/extended-markdown.css',
                'assets/link-cards.css',
                'assets/link-cards.js',
                'assets/extended-markdown.js',
                'assets/math-render.css',
                'assets/math-render.js',
                'assets/admin-page.css',
                'assets/admin-page.js',
                'assets/mermaid-render.js',
                'assets/vendor/mermaid/mermaid.esm.min.js',
                'assets/vendor/temml.min.js',
            ),
            'directories_to_copy' => array(
                'assets/vendor/mermaid/chunks',
                'includes',
                'languages',
                'vendor',
            ),
            'readme_source' => 'readme.txt',
        ),

    );

    if ($requested === 'all' || $requested === 'marklane') {
        return array_values($variants);
    }

    if (!isset($variants[$requested])) {
        throw new RuntimeException('Unknown build variant: ' . $requested);
    }

    return array($variants[$requested]);
}

/**
 * @param array{name: string, plugin_slug: string, source_dir: string, dist_dir: string, zip_path: string, skip_prefixes: array<int, string>, files_to_copy: array<int, string>, directories_to_copy: array<int, string>, readme_source: string} $variant
 */
function build_distribution_variant(string $root, array $variant): void
{
    recreate_directory($variant['dist_dir']);
    delete_file_if_exists($variant['zip_path']);
    foreach ($variant['files_to_copy'] as $relative_path) {
        copy_file(
            $variant['source_dir'] . DIRECTORY_SEPARATOR . $relative_path,
            $variant['dist_dir'] . DIRECTORY_SEPARATOR . $relative_path
        );
    }

    copy_file(
        $variant['source_dir'] . DIRECTORY_SEPARATOR . $variant['readme_source'],
        $variant['dist_dir'] . DIRECTORY_SEPARATOR . 'readme.txt'
    );

    foreach ($variant['directories_to_copy'] as $relative_path) {
        if (!is_dir($variant['source_dir'] . DIRECTORY_SEPARATOR . $relative_path)) {
            continue;
        }

        copy_directory(
            $variant['source_dir'] . DIRECTORY_SEPARATOR . $relative_path,
            $variant['dist_dir'] . DIRECTORY_SEPARATOR . $relative_path,
            $relative_path,
            $variant['skip_prefixes']
        );
    }

    if (class_exists(ZipArchive::class)) {
        create_zip_archive($variant['dist_dir'], $variant['zip_path'], $variant['plugin_slug']);
        fwrite(STDOUT, sprintf("Built %s dist directory and ZIP archive.\n", strtoupper($variant['name'])));
        fwrite(STDOUT, ' - Directory: ' . $variant['dist_dir'] . "\n");
        fwrite(STDOUT, ' - ZIP: ' . $variant['zip_path'] . "\n");
        return;
    }

    fwrite(STDOUT, sprintf("Built %s dist directory.\n", strtoupper($variant['name'])));
    fwrite(STDOUT, ' - Directory: ' . $variant['dist_dir'] . "\n");
}
