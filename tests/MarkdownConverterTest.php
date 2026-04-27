<?php

use PHPUnit\Framework\TestCase;

final class MarkdownConverterTest extends TestCase
{
    public function test_it_converts_japanese_strong_text_followed_by_japanese_text(): void
    {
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
}
