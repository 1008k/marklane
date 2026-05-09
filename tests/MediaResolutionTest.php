<?php

final class MediaResolutionTest extends ImporterTestCase
{
    public function test_dry_run_resolves_relative_markdown_images_and_featured_image_from_attachment_directory(): void
    {
        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            lang: ja
            category:
              - plugin
            postType: post
            featuredImage: ./hero.jpg
            ---
            ![Hero](./hero.jpg)
            MD
        );

        $result = $this->createImporter()->process(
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

        $result = $this->createImporter()->process(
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
        $GLOBALS['Marklane_test_post_meta'][21]['fifu_image_url'] = 'https://cdn.example.com/old-hero.jpg';

        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            lang: ja
            category:
              - plugin
            postType: post
            featuredImage: ./hero.jpg
            ---
            Body
            MD
        );

        $result = $this->createImporter()->process(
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
        self::assertSame(701, $GLOBALS['Marklane_test_post_meta'][21]['_thumbnail_id']);
        self::assertArrayNotHasKey('fifu_image_url', $GLOBALS['Marklane_test_post_meta'][21]);
    }

    public function test_dry_run_allows_external_featured_image_when_fifu_is_available(): void
    {
        $GLOBALS['Marklane_test_fifu_available'] = true;

        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            lang: ja
            category:
              - plugin
            postType: post
            featuredImage: https://cdn.example.com/hero.jpg
            ---
            Body
            MD
        );

        $result = $this->createImporter()->process(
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
        self::assertSame('external', $result['preview']['featured_image']['mode']);
        self::assertSame('https://cdn.example.com/hero.jpg', $result['preview']['featured_image']['external_url']);
    }

    public function test_import_sets_external_featured_image_via_fifu(): void
    {
        $GLOBALS['Marklane_test_fifu_available'] = true;
        $GLOBALS['Marklane_test_post_meta'][21]['_thumbnail_id'] = 701;

        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            lang: ja
            category:
              - plugin
            postType: post
            featuredImage: https://cdn.example.com/hero.jpg
            ---
            Body
            MD
        );

        $result = $this->createImporter()->process(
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
        self::assertSame('https://cdn.example.com/hero.jpg', $GLOBALS['Marklane_test_post_meta'][21]['fifu_image_url']);
        self::assertArrayNotHasKey('_thumbnail_id', $GLOBALS['Marklane_test_post_meta'][21]);
    }

    public function test_import_clears_filter_registered_fifu_meta_when_switching_to_local_thumbnail(): void
    {
        remove_all_filters('marklane_fifu_meta_keys');
        add_filter(
            'marklane_fifu_meta_keys',
            static function (array $meta_keys): array {
                $meta_keys[] = 'fifu_extra';
                return $meta_keys;
            }
        );
        $GLOBALS['Marklane_test_post_meta'][21]['fifu_image_url'] = 'https://cdn.example.com/old-hero.jpg';
        $GLOBALS['Marklane_test_post_meta'][21]['fifu_extra'] = 'legacy';

        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            lang: ja
            category:
              - plugin
            postType: post
            featuredImage: ./hero.jpg
            ---
            Body
            MD
        );

        $result = $this->createImporter()->process(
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
        self::assertArrayNotHasKey('fifu_image_url', $GLOBALS['Marklane_test_post_meta'][21]);
        self::assertArrayNotHasKey('fifu_extra', $GLOBALS['Marklane_test_post_meta'][21]);
        remove_all_filters('marklane_fifu_meta_keys');
    }

    public function test_recovery_mode_ignores_invalid_featured_image_and_still_updates_existing_post(): void
    {
        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Broken Featured Image
            slug: sample-post
            lang: ja
            category:
              - plugin
            postType: post
            featuredImage: ./missing-hero.jpg
            ---
            # Recovered Title

            Body
            MD
        );

        $result = $this->createImporter()->process(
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
                'recover_invalid_frontmatter' => true,
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('update', $result['action']);
        self::assertSame(21, $result['post_id']);
        self::assertSame('Broken Featured Image', $GLOBALS['Marklane_test_posts'][21]->post_title);
        self::assertSame('draft', $GLOBALS['Marklane_test_posts'][21]->post_status);
        self::assertArrayNotHasKey('_thumbnail_id', $GLOBALS['Marklane_test_post_meta'][21] ?? array());
        self::assertSame('ja', $GLOBALS['Marklane_test_post_languages'][21] ?? '');
        self::assertSame('warning', $result['logs'][0]['level']);
        self::assertSame(
            'Invalid frontmatter fields were ignored: `featuredImage`. Other valid frontmatter values will still be used.',
            $result['logs'][0]['message']
        );
    }

    public function test_dry_run_prefers_attachment_path_over_cached_tmp_file_for_relative_images(): void
    {
        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            lang: ja
            category:
              - plugin
            postType: post
            ---
            ![Hero](./hero.jpg)
            MD
        );
        $cachedPath = tempnam(sys_get_temp_dir(), 'mui-cache');
        file_put_contents($cachedPath, (string) file_get_contents($this->existingAttachmentPath));

        $result = $this->createImporter()->process(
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
            lang: ja
            category:
              - plugin
            postType: post
            ---
            ![Hero](./hero.jpg)
            MD
        );
        $GLOBALS['Marklane_test_attachment_urls'][701] = 'https://i1.wp.com/example.com/wp-content/uploads/hero.jpg?ssl=1';

        $result = $this->createImporter()->process(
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
            $GLOBALS['Marklane_test_posts'][21]->post_content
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
            lang: ja
            category:
              - plugin
            postType: post
            ---
            ![Hero](./hero.jpg)
            MD
        );
        $GLOBALS['Marklane_test_attachment_paths'][501] = $markdownAttachmentPath;

        $result = $this->createImporter()->process(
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
            lang: ja
            category:
              - plugin
            postType: post
            ---
            ![Hero](./hero.png)
            MD
        );

        $optimizedImagePath = $this->uploadBaseDir . '/hero.avif';
        file_put_contents($optimizedImagePath, 'optimized hero image');
        $GLOBALS['Marklane_test_posts'][702] = new WP_Post(702, 'hero-avif', 'attachment', 'hero-avif', 'inherit');
        $GLOBALS['Marklane_test_attachment_paths'][702] = $optimizedImagePath;

        $result = $this->createImporter()->process(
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
            lang: ja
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
        $GLOBALS['Marklane_test_posts'][702] = new WP_Post(702, 'hero-avif', 'attachment', 'hero-avif', 'inherit');
        $GLOBALS['Marklane_test_attachment_paths'][702] = $optimizedImagePath;

        $result = $this->createImporter()->process(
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
