<?php

use PHPUnit\Framework\TestCase;

final class ImporterTest extends TestCase
{
    private string $markdownPath = '';

    protected function setUp(): void
    {
        $GLOBALS['mui_test_terms'] = array(
            'category' => array(
                'plugin' => new WP_Term(10, 'plugin', 'category', 'plugin'),
            ),
            'post_tag' => array(),
            'plugin_type' => array(),
        );
        $GLOBALS['mui_test_next_term_id'] = 100;
        $GLOBALS['mui_test_posts'] = array(
            21 => new WP_Post(21, 'sample-post', 'post', 'Japanese Post', 'draft'),
            22 => new WP_Post(22, 'sample-post', 'post', 'English Post', 'publish'),
            31 => new WP_Post(31, 'sample-post-en', 'post', 'English Translation', 'publish'),
        );
        $GLOBALS['mui_test_post_languages'] = array(
            21 => 'ja',
            22 => 'en',
            31 => 'en',
        );
        $GLOBALS['mui_test_polylang_languages'] = array('ja', 'en', 'fr');
        $GLOBALS['mui_test_polylang_post_types'] = array('post');
        $GLOBALS['mui_test_polylang_translations'] = array();
        $GLOBALS['mui_test_post_meta'] = array();
        $GLOBALS['mui_test_next_post_id'] = 200;
        $GLOBALS['mui_test_object_terms'] = array();

        $this->markdownPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - wordpress
              - plugin
            excerpt: Example excerpt
            postType: post
            lang: ja
            translations:
              en: sample-post-en
            ---
            # Heading
            Body
            MD
        );
    }

    protected function tearDown(): void
    {
        if ($this->markdownPath !== '' && file_exists($this->markdownPath)) {
            unlink($this->markdownPath);
        }
    }

    public function test_dry_run_matches_existing_post_by_language_and_lists_translation_targets(): void
    {
        $importer = new MUI_Importer(
            new MUI_Frontmatter_Parser(),
            new MUI_Markdown_Converter(),
            new MUI_Validator(),
            new MUI_Post_Mapper(),
            array(
                'post_types' => array('post'),
                'meta_keys' => array(),
                'taxonomies' => array('category', 'post_tag'),
            )
        );

        $result = $importer->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('update', $result['action']);
        self::assertSame(21, $result['post_id']);
        self::assertSame('ja', $result['preview']['lang']);
        self::assertSame(21, $result['preview']['translation_targets']['ja']['post_id']);
        self::assertSame('matched_current', $result['preview']['translation_targets']['ja']['status']);
        self::assertSame(31, $result['preview']['translation_targets']['en']['post_id']);
        self::assertSame('matched', $result['preview']['translation_targets']['en']['status']);
    }
}
