<?php

use PHPUnit\Framework\TestCase;

if (!function_exists('wp_tempnam')) {
    function wp_tempnam(string $filename = '', string $dir = '')
    {
        $base_dir = $dir !== '' ? $dir : sys_get_temp_dir();

        return tempnam($base_dir, 'marklane-');
    }
}

require_once dirname(__DIR__) . '/includes/class-external-markdown-input.php';

final class ExternalMarkdownInputTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $payloads = array();

    protected function tearDown(): void
    {
        foreach ($this->payloads as $payload) {
            Marklane_External_Markdown_Input::cleanup_payload($payload);
        }

        $this->payloads = array();
        remove_all_filters('marklane_max_markdown_bytes');
    }

    public function testCreatesImporterCompatibleCachedPayload(): void
    {
        $contents = "---\ntitle: Example\n---\n\n# Hello\n";
        $payload = Marklane_External_Markdown_Input::create_payload($contents, 'articles/example.md');
        $this->payloads[] = $payload;

        self::assertSame('example.md', $payload['name']);
        self::assertSame('text/markdown', $payload['type']);
        self::assertSame(UPLOAD_ERR_OK, $payload['error']);
        self::assertSame(strlen($contents), $payload['size']);
        self::assertTrue($payload['is_cached']);
        self::assertTrue($payload['marklane_external_tmp']);
        self::assertFileExists($payload['tmp_name']);
        self::assertSame($contents, file_get_contents($payload['tmp_name']));
    }

    public function testRejectsNonMarkdownFilename(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Only `.md` files can be imported.');

        Marklane_External_Markdown_Input::create_payload('# Hello', 'example.txt');
    }

    public function testRejectsConfiguredSizeLimit(): void
    {
        add_filter(
            'marklane_max_markdown_bytes',
            static fn (): int => 4
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The Markdown file exceeds the configured size limit.');

        Marklane_External_Markdown_Input::create_payload('12345', 'example.md');
    }

    public function testRejectsNullByte(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The Markdown file must not contain NUL bytes.');

        Marklane_External_Markdown_Input::create_payload("# Hello\0world", 'example.md');
    }

    public function testRejectsInvalidUtf8(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The Markdown file must be valid UTF-8.');

        Marklane_External_Markdown_Input::create_payload("\xC3\x28", 'example.md');
    }

    public function testCleanupDeletesTemporaryFile(): void
    {
        $payload = Marklane_External_Markdown_Input::create_payload('# Hello', 'example.md');
        $path = $payload['tmp_name'];

        self::assertFileExists($path);
        Marklane_External_Markdown_Input::cleanup_payload($payload);
        self::assertFileDoesNotExist($path);
    }

    public function testCleanupIgnoresUnmarkedPayload(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'marklane-foreign-');
        self::assertIsString($path);
        self::assertFileExists($path);

        Marklane_External_Markdown_Input::cleanup_payload(array('tmp_name' => $path));

        self::assertFileExists($path);
        unlink($path);
    }
}
