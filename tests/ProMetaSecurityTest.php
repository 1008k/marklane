<?php

use PHPUnit\Framework\TestCase;

final class ProMetaSecurityTest extends TestCase
{
    protected function tearDown(): void
    {
        remove_all_filters('marklane_allow_protected_meta_key');
        unset($GLOBALS['Marklane_test_capabilities'], $GLOBALS['Marklane_test_post_meta']);
    }

    public function test_validator_keeps_arbitrary_non_protected_meta_available(): void
    {
        $validator = new Marklane_Frontmatter_Validator();
        $logger = new Marklane_Logger();

        $extra_data = $validator->validate(
            array(
                'meta' => array(
                    'my_plugin_score' => 90,
                    'subtitle' => 'Custom field',
                ),
            ),
            array(),
            $logger
        );

        self::assertSame(
            array(
                'meta' => array(
                    'my_plugin_score' => 90,
                    'subtitle' => 'Custom field',
                ),
            ),
            $extra_data
        );
    }

    public function test_validator_rejects_sequence_form_meta(): void
    {
        $validator = new Marklane_Frontmatter_Validator();

        $this->expectException(Marklane_Frontmatter_Exception::class);
        $this->expectExceptionMessage('`meta` must be an associative array.');

        $validator->validate(array('meta' => array('foo')), array(), new Marklane_Logger());
    }

    public function test_validator_rejects_mixed_numeric_meta_keys(): void
    {
        $validator = new Marklane_Frontmatter_Validator();

        $this->expectException(Marklane_Frontmatter_Exception::class);
        $this->expectExceptionMessage('`meta` must be an associative array.');

        $validator->validate(
            array('meta' => array('subtitle' => 'Good', 0 => 'Unexpected')),
            array(),
            new Marklane_Logger()
        );
    }


    public function test_validator_rejects_sequence_form_taxonomies(): void
    {
        $this->expectException(Marklane_Frontmatter_Exception::class);
        $this->expectExceptionMessage('`taxonomies` must be an associative array.');

        (new Marklane_Frontmatter_Validator())->validate(
            array('taxonomies' => array('plugin_type')),
            array('taxonomies' => array('plugin_type')),
            new Marklane_Logger()
        );
    }

    public function test_validator_rejects_colliding_sanitized_meta_keys(): void
    {
        $this->expectException(Marklane_Frontmatter_Exception::class);
        $this->expectExceptionMessage('duplicate normalized keys');

        (new Marklane_Frontmatter_Validator())->validate(
            array('meta' => array('foo bar' => 'first', 'foobar' => 'second')),
            array(),
            new Marklane_Logger()
        );
    }

    public function test_validator_rejects_protected_meta_by_default(): void
    {
        $validator = new Marklane_Frontmatter_Validator();
        $logger = new Marklane_Logger();

        $this->expectException(Marklane_Frontmatter_Exception::class);
        $this->expectExceptionMessage('`meta._private_key` is protected and cannot be imported by default.');

        $validator->validate(
            array(
                'meta' => array(
                    '_private_key' => 'value',
                ),
            ),
            array(),
            $logger
        );
    }

    public function test_validator_rejects_marklane_reserved_meta_by_default(): void
    {
        $validator = new Marklane_Frontmatter_Validator();
        $logger = new Marklane_Logger();

        $this->expectException(Marklane_Frontmatter_Exception::class);
        $this->expectExceptionMessage('`meta._marklane_markdown_source_hash` is protected and cannot be imported by default.');

        $validator->validate(
            array(
                'meta' => array(
                    '_marklane_markdown_source_hash' => 'spoofed',
                ),
            ),
            array(),
            $logger
        );
    }

    public function test_filter_can_explicitly_allow_protected_meta(): void
    {
        add_filter(
            'marklane_allow_protected_meta_key',
            static function (bool $allowed, string $meta_key): bool {
                return $meta_key === '_private_key' ? true : $allowed;
            },
            10,
            2
        );

        $validator = new Marklane_Frontmatter_Validator();
        $logger = new Marklane_Logger();

        $extra_data = $validator->validate(
            array(
                'meta' => array(
                    '_private_key' => 'value',
                ),
            ),
            array(),
            $logger
        );

        self::assertSame(
            array(
                'meta' => array(
                    '_private_key' => 'value',
                ),
            ),
            $extra_data
        );
    }

    public function test_persister_requires_edit_post_meta_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities'] = array(
            'edit_post_meta:321:subtitle' => false,
        );

        $persister = new Marklane_Meta_Persister();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('You do not have permission to edit custom field `subtitle`.');

        $persister->persist(
            321,
            array(
                'meta' => array(
                    'subtitle' => 'Blocked',
                ),
            )
        );
    }

    public function test_persister_saves_arbitrary_meta_when_capability_allows_it(): void
    {
        $GLOBALS['Marklane_test_capabilities'] = array(
            'edit_post_meta:321:subtitle' => true,
        );

        $persister = new Marklane_Meta_Persister();
        $persister->persist(
            321,
            array(
                'meta' => array(
                    'subtitle' => 'Allowed',
                ),
            )
        );

        self::assertSame('Allowed', $GLOBALS['Marklane_test_post_meta'][321]['subtitle']);
    }

    public function test_invalid_meta_key_reports_raw_nested_path(): void
    {
        $validator = new Marklane_Frontmatter_Validator();

        try {
            $validator->validate(
                array('meta' => array('good' => 'value', '!!!' => 'bad')),
                array(),
                new Marklane_Logger()
            );
            self::fail('Expected a frontmatter validation error.');
        } catch (Marklane_Frontmatter_Exception $exception) {
            self::assertSame(array('meta.!!!'), $exception->get_fields());
        }
    }

    public function test_invalid_taxonomy_value_reports_raw_nested_path(): void
    {
        $validator = new Marklane_Frontmatter_Validator();

        try {
            $validator->validate(
                array('taxonomies' => array('plugin type' => 'not-an-array')),
                array('taxonomies' => array('plugintype')),
                new Marklane_Logger()
            );
            self::fail('Expected a frontmatter validation error.');
        } catch (Marklane_Frontmatter_Exception $exception) {
            self::assertSame(array('taxonomies.plugin type'), $exception->get_fields());
        }
    }
}
