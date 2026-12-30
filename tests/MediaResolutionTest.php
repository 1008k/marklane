<?php

use PHPUnit\Framework\Attributes\DataProvider;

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

    public function test_featured_image_rejects_attachment_without_read_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['read_post:701'] = false;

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
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertFalse($result['success']);
    }

    public function test_featured_image_rejects_non_image_attachment(): void
    {
        $GLOBALS['Marklane_test_attachment_images'][701] = false;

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
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertFalse($result['success']);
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

    public function test_recovery_mode_ignores_invalid_featured_image_without_updating_existing_post(): void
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
        self::assertSame('create', $result['action']);
        self::assertNotSame(21, $result['post_id']);
        self::assertSame('Broken Featured Image', $GLOBALS['Marklane_test_posts'][$result['post_id']]->post_title);
        self::assertSame('Japanese Post', $GLOBALS['Marklane_test_posts'][21]->post_title);
        self::assertSame('draft', $GLOBALS['Marklane_test_posts'][$result['post_id']]->post_status);
        self::assertArrayNotHasKey('_thumbnail_id', $GLOBALS['Marklane_test_post_meta'][$result['post_id']] ?? array());
        self::assertSame('warning', $result['logs'][0]['level']);
        self::assertSame(
            'Invalid frontmatter fields were ignored: `featuredImage`. Other valid frontmatter values will still be used. Existing post updates were disabled for this import.',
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

    public function test_relative_image_cannot_escape_markdown_source_directory(): void
    {
        $outsideDirectoryName = 'mui-outside-' . uniqid('', true);
        $outsideDirectory = dirname($this->uploadBaseDir) . '/' . $outsideDirectoryName;
        mkdir($outsideDirectory, 0777, true);
        $outsideImagePath = $outsideDirectory . '/secret.jpg';
        file_put_contents($outsideImagePath, 'secret image');
        $GLOBALS['Marklane_test_posts'][702] = new WP_Post(702, 'secret', 'attachment', 'secret', 'inherit');
        $GLOBALS['Marklane_test_attachment_paths'][702] = $outsideImagePath;

        $resolution = (new Marklane_Media_Resolver())->resolve_inline_image(
            sprintf('../%s/secret.jpg', $outsideDirectoryName),
            $this->existingAttachmentPath,
            new Marklane_Logger()
        );

        self::assertSame('invalid', $resolution['status']);

        unlink($outsideImagePath);
        rmdir($outsideDirectory);
    }

    public function test_nested_relative_image_inside_markdown_source_directory_still_resolves(): void
    {
        $imagesDirectory = $this->uploadBaseDir . '/images';
        mkdir($imagesDirectory, 0777, true);
        $nestedImagePath = $imagesDirectory . '/nested.jpg';
        file_put_contents($nestedImagePath, 'nested image');
        $GLOBALS['Marklane_test_posts'][702] = new WP_Post(702, 'nested', 'attachment', 'nested', 'inherit');
        $GLOBALS['Marklane_test_attachment_paths'][702] = $nestedImagePath;

        $resolution = (new Marklane_Media_Resolver())->resolve_inline_image(
            'images/nested.jpg',
            $this->existingAttachmentPath,
            new Marklane_Logger()
        );

        self::assertSame('resolved', $resolution['status']);
        self::assertSame(702, $resolution['attachment_id']);

        unlink($nestedImagePath);
        rmdir($imagesDirectory);
    }

    public function test_multiple_images_resolve_without_full_attachment_index(): void
    {
        $secondImagePath = $this->uploadBaseDir . '/second.jpg';
        file_put_contents($secondImagePath, 'second image');
        $GLOBALS['Marklane_test_posts'][702] = new WP_Post(702, 'second', 'attachment', 'second', 'inherit');
        $GLOBALS['Marklane_test_attachment_paths'][702] = $secondImagePath;
        $GLOBALS['Marklane_test_get_posts_call_count'] = 0;

        $resolution = $this->convert_with_media_resolution(
            "![Hero](hero.jpg)\n![Second](second.jpg)",
            new Marklane_Logger()
        );

        self::assertCount(2, $resolution['resolved_images']);
        self::assertSame(array(701, 702), array_column($resolution['resolved_images'], 'attachment_id'));
        self::assertSame(0, $GLOBALS['Marklane_test_get_posts_call_count']);

        unlink($secondImagePath);
    }

    #[DataProvider('invalidRelativeMediaPathProvider')]
    public function test_invalid_relative_media_path_is_rejected(string $reference): void
    {
        $resolution = (new Marklane_Media_Resolver())->resolve_inline_image(
            $reference,
            $this->existingAttachmentPath,
            new Marklane_Logger()
        );

        self::assertSame('invalid', $resolution['status']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidRelativeMediaPathProvider(): array
    {
        return array(
            'absolute path' => array('/private/hero.jpg'),
            'encoded traversal' => array('%2e%2e/hero.jpg'),
            'encoded absolute path' => array('%2fprivate/hero.jpg'),
            'encoded null byte' => array('hero%00.jpg'),
            'windows drive path' => array('C:\\private\\hero.jpg'),
            'windows root path' => array('\\private\\hero.jpg'),
            'windows UNC path' => array('\\\\server\\share\\hero.jpg'),
        );
    }

    public function test_symlink_cannot_escape_markdown_source_directory(): void
    {
        $outsideImagePath = tempnam(sys_get_temp_dir(), 'mui-outside-image-');
        file_put_contents($outsideImagePath, 'outside image');
        $symlinkPath = $this->uploadBaseDir . '/linked.jpg';
        if (!@symlink($outsideImagePath, $symlinkPath)) {
            unlink($outsideImagePath);
            self::markTestSkipped('The current platform cannot create a file symlink.');
        }

        $GLOBALS['Marklane_test_posts'][702] = new WP_Post(702, 'linked', 'attachment', 'linked', 'inherit');
        $GLOBALS['Marklane_test_attachment_paths'][702] = $outsideImagePath;
        $resolution = (new Marklane_Media_Resolver())->resolve_inline_image(
            'linked.jpg',
            $this->existingAttachmentPath,
            new Marklane_Logger()
        );

        self::assertSame('invalid', $resolution['status']);

        unlink($symlinkPath);
        unlink($outsideImagePath);
    }

    public function test_external_image_is_skipped_when_mixed_with_relative_image(): void
    {
        $logger = new Marklane_Logger();
        $markdown = "![Hero](./hero.jpg)\n\n![External](https://example.com/external.jpg)\n\n![External](//example.com/external.jpg)";
        $resolution = $this->convert_with_media_resolution($markdown, $logger);

        self::assertCount(1, $resolution['resolved_images']);
        self::assertSame('resolved', $resolution['resolved_images'][0]['status']);
        self::assertStringContainsString('src="https://example.com/external.jpg"', $resolution['html']);
        self::assertStringContainsString('src="//example.com/external.jpg"', $resolution['html']);
        self::assertSame(array(), $resolution['warnings']);
        self::assertSame(array(), $logger->all());
    }

    public function test_relative_image_syntax_inside_code_is_ignored(): void
    {
        $logger = new Marklane_Logger();
        $markdown = implode(
            "\n",
            array(
                'Inline example: `![Inline](./inline.jpg)`',
                '',
                '```markdown',
                '![Fenced](./fenced.jpg)',
                '```',
                '',
                '~~~markdown',
                '![Tilde](./tilde.jpg)',
                '~~~',
                '',
                '> ```markdown',
                '> ![Quoted](./quoted.jpg)',
                '> ```',
                '',
                '    ![Indented](./indented.jpg)',
                '',
                '\\![Escaped](./escaped.jpg)',
            )
        );
        $resolution = $this->convert_with_media_resolution($markdown, $logger);

        self::assertSame(array(), $resolution['resolved_images']);
        self::assertSame(array(), $resolution['warnings']);
        self::assertSame(array(), $logger->all());
    }

    public function test_backticks_in_image_alt_and_title_do_not_hide_relative_image(): void
    {
        $logger = new Marklane_Logger();
        $resolution = $this->convert_with_media_resolution('![`Hero`](./hero.jpg "A `title`")', $logger);

        self::assertCount(1, $resolution['resolved_images']);
        self::assertSame('resolved', $resolution['resolved_images'][0]['status']);
        self::assertStringContainsString('alt="Hero"', $resolution['html']);
        self::assertStringContainsString('title="A `title`"', $resolution['html']);
        self::assertSame(array(), $resolution['warnings']);
        self::assertSame(array(), $logger->all());
    }

    public function test_unmatched_backticks_across_blocks_do_not_hide_relative_image(): void
    {
        $logger = new Marklane_Logger();
        $markdown = implode(
            "\n",
            array(
                'First paragraph with an unmatched ` backtick',
                '# ![Hero](./hero.jpg)',
                'Last paragraph with another unmatched ` backtick',
            )
        );
        $resolution = $this->convert_with_media_resolution($markdown, $logger);

        self::assertCount(1, $resolution['resolved_images']);
        self::assertSame('resolved', $resolution['resolved_images'][0]['status']);
        self::assertSame(array(), $resolution['warnings']);
        self::assertSame(array(), $logger->all());
    }

    public function test_reference_style_image_resolves_without_changing_links(): void
    {
        $logger = new Marklane_Logger();
        $markdown = "![Hero][photo]\n\n[Link][photo]\n\n[photo]: ./hero.jpg";
        $resolution = $this->convert_with_media_resolution($markdown, $logger);

        self::assertCount(1, $resolution['resolved_images']);
        self::assertSame('resolved', $resolution['resolved_images'][0]['status']);
        self::assertStringContainsString('src="https://example.com/wp-content/uploads/hero.jpg"', $resolution['html']);
        self::assertStringContainsString('href="./hero.jpg"', $resolution['html']);
        self::assertSame(array(), $resolution['warnings']);
    }

    public function test_encoded_relative_image_path_is_decoded_before_lookup(): void
    {
        $logger = new Marklane_Logger();
        $resolution = $this->convert_with_media_resolution('![Hero](./%68ero.jpg)', $logger);

        self::assertCount(1, $resolution['resolved_images']);
        self::assertSame('resolved', $resolution['resolved_images'][0]['status']);
        self::assertSame(array(), $resolution['warnings']);
    }

    /**
     * @return array{html: string, warnings: array<int, string>, resolved_images: array<int, array<string, scalar>>}
     */
    private function convert_with_media_resolution(string $markdown, Marklane_Logger $logger): array
    {
        $resolver = new Marklane_Media_Resolver();

        return (new Marklane_Markdown_Converter())->convert(
            $markdown,
            '',
            fn (string $reference): array => $resolver->resolve_inline_image($reference, $this->existingAttachmentPath, $logger)
        );
    }
}
