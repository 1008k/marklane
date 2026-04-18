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
    if (str_starts_with($relative_path, 'vendor/bin/')) {
        return true;
    }

    if (should_skip_vendor_support_path($relative_path)) {
        return true;
    }

    foreach ($skip_prefixes as $prefix) {
        if (str_starts_with($relative_path, $prefix)) {
            return true;
        }
    }

    return false;
}

function should_skip_vendor_support_path(string $relative_path): bool
{
    if (!str_starts_with($relative_path, 'vendor/')) {
        return false;
    }

    $normalized_path = str_replace('\\', '/', $relative_path);
    $segments = explode('/', $normalized_path);

    foreach ($segments as $segment) {
        if (in_array($segment, array('test', 'tests', 'doc', 'docs', 'example', 'examples', 'benchmark', 'benchmarks', '.github'), true)) {
            return true;
        }
    }

    $basename = basename($normalized_path);
    $lower_basename = strtolower($basename);

    if (in_array($lower_basename, array('composer.json', '.editorconfig', '.gitattributes', '.gitignore', 'makefile'), true)) {
        return true;
    }

    if (str_starts_with($lower_basename, 'phpunit.xml')) {
        return true;
    }

    if (pathinfo($lower_basename, PATHINFO_EXTENSION) === 'md') {
        return true;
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
    $requested = 'all';
    $free_meta = load_build_meta($root . DIRECTORY_SEPARATOR . 'plugin-meta.json');
    $pro_meta = load_build_meta($root . DIRECTORY_SEPARATOR . 'pro' . DIRECTORY_SEPARATOR . 'plugin-meta.json');

    foreach ($argv as $argument) {
        if (str_starts_with($argument, '--variant=')) {
            $requested = substr($argument, strlen('--variant='));
        }
    }

    $variants = array(
        'free' => array(
            'name' => 'free',
            'plugin_slug' => $free_meta['slug'],
            'source_dir' => $root,
            'dist_dir' => $dist_root . DIRECTORY_SEPARATOR . $free_meta['slug'],
            'zip_path' => $dist_root . DIRECTORY_SEPARATOR . $free_meta['slug'] . '.zip',
            'skip_prefixes' => array(
                'pro/',
            ),
            'files_to_copy' => array(
                'LICENSE',
                $free_meta['bootstrapFile'],
                'composer.json',
                'composer.lock',
            ),
            'directories_to_copy' => array(
                'includes',
                'languages',
                'vendor',
            ),
            'readme_source' => 'readme.txt',
        ),
        'pro' => array(
            'name' => 'pro',
            'plugin_slug' => $pro_meta['slug'],
            'source_dir' => $root . DIRECTORY_SEPARATOR . 'pro',
            'dist_dir' => $dist_root . DIRECTORY_SEPARATOR . 'pro' . DIRECTORY_SEPARATOR . $pro_meta['slug'],
            'zip_path' => $dist_root . DIRECTORY_SEPARATOR . 'pro' . DIRECTORY_SEPARATOR . $pro_meta['slug'] . '.zip',
            'skip_prefixes' => array(),
            'files_to_copy' => array(
                'LICENSE',
                $pro_meta['bootstrapFile'],
            ),
            'directories_to_copy' => array(
                'includes',
            ),
            'readme_source' => 'readme.txt',
        ),
    );

    if ($requested === 'all') {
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
    $distribution_skip_prefixes = array_merge(
        $variant['skip_prefixes'],
        load_distribution_dev_skip_prefixes($root . DIRECTORY_SEPARATOR . 'vendor')
    );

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
            $distribution_skip_prefixes
        );
    }

    if (in_array('vendor', $variant['directories_to_copy'], true)) {
        rewrite_distribution_autoloader(
            $root . DIRECTORY_SEPARATOR . 'vendor',
            $variant['dist_dir'] . DIRECTORY_SEPARATOR . 'vendor'
        );

        prune_distribution_dev_packages(
            $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'composer' . DIRECTORY_SEPARATOR . 'installed.php',
            $variant['dist_dir'] . DIRECTORY_SEPARATOR . 'vendor'
        );
    }

    if (class_exists(ZipArchive::class)) {
        create_zip_archive($variant['dist_dir'], $variant['zip_path'], $variant['plugin_slug']);
        fwrite(STDOUT, sprintf("Built %s dist directory and ZIP archive.\n", strtoupper($variant['name'])));
        fwrite(STDOUT, " - Directory: " . $variant['dist_dir'] . "\n");
        fwrite(STDOUT, " - ZIP: " . $variant['zip_path'] . "\n");
        return;
    }

    fwrite(STDOUT, sprintf("Built %s dist directory.\n", strtoupper($variant['name'])));
    fwrite(STDOUT, " - Directory: " . $variant['dist_dir'] . "\n");
}

function rewrite_distribution_autoloader(string $source_vendor_dir, string $dist_vendor_dir): void
{
    $source_composer_dir = $source_vendor_dir . DIRECTORY_SEPARATOR . 'composer';
    $dist_composer_dir = $dist_vendor_dir . DIRECTORY_SEPARATOR . 'composer';

    write_php_file(
        $dist_vendor_dir . DIRECTORY_SEPARATOR . 'autoload.php',
        build_distribution_vendor_autoload_php()
    );

    write_php_file(
        $dist_composer_dir . DIRECTORY_SEPARATOR . 'autoload_real.php',
        build_distribution_autoload_real_php()
    );

    write_php_file(
        $dist_composer_dir . DIRECTORY_SEPARATOR . 'autoload_files.php',
        build_distribution_autoload_files_php(
            load_composer_map($source_composer_dir . DIRECTORY_SEPARATOR . 'autoload_files.php'),
            $source_vendor_dir,
            $dist_vendor_dir
        )
    );

    write_php_file(
        $dist_composer_dir . DIRECTORY_SEPARATOR . 'autoload_psr4.php',
        build_distribution_autoload_psr4_php(
            load_composer_map($source_composer_dir . DIRECTORY_SEPARATOR . 'autoload_psr4.php'),
            $source_vendor_dir,
            $dist_vendor_dir
        )
    );

    write_php_file(
        $dist_composer_dir . DIRECTORY_SEPARATOR . 'autoload_classmap.php',
        build_distribution_autoload_classmap_php(
            load_composer_map($source_composer_dir . DIRECTORY_SEPARATOR . 'autoload_classmap.php'),
            $source_vendor_dir,
            $dist_vendor_dir
        )
    );

    write_php_file(
        $dist_composer_dir . DIRECTORY_SEPARATOR . 'autoload_namespaces.php',
        build_distribution_empty_map_php('autoload_namespaces.php')
    );

    delete_file_if_exists($dist_composer_dir . DIRECTORY_SEPARATOR . 'autoload_static.php');

    rewrite_distribution_installed_metadata($source_composer_dir, $dist_vendor_dir);
}

/**
 * @return array<mixed>
 */
function load_composer_map(string $file_path): array
{
    $map = require $file_path;
    if (!is_array($map)) {
        throw new RuntimeException('Failed to load Composer map: ' . $file_path);
    }

    return $map;
}

/**
 * @param array<string, string> $map
 */
function build_distribution_autoload_files_php(array $map, string $source_vendor_dir, string $dist_vendor_dir): string
{
    $entries = array();

    foreach ($map as $identifier => $path) {
        if (!is_string($path) || !file_exists($path) || !distribution_path_exists($path, $source_vendor_dir, $dist_vendor_dir)) {
            continue;
        }

        $entries[$identifier] = build_vendor_expression($path, $source_vendor_dir);
    }

    return render_php_map_file('autoload_files.php', $entries, false);
}

/**
 * @param array<string, array<int, string>> $map
 */
function build_distribution_autoload_psr4_php(array $map, string $source_vendor_dir, string $dist_vendor_dir): string
{
    $entries = array();

    foreach ($map as $prefix => $paths) {
        if (!is_array($paths)) {
            continue;
        }

        $valid_paths = array();
        foreach ($paths as $path) {
            if (!is_string($path) || !file_exists($path) || !distribution_path_exists($path, $source_vendor_dir, $dist_vendor_dir)) {
                continue;
            }

            $valid_paths[] = build_vendor_expression($path, $source_vendor_dir);
        }

        if ($valid_paths === array()) {
            continue;
        }

        $entries[$prefix] = $valid_paths;
    }

    return render_php_map_file('autoload_psr4.php', $entries, true);
}

/**
 * @param array<string, string> $map
 */
function build_distribution_autoload_classmap_php(array $map, string $source_vendor_dir, string $dist_vendor_dir): string
{
    $source_base_dir = dirname($source_vendor_dir);
    $entries = array();

    foreach ($map as $class => $path) {
        if (!is_string($path) || !file_exists($path) || !distribution_path_exists($path, $source_vendor_dir, $dist_vendor_dir)) {
            continue;
        }

        $entries[$class] = build_path_expression($path, $source_vendor_dir, $source_base_dir);
    }

    return render_php_map_file('autoload_classmap.php', $entries, false);
}

function distribution_path_exists(string $source_path, string $source_vendor_dir, string $dist_vendor_dir): bool
{
    $normalized_source_path = str_replace('\\', '/', $source_path);
    $normalized_source_vendor_dir = str_replace('\\', '/', $source_vendor_dir);

    if (str_starts_with($normalized_source_path, $normalized_source_vendor_dir)) {
        $relative_path = substr($normalized_source_path, strlen($normalized_source_vendor_dir));
        return file_exists($dist_vendor_dir . str_replace('/', DIRECTORY_SEPARATOR, $relative_path));
    }

    return file_exists($source_path);
}

function build_distribution_vendor_autoload_php(): string
{
    return <<<'PHP'
<?php

require_once __DIR__ . '/composer/autoload_real.php';

return ComposerAutoloaderInitDistribution::getLoader();
PHP;
}

function build_distribution_autoload_real_php(): string
{
    return <<<'PHP'
<?php

class ComposerAutoloaderInitDistribution
{
    /** @var \Composer\Autoload\ClassLoader|null */
    private static $loader = null;

    public static function loadClassLoader($class)
    {
        if ('Composer\\Autoload\\ClassLoader' === $class && !class_exists('Composer\\Autoload\\ClassLoader', false)) {
            require __DIR__ . '/ClassLoader.php';
        }
    }

    /**
     * @return \Composer\Autoload\ClassLoader
     */
    public static function getLoader()
    {
        if (null !== self::$loader) {
            return self::$loader;
        }

        require __DIR__ . '/platform_check.php';

        spl_autoload_register(array('ComposerAutoloaderInitDistribution', 'loadClassLoader'), true, true);

        $loader = new \Composer\Autoload\ClassLoader(dirname(__DIR__));
        spl_autoload_unregister(array('ComposerAutoloaderInitDistribution', 'loadClassLoader'));

        $namespaces = require __DIR__ . '/autoload_namespaces.php';
        foreach ($namespaces as $prefix => $paths) {
            $loader->set($prefix, $paths);
        }

        $psr4 = require __DIR__ . '/autoload_psr4.php';
        foreach ($psr4 as $prefix => $paths) {
            $loader->setPsr4($prefix, $paths);
        }

        $classMap = require __DIR__ . '/autoload_classmap.php';
        if ($classMap !== array()) {
            $loader->addClassMap($classMap);
        }

        $loader->register(true);

        $filesToLoad = require __DIR__ . '/autoload_files.php';
        foreach ($filesToLoad as $fileIdentifier => $file) {
            if (!empty($GLOBALS['__composer_autoload_files'][$fileIdentifier])) {
                continue;
            }

            $GLOBALS['__composer_autoload_files'][$fileIdentifier] = true;
            require $file;
        }

        self::$loader = $loader;

        return $loader;
    }
}
PHP;
}

function build_distribution_empty_map_php(string $label): string
{
    return sprintf(
        "<?php\n\n// %s @generated by distribution build\n\nreturn array(\n);\n",
        $label
    );
}

/**
 * @param array<string, string|array<int, string>> $entries
 */
function render_php_map_file(string $label, array $entries, bool $nested_arrays): string
{
    $lines = array(
        '<?php',
        '',
        sprintf('// %s @generated by distribution build', $label),
        '',
        '$vendorDir = dirname(__DIR__);',
        '$baseDir = dirname($vendorDir);',
        '',
        'return array(',
    );

    foreach ($entries as $key => $value) {
        if ($nested_arrays) {
            $lines[] = sprintf("    %s => array(%s),", var_export($key, true), implode(', ', $value));
            continue;
        }

        $lines[] = sprintf("    %s => %s,", var_export($key, true), $value);
    }

    $lines[] = ');';
    $lines[] = '';

    return implode("\n", $lines);
}

function build_vendor_expression(string $path, string $source_vendor_dir): string
{
    $source_base_dir = dirname($source_vendor_dir);

    return build_path_expression($path, $source_vendor_dir, $source_base_dir);
}

function build_path_expression(string $path, string $source_vendor_dir, string $source_base_dir): string
{
    $normalized_path = str_replace('\\', '/', $path);
    $normalized_vendor_dir = str_replace('\\', '/', $source_vendor_dir);
    $normalized_base_dir = str_replace('\\', '/', $source_base_dir);

    if (str_starts_with($normalized_path, $normalized_vendor_dir)) {
        return '$vendorDir . ' . var_export(substr($normalized_path, strlen($normalized_vendor_dir)), true);
    }

    if (str_starts_with($normalized_path, $normalized_base_dir)) {
        return '$baseDir . ' . var_export(substr($normalized_path, strlen($normalized_base_dir)), true);
    }

    throw new RuntimeException('Unsupported Composer path: ' . $path);
}

function rewrite_distribution_installed_metadata(string $source_composer_dir, string $dist_vendor_dir): void
{
    $source_installed_php = require $source_composer_dir . DIRECTORY_SEPARATOR . 'installed.php';
    if (!is_array($source_installed_php) || !isset($source_installed_php['versions']) || !is_array($source_installed_php['versions'])) {
        throw new RuntimeException('Failed to load Composer installed.php metadata.');
    }

    $filtered_versions = array();

    foreach ($source_installed_php['versions'] as $package => $metadata) {
        if ($package === $source_installed_php['root']['name']) {
            $filtered_versions[$package] = $metadata;
            continue;
        }

        if (!is_array($metadata)) {
            continue;
        }

        if (!empty($metadata['dev_requirement'])) {
            continue;
        }

        $install_path = $metadata['install_path'] ?? null;
        if (!is_string($install_path) || !is_dir($install_path)) {
            continue;
        }

        $filtered_versions[$package] = $metadata;
    }

    $source_installed_php['versions'] = $filtered_versions;

    $dist_installed_php = "<?php return " . var_export($source_installed_php, true) . ";\n";
    write_php_file(
        $dist_vendor_dir . DIRECTORY_SEPARATOR . 'composer' . DIRECTORY_SEPARATOR . 'installed.php',
        $dist_installed_php
    );

    $source_installed_json = json_decode(
        build_read_file($source_composer_dir . DIRECTORY_SEPARATOR . 'installed.json'),
        true
    );

    if (!is_array($source_installed_json) || !isset($source_installed_json['packages']) || !is_array($source_installed_json['packages'])) {
        throw new RuntimeException('Failed to load Composer installed.json metadata.');
    }

    $source_packages = $source_installed_json['packages'];
    $filtered_packages = array();

    foreach ($source_packages as $package) {
        if (!is_array($package)) {
            continue;
        }

        if (!empty($package['dev_requirement'])) {
            continue;
        }

        $install_path = $package['install-path'] ?? null;
        if (!is_string($install_path)) {
            continue;
        }

        $package_path = realpath($source_composer_dir . DIRECTORY_SEPARATOR . $install_path);
        if ($package_path === false || !is_dir($package_path)) {
            continue;
        }

        $filtered_packages[] = $package;
    }

    $source_installed_json['packages'] = $filtered_packages;

    write_php_file(
        $dist_vendor_dir . DIRECTORY_SEPARATOR . 'composer' . DIRECTORY_SEPARATOR . 'installed.json',
        json_encode($source_installed_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
    );
}

/**
 * @return array<int, string>
 */
function load_distribution_dev_skip_prefixes(string $source_vendor_dir): array
{
    $installed_php_path = $source_vendor_dir . DIRECTORY_SEPARATOR . 'composer' . DIRECTORY_SEPARATOR . 'installed.php';
    if (!file_exists($installed_php_path)) {
        return array();
    }

    $installed_php = require $installed_php_path;
    if (!is_array($installed_php) || !isset($installed_php['versions']) || !is_array($installed_php['versions'])) {
        return array();
    }

    $skip_prefixes = array();
    foreach ($installed_php['versions'] as $package => $metadata) {
        if (!is_array($metadata) || empty($metadata['dev_requirement'])) {
            continue;
        }

        $install_path = $metadata['install_path'] ?? null;
        if (!is_string($install_path) || $install_path === '') {
            continue;
        }

        $resolved_install_path = realpath($install_path);
        if ($resolved_install_path === false) {
            continue;
        }

        $normalized_install_path = str_replace('\\', '/', $resolved_install_path);
        $normalized_vendor_dir = str_replace('\\', '/', realpath($source_vendor_dir) ?: $source_vendor_dir);
        if (!str_starts_with($normalized_install_path, $normalized_vendor_dir)) {
            continue;
        }

        $relative_path = trim(substr($normalized_install_path, strlen($normalized_vendor_dir)), '/');
        if ($relative_path === '' || $relative_path === 'composer') {
            continue;
        }

        $skip_prefixes[] = 'vendor/' . $relative_path;
    }

    return array_values(array_unique($skip_prefixes));
}

function prune_distribution_dev_packages(string $installed_php_path, string $dist_vendor_dir): void
{
    if (!file_exists($installed_php_path)) {
        return;
    }

    $installed_php = require $installed_php_path;
    if (!is_array($installed_php) || !isset($installed_php['versions']) || !is_array($installed_php['versions'])) {
        return;
    }

    foreach ($installed_php['versions'] as $package => $metadata) {
        if (!is_array($metadata) || empty($metadata['dev_requirement']) || !is_string($package)) {
            continue;
        }

        if (!str_contains($package, '/')) {
            continue;
        }

        $package_dir = $dist_vendor_dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $package);
        if (!is_dir($package_dir)) {
            continue;
        }

        delete_directory($package_dir);
    }
}

function write_php_file(string $file_path, string $contents): void
{
    $directory = dirname($file_path);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException('Failed to create directory: ' . $directory);
    }

    if (file_put_contents($file_path, $contents) === false) {
        throw new RuntimeException('Failed to write file: ' . $file_path);
    }
}
