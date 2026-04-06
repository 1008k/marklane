<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$meta = load_build_meta($root . DIRECTORY_SEPARATOR . 'plugin-meta.json');
$slug = $meta['slug'];
$dist_root = $root . DIRECTORY_SEPARATOR . 'dist';
$dist_dir = $dist_root . DIRECTORY_SEPARATOR . $slug;
$zip_path = $dist_root . DIRECTORY_SEPARATOR . $slug . '.zip';

require_once $root . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'sync-plugin-meta.php';
if (run_sync_plugin_meta(array('sync-plugin-meta.php')) !== 0) {
    throw new RuntimeException('Failed to synchronize plugin metadata.');
}

recreate_directory($dist_dir);
delete_file_if_exists($zip_path);

$files_to_copy = array(
    'markdown-upload-importer.php',
    'composer.json',
    'composer.lock',
    'readme.txt',
);

$directories_to_copy = array(
    'includes',
    'languages',
    'vendor',
);

foreach ($files_to_copy as $relative_path) {
    copy_file(
        $root . DIRECTORY_SEPARATOR . $relative_path,
        $dist_dir . DIRECTORY_SEPARATOR . $relative_path
    );
}

foreach ($directories_to_copy as $relative_path) {
    if (!is_dir($root . DIRECTORY_SEPARATOR . $relative_path)) {
        continue;
    }

    copy_directory(
        $root . DIRECTORY_SEPARATOR . $relative_path,
        $dist_dir . DIRECTORY_SEPARATOR . $relative_path
    );
}

if (class_exists(ZipArchive::class)) {
    create_zip_archive($dist_dir, $zip_path, $slug);
    fwrite(STDOUT, "Built dist directory and ZIP archive.\n");
    fwrite(STDOUT, " - Directory: " . $dist_dir . "\n");
    fwrite(STDOUT, " - ZIP: " . $zip_path . "\n");
    exit(0);
}

fwrite(STDOUT, "Built dist directory.\n");
fwrite(STDOUT, " - Directory: " . $dist_dir . "\n");
fwrite(STDOUT, "ZipArchive is not available, so the ZIP file was not created.\n");
fwrite(STDOUT, "Use the GitHub release workflow to generate the distributable ZIP artifact.\n");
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

    if (!isset($decoded['slug']) || !is_string($decoded['slug']) || $decoded['slug'] === '') {
        throw new RuntimeException('Missing plugin metadata key: slug');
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

function copy_directory(string $source, string $destination): void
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
