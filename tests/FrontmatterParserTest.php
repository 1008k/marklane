<?php

use PHPUnit\Framework\TestCase;

final class FrontmatterParserTest extends TestCase
{
    public function test_it_parses_frontmatter_and_markdown(): void
    {
        $parser = new MUI_Frontmatter_Parser();
        $result = $parser->parse_string(
            <<<MD
            ---
            title: Hello
            slug: hello
            category:
              - wordpress
              - plugin
            excerpt: Summary
            ---
            # Heading
            Body
            MD
        );

        self::assertSame('Hello', $result['frontmatter']['title']);
        self::assertStringContainsString('# Heading', $result['markdown']);
    }

    public function test_it_rejects_missing_frontmatter(): void
    {
        $parser = new MUI_Frontmatter_Parser();

        $this->expectException(RuntimeException::class);
        $parser->parse_string("# Missing\n");
    }

    public function test_it_preserves_plain_iso8601_date_as_string(): void
    {
        $parser = new MUI_Frontmatter_Parser();
        $result = $parser->parse_string(
            <<<MD
            ---
            title: Hello
            slug: hello
            date: 2026-03-27T18:45:00
            ---
            Body
            MD
        );

        self::assertSame('2026-03-27T18:45:00', $result['frontmatter']['date']);
    }
}
