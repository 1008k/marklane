<?php

use PHPUnit\Framework\TestCase;

final class AdminUploadCacheTtlTest extends TestCase
{
    private string $uploadBaseDir = '';
    private string $sourceDir = '';

    protected function setUp(): void
    {
        $suffix = uniqid('', true);
        $this->uploadBaseDir = sys_get_temp_dir() . '/marklane-ttl-uploads-' . $suffix;
        $this->sourceDir = sys_get_temp_dir() . '/marklane-ttl-source-' . $suffix;

        mkdir($this->uploadBaseDir, 0777, true);
        mkdir($this->sourceDir, 0777, true);

        $GLOBALS['Marklane_test_upload_base_dir'] = $this->uploadBaseDir;
        $GLOBALS['Marklane_test_upload_base_url'] = 'https://example.com/wp-content/uploads';
        $GLOBALS['Marklane_test_current_user_id'] = 1;
        $GLOBALS['Marklane_test_user_meta'] = array();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->uploadBaseDir);
        $this->removeDirectory($this->sourceDir);
        unset(
            $GLOBALS['Marklane_test_upload_base_dir'],
            $GLOBALS['Marklane_test_upload_base_url'],
            $GLOBALS['Marklane_test_current_user_id'],
            $GLOBALS['Marklane_test_user_meta']
        );
    }

    public function test_expired_cached_uploads_are_deleted_on_read(): void
    {
        $sourcePath = $this->sourceDir . '/sample.md';
        file_put_contents($sourcePath, "# Title\n");

        $helper = new Marklane_Admin_Upload_Helper();
        $helper->cache_uploaded_files(
            array(
                array(
                    'name' => 'sample.md',
                    'type' => 'text/markdown',
                    'tmp_name' => $sourcePath,
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($sourcePath),
                ),
            )
        );

        $cached = $helper->get_cached_uploads();
        self::assertCount(1, $cached);
        $cachedPath = (string) $cached[0]['path'];
        self::assertFileExists($cachedPath);

        $GLOBALS['Marklane_test_user_meta'][1]['marklane_cached_uploads']['updated_at'] = '2026-03-21 23:59:59';

        self::assertSame(array(), $helper->get_cached_uploads());
        self::assertFileDoesNotExist($cachedPath);
        self::assertNull(get_user_meta(1, 'marklane_cached_uploads', true));
    }

    public function test_legacy_cached_upload_is_migrated_to_ttl_cache_on_read(): void
    {
        $cachedPath = $this->uploadBaseDir . '/legacy.md';
        file_put_contents($cachedPath, "# Legacy\n");

        $legacyCachedUpload = array(
            'name' => 'legacy.md',
            'type' => 'text/markdown',
            'tmp_name' => $cachedPath,
            'path' => $cachedPath,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($cachedPath),
            'is_cached' => true,
        );
        $GLOBALS['Marklane_test_user_meta'][1]['marklane_cached_upload'] = $legacyCachedUpload;

        $helper = new Marklane_Admin_Upload_Helper();

        self::assertSame(array($legacyCachedUpload), $helper->get_cached_uploads());
        self::assertNull(get_user_meta(1, 'marklane_cached_upload', true));
        self::assertSame(
            array(
                'files' => array($legacyCachedUpload),
                'updated_at' => current_time('mysql', true),
            ),
            get_user_meta(1, 'marklane_cached_uploads', true)
        );
    }

    public function test_private_cache_root_rejects_symlink(): void
    {
        if (!function_exists('symlink')) {
            self::markTestSkipped('Symlinks are unavailable.');
        }

        $tempDir = realpath(sys_get_temp_dir());
        self::assertIsString($tempDir);
        $root = wp_normalize_path($tempDir) . '/marklane-pending-' . substr(hash('sha256', dirname(__DIR__) . '/includes'), 0, 12);

        // Preserve the existing root (possibly populated by another test) rather
        // than deleting shared cache data just to exercise the symlink rejection.
        $backup = $root . '-test-backup-' . uniqid('', true);
        $had_root = file_exists($root) || is_link($root);
        if ($had_root) {
            self::assertTrue(rename($root, $backup), 'Cannot isolate the existing cache root.');
        }

        try {
            if (!@symlink($this->uploadBaseDir, $root)) {
                self::markTestSkipped('Cannot create symlinks in this environment.');
            }
            $method = new ReflectionMethod(Marklane_Admin_Upload_Helper::class, 'get_private_cache_root');
            $method->setAccessible(true);
            self::assertSame('', $method->invoke(new Marklane_Admin_Upload_Helper()));
            self::assertTrue(is_link($root));
        } finally {
            if (is_link($root)) {
                unlink($root);
            }
            if ($had_root) {
                self::assertTrue(rename($backup, $root), 'Cannot restore the original cache root.');
            }
        }
    }

    private function removeDirectory(string $directory): void
    {
        if ($directory === '' || !is_dir($directory)) {
            return;
        }

        $items = scandir($directory);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }
}
