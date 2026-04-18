<?php

final class ImporterTest extends ImporterTestCase
{
    public function test_dry_run_matches_existing_post_by_language_and_lists_translation_targets(): void
    {
        $result = $this->createImporter()->process(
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
        self::assertSame('sample-post', $result['preview']['lookup_debug']['slug']);
        self::assertSame('post', $result['preview']['lookup_debug']['post_type']);
        self::assertSame('ja', $result['preview']['lookup_debug']['lang']);
        self::assertTrue($result['preview']['lookup_debug']['uses_language_filter']);
        self::assertSame(21, $result['preview']['lookup_debug']['matched_post_id']);
        self::assertCount(2, $result['preview']['lookup_debug']['candidates']);
        self::assertSame(21, $result['preview']['lookup_debug']['candidates'][0]['post_id']);
        self::assertTrue($result['preview']['lookup_debug']['candidates'][0]['matches_lookup']);
        self::assertSame(22, $result['preview']['lookup_debug']['candidates'][1]['post_id']);
        self::assertFalse($result['preview']['lookup_debug']['candidates'][1]['matches_lookup']);
        self::assertSame(21, $result['preview']['translation_targets']['ja']['post_id']);
        self::assertSame('matched_current', $result['preview']['translation_targets']['ja']['status']);
        self::assertSame(31, $result['preview']['translation_targets']['en']['post_id']);
        self::assertSame('matched', $result['preview']['translation_targets']['en']['status']);
    }

    public function test_update_reuses_existing_markdown_attachment_when_filename_matches(): void
    {
        $result = $this->createImporter()->process(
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

        $result = $this->createImporter()->process(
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

        $result = $this->createImporter()->process(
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

    public function test_create_reuses_same_named_markdown_attachment_and_replaces_contents(): void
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
            excerpt: Updated source
            postType: post
            ---
            # Fresh Entry
            Updated body
            MD
        );

        $existingLibraryPath = $this->uploadBaseDir . '/new-garden-log.md';
        file_put_contents($existingLibraryPath, 'stale markdown');
        $GLOBALS['mui_test_posts'][603] = new WP_Post(603, 'new-garden-log', 'attachment', 'new-garden-log', 'inherit');
        $GLOBALS['mui_test_attachment_paths'][603] = $existingLibraryPath;

        $result = $this->createImporter()->process(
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
        self::assertSame(603, $result['attachment_id']);
        self::assertStringContainsString('Updated body', (string) file_get_contents($existingLibraryPath));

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

        $result = $this->createImporter()->process(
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

    public function test_it_imports_markdown_without_frontmatter_using_filename_and_h1_defaults(): void
    {
        $createPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $createPath,
            <<<MD
            # Fresh Entry

            Body
            MD
        );

        $result = $this->createImporter()->process(
            array(
                'name' => 'fresh-entry.md',
                'tmp_name' => $createPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);
        self::assertSame('Fresh Entry', $result['preview']['title']);
        self::assertSame('fresh-entry', $result['preview']['slug']);
        self::assertSame('post', $result['preview']['post_type']);
        self::assertSame('draft', $result['preview']['post_status']);

        unlink($createPath);
    }

    public function test_invalid_yaml_still_errors_when_recovery_is_disabled(): void
    {
        $createPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $createPath,
            <<<MD
            ---
            title: Broken
            slug: [oops
            ---
            # Recovered Title

            Body
            MD
        );

        $result = $this->createImporter()->process(
            array(
                'name' => 'broken.md',
                'tmp_name' => $createPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertSame('Invalid YAML syntax.', $result['logs'][0]['message']);

        unlink($createPath);
    }

    public function test_it_can_recover_from_invalid_yaml_and_keep_selected_status_mode(): void
    {
        $createPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $createPath,
            <<<MD
            ---
            title: Broken
            slug: [oops
            ---
            # Recovered Title

            Body
            MD
        );

        $result = $this->createImporter()->process(
            array(
                'name' => 'broken.md',
                'tmp_name' => $createPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'publish',
                'recover_invalid_frontmatter' => true,
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);
        self::assertSame('Recovered Title', $result['preview']['title']);
        self::assertSame('broken', $result['preview']['slug']);
        self::assertSame('publish', $result['preview']['post_status']);
        self::assertSame('warning', $result['logs'][0]['level']);
        self::assertSame(
            'Invalid frontmatter was ignored. The Markdown body will be imported using the filename and first H1 while keeping the selected post status and date options.',
            $result['logs'][0]['message']
        );

        unlink($createPath);
    }

    public function test_recovery_mode_creates_a_new_post_instead_of_updating_an_existing_slug(): void
    {
        $createPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $createPath,
            <<<MD
            ---
            title: Broken
            slug: [oops
            ---
            # Recovered Title

            Body
            MD
        );

        $result = $this->createImporter()->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $createPath,
                'error' => UPLOAD_ERR_OK,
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
        self::assertSame('sample-post', $GLOBALS['mui_test_posts'][$result['post_id']]->post_name);
        self::assertSame('draft', $GLOBALS['mui_test_posts'][$result['post_id']]->post_status);

        unlink($createPath);
    }

    public function test_recovery_mode_ignores_invalid_post_type_and_keeps_other_frontmatter_values(): void
    {
        $createPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $createPath,
            <<<MD
            ---
            title: Invalid Post Type
            slug: sample-post
            postType: page
            ---
            # Recovered Title

            Body
            MD
        );

        $result = $this->createImporter()->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $createPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
                'recover_invalid_frontmatter' => true,
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);
        self::assertSame('Invalid Post Type', $result['preview']['title']);
        self::assertSame('sample-post', $result['preview']['slug']);
        self::assertSame('post', $result['preview']['post_type']);
        self::assertSame('draft', $result['preview']['post_status']);
        self::assertSame('warning', $result['logs'][0]['level']);
        self::assertSame(
            'Invalid frontmatter fields were ignored: `postType`. Other valid frontmatter values will still be used. Existing post updates were disabled for this import.',
            $result['logs'][0]['message']
        );

        unlink($createPath);
    }

    public function test_dry_run_preview_includes_meta_from_injected_validator(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            lang: ja
            translations:
              en: sample-post-en
            meta:
              subtitle: Short summary
            ---
            # Heading
            Body
            MD
        );

        $result = $this->createImporter(
            new class extends MUI_Meta_Validator {
                public function validate(array $frontmatter, array $whitelist, MUI_Logger $logger): array
                {
                    return array(
                        'subtitle' => 'Short summary',
                        'related_codes' => array('A-1', 'B-2'),
                    );
                }
            }
        )->process(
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
        self::assertSame(
            array(
                'subtitle' => 'Short summary',
                'related_codes' => array('A-1', 'B-2'),
            ),
            $result['preview']['meta']
        );
    }

    public function test_dry_run_preview_includes_meta_from_pro_validator(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            lang: ja
            translations:
              en: sample-post-en
            meta:
              subtitle: Short summary
              related_codes:
                - A-1
                - B-2
            ---
            # Heading
            Body
            MD
        );

        $result = $this->createImporter(
            new MUI_Pro_Meta_Validator(),
            null
        )->process(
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
        self::assertSame(
            array(
                'subtitle' => 'Short summary',
                'related_codes' => array('A-1', 'B-2'),
            ),
            $result['preview']['meta']
        );
    }

    public function test_save_post_uses_injected_meta_persister(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            lang: ja
            translations:
              en: sample-post-en
            meta:
              subtitle: Short summary
              related_codes:
                - A-1
                - B-2
            ---
            # Heading
            Body
            MD
        );

        $result = $this->createImporter(
            new class extends MUI_Meta_Validator {
                public function validate(array $frontmatter, array $whitelist, MUI_Logger $logger): array
                {
                    return array(
                        'subtitle' => 'Short summary',
                        'related_codes' => array('A-1', 'B-2'),
                    );
                }
            },
            new class extends MUI_Meta_Persister {
                public function persist(int $post_id, array $meta): void
                {
                    foreach ($meta as $key => $value) {
                        update_post_meta($post_id, $key, $value);
                    }
                }
            }
        )->process(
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
        self::assertSame('Short summary', $GLOBALS['mui_test_post_meta'][21]['subtitle']);
        self::assertSame(array('A-1', 'B-2'), $GLOBALS['mui_test_post_meta'][21]['related_codes']);
    }

    public function test_save_post_persists_import_metadata(): void
    {
        $result = $this->createImporter()->process(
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
        self::assertSame(501, $GLOBALS['mui_test_post_meta'][21]['_mui_markdown_attachment_id']);
        self::assertSame('2026-03-24 00:00:00', $GLOBALS['mui_test_post_meta'][21]['_mui_markdown_imported_at']);
        self::assertSame(
            hash('sha256', (string) file_get_contents($this->markdownPath)),
            $GLOBALS['mui_test_post_meta'][21]['_mui_markdown_source_hash']
        );
    }

    public function test_save_post_uses_pro_meta_persister(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            lang: ja
            translations:
              en: sample-post-en
            meta:
              subtitle: Short summary
              related_codes:
                - A-1
                - B-2
            ---
            # Heading
            Body
            MD
        );

        $result = $this->createImporter(
            new MUI_Pro_Meta_Validator(),
            new MUI_Pro_Meta_Persister()
        )->process(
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
        self::assertSame('Short summary', $GLOBALS['mui_test_post_meta'][21]['subtitle']);
        self::assertSame(array('A-1', 'B-2'), $GLOBALS['mui_test_post_meta'][21]['related_codes']);
    }

    public function test_pro_meta_lang_is_included_in_preview_and_saved(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            lang: ja
            meta:
              lang: ja
            ---
            # Heading
            Body
            MD
        );

        $dry_run_result = $this->createImporter(
            new MUI_Pro_Meta_Validator(),
            null
        )->process(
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

        self::assertTrue($dry_run_result['success']);
        self::assertSame(
            array(
                'lang' => 'ja',
            ),
            $dry_run_result['preview']['meta']
        );

        $save_result = $this->createImporter(
            new MUI_Pro_Meta_Validator(),
            new MUI_Pro_Meta_Persister()
        )->process(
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

        self::assertTrue($save_result['success']);
        self::assertSame('ja', $GLOBALS['mui_test_post_meta'][21]['lang']);
    }

    public function test_pro_meta_arbitrary_key_is_saved_without_whitelist(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            lang: ja
            meta:
              custom_flag: enabled
            ---
            # Heading
            Body
            MD
        );

        $result = $this->createImporter(
            new MUI_Pro_Meta_Validator(),
            new MUI_Pro_Meta_Persister()
        )->process(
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
        self::assertSame('enabled', $GLOBALS['mui_test_post_meta'][21]['custom_flag']);
    }

    public function test_import_continues_with_warning_when_polylang_is_not_active(): void
    {
        $GLOBALS['mui_test_polylang_available'] = false;
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: No Polylang Post
            slug: no-polylang-post
            category:
              - plugin
            postType: post
            lang: ja
            translations:
              en: no-polylang-post-en
            ---
            # Heading
            Body
            MD
        );

        $result = $this->createImporter()->process(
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
        self::assertSame('create', $result['action']);
        self::assertSame('warning', $result['logs'][0]['level']);
        self::assertSame('Polylang is not active. `lang` and `translations` were ignored.', $result['logs'][0]['message']);
        self::assertSame('ja', $result['preview']['lang']);
        self::assertSame(array(), $GLOBALS['mui_test_polylang_translations']);
    }
}
