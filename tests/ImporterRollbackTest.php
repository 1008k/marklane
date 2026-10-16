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

final class Marklane_Failing_Clone_Meta_Test_Value
{
    public string $path = 'C:\\docs';

    public function __clone()
    {
        throw new RuntimeException('Cloning is unavailable.');
    }
}

final class Marklane_Cyclic_Clone_Meta_Test_Value
{
    public $self = null;

    public function __clone()
    {
        $this->self = $this;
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

    public function test_unsupported_metadata_objects_are_detected_before_update(): void
    {
        $method = new ReflectionMethod(Marklane_Importer::class, 'has_unsupported_meta_object');
        $method->setAccessible(true);

        self::assertTrue($method->invoke($this->createImporter(), new Marklane_Noncloneable_Meta_Test_Value()));
        self::assertFalse($method->invoke($this->createImporter(), (object) array('path' => 'plain')));
    }

    public function test_cyclic_metadata_is_rejected_before_update(): void
    {
        $value = new stdClass();
        $value->self = $value;

        $method = new ReflectionMethod(Marklane_Importer::class, 'has_unsupported_meta_object');
        $method->setAccessible(true);

        self::assertTrue($method->invoke($this->createImporter(), $value));
        self::assertFalse($method->invoke($this->createImporter(), array('nested' => 'safe')));
    }

    public function test_clone_created_cycle_is_rejected_during_conversion(): void
    {
        $value = new Marklane_Cyclic_Clone_Meta_Test_Value();
        $importer = $this->createImporter();
        $preflight = new ReflectionMethod(Marklane_Importer::class, 'has_unsupported_meta_object');
        $preflight->setAccessible(true);
        self::assertFalse($preflight->invoke($importer, $value));

        $convert = new ReflectionMethod(Marklane_Importer::class, 'slash_meta_value');
        $convert->setAccessible(true);
        $this->expectException(RuntimeException::class);
        $convert->invoke($importer, $value);
    }

    public function test_deep_slashing_does_not_change_private_object_properties(): void
    {
        $original = new class() {
            private string $secret = 'C:\\\\docs';
            public string $path = 'C:\\\\docs';

            public function secret(): string
            {
                return $this->secret;
            }
        };
        $method = new ReflectionMethod(Marklane_Importer::class, 'slash_meta_value');
        $method->setAccessible(true);
        $result = $method->invoke($this->createImporter(), $original);

        self::assertSame($original->secret(), $result->secret());
        self::assertSame(wp_slash($original->path), $result->path);
    }

    public function test_metadata_clone_failure_is_detectable_before_update(): void
    {
        $method = new ReflectionMethod(Marklane_Importer::class, 'slash_meta_value');
        $method->setAccessible(true);

        $this->expectException(RuntimeException::class);
        $method->invoke($this->createImporter(), new Marklane_Failing_Clone_Meta_Test_Value());
    }

    public function test_enum_metadata_is_rejected(): void
    {
        if (PHP_VERSION_ID < 80100) {
            self::markTestSkipped('Enums require PHP 8.1.');
        }

        $enum = eval('enum Marklane_Rollback_Test_Enum { case SAMPLE; } return Marklane_Rollback_Test_Enum::SAMPLE;');
        $method = new ReflectionMethod(Marklane_Importer::class, 'has_unsupported_meta_object');
        $method->setAccessible(true);

        self::assertTrue($method->invoke($this->createImporter(), $enum));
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
