<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/functions-upload.php';

final class UploadMimeTest extends TestCase
{
    /** @var array<int, string> */
    private array $temporary_files = array();

    protected function tearDown(): void
    {
        foreach ($this->temporary_files as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }

        remove_all_filters('marklane_max_markdown_bytes');
        $this->temporary_files = array();
    }

    public function test_it_registers_markdown_mime_types(): void
    {
        $mimes = marklane_add_markdown_to_upload_mimes(array('txt' => 'text/plain'));

        self::assertSame('text/plain|text/markdown|text/x-markdown', $mimes['md']);
        self::assertSame('text/plain', $mimes['txt']);
    }

    public function test_non_markdown_filetype_data_is_not_changed(): void
    {
        $data = array('ext' => 'txt', 'type' => 'text/plain');

        self::assertSame($data, marklane_fix_markdown_filetype($data, '/missing/file.txt', 'file.txt'));
    }

    public function test_valid_utf8_markdown_file_is_accepted(): void
    {
        $file = $this->create_temporary_file("# 見出し\n\n本文です。\n");

        self::assertSame(
            array('ext' => 'md', 'type' => 'text/markdown'),
            marklane_fix_markdown_filetype(array('ext' => false, 'type' => false), $file, 'article.md')
        );
    }

    public function test_markdown_larger_than_configured_limit_is_not_read_for_mime_override(): void
    {
        add_filter('marklane_max_markdown_bytes', static fn (): int => 8);
        $file = $this->create_temporary_file(str_repeat('a', 9));
        $data = array('ext' => false, 'type' => false);

        self::assertSame($data, marklane_fix_markdown_filetype($data, $file, 'large.md'));
    }

    public function test_binary_file_with_markdown_extension_is_not_force_accepted(): void
    {
        $file = $this->create_temporary_file("GIF89a\0binary");
        $data = array('ext' => false, 'type' => false);

        self::assertSame($data, marklane_fix_markdown_filetype($data, $file, 'image.md'));
    }

    public function test_invalid_utf8_file_with_markdown_extension_is_not_force_accepted(): void
    {
        $file = $this->create_temporary_file("\xFF\xFEinvalid");
        $data = array('ext' => false, 'type' => false);

        self::assertSame($data, marklane_fix_markdown_filetype($data, $file, 'invalid.md'));
    }

    public function test_missing_markdown_file_is_not_force_accepted(): void
    {
        $data = array('ext' => false, 'type' => false);

        self::assertSame($data, marklane_fix_markdown_filetype($data, '/missing/article.md', 'article.md'));
    }

    private function create_temporary_file(string $contents): string
    {
        $file = tempnam(sys_get_temp_dir(), 'marklane-upload-');
        self::assertIsString($file);
        file_put_contents($file, $contents);
        $this->temporary_files[] = $file;

        return $file;
    }
}
