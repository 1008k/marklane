<?php

use PHPUnit\Framework\TestCase;

final class AdminUploadHelperTest extends TestCase
{
    private string $uploadBaseDir = '';
    private string $sourceDir = '';
    private Marklane_Admin_Upload_Helper $helper;

    protected function setUp(): void
    {
        $suffix = uniqid('', true);
        $this->uploadBaseDir = sys_get_temp_dir() . '/mui-helper-uploads-' . $suffix;
        $this->sourceDir = sys_get_temp_dir() . '/mui-helper-source-' . $suffix;

        mkdir($this->uploadBaseDir, 0777, true);
        mkdir($this->sourceDir, 0777, true);

        $GLOBALS['Marklane_test_upload_base_dir'] = $this->uploadBaseDir;
        $GLOBALS['Marklane_test_upload_base_url'] = 'https://example.com/wp-content/uploads';
        $GLOBALS['Marklane_test_current_user_id'] = 1;
        $GLOBALS['Marklane_test_user_meta'] = array();

        $this->helper = new Marklane_Admin_Upload_Helper();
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

    public function testCacheUploadedFilesReturnsCachedMarkdownUpload(): void
    {
        $markdownPath = $this->createSourceFile('sample.md', "# Title\n");
        $imagePath = $this->createSourceFile('hero.jpg', 'image-bytes');

        $this->helper->cache_uploaded_files(
            array(
                $this->buildUpload('sample.md', $markdownPath, 'text/markdown'),
                $this->buildUpload('hero.jpg', $imagePath, 'image/jpeg'),
            )
        );

        $cachedUploads = $this->helper->get_cached_uploads();
        $cachedMarkdown = $this->helper->get_cached_markdown_upload($cachedUploads);

        $this->assertCount(2, $cachedUploads);
        $this->assertSame('sample.md', $cachedMarkdown['name']);
        $this->assertNotSame($markdownPath, $cachedMarkdown['path']);
        $this->assertFileExists($cachedMarkdown['path']);
        $this->assertTrue((bool) $cachedMarkdown['is_cached']);
    }

    public function testSplitUploadedFilesByRoleSeparatesMarkdownAndAssets(): void
    {
        $result = $this->helper->split_uploaded_files_by_role(
            array(
                array('name' => 'post.md'),
                array('name' => 'hero.webp'),
                array('name' => 'notes.txt'),
                array('name' => 'gallery/image.png'),
            )
        );

        $this->assertSame(array('post.md'), array_column($result['markdown_files'], 'name'));
        $this->assertSame(array('hero.webp', 'gallery/image.png'), array_column($result['asset_files'], 'name'));
    }

    public function testCountSupportingAssetsIgnoresMarkdownFiles(): void
    {
        $count = $this->helper->count_supporting_assets(
            array(
                array('name' => 'post.md'),
                array('name' => 'hero.jpg'),
                array('name' => 'diagram.svg'),
                array('name' => 'notes.txt'),
            )
        );

        $this->assertSame(1, $count);
    }

    public function testCacheUploadedFilesSkipsDisallowedExtensions(): void
    {
        $markdownPath = $this->createSourceFile('sample.md', "# Title\n");
        $phpPath = $this->createSourceFile('shell.php', '<?php echo "no";');

        $this->helper->cache_uploaded_files(
            array(
                $this->buildUpload('sample.md', $markdownPath, 'text/markdown'),
                $this->buildUpload('shell.php', $phpPath, 'application/x-httpd-php'),
            )
        );

        $cachedUploads = $this->helper->get_cached_uploads();

        $this->assertSame(array('sample.md'), array_column($cachedUploads, 'name'));
    }

    public function testClearCachedUploadsRemovesEmptyPendingDirectories(): void
    {
        $markdownPath = $this->createSourceFile('sample.md', "# Title\n");

        $this->helper->cache_uploaded_files(
            array(
                $this->buildUpload('sample.md', $markdownPath, 'text/markdown'),
            )
        );

        $cachedUploads = $this->helper->get_cached_uploads();
        $this->assertCount(1, $cachedUploads);

        $cacheDirectory = dirname((string) $cachedUploads[0]['path']);
        $cacheRoot = dirname($cacheDirectory);
        $this->assertStringStartsNotWith($this->uploadBaseDir, $cacheDirectory);

        $this->assertDirectoryExists($cacheDirectory);
        $this->assertDirectoryExists($cacheRoot);

        $this->helper->clear_cached_uploads();

        $this->assertDirectoryDoesNotExist($cacheDirectory);
        $this->assertDirectoryExists($cacheRoot);
    }

    public function testStageSupportingAssetsSkipsExistingMediaLibraryAttachments(): void
    {
        $imagePath = $this->createSourceFile('hero.jpg', 'image-bytes');
        $GLOBALS['Marklane_test_next_attachment_id'] = 800;

        $attachmentIds = $this->helper->stage_supporting_assets(
            array(
                array(
                    'name' => 'hero.jpg',
                    'tmp_name' => $imagePath,
                    'type' => 'image/jpeg',
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($imagePath),
                    'attachment_id' => 701,
                    'is_existing_attachment' => true,
                ),
            )
        );

        $this->assertSame(array(), $attachmentIds);
        $this->assertSame(800, $GLOBALS['Marklane_test_next_attachment_id']);
    }

    private function createSourceFile(string $filename, string $contents): string
    {
        $path = $this->sourceDir . '/' . $filename;
        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildUpload(string $name, string $tmpName, string $type): array
    {
        return array(
            'name' => $name,
            'type' => $type,
            'tmp_name' => $tmpName,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmpName),
        );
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
