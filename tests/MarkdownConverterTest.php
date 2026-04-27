<?php

use PHPUnit\Framework\TestCase;

final class MarkdownConverterTest extends TestCase
{
    protected function tearDown(): void
    {
        remove_all_filters('marklane_enable_markdown_compatibility_preprocessing');
        remove_all_filters('marklane_markdown_compatibility_strong_boundary_pattern');
    }

    public function test_it_converts_japanese_strong_text_followed_by_japanese_text(): void
    {
        add_filter('marklane_enable_markdown_compatibility_preprocessing', static fn (): bool => true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert('など、**「0から1を生み出す、あるいは1から10へ一気に拡張する」**場面では');

        self::assertStringContainsString(
            '<strong>「0から1を生み出す、あるいは1から10へ一気に拡張する」</strong>場面',
            $result['html']
        );
        self::assertStringNotContainsString('**「0から1', $result['html']);
    }

    public function test_it_keeps_markdown_inside_adjusted_strong_text(): void
    {
        add_filter('marklane_enable_markdown_compatibility_preprocessing', static fn (): bool => true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert('特に**「*新規*は5.5」**場面では');

        self::assertStringContainsString('<strong>「<em>新規</em>は5.5」</strong>場面', $result['html']);
    }

    public function test_it_does_not_adjust_code_spans_or_fenced_code_blocks(): void
    {
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            `**「新規」**場面`

            ```md
            **「新規」**場面
            ```
            MD
        );

        self::assertStringContainsString('<code>**「新規」**場面</code>', $result['html']);
        self::assertStringContainsString('**「新規」**場面', $result['html']);
    }

    public function test_markdown_compatibility_preprocessing_is_disabled_by_default(): void
    {
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert('など、**「新規」**場面では');

        self::assertStringContainsString('**「新規」**場面', $result['html']);
    }

    public function test_cjk_strong_emphasis_boundary_pattern_can_be_customized(): void
    {
        add_filter('marklane_enable_markdown_compatibility_preprocessing', static fn (): bool => true);
        add_filter(
            'marklane_markdown_compatibility_strong_boundary_pattern',
            static fn (): string => '/(?<!\*)\*\*((?=\S)(?:(?!\*\*)[^\n])*?）)\*\*(?=[\p{L}\p{N}])/u'
        );
        $converter = new Marklane_Markdown_Converter();

        $bracket_result = $converter->convert('これは**（補足）**です');
        $quote_result = $converter->convert('これは**「補足」**です');

        self::assertStringContainsString('<strong>（補足）</strong>です', $bracket_result['html']);
        self::assertStringContainsString('**「補足」**です', $quote_result['html']);
    }

    public function test_invalid_custom_cjk_strong_emphasis_pattern_is_ignored(): void
    {
        add_filter('marklane_enable_markdown_compatibility_preprocessing', static fn (): bool => true);
        add_filter('marklane_markdown_compatibility_strong_boundary_pattern', static fn (): string => '/[/');
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert('など、**「新規」**場面では');

        self::assertStringContainsString('**「新規」**場面', $result['html']);
    }
}
