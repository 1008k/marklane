<?php

use PHPUnit\Framework\TestCase;

abstract class ImporterTestCase extends TestCase
{
    protected string $markdownPath = '';
    protected string $existingAttachmentPath = '';
    protected string $uploadBaseDir = '';
    protected string $heroImagePath = '';

    protected function setUp(): void
    {
        $this->uploadBaseDir = sys_get_temp_dir() . '/mui-uploads-' . uniqid('', true);
        mkdir($this->uploadBaseDir, 0777, true);
        $GLOBALS['mui_test_upload_base_dir'] = $this->uploadBaseDir;
        $GLOBALS['mui_test_upload_base_url'] = 'https://example.com/wp-content/uploads';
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
            501 => new WP_Post(501, 'sample-post', 'attachment', 'sample-post', 'inherit'),
            701 => new WP_Post(701, 'hero', 'attachment', 'hero', 'inherit'),
        );
        $GLOBALS['mui_test_post_languages'] = array(
            21 => 'ja',
            22 => 'en',
            31 => 'en',
        );
        $GLOBALS['mui_test_polylang_languages'] = array('ja', 'en', 'fr');
        $GLOBALS['mui_test_polylang_post_types'] = array('post');
        $GLOBALS['mui_test_polylang_translations'] = array();
        $GLOBALS['mui_test_polylang_available'] = true;
        $GLOBALS['mui_test_fifu_available'] = false;
        unset($GLOBALS['mui_test_get_posts_override']);
        $GLOBALS['mui_test_post_meta'] = array();
        $GLOBALS['mui_test_next_post_id'] = 200;
        $GLOBALS['mui_test_object_terms'] = array();
        $GLOBALS['mui_test_attachment_paths'] = array();
        $GLOBALS['mui_test_attachment_urls'] = array();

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

        $this->existingAttachmentPath = $this->uploadBaseDir . '/sample-post.md';
        file_put_contents($this->existingAttachmentPath, 'old markdown');
        $this->heroImagePath = $this->uploadBaseDir . '/hero.jpg';
        file_put_contents($this->heroImagePath, 'hero image');
        $GLOBALS['mui_test_attachment_paths'][501] = $this->existingAttachmentPath;
        $GLOBALS['mui_test_attachment_paths'][701] = $this->heroImagePath;
        $GLOBALS['mui_test_post_meta'][21]['_marklane_markdown_attachment_id'] = 501;
    }

    protected function tearDown(): void
    {
        if ($this->markdownPath !== '' && file_exists($this->markdownPath)) {
            unlink($this->markdownPath);
        }

        if ($this->existingAttachmentPath !== '' && file_exists($this->existingAttachmentPath)) {
            unlink($this->existingAttachmentPath);
        }

        if ($this->heroImagePath !== '' && file_exists($this->heroImagePath)) {
            unlink($this->heroImagePath);
        }

        if ($this->uploadBaseDir !== '' && is_dir($this->uploadBaseDir)) {
            @rmdir($this->uploadBaseDir);
        }
    }

    protected function createImporter(?MUI_Meta_Validator $metaValidator = null, ?MUI_Meta_Persister $metaPersister = null, ?array $whitelist = null): MUI_Importer
    {
        return new MUI_Importer(
            new MUI_Frontmatter_Parser(),
            new MUI_Markdown_Converter(),
            new MUI_Validator($metaValidator),
            new MUI_Post_Mapper(),
            $whitelist ?? array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
                'meta_keys' => array(),
            ),
            null,
            $metaPersister
        );
    }
}
