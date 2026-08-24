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

    public function test_same_source_is_reimported_when_polylang_becomes_available(): void
    {
        $GLOBALS['Marklane_test_posts'][81] = new WP_Post(81, 'fingerprint-polylang', 'post', 'Fingerprint Polylang', 'draft');
        $GLOBALS['Marklane_test_post_languages'][81] = 'ja';
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Fingerprint Polylang
            slug: fingerprint-polylang
            category:
              - plugin
            postType: post
            lang: ja
            ---
            # Fingerprint Polylang

            Body
            MD
        );
        $GLOBALS['Marklane_test_polylang_available'] = false;

        $first = $this->createImporter()->process(
            array(
                'name' => 'fingerprint-polylang.md',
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
        self::assertSame('update', $first['action']);

        $GLOBALS['Marklane_test_polylang_available'] = true;
        $second = $this->createImporter()->process(
            array(
                'name' => 'fingerprint-polylang.md',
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
        self::assertSame('update', $second['action']);
        self::assertSame(81, $second['post_id']);
    }

    public function test_same_source_is_reimported_when_translation_target_appears(): void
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
              en: late-translation
            ---
            # Sample Post

            Body
            MD
        );

        $first = $this->createImporter()->process(
            array(
                'name' => 'sample-post.md',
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
        self::assertSame('update', $first['action']);

        $GLOBALS['Marklane_test_posts'][91] = new WP_Post(91, 'late-translation', 'post', 'Late Translation', 'publish');
        $GLOBALS['Marklane_test_post_languages'][91] = 'en';

        $second = $this->createImporter()->process(
            array(
                'name' => 'sample-post.md',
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
        self::assertSame('update', $second['action']);
        self::assertContains(
            array('ja' => 21, 'en' => 91),
            $GLOBALS['Marklane_test_polylang_translations']
        );
    }
}
