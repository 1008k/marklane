<?php

final class Marklane_Rollback_Test_Validator extends Marklane_Frontmatter_Validator
{
    /**
     * @param array<string, mixed> $frontmatter
     * @param array<string, mixed> $whitelist
     * @return array<string, mixed>
     */
    public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
    {
        return array(
            'meta' => array(
                'subtitle' => 'Trigger downstream persistence',
            ),
        );
    }
}

final class ImporterRollbackTest extends ImporterTestCase
{
    public function test_restoring_existing_post_preserves_escaped_meta_values(): void
    {
        $original = '{"path":"C:\\\\docs","quote":"\\\"text\\\""}';
        $GLOBALS['Marklane_test_post_meta'][21]['custom_payload'] = 'changed';

        $importer = $this->createImporter();
        $method = new ReflectionMethod(Marklane_Importer::class, 'restore_existing_post_state');
        $method->setAccessible(true);
        $method->invoke(
            $importer,
            21,
            array(
                'post' => array(
                    'ID' => 21,
                    'post_name' => 'sample-post',
                    'post_type' => 'post',
                    'post_title' => 'Japanese Post',
                    'post_status' => 'draft',
                ),
                'terms' => array(),
                'meta' => array(
                    'custom_payload' => array('exists' => true, 'value' => $original),
                ),
                'translations' => array(),
            )
        );

        self::assertSame($original, $GLOBALS['Marklane_test_post_meta'][21]['custom_payload']);
    }

    public function test_object_metadata_is_rejected_before_update(): void
    {
        $method = new ReflectionMethod(Marklane_Importer::class, 'has_unsupported_meta_object');
        $method->setAccessible(true);

        $shared = (object) array('path' => 'C:\\\\docs');
        $value = (object) array('first' => $shared, 'second' => $shared);
        self::assertTrue($method->invoke($this->createImporter(), $value));
        self::assertTrue($method->invoke($this->createImporter(), array('nested' => $shared)));
        self::assertFalse($method->invoke($this->createImporter(), array('nested' => 'safe')));
    }

    public function test_metadata_array_references_are_rejected_before_update(): void
    {
        $shared = 'C:\\\\docs';
        $withAlias = array('first' => &$shared, 'second' => &$shared);
        $nested = array('payload' => $withAlias);

        $method = new ReflectionMethod(Marklane_Importer::class, 'has_unsupported_meta_object');
        $method->setAccessible(true);

        self::assertTrue($method->invoke($this->createImporter(), $nested));
        self::assertFalse($method->invoke($this->createImporter(), array('first' => $shared, 'second' => $shared)));
    }

    public function test_nested_array_slashing_preserves_string_values(): void
    {
        $method = new ReflectionMethod(Marklane_Importer::class, 'slash_meta_value');
        $method->setAccessible(true);
        $original = array('nested' => array('path' => 'C:\\\\docs'));

        self::assertSame(wp_slash($original['nested']['path']), $method->invoke($this->createImporter(), $original)['nested']['path']);
    }

    public function test_dry_run_rejects_unsupported_existing_metadata_without_mutation(): void
    {
        $original = (object) array('path' => 'C:\\\\docs');
        $GLOBALS['Marklane_test_post_meta'][21]['_thumbnail_id'] = $original;
        $importer = $this->createImporter();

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

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertSame($original, $GLOBALS['Marklane_test_post_meta'][21]['_thumbnail_id']);
    }

    public function test_new_post_is_removed_when_downstream_persistence_fails(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<'MD'
            ---
            title: Rollback Target
            slug: rollback-target
            category:
              - plugin
            postType: post
            ---
            # Rollback Target

            Body
            MD
        );

        $importer = $this->createImporter(
            new Marklane_Rollback_Test_Validator(),
            null,
            static function (): void {
                throw new RuntimeException('Injected persistence failure.');
            }
        );

        $result = $importer->process(
            array(
                'name' => 'rollback-target.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => false,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertContains('Injected persistence failure.', array_column($result['logs'], 'message'));

        foreach ($GLOBALS['Marklane_test_posts'] as $post) {
            if ($post instanceof WP_Post) {
                self::assertNotSame('rollback-target', $post->post_name);
            }
        }
    }
}
