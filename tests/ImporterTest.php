<?php

final class ImporterTest extends ImporterTestCase
{
    public function test_term_creation_warnings_are_grouped_by_taxonomy(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<'MD'
            ---
            title: Grouped Terms
            slug: grouped-terms
            postType: post
            category:
              - plugin
              - technology
              - column
            ---
            Content
            MD
        );

        $file = array(
            'name' => 'grouped-terms.md',
            'tmp_name' => $this->markdownPath,
            'error' => UPLOAD_ERR_OK,
        );
        $settings = array(
            'dry_run' => true,
            'allow_update' => false,
            'status_mode' => 'frontmatter',
        );

        $preview = $this->createImporter()->process($file, $settings);
        self::assertTrue($preview['success']);
        $preview_messages = array_column($preview['logs'], 'message');
        self::assertSame(
            1,
            count(array_filter($preview_messages, static fn (string $message): bool => str_contains($message, 'will be created in taxonomy')))
        );
        self::assertContains(
            'Term `technology`, `column` will be created in taxonomy `category`.',
            $preview_messages
        );

        $settings['dry_run'] = false;
        $import = $this->createImporter()->process($file, $settings);
        self::assertTrue($import['success']);
        $import_messages = array_column($import['logs'], 'message');
        self::assertContains(
            'Created term `technology`, `column` in taxonomy `category`.',
            $import_messages
        );
    }

    public function test_core_import_previews_and_persists_meta(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<'MD'
            ---
            title: Meta Ignored
            slug: meta-ignored
            postType: post
            meta:
              custom_key: value
            ---
            # Heading
            Body
            MD
        );

        $file = array(
            'name' => 'meta-ignored.md',
            'tmp_name' => $this->markdownPath,
            'error' => UPLOAD_ERR_OK,
        );
        $settings = array(
            'dry_run' => true,
            'allow_update' => false,
            'status_mode' => 'frontmatter',
        );

        $dry_run = $this->createImporter()->process($file, $settings);
        self::assertTrue($dry_run['success']);
        self::assertSame('create', $dry_run['action']);
        self::assertSame(array('meta' => array('custom_key' => 'value')), $dry_run['preview']['extra_data']);


        $settings['dry_run'] = false;
        $result = $this->createImporter()->process($file, $settings);
        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);

        self::assertSame('Meta Ignored', $GLOBALS['Marklane_test_posts'][$result['post_id']]->post_title);
        self::assertSame('value', $GLOBALS['Marklane_test_post_meta'][$result['post_id']]['custom_key']);
    }

    public function test_dry_run_and_import_report_the_same_missing_translation_warning(): void
    {
        file_put_contents(
            $this->markdownPath,
            "---\ntitle: New Translation\nslug: new-translation\nlang: ja\ntranslations:\n  en: sample-post-en\n  fr: missing-fr\n---\nBody\n"
        );

        $file = array(
            'name' => 'new-translation.md',
            'tmp_name' => $this->markdownPath,
            'error' => UPLOAD_ERR_OK,
        );
        $settings = array(
            'dry_run' => true,
            'allow_update' => false,
            'status_mode' => 'frontmatter',
        );
        $importer = $this->createImporter();
        $preview = $importer->process($file, $settings);
        self::assertTrue($preview['success']);
        $messages = array_column($preview['logs'], 'message');
        $warning = 'Translation target for language `fr` with slug `missing-fr` was not found.';
        self::assertContains(array('level' => 'warning', 'message' => $warning, 'translation_language' => 'fr'), $preview['logs']);
        self::assertContains('Planned action: Create', $messages);
        self::assertContains('Translation targets: ja, en', $messages);
        self::assertNotContains('Dry run only. No content was saved.', $messages);
        self::assertNotContains('New post created.', $messages);
        self::assertSame(array(), $GLOBALS['Marklane_test_polylang_translations']);
        self::assertArrayNotHasKey(200, $GLOBALS['Marklane_test_posts']);

        $settings['dry_run'] = false;
        $result = $importer->process($file, $settings);
        self::assertTrue($result['success']);
        self::assertContains(array('level' => 'warning', 'message' => $warning, 'translation_language' => 'fr'), $result['logs']);
        self::assertContains('Linked translations for languages: ja, en', array_column($result['logs'], 'message'));
        self::assertContains('New post created.', array_column($result['logs'], 'message'));
    }

    public function test_import_preserves_backslashes_in_fenced_code_blocks(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<'MD'
            ---
            title: Cache Paths
            slug: cache-paths
            category:
              - plugin
            postType: post
            ---
            # Cache Paths

            ```powershell
            setx BUN_INSTALL_CACHE_DIR V:\cache\Bun
            npm config set cache V:\cache\npm
            pnpm config set store-dir V:\cache\pnpm
            ```
            MD
        );

        $result = $this->createImporter()->process(
            array(
                'name' => 'cache-paths.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => false,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        $content = $GLOBALS['Marklane_test_posts'][$result['post_id']]->post_content;
        self::assertStringContainsString('V:\cache\Bun', $content);
        self::assertStringContainsString('V:\cache\npm', $content);
        self::assertStringContainsString('V:\cache\pnpm', $content);
    }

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
        self::assertSame('Update', $result['preview']['mode_label']);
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
        $messages = array_column($result['logs'], 'message');
        self::assertContains('Planned action: Update', $messages);
        self::assertContains('Translation targets: ja, en', $messages);
        self::assertNotContains('Dry run only. No content was saved.', $messages);
        self::assertSame(array(), $GLOBALS['Marklane_test_polylang_translations']);
        self::assertSame(
            array(),
            array_values(array_filter(
                $messages,
                static fn (string $message): bool => str_contains($message, 'Update lookup')
            ))
        );
    }

    public function test_lookup_falls_back_to_exact_post_name_scan_when_name_query_returns_wrong_slug(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: English Post
            slug: ahrefs-web-analytics-en
            category:
              - plugin
            postType: post
            lang: en
            translations:
              ja: ahrefs-web-analytics-ja
            ---
            # Heading
            Body
            MD
        );
        $GLOBALS['Marklane_test_posts'][371] = new WP_Post(371, 'ahrefs-web-analytics-ja', 'post', 'Japanese Article', 'publish');
        $GLOBALS['Marklane_test_posts'][372] = new WP_Post(372, 'ahrefs-web-analytics-en', 'post', 'English Article', 'publish');
        $GLOBALS['Marklane_test_post_languages'][371] = 'ja';
        $GLOBALS['Marklane_test_post_languages'][372] = 'en';
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args): array {
            $posts = $GLOBALS['Marklane_test_posts'] ?? array();
            if (isset($args['name']) && $args['name'] === 'ahrefs-web-analytics-en') {
                return array($posts[371]);
            }

            return array_values(
                array_filter(
                    $posts,
                    static function ($post) use ($args): bool {
                        if (!$post instanceof WP_Post) {
                            return false;
                        }

                        if (isset($args['post_type']) && $post->post_type !== $args['post_type']) {
                            return false;
                        }

                        return true;
                    }
                )
            );
        };

        $result = $this->createImporter()->process(
            array(
                'name' => 'ahrefs-web-analytics-en.md',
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
        self::assertSame(372, $result['post_id']);
        self::assertSame(372, $result['preview']['lookup_debug']['matched_post_id']);
        self::assertSame('ahrefs-web-analytics-en', $result['preview']['lookup_debug']['candidates'][0]['slug']);
        self::assertFalse($result['preview']['lookup_debug']['candidates'][0]['returned_by_name_query']);

        self::assertSame(372, $result['preview']['lookup_debug']['candidates'][0]['post_id']);
        self::assertSame('English Article', $result['preview']['lookup_debug']['candidates'][0]['title']);
        self::assertSame('publish', $result['preview']['lookup_debug']['candidates'][0]['status']);
        self::assertSame('en', $result['preview']['lookup_debug']['candidates'][0]['lang']);
        self::assertTrue($result['preview']['lookup_debug']['candidates'][0]['matches_lookup']);

        $messages = array_column($result['logs'], 'message');
        self::assertSame(
            array(),
            array_values(array_filter(
                $messages,
                static fn (string $message): bool => str_contains($message, 'Update lookup')
            ))
        );
    }

    public function test_lookup_falls_back_to_translation_set_when_direct_slug_search_returns_none(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: English Post
            slug: ahrefs-web-analytics-en
            category:
              - plugin
            postType: post
            lang: en
            translations:
              ja: ahrefs-web-analytics-ja
            ---
            # Heading
            Body
            MD
        );
        $GLOBALS['Marklane_test_posts'][371] = new WP_Post(371, 'ahrefs-web-analytics-ja', 'post', 'Japanese Article', 'publish');
        $GLOBALS['Marklane_test_posts'][372] = new WP_Post(372, 'ahrefs-web-analytics-en', 'post', 'English Article', 'publish');
        $GLOBALS['Marklane_test_post_languages'][371] = 'ja';
        $GLOBALS['Marklane_test_post_languages'][372] = 'en';
        $GLOBALS['Marklane_test_polylang_translations'][] = array(
            'ja' => 371,
            'en' => 372,
        );
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args): array {
            $posts = $GLOBALS['Marklane_test_posts'] ?? array();

            if (isset($args['name']) && $args['name'] === 'ahrefs-web-analytics-en') {
                return array();
            }

            if (!isset($args['name']) && isset($args['post_type']) && $args['post_type'] === 'post') {
                return array($posts[371]);
            }

            return array_values(
                array_filter(
                    $posts,
                    static function ($post) use ($args): bool {
                        if (!$post instanceof WP_Post) {
                            return false;
                        }

                        if (isset($args['name']) && $post->post_name !== $args['name']) {
                            return false;
                        }

                        if (isset($args['post_type']) && $post->post_type !== $args['post_type']) {
                            return false;
                        }

                        return true;
                    }
                )
            );
        };

        $result = $this->createImporter()->process(
            array(
                'name' => 'ahrefs-web-analytics-en.md',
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
        self::assertSame(372, $result['post_id']);
        self::assertSame(372, $result['preview']['lookup_debug']['matched_post_id']);
        self::assertSame('translation_set', $result['preview']['lookup_debug']['matched_via']);
    }

    public function test_lookup_queries_disable_polylang_current_language_filter(): void
    {
        $seen_lang_args = array();
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args) use (&$seen_lang_args): array {
            $seen_lang_args[] = $args['lang'] ?? null;
            $posts = $GLOBALS['Marklane_test_posts'] ?? array();

            return array_values(
                array_filter(
                    $posts,
                    static function ($post) use ($args): bool {
                        if (!$post instanceof WP_Post) {
                            return false;
                        }

                        if (isset($args['name']) && $post->post_name !== $args['name']) {
                            return false;
                        }

                        if (isset($args['post_type']) && $post->post_type !== $args['post_type']) {
                            return false;
                        }

                        return true;
                    }
                )
            );
        };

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
        self::assertContains('', $seen_lang_args);
    }

    public function test_lookup_without_lang_updates_existing_post_even_when_polylang_is_active(): void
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
            ---
            # Heading
            Body
            MD
        );
        unset($GLOBALS['Marklane_test_posts'][22], $GLOBALS['Marklane_test_post_languages'][22]);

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
        self::assertSame('', $result['preview']['lang']);
        self::assertFalse($result['preview']['lookup_debug']['uses_language_filter']);
        self::assertSame('direct', $result['preview']['lookup_debug']['matched_via']);
    }

    public function test_lookup_without_lang_still_errors_when_multiple_posts_share_same_slug(): void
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
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertSame(
            'Multiple posts share the same `slug + post_type`, so the update target cannot be determined.',
            $result['logs'][0]['message']
        );
    }

    public function test_legacy_source_hash_without_import_fingerprint_is_reimported_once(): void
    {
        $GLOBALS['Marklane_test_post_meta'][21]['_marklane_markdown_source_hash'] = hash('sha256', (string) file_get_contents($this->markdownPath));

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
        self::assertSame('sample-post', $result['preview']['slug']);
        self::assertSame(21, $result['preview']['lookup_debug']['matched_post_id']);
        self::assertNotSame(
            '',
            (string) get_post_meta(21, '_marklane_markdown_import_fingerprint', true)
        );
    }

    public function test_update_does_not_store_uploaded_markdown_attachment(): void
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
        self::assertSame(0, $result['attachment_id']);
        self::assertEmpty(get_post_meta(21, '_marklane_markdown_attachment_id', true));
    }

    public function test_update_keeps_existing_library_file_when_local_markdown_matches(): void
    {
        // Make attachment 501's file content identical to markdownPath so the
        // SHA-256 hash matches and the importer can reuse it rather than
        // creating a new attachment.
        file_put_contents($this->existingAttachmentPath, (string) file_get_contents($this->markdownPath));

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
        self::assertSame(0, $result['attachment_id']);
        self::assertStringContainsString('Sample Post', (string) file_get_contents($this->existingAttachmentPath));

        unlink($renamedPath);
    }

    public function test_create_does_not_reuse_matching_or_renamed_media_attachment(): void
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
        $GLOBALS['Marklane_test_posts'][601] = new WP_Post(601, 'new-garden-log', 'attachment', 'new-garden-log', 'inherit');
        $GLOBALS['Marklane_test_attachment_paths'][601] = $existingLibraryPath;

        // A renamed library attachment must not be reused either.
        $renamedLibraryPath = sys_get_temp_dir() . '/new-garden-log-1.md';
        file_put_contents($renamedLibraryPath, (string) file_get_contents($createPath));
        $GLOBALS['Marklane_test_posts'][602] = new WP_Post(602, 'new-garden-log-1', 'attachment', 'new-garden-log-1', 'inherit');
        $GLOBALS['Marklane_test_attachment_paths'][602] = $renamedLibraryPath;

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
        self::assertSame(0, $result['attachment_id']);

        unlink($createPath);
        unlink($existingLibraryPath);
        unlink($renamedLibraryPath);
    }

    public function test_create_does_not_replace_same_named_markdown_attachment_contents(): void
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
        $GLOBALS['Marklane_test_posts'][603] = new WP_Post(603, 'new-garden-log', 'attachment', 'new-garden-log', 'inherit');
        $GLOBALS['Marklane_test_attachment_paths'][603] = $existingLibraryPath;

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
        self::assertSame(0, $result['attachment_id']);
        self::assertSame('stale markdown', (string) file_get_contents($existingLibraryPath));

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

    public function test_it_uses_filename_as_title_when_frontmatter_title_and_h1_are_missing(): void
    {
        file_put_contents($this->markdownPath, "Body without a heading.\n");

        $file = array(
            'name' => 'filename-fallback.md',
            'tmp_name' => $this->markdownPath,
            'error' => UPLOAD_ERR_OK,
        );
        $settings = array(
            'dry_run' => true,
            'allow_update' => false,
            'status_mode' => 'frontmatter',
        );

        $importer = $this->createImporter();
        $preview = $importer->process($file, $settings);
        self::assertTrue($preview['success']);
        self::assertSame('create', $preview['action']);
        self::assertSame('Create', $preview['preview']['mode_label']);
        self::assertSame('filename-fallback', $preview['preview']['title']);
        self::assertSame('filename-fallback', $preview['preview']['slug']);
        self::assertSame('draft', $preview['preview']['post_status']);

        $settings['dry_run'] = false;
        $result = $importer->process($file, $settings);
        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);
        self::assertSame('filename-fallback', $GLOBALS['Marklane_test_posts'][$result['post_id']]->post_title);
    }

    public function test_it_preserves_explicit_title_without_h1(): void
    {
        file_put_contents($this->markdownPath, "---\ntitle: Explicit Title\n---\nBody without a heading.\n");

        $result = $this->createImporter()->process(
            array(
                'name' => 'explicit-title.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => false,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('Explicit Title', $result['preview']['title']);
        self::assertSame('explicit-title', $result['preview']['slug']);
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
        self::assertSame('sample-post', $GLOBALS['Marklane_test_posts'][$result['post_id']]->post_name);
        self::assertSame('draft', $GLOBALS['Marklane_test_posts'][$result['post_id']]->post_status);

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
            new class extends Marklane_Frontmatter_Validator {
                public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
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
            $result['preview']['extra_data']
        );
    }

    public function test_save_post_calls_extra_data_persister_with_extra_data(): void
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
            ---
            # Heading
            Body
            MD
        );

        $captured = array();

        $result = $this->createImporter(
            new class extends Marklane_Frontmatter_Validator {
                public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
                {
                    return array(
                        'subtitle' => 'Short summary',
                    );
                }
            },
            null,
            static function (int $post_id, array $extra_data, int $attachment_id) use (&$captured): void {
                $captured = array(
                    'post_id' => $post_id,
                    'extra_data' => $extra_data,
                    'attachment_id' => $attachment_id,
                );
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
        self::assertSame(21, $captured['post_id']);
        self::assertSame(array('subtitle' => 'Short summary'), $captured['extra_data']);
        self::assertIsInt($captured['attachment_id']);
    }

    public function test_existing_post_is_restored_when_later_persistence_fails(): void
    {
        $GLOBALS['Marklane_test_object_terms'][21]['category'] = array(10);
        $GLOBALS['Marklane_test_post_meta'][21]['_thumbnail_id'] = 999;

        file_put_contents(
            $this->existingAttachmentPath,
            <<<MD
            ---
            title: Changed title
            slug: sample-post
            category:
              - plugin
            postType: post
            lang: ja
            featuredImage: ./hero.jpg
            ---
            Changed body
            MD
        );

        $result = $this->createImporter(
            new class extends Marklane_Frontmatter_Validator {
                public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
                {
                    return array('subtitle' => 'Short summary');
                }
            },
            null,
            static function (): void {
                throw new RuntimeException('Injected persistence failure.');
            }
        )->process(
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

        self::assertFalse($result['success']);
        self::assertSame('Japanese Post', $GLOBALS['Marklane_test_posts'][21]->post_title);
        self::assertSame('', $GLOBALS['Marklane_test_posts'][21]->post_content);
        self::assertSame(array(10), $GLOBALS['Marklane_test_object_terms'][21]['category']);
        self::assertSame(999, $GLOBALS['Marklane_test_post_meta'][21]['_thumbnail_id']);
    }

    public function test_existing_media_library_markdown_keeps_attachment_reference(): void
    {
        file_put_contents($this->existingAttachmentPath, (string) file_get_contents($this->markdownPath));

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
        self::assertSame(501, $result['attachment_id']);
        self::assertSame(501, get_post_meta(21, '_marklane_markdown_attachment_id', true));
    }

    public function test_source_changes_force_reimport_even_when_content_hash_matches(): void
    {
        $importer = $this->createImporter();
        $local = array(
            'name' => 'sample-post.md',
            'tmp_name' => $this->markdownPath,
            'error' => UPLOAD_ERR_OK,
        );
        $media = array(
            'name' => 'sample-post.md',
            'tmp_name' => $this->existingAttachmentPath,
            'error' => UPLOAD_ERR_OK,
            'attachment_id' => 501,
            'is_existing_attachment' => true,
        );
        file_put_contents($this->existingAttachmentPath, (string) file_get_contents($this->markdownPath));
        $options = array('dry_run' => false, 'allow_update' => true, 'status_mode' => 'frontmatter');

        $first = $importer->process($local, $options);
        self::assertTrue($first['success']);
        self::assertSame(0, $first['attachment_id']);

        $selected = $importer->process($media, $options);
        self::assertTrue($selected['success']);
        self::assertSame('update', $selected['action']);
        self::assertSame(501, $selected['attachment_id']);
        self::assertSame(501, get_post_meta(21, '_marklane_markdown_attachment_id', true));

        $preview = $importer->process($local, array_merge($options, array('dry_run' => true)));
        self::assertTrue($preview['success']);
        self::assertSame('update', $preview['action']);
        self::assertSame(501, get_post_meta(21, '_marklane_markdown_attachment_id', true));

        $local_again = $importer->process($local, $options);
        self::assertTrue($local_again['success']);
        self::assertSame('update', $local_again['action']);
        self::assertSame(0, $local_again['attachment_id']);
        self::assertEmpty(get_post_meta(21, '_marklane_markdown_attachment_id', true));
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
        self::assertArrayNotHasKey('_marklane_markdown_attachment_id', $GLOBALS['Marklane_test_post_meta'][21]);
        self::assertSame('2026-03-24 00:00:00', $GLOBALS['Marklane_test_post_meta'][21]['_marklane_markdown_imported_at']);
        self::assertSame(
            hash('sha256', (string) file_get_contents($this->markdownPath)),
            $GLOBALS['Marklane_test_post_meta'][21]['_marklane_markdown_source_hash']
        );
    }

    public function test_meta_lang_is_included_in_preview_and_saved(): void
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
            new Marklane_Frontmatter_Validator()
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
                'meta' => array(
                    'lang' => 'ja',
                ),
            ),
            $dry_run_result['preview']['extra_data']
        );

        $save_result = $this->createImporter(
            new Marklane_Frontmatter_Validator(),
            null,
            static function (int $post_id, array $extra_data): void {
                (new Marklane_Meta_Persister())->persist($post_id, $extra_data);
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

        self::assertTrue($save_result['success']);
    }

    public function test_meta_persister_preserves_backslashes_in_string_and_list_values(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<'MD'
            ---
            title: Sample Post
            slug: sample-post
            category:
              - plugin
            postType: post
            lang: ja
            meta:
              cache_path: 'V:\cache\npm'
              cache_paths:
                - 'V:\cache\Bun'
                - 'V:\cache\pnpm'
            ---
            # Heading
            Body
            MD
        );

        $result = $this->createImporter(
            new Marklane_Frontmatter_Validator(),
            null,
            static function (int $post_id, array $extra_data): void {
                (new Marklane_Meta_Persister())->persist($post_id, $extra_data);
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
        self::assertSame('V:\cache\npm', $GLOBALS['Marklane_test_post_meta'][21]['cache_path']);
        self::assertSame(
            array('V:\cache\Bun', 'V:\cache\pnpm'),
            $GLOBALS['Marklane_test_post_meta'][21]['cache_paths']
        );
    }

    public function test_import_continues_with_warning_when_polylang_is_not_active(): void
    {
        $GLOBALS['Marklane_test_polylang_available'] = false;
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
        self::assertSame(array(), $GLOBALS['Marklane_test_polylang_translations']);
    }

    public function test_recovery_ignores_protected_meta_and_taxonomy_alias_without_dropping_valid_fields(): void
    {
        file_put_contents(
            $this->markdownPath,
            "---\ntitle: Retained Title\nslug: nested-recovery-case\nmeta:\n  _private_key: no\n  subtitle: Keep me\ntaxonomies:\n  category:\n    - wrong-place\n---\n# Heading\n"
        );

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
                'recover_invalid_frontmatter' => true,
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('Retained Title', $result['preview']['title']);
        self::assertSame(array('subtitle' => 'Keep me'), $result['preview']['extra_data']['meta']);
    }

    public function test_recovery_keeps_valid_meta_when_another_value_is_invalid(): void
    {
        $invalid_values = array(
            "  bad: {nested: value}\n",
            "  'bad key': {nested: value}\n",
            "  bad: [first, {nested: value}]\n",
            "  bad: [first, 2]\n",
            "  bad: [first, '']\n",
        );

        foreach ($invalid_values as $invalid_value) {
            file_put_contents(
                $this->markdownPath,
                "---\ntitle: Retained Title\nslug: invalid-meta-recovery\nmeta:\n  subtitle: Keep me\n"
                . $invalid_value
                . "---\n# Heading\n"
            );

            $result = $this->createImporter()->process(
                array(
                    'name' => 'sample-post.md',
                    'tmp_name' => $this->markdownPath,
                    'error' => UPLOAD_ERR_OK,
                ),
                array(
                    'dry_run' => true,
                    'recover_invalid_frontmatter' => true,
                )
            );

            self::assertTrue($result['success']);
            self::assertSame(array('subtitle' => 'Keep me'), $result['preview']['extra_data']['meta']);
        }
    }
    public function test_invalid_taxonomy_key_recovery_retains_valid_sibling(): void
    {
        $GLOBALS['Marklane_test_terms']['plugin_type']['featured'] = new WP_Term(50, 'featured', 'plugin_type', 'featured');
        file_put_contents(
            $this->markdownPath,
            "---\ntitle: Nested Taxonomy Recovery\nslug: nested-taxonomy-recovery\ntaxonomies:\n  plugin_type:\n    - featured\n  '!!!':\n    - invalid\n---\n# Heading\n"
        );

        $importer = $this->createImporter(null, array(
            'post_types' => array('post'),
            'taxonomies' => array('category', 'post_tag', 'plugin_type'),
        ));
        $result = $importer->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'recover_invalid_frontmatter' => true,
            )
        );

        self::assertTrue($result['success']);
        self::assertSame(
            array('plugin_type' => array('featured')),
            $result['preview']['extra_data']['taxonomies']
        );
    }

    public function test_recovery_removes_missing_term_using_raw_taxonomy_alias(): void
    {
        $GLOBALS['Marklane_test_capabilities']['edit_post:21'] = false;
        file_put_contents(
            $this->markdownPath,
            "---\ntitle: Taxonomy Alias Recovery\nslug: sample-post\nlang: ja\nmeta:\n  subtitle: Keep me\ntaxonomies:\n  'plugin_type ':\n    - missing-term\n---\n# Heading\n"
        );

        $result = $this->createImporter(null, array(
            'post_types' => array('post'),
            'taxonomies' => array('category', 'post_tag', 'plugin_type'),
        ))->process(
            array(
                'name' => 'sample-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'recover_invalid_frontmatter' => true,
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('create', $result['action']);
        self::assertNotSame(21, $result['post_id']);
        self::assertSame('Japanese Post', $GLOBALS['Marklane_test_posts'][21]->post_title);
        self::assertSame(array('subtitle' => 'Keep me'), $result['preview']['extra_data']['meta']);
        self::assertArrayNotHasKey('taxonomies', $result['preview']['extra_data']);
    }

}
