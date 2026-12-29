<?php

use PHPUnit\Framework\TestCase;

final class FrontmatterParserTest extends TestCase
{
    public function test_it_parses_frontmatter_and_markdown(): void
    {
        $parser = new Marklane_Frontmatter_Parser();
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

    public function test_it_allows_missing_frontmatter(): void
    {
        $parser = new Marklane_Frontmatter_Parser();
        $result = $parser->parse_string("# Missing\n");

        self::assertSame(array(), $result['frontmatter']);
        self::assertSame("# Missing\n", $result['markdown']);
    }

    public function test_it_preserves_plain_iso8601_date_as_string(): void
    {
        $parser = new Marklane_Frontmatter_Parser();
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

    public function test_it_rejects_excessively_nested_yaml(): void
    {
        $parser = new Marklane_Frontmatter_Parser();
        $nested = str_repeat('[', 150) . 'value' . str_repeat(']', 150);
        $this->expectException(RuntimeException::class);
        $parser->parse_string("---\nitems: " . $nested . "\n---\nBody");
    }

    public function test_it_can_ignore_invalid_frontmatter_when_recovery_is_enabled(): void
    {
        $parser = new Marklane_Frontmatter_Parser();
        $result = $parser->parse_string(
            <<<MD
            ---
            title: Broken
            slug: [oops
            ---
            # Heading
            Body
            MD,
            true
        );

        self::assertSame(array(), $result['frontmatter']);
        self::assertTrue($result['frontmatter_recovery']);
        self::assertStringContainsString('# Heading', $result['markdown']);
    }

    public function test_it_parses_empty_frontmatter_without_swallowing_horizontal_rule(): void
    {
        $parser = new Marklane_Frontmatter_Parser();
        $result = $parser->parse_string(
            <<<MD
            ---
            ---
            # Heading

            ---

            After
            MD
        );

        self::assertSame(array(), $result['frontmatter']);
        self::assertFalse($result['frontmatter_recovery']);
        self::assertSame("# Heading\n\n---\n\nAfter", $result['markdown']);
    }
}
