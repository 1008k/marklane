<?php

final class ImportFingerprintTest extends ImporterTestCase
{
    public function test_same_source_and_same_output_settings_skip_second_save(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Fingerprint Post
            slug: fingerprint-post
            category:
              - plugin
            postType: post
            ---
            # Fingerprint Post

            Body
            MD
        );

        $first = $this->createImporter()->process(
            array(
                'name' => 'fingerprint-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'draft',
                'date_mode' => 'frontmatter',
            )
        );

        self::assertTrue($first['success']);
        self::assertSame('create', $first['action']);
        self::assertNotSame('', (string) get_post_meta($first['post_id'], '_marklane_markdown_import_fingerprint', true));

        $second = $this->createImporter()->process(
            array(
                'name' => 'fingerprint-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'draft',
                'date_mode' => 'frontmatter',
            )
        );

        self::assertTrue($second['success']);
        self::assertSame('no_change', $second['action']);
        self::assertSame($first['post_id'], $second['post_id']);

        $GLOBALS['Marklane_test_posts'][$first['post_id']]->post_content = '<p>Edited in WordPress</p>';
        $upload = array(
            'name' => 'fingerprint-post.md',
            'tmp_name' => $this->markdownPath,
            'error' => UPLOAD_ERR_OK,
        );
        $options = array('allow_update' => true, 'status_mode' => 'draft');
        $preview = $this->createImporter()->process($upload, array_merge($options, array('dry_run' => true)));
        self::assertSame('update', $preview['action']);
        $third = $this->createImporter()->process($upload, $options);
        self::assertSame('update', $third['action']);
        self::assertStringNotContainsString('Edited in WordPress', $GLOBALS['Marklane_test_posts'][$first['post_id']]->post_content);

        file_put_contents($this->markdownPath, file_get_contents($this->markdownPath) . "\n\n");
        update_post_meta($first['post_id'], 'unmanaged', 'edited');
        $fourth = $this->createImporter()->process($upload, $options);
        self::assertSame('no_change', $fourth['action']);

        $GLOBALS['Marklane_test_object_terms'][$first['post_id']]['category'] = array();
        $fifth = $this->createImporter()->process($upload, $options);
        self::assertSame('update', $fifth['action']);
        self::assertSame(array(10), $GLOBALS['Marklane_test_object_terms'][$first['post_id']]['category']);
    }

    public function test_current_meta_and_featured_image_are_compared(): void
    {
        file_put_contents($this->markdownPath, "---\ntitle: Compare fields\nslug: compare-fields\nfeaturedImage: hero.jpg\nmeta:\n  subtitle: original\n---\n# Heading\n");
        $upload = array('name' => 'compare-fields.md', 'tmp_name' => $this->markdownPath, 'error' => UPLOAD_ERR_OK);
        $options = array('allow_update' => true);
        $first = $this->createImporter()->process($upload, $options);
        self::assertTrue($first['success']);
        $post_id = $first['post_id'];
        self::assertSame('no_change', $this->createImporter()->process($upload, $options)['action']);
        update_post_meta($post_id, 'subtitle', 'edited');
        update_post_meta($post_id, '_thumbnail_id', 999);
        self::assertSame('update', $this->createImporter()->process($upload, array_merge($options, array('dry_run' => true)))['action']);
        self::assertSame('edited', get_post_meta($post_id, 'subtitle', true));
        self::assertSame('update', $this->createImporter()->process($upload, $options)['action']);
        self::assertSame('original', get_post_meta($post_id, 'subtitle', true));
        self::assertSame(701, (int) get_post_meta($post_id, '_thumbnail_id', true));
    }

    public function test_same_source_is_reimported_when_status_mode_changes(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Fingerprint Status Post
            slug: fingerprint-status-post
            category:
              - plugin
            postType: post
            ---
            # Fingerprint Status Post

            Body
            MD
        );

        $first = $this->createImporter()->process(
            array(
                'name' => 'fingerprint-status-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'draft',
                'date_mode' => 'frontmatter',
            )
        );

        self::assertTrue($first['success']);
        self::assertSame('draft', $GLOBALS['Marklane_test_posts'][$first['post_id']]->post_status);

        $second = $this->createImporter()->process(
            array(
                'name' => 'fingerprint-status-post.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'publish',
                'date_mode' => 'frontmatter',
            )
        );

        self::assertTrue($second['success']);
        self::assertSame('update', $second['action']);
        self::assertSame($first['post_id'], $second['post_id']);
        self::assertSame('publish', $GLOBALS['Marklane_test_posts'][$first['post_id']]->post_status);
    }
    public function test_changed_protected_meta_policy_reimports_identical_source(): void
    {
        file_put_contents(
            $this->markdownPath,
            "---\ntitle: Fingerprint Policy\nslug: fingerprint-policy\nmeta:\n  _private_key: permitted\n  subtitle: retained\n---\n# Heading\n"
        );
        $upload = array(
            'name' => 'fingerprint-policy.md',
            'tmp_name' => $this->markdownPath,
            'error' => UPLOAD_ERR_OK,
        );
        $options = array(
            'dry_run' => false,
            'allow_update' => true,
            'recover_invalid_frontmatter' => true,
        );

        $first = $this->createImporter()->process($upload, $options);
        self::assertTrue($first['success']);
        self::assertSame('create', $first['action']);
        self::assertSame('retained', get_post_meta($first['post_id'], 'subtitle', true));

        add_filter('marklane_allow_protected_meta_key', '__return_true');
        try {
            $second = $this->createImporter()->process($upload, $options);
            self::assertTrue($second['success']);
            self::assertSame('update', $second['action']);
            self::assertSame('permitted', get_post_meta($second['post_id'], '_private_key', true));
        } finally {
            remove_all_filters('marklane_allow_protected_meta_key');
        }
    }

    public function test_missing_custom_term_becomes_importable_without_source_change(): void
    {
        file_put_contents(
            $this->markdownPath,
            "---\ntitle: Term Recovery\nslug: fingerprint-term-recovery\ntaxonomies:\n  plugin_type: [featured]\n---\n# Heading\n"
        );
        $upload = array(
            'name' => 'term-recovery.md',
            'tmp_name' => $this->markdownPath,
            'error' => UPLOAD_ERR_OK,
        );
        $options = array(
            'allow_update' => true,
            'recover_invalid_frontmatter' => true,
        );
        $whitelist = array(
            'post_types' => array('post'),
            'taxonomies' => array('plugin_type'),
        );

        $first = $this->createImporter(null, $whitelist)->process($upload, $options);
        self::assertTrue($first['success']);
        self::assertSame('create', $first['action']);

        $GLOBALS['Marklane_test_terms']['plugin_type']['featured'] =
            new WP_Term(50, 'featured', 'plugin_type', 'featured');

        $second = $this->createImporter(null, $whitelist)->process($upload, $options);
        self::assertTrue($second['success']);
        self::assertSame('update', $second['action']);
        self::assertSame(array(50), $GLOBALS['Marklane_test_object_terms'][$second['post_id']]['plugin_type']);
    }

}
