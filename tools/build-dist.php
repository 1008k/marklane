<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dist_root = $root . DIRECTORY_SEPARATOR . 'dist';

require_once $root . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'sync-plugin-meta.php';
if (run_sync_plugin_meta(array('sync-plugin-meta.php')) !== 0) {
    throw new RuntimeException('Failed to synchronize plugin metadata.');
}

build_distribution($root, $dist_root);

if (class_exists(ZipArchive::class)) {
    exit(0);
}

fwrite(STDOUT, "ZipArchive is not available, so the ZIP file was not created.\n");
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

function copy_directory(string $source, string $destination, string $root_relative_path = ''): void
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

        if (should_skip_distribution_path($relative_path)) {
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

function should_skip_distribution_path(string $relative_path): bool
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

function build_distribution(string $root, string $dist_root): void
{
    $plugin_meta = load_build_meta($root . DIRECTORY_SEPARATOR . 'plugin-meta.json');
    $slug = $plugin_meta['slug'];
    $dist_dir = $dist_root . DIRECTORY_SEPARATOR . $slug;
    $zip_path = $dist_dir . '.zip';

    recreate_directory($dist_dir);
    delete_file_if_exists($zip_path);

    $files = array(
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
        'readme.txt',
    );
    foreach ($files as $relative_path) {
        copy_file($root . DIRECTORY_SEPARATOR . $relative_path, $dist_dir . DIRECTORY_SEPARATOR . $relative_path);
    }

    $directories = array(
        'assets/vendor/mermaid/chunks',
        'includes',
        'languages',
        'vendor',
    );
    foreach ($directories as $relative_path) {
        $source = $root . DIRECTORY_SEPARATOR . $relative_path;
        if (!is_dir($source)) {
            continue;
        }

        copy_directory($source, $dist_dir . DIRECTORY_SEPARATOR . $relative_path, $relative_path);
    }

    if (class_exists(ZipArchive::class)) {
        create_zip_archive($dist_dir, $zip_path, $slug);
        fwrite(STDOUT, "Built Marklane dist directory and ZIP archive.\n");
        fwrite(STDOUT, ' - Directory: ' . $dist_dir . "\n");
        fwrite(STDOUT, ' - ZIP: ' . $zip_path . "\n");
        return;
    }

    fwrite(STDOUT, "Built Marklane dist directory.\n");
    fwrite(STDOUT, ' - Directory: ' . $dist_dir . "\n");
}
