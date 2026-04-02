<?php

use PHPUnit\Framework\TestCase;

final class ImporterTest extends TestCase
{
    private string $markdownPath = '';
    private string $existingAttachmentPath = '';
    private string $uploadBaseDir = '';
    private string $heroImagePath = '';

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
        $GLOBALS['mui_test_post_meta'][21]['_mui_markdown_attachment_id'] = 501;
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

    public function test_update_reuses_existing_markdown_attachment_when_filename_matches(): void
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
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('update', $result['action']);
        self::assertSame(501, $result['attachment_id']);
        self::assertStringContainsString('Sample Post', (string) file_get_contents($this->existingAttachmentPath));
    }

    public function test_update_reuses_existing_markdown_attachment_even_when_uploaded_filename_differs(): void
    {
        $renamedPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents($renamedPath, (string) file_get_contents($this->markdownPath));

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
                'name' => 'sample-post-renamed.md',
                'tmp_name' => $renamedPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('update', $result['action']);
        self::assertSame(501, $result['attachment_id']);
        self::assertStringContainsString('Sample Post', (string) file_get_contents($this->existingAttachmentPath));

        unlink($renamedPath);
    }

    public function test_create_reuses_matching_attachment_from_media_library(): void
    {
        $createPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $createPath,
            <<<MD
            ---
            title: New Garden Log
            slug: new-garden-log
            category:
              - plugin
            excerpt: Example excerpt
            postType: post
            ---
            # Fresh Entry
            Body
            MD
        );

        $existingLibraryPath = sys_get_temp_dir() . '/new-garden-log.md';
        file_put_contents($existingLibraryPath, file_get_contents($createPath));
        $GLOBALS['mui_test_posts'][601] = new WP_Post(601, 'new-garden-log', 'attachment', 'new-garden-log', 'inherit');
        $GLOBALS['mui_test_attachment_paths'][601] = $existingLibraryPath;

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
                'name' => 'new-garden-log.md',
                'tmp_name' => $createPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);
        self::assertSame(601, $result['attachment_id']);

        unlink($createPath);
        unlink($existingLibraryPath);
    }

    public function test_create_reuses_matching_attachment_even_when_library_filename_was_renamed(): void
    {
        $createPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $createPath,
            <<<MD
            ---
            title: New Garden Log
            slug: new-garden-log
            category:
              - plugin
            excerpt: Example excerpt
            postType: post
            ---
            # Fresh Entry
            Body
            MD
        );

        $existingLibraryPath = sys_get_temp_dir() . '/new-garden-log-1.md';
        file_put_contents($existingLibraryPath, (string) file_get_contents($createPath));
        $GLOBALS['mui_test_posts'][602] = new WP_Post(602, 'new-garden-log-1', 'attachment', 'new-garden-log-1', 'inherit');
        $GLOBALS['mui_test_attachment_paths'][602] = $existingLibraryPath;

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
                'name' => 'new-garden-log.md',
                'tmp_name' => $createPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);
        self::assertSame(602, $result['attachment_id']);

        unlink($createPath);
        unlink($existingLibraryPath);
    }

    public function test_dry_run_resolves_relative_markdown_images_and_featured_image_from_attachment_directory(): void
    {
        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            featuredImage: ./hero.jpg
            ---
            ![Hero](./hero.jpg)
            MD
        );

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
                'tmp_name' => $this->existingAttachmentPath,
                'error' => UPLOAD_ERR_OK,
                'attachment_id' => 501,
                'is_existing_attachment' => true,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('resolved', $result['preview']['resolved_images'][0]['status']);
        self::assertSame(701, $result['preview']['resolved_images'][0]['attachment_id']);
        self::assertSame(701, $result['preview']['featured_image']['attachment_id']);
    }

    public function test_dry_run_resolves_relative_images_for_new_upload_using_target_upload_directory(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post-new
            category:
              - plugin
            postType: post
            ---
            ![Hero](./hero.jpg)
            MD
        );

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
                'name' => 'sample-post-new.md',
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
        self::assertSame('resolved', $result['preview']['resolved_images'][0]['status']);
        self::assertSame(701, $result['preview']['resolved_images'][0]['attachment_id']);
    }

    public function test_import_sets_post_thumbnail_from_relative_featured_image(): void
    {
        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            featuredImage: ./hero.jpg
            ---
            Body
            MD
        );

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
                'tmp_name' => $this->existingAttachmentPath,
                'error' => UPLOAD_ERR_OK,
                'attachment_id' => 501,
                'is_existing_attachment' => true,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame(701, $GLOBALS['mui_test_post_meta'][21]['_thumbnail_id']);
    }

    public function test_dry_run_prefers_attachment_path_over_cached_tmp_file_for_relative_images(): void
    {
        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            ---
            ![Hero](./hero.jpg)
            MD
        );
        $cachedPath = tempnam(sys_get_temp_dir(), 'mui-cache');
        file_put_contents($cachedPath, (string) file_get_contents($this->existingAttachmentPath));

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
                'tmp_name' => $cachedPath,
                'error' => UPLOAD_ERR_OK,
                'attachment_id' => 501,
                'is_existing_attachment' => true,
                'is_cached' => true,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('resolved', $result['preview']['resolved_images'][0]['status']);
        self::assertSame(701, $result['preview']['resolved_images'][0]['attachment_id']);

        unlink($cachedPath);
    }

    public function test_import_uses_canonical_upload_url_for_resolved_images_even_if_attachment_url_is_filtered(): void
    {
        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            ---
            ![Hero](./hero.jpg)
            MD
        );
        $GLOBALS['mui_test_attachment_urls'][701] = 'https://i1.wp.com/example.com/wp-content/uploads/hero.jpg?ssl=1';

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
                'tmp_name' => $this->existingAttachmentPath,
                'error' => UPLOAD_ERR_OK,
                'attachment_id' => 501,
                'is_existing_attachment' => true,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame(
            '<p><img src="https://example.com/wp-content/uploads/hero.jpg" alt="Hero" /></p>' . "\n",
            $GLOBALS['mui_test_posts'][21]->post_content
        );
    }

    public function test_dry_run_falls_back_to_unique_attachment_basename_when_sibling_path_is_missing(): void
    {
        $subDir = $this->uploadBaseDir . '/2026/04';
        mkdir($subDir, 0777, true);
        $markdownAttachmentPath = $subDir . '/sample-post.md';
        file_put_contents(
            $markdownAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            ---
            ![Hero](./hero.jpg)
            MD
        );
        $GLOBALS['mui_test_attachment_paths'][501] = $markdownAttachmentPath;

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
                'tmp_name' => $markdownAttachmentPath,
                'error' => UPLOAD_ERR_OK,
                'attachment_id' => 501,
                'is_existing_attachment' => true,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('resolved', $result['preview']['resolved_images'][0]['status']);
        self::assertSame(701, $result['preview']['resolved_images'][0]['attachment_id']);

        unlink($markdownAttachmentPath);
        @rmdir($subDir);
        @rmdir($this->uploadBaseDir . '/2026');
    }

    public function test_dry_run_resolves_alternative_optimized_extension_for_same_basename(): void
    {
        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            ---
            ![Hero](./hero.png)
            MD
        );

        $optimizedImagePath = $this->uploadBaseDir . '/hero.avif';
        file_put_contents($optimizedImagePath, 'optimized hero image');
        $GLOBALS['mui_test_posts'][702] = new WP_Post(702, 'hero-avif', 'attachment', 'hero-avif', 'inherit');
        $GLOBALS['mui_test_attachment_paths'][702] = $optimizedImagePath;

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
                'tmp_name' => $this->existingAttachmentPath,
                'error' => UPLOAD_ERR_OK,
                'attachment_id' => 501,
                'is_existing_attachment' => true,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('resolved', $result['preview']['resolved_images'][0]['status']);
        self::assertSame(702, $result['preview']['resolved_images'][0]['attachment_id']);

        unlink($optimizedImagePath);
    }

    public function test_featured_image_resolves_alternative_optimized_extension_when_original_file_is_unregistered(): void
    {
        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            featuredImage: hero.png
            ---
            Body
            MD
        );

        $unregisteredOriginalPath = $this->uploadBaseDir . '/hero.png';
        file_put_contents($unregisteredOriginalPath, 'unregistered original image');
        $optimizedImagePath = $this->uploadBaseDir . '/hero.avif';
        file_put_contents($optimizedImagePath, 'optimized registered image');
        $GLOBALS['mui_test_posts'][702] = new WP_Post(702, 'hero-avif', 'attachment', 'hero-avif', 'inherit');
        $GLOBALS['mui_test_attachment_paths'][702] = $optimizedImagePath;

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
                'tmp_name' => $this->existingAttachmentPath,
                'error' => UPLOAD_ERR_OK,
                'attachment_id' => 501,
                'is_existing_attachment' => true,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame(702, $result['preview']['featured_image']['attachment_id']);

        unlink($unregisteredOriginalPath);
        unlink($optimizedImagePath);
    }
}
