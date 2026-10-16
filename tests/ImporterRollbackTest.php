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

final class Marklane_Noncloneable_Meta_Test_Value
{
    public string $path = 'C:\\docs';

    private function __clone()
    {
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

    public function test_deep_slashing_preserves_object_property_strings(): void
    {
        $importer = $this->createImporter();
        $method = new ReflectionMethod(Marklane_Importer::class, 'slash_meta_value');
        $method->setAccessible(true);
        $original = (object) array('path' => 'C:\\docs', 'nested' => array('text' => '"quoted"'));

        $result = $method->invoke($importer, $original);

        self::assertSame('C:\\docs', $original->path);
        self::assertSame(wp_slash($original->path), $result->path);
        self::assertSame(wp_slash('"quoted"'), $result->nested['text']);
    }

    public function test_deep_slashing_handles_serializable_noncloneable_objects(): void
    {
        $original = new Marklane_Noncloneable_Meta_Test_Value();

        $method = new ReflectionMethod(Marklane_Importer::class, 'slash_meta_value');
        $method->setAccessible(true);
        $result = $method->invoke($this->createImporter(), $original);

        self::assertSame('C:\\docs', $original->path);
        self::assertSame(wp_slash($original->path), $result->path);
        self::assertNotSame($original, $result);
    }

    public function test_readonly_metadata_is_detected_before_updating_a_post(): void
    {
        if (PHP_VERSION_ID < 80100) {
            self::markTestSkipped('Readonly properties require PHP 8.1.');
        }

        $value = eval('return new class() { public readonly string $path; public function __construct() { $this->path = "C:\\\\docs"; } };');
        $method = new ReflectionMethod(Marklane_Importer::class, 'has_readonly_meta_property');
        $method->setAccessible(true);

        self::assertTrue($method->invoke($this->createImporter(), array('nested' => $value)));
        self::assertFalse($method->invoke($this->createImporter(), (object) array('path' => 'plain')));
    }

    public function test_cloned_private_readonly_property_is_not_reassigned(): void
    {
        if (PHP_VERSION_ID < 80100) {
            self::markTestSkipped('Readonly properties require PHP 8.1.');
        }

        $original = eval('return new class() { private readonly string $secret; public string $path = "C:\\\\docs"; public function __construct() { $this->secret = "unchanged"; } public function secret(): string { return $this->secret; } };');
        $method = new ReflectionMethod(Marklane_Importer::class, 'slash_meta_value');
        $method->setAccessible(true);
        $result = $method->invoke($this->createImporter(), $original);

        self::assertNotSame($original, $result);
        self::assertSame('unchanged', $result->secret());
        self::assertSame(wp_slash($original->path), $result->path);
    }

    public function test_deep_slashing_preserves_arrayobject_storage(): void
    {
        $original = new ArrayObject(array('path' => 'C:\\\\docs'));
        $method = new ReflectionMethod(Marklane_Importer::class, 'slash_meta_value');
        $method->setAccessible(true);

        $result = $method->invoke($this->createImporter(), $original);

        self::assertInstanceOf(ArrayObject::class, $result);
        self::assertSame($original->getArrayCopy(), $result->getArrayCopy());
        self::assertNotSame($original, $result);
    }

    public function test_uninitialized_readonly_metadata_does_not_block_updates(): void
    {
        if (PHP_VERSION_ID < 80100) {
            self::markTestSkipped('Readonly properties require PHP 8.1.');
        }

        $value = eval('return new class() { public readonly string $unused; };');
        $method = new ReflectionMethod(Marklane_Importer::class, 'has_readonly_meta_property');
        $method->setAccessible(true);

        self::assertFalse($method->invoke($this->createImporter(), $value));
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
