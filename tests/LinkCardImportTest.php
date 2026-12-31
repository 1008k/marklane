<?php

final class LinkCardImportTest extends ImporterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients']);
        parent::tearDown();
    }

    public function test_import_is_independent_of_link_card_setting(): void
    {
        $importer = new Marklane_Importer(
            new Marklane_Frontmatter_Parser(),
            new Marklane_Markdown_Converter(),
            new Marklane_Validator(),
            new Marklane_Post_Mapper(),
            array('post_types' => array('post'), 'taxonomies' => array(), 'meta_keys' => array())
        );
        $url = 'https://93.184.216.34/example';
        file_put_contents($this->markdownPath, "---\ntitle: Link card fixture\nslug: link-card-fixture\n---\n" . $url);
        $file = array('name' => 'link-card-fixture.md', 'tmp_name' => $this->markdownPath, 'error' => UPLOAD_ERR_OK);
        $options = array('dry_run' => false, 'allow_update' => true);

        Marklane_Link_Cards::update_enabled(true);
        $initial = $importer->process($file, $options);
        self::assertTrue($initial['success'], json_encode($initial['logs']));
        $post_id = $initial['post_id'];
        $content = get_post($post_id)->post_content;
        self::assertStringContainsString('href="' . $url . '"', $content);
        self::assertStringNotContainsString('data-marklane-', $content);
        self::assertFalse(metadata_exists('post', $post_id, '_marklane_link_cards'));
        self::assertEmpty($GLOBALS['Marklane_test_transients'] ?? array());

        Marklane_Link_Cards::update_enabled(false);
        self::assertSame('no_change', $importer->process($file, $options)['action']);
        self::assertSame($content, get_post($post_id)->post_content);
    }
}
