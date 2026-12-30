<?php

use PHPUnit\Framework\TestCase;

final class MarkdownConverterTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['Marklane_test_options']);
        remove_all_filters('marklane_enable_markdown_compatibility_preprocessing');
        remove_all_filters('marklane_markdown_compatibility_strong_boundary_pattern');
        remove_all_filters('marklane_enable_extended_markdown');
        remove_all_filters('marklane_extended_markdown_profiles');
        remove_all_filters('marklane_enable_math');
    }

    public function test_only_real_unresolved_relative_images_produce_warnings(): void
    {
        $converter = new Marklane_Markdown_Converter();
        $markdown = "`![Code](./missing.jpg)`\n\n![External](//example.com/image.jpg)";
        $result = $converter->convert($markdown);
        self::assertSame(array(), $result['warnings']);

        $result = $converter->convert($markdown . "\n\n![Actual](./missing.jpg)\n\n![Other](./other.jpg)");
        self::assertSame(array('Some relative image paths could not be resolved automatically.'), $result['warnings']);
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

    public function test_extended_markdown_is_disabled_by_default(): void
    {
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            > [!NOTE]
            > Remember this.
            MD
        );

        self::assertStringContainsString('[!NOTE]', $result['html']);
        self::assertStringNotContainsString('marklane-callout', $result['html']);
    }

    public function test_it_converts_blockquote_alerts_when_extended_markdown_is_enabled(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            > [!WARNING] Check this
            > Use **carefully**.
            MD
        );

        self::assertStringContainsString('<blockquote class="marklane-callout marklane-callout-warning">', $result['html']);
        self::assertStringContainsString('<div class="marklane-callout__title">Check this</div>', $result['html']);
        self::assertStringNotContainsString('[!WARNING]', $result['html']);
        self::assertStringContainsString('Check this', $result['html']);
        self::assertStringContainsString('<strong>carefully</strong>', $result['html']);
    }

    public function test_it_converts_note_alerts_with_default_titles_when_extended_markdown_is_enabled(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            > [!NOTE]
            > Remember this.
            MD
        );

        self::assertStringContainsString('<blockquote class="marklane-callout marklane-callout-note">', $result['html']);
        self::assertStringNotContainsString('marklane-callout__type', $result['html']);
        self::assertStringNotContainsString('<div class="marklane-callout__title">Note</div>', $result['html']);
        self::assertStringContainsString('<p>Remember this.</p>', $result['html']);
        self::assertStringNotContainsString('[!NOTE]', $result['html']);
    }

    public function test_it_preserves_images_in_untitled_callouts(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            "> [!NOTE]\n> ![Diagram](diagram.png)"
        );

        self::assertStringContainsString('marklane-callout-note', $result['html']);
        self::assertStringContainsString('<img', $result['html']);
        self::assertStringContainsString('diagram.png', $result['html']);
    }

    public function test_it_converts_display_math_blocks_when_math_rendering_is_enabled(): void
    {
        Marklane_Math_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<'MD'
            $$
            \text{円換算支払額} = \text{決済外貨額} \times \text{基準為替レート} \times (1 + \text{海外事務手数料率})
            $$
            MD
        );

        self::assertStringContainsString('<div class="marklane-math">', $result['html']);
        self::assertStringContainsString('\text{円換算支払額}', $result['html']);
        self::assertStringNotContainsString('<p>$$', $result['html']);
    }

    public function test_it_converts_single_line_display_math_blocks_when_math_rendering_is_enabled(): void
    {
        Marklane_Math_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<'MD'
            $$\text{円換算支払額} = \text{決済外貨額} \times \text{基準為替レート}$$
            MD
        );

        self::assertStringContainsString('<div class="marklane-math">', $result['html']);
        self::assertStringContainsString('\text{円換算支払額}', $result['html']);
        self::assertStringNotContainsString('$$', $result['html']);
    }

    public function test_it_converts_display_math_inside_github_alerts_when_math_rendering_is_enabled(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        Marklane_Math_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<'MD'
            > [!NOTE]
            > $$\text{実質負担コスト} = \text{海外事務手数料} - \text{ポイント還元率}$$
            MD
        );

        self::assertStringContainsString('<blockquote class="marklane-callout marklane-callout-note">', $result['html']);
        self::assertStringContainsString('<div class="marklane-math">', $result['html']);
        self::assertStringContainsString('\text{実質負担コスト}', $result['html']);
        self::assertStringNotContainsString('$$', $result['html']);
    }

    public function test_it_converts_display_math_inside_colon_callouts_when_math_rendering_is_enabled(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        Marklane_Math_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<'MD'
            :::message
            $$\text{実質負担コスト} = \text{海外事務手数料} - \text{ポイント還元率}$$
            :::
            MD
        );

        self::assertStringContainsString('<blockquote class="marklane-callout marklane-callout-note">', $result['html']);
        self::assertStringContainsString('<div class="marklane-math">', $result['html']);
        self::assertStringContainsString('\text{実質負担コスト}', $result['html']);
        self::assertStringNotContainsString('$$', $result['html']);
        self::assertStringNotContainsString(':::message', $result['html']);
    }

    public function test_display_math_blocks_are_disabled_by_default(): void
    {
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            $$
            x = y
            $$
            MD
        );

        self::assertStringContainsString('$$', $result['html']);
        self::assertStringNotContainsString('marklane-math-display', $result['html']);
    }

    public function test_it_converts_zenn_message_blocks_when_extended_markdown_is_enabled(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            :::message alert
            This is **important**.
            :::
            MD
        );

        self::assertStringContainsString('<blockquote class="marklane-callout marklane-callout-warning">', $result['html']);
        self::assertStringNotContainsString('marklane-callout__type', $result['html']);
        self::assertStringNotContainsString('<div class="marklane-callout__title">Warning</div>', $result['html']);
        self::assertStringNotContainsString('[!WARNING]', $result['html']);
        self::assertStringContainsString('<strong>important</strong>', $result['html']);
        self::assertStringNotContainsString(':::message', $result['html']);
    }

    public function test_it_converts_details_blocks_to_native_accordions_when_extended_markdown_is_enabled(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            :::details More info
            Hidden **content**.
            :::
            MD
        );

        self::assertStringContainsString('<details class="marklane-details">', $result['html']);
        self::assertStringContainsString('<summary class="marklane-details__summary">More info</summary>', $result['html']);
        self::assertStringContainsString('<div class="marklane-details__content">', $result['html']);
        self::assertStringContainsString('<strong>content</strong>', $result['html']);
        self::assertStringContainsString('</details>', $result['html']);
        self::assertStringNotContainsString(':::details', $result['html']);
    }

    public function test_it_converts_display_math_inside_details_when_math_rendering_is_enabled(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        Marklane_Math_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<'MD'
            :::details Formula
            $$x = y$$
            :::
            MD
        );

        self::assertStringContainsString('<details class="marklane-details">', $result['html']);
        self::assertStringContainsString('<div class="marklane-math">x = y</div>', $result['html']);
        self::assertStringNotContainsString('$$', $result['html']);
    }

    public function test_it_converts_quarto_callout_blocks_when_extended_markdown_is_enabled(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            ::: {.callout-tip title="Useful"}
            This is a tip.
            :::
            MD
        );

        self::assertStringContainsString('<blockquote class="marklane-callout marklane-callout-tip">', $result['html']);
        self::assertStringContainsString('<div class="marklane-callout__title">Useful</div>', $result['html']);
        self::assertStringNotContainsString('[!TIP]', $result['html']);
        self::assertStringContainsString('Useful', $result['html']);
    }

    public function test_extended_markdown_does_not_transform_fenced_code_blocks(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            ```md
            > [!NOTE]
            > Keep this literal.

            :::message
            Keep this literal too.
            :::
            ```
            MD
        );

        self::assertStringContainsString('[!NOTE]', $result['html']);
        self::assertStringContainsString(':::message', $result['html']);
        self::assertStringNotContainsString('marklane-callout', $result['html']);
    }

    public function test_extended_markdown_profiles_can_be_limited(): void
    {
        Marklane_Extended_Markdown_Integration::update_enabled(true);
        add_filter('marklane_extended_markdown_profiles', static fn (): array => array());
        $converter = new Marklane_Markdown_Converter();

        $result = $converter->convert(
            <<<MD
            > [!NOTE]
            > Converted.

            :::message
            Not converted.
            :::
            MD
        );

        self::assertStringContainsString('[!NOTE]', $result['html']);
        self::assertStringContainsString(':::message', $result['html']);
        self::assertStringNotContainsString('marklane-callout', $result['html']);
    }
}
