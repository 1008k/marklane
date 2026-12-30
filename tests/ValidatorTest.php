<?php

use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function test_it_rejects_reserved_taxonomy_aliases(): void
    {
        $validator = new Marklane_Validator();

        foreach (array(
            'category' => 'Use `category` instead of `taxonomies.category`.',
            'post_tag' => 'Use `tags` instead of `taxonomies.post_tag`.',
        ) as $taxonomy => $message) {
            try {
                $validator->validate(
                    array(
                        'title' => 'Sample Post',
                        'slug' => 'sample-post',
                        'postType' => 'post',
                        'category' => array('wordpress', 'plugin'),
                        'taxonomies' => array($taxonomy => array('tips')),
                    ),
                    array(
                        'post_types' => array('post'),
                        'taxonomies' => array('category', 'post_tag'),
                    ),
                    new Marklane_Logger()
                );
                self::fail('Reserved taxonomy alias must be rejected: ' . $taxonomy);
            } catch (RuntimeException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function test_it_rejects_subcategory(): void
    {
        $validator = new Marklane_Validator();
        $logger = new Marklane_Logger();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('`subCategory` is no longer supported. Use `category` instead.');

        $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'category' => array('wordpress'),
                'subCategory' => 'plugin',
                'postType' => 'post',
            ),
            array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );
    }

    public function test_it_accepts_lang_and_translations(): void
    {
        $validator = new Marklane_Validator();
        $logger = new Marklane_Logger();

        $frontmatter = $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'category' => array('wordpress', 'plugin'),
                'postType' => 'post',
                'lang' => 'ja',
                'translations' => array(
                    'ja' => 'sample-post',
                    'en' => 'sample-post-en',
                ),
            ),
            array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );

        self::assertSame('ja', $frontmatter['lang']);
        self::assertSame(
            array(
                'ja' => 'sample-post',
                'en' => 'sample-post-en',
            ),
            $frontmatter['translations']
        );
    }

    public function test_it_requires_lang_when_translations_are_present(): void
    {
        $validator = new Marklane_Validator();
        $logger = new Marklane_Logger();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('`translations` requires `lang` to be set.');

        $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'category' => array('wordpress', 'plugin'),
                'postType' => 'post',
                'translations' => array(
                    'en' => 'sample-post-en',
                ),
            ),
            array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );
    }

    public function test_it_allows_missing_excerpt_and_category(): void
    {
        $validator = new Marklane_Validator();
        $logger = new Marklane_Logger();

        $frontmatter = $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'postType' => 'post',
            ),
            array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );

        self::assertSame('', $frontmatter['excerpt']);
        self::assertSame(array(), $frontmatter['category']);
    }

    public function test_it_accepts_empty_excerpt_and_preserves_scalar_compatibility(): void
    {
        $validator = new Marklane_Validator();
        foreach (array(null, '', 42, true) as $excerpt) {
            $frontmatter = $validator->validate(
                array('title' => 'Sample Post', 'slug' => 'sample-post', 'excerpt' => $excerpt),
                array('post_types' => array('post'), 'taxonomies' => array('category', 'post_tag')),
                new Marklane_Logger()
            );

            self::assertSame((string) $excerpt, $frontmatter['excerpt']);
        }
    }

    public function test_it_normalizes_date_for_post_storage(): void
    {
        $validator = new Marklane_Validator();
        $logger = new Marklane_Logger();

        $frontmatter = $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'postType' => 'post',
                'date' => '2026-03-24 12:30:00 +09:00',
            ),
            array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );

        self::assertSame('2026-03-24 12:30:00', $frontmatter['date']['post_date']);
        self::assertSame('2026-03-24 03:30:00', $frontmatter['date']['post_date_gmt']);
    }

    public function test_it_accepts_iso8601_date_without_timezone(): void
    {
        $validator = new Marklane_Validator();
        $logger = new Marklane_Logger();

        $frontmatter = $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'postType' => 'post',
                'date' => '2026-03-27T18:45:00',
            ),
            array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );

        self::assertSame('2026-03-27 18:45:00', $frontmatter['date']['post_date']);
        self::assertSame('2026-03-27 09:45:00', $frontmatter['date']['post_date_gmt']);
    }

    public function test_it_accepts_featured_image_reference(): void
    {
        $validator = new Marklane_Validator();
        $logger = new Marklane_Logger();

        $frontmatter = $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'postType' => 'post',
                'featuredImage' => './hero.jpg',
            ),
            array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );

        self::assertSame('./hero.jpg', $frontmatter['featuredImage']);
    }

    public function test_it_ignores_meta_frontmatter_with_warning(): void
    {
        $validator = new Marklane_Validator();
        $logger = new Marklane_Logger();

        $result = $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'postType' => 'post',
                'meta' => array('custom_key' => 'value'),
            ),
            array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );

        self::assertSame('Sample Post', $result['title']);
        self::assertSame(array('meta' => array('custom_key' => 'value')), $result['extra_data']);
        self::assertSame(
            array(),
            $logger->all()
        );
    }

    public function test_it_uses_injected_frontmatter_validator(): void
    {
        $validator = new Marklane_Validator(
            new class extends Marklane_Frontmatter_Validator {
                public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
                {
                    return array(
                        'subtitle' => 'Injected value',
                        'related_codes' => array('A-1', 'B-2'),
                    );
                }
            }
        );
        $logger = new Marklane_Logger();

        $frontmatter = $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'postType' => 'post',
                'extra_data' => array(
                    'custom_key' => 'value',
                ),
            ),
            array(
                'post_types' => array('post'),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );

        self::assertSame(
            array(
                'subtitle' => 'Injected value',
                'related_codes' => array('A-1', 'B-2'),
            ),
            $frontmatter['extra_data']
        );
    }

    public function test_meta_validator_normalizes_allowed_values(): void
    {
        $validator = new Marklane_Frontmatter_Validator();
        $logger = new Marklane_Logger();

        $extra_data = $validator->validate(
            array(
                'postType' => 'post',
                'meta' => array(
                    'subtitle' => ' Short summary ',
                    'reading_time' => 5,
                    'rating' => 4.5,
                    'is_featured' => true,
                    'related_codes' => array('A-1', 'B-2'),
                ),
            ),
            array(
                'meta_keys' => array(
                    'post' => array('subtitle', 'reading_time', 'rating', 'is_featured', 'related_codes'),
                ),
            ),
            $logger
        );

        self::assertSame(
            array(
                'meta' => array(
                    'subtitle' => 'Short summary',
                    'reading_time' => 5,
                    'rating' => 4.5,
                    'is_featured' => true,
                    'related_codes' => array('A-1', 'B-2'),
                ),
            ),
            $extra_data
        );
    }

    public function test_meta_validator_rejects_nested_array(): void
    {
        $validator = new Marklane_Frontmatter_Validator();
        $logger = new Marklane_Logger();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('`meta.related_codes` must be a list of strings.');

        $validator->validate(
            array(
                'postType' => 'post',
                'meta' => array(
                    'related_codes' => array(
                        'primary' => 'A-1',
                    ),
                ),
            ),
            array(),
            $logger
        );
    }

    public function test_meta_validator_accepts_lang_without_whitelist(): void
    {
        $validator = new Marklane_Frontmatter_Validator();
        $logger = new Marklane_Logger();

        $extra_data = $validator->validate(
            array(
                'postType' => 'post',
                'meta' => array(
                    'lang' => 'ja',
                ),
            ),
            array(),
            $logger
        );

        self::assertSame(
            array(
                'meta' => array(
                    'lang' => 'ja',
                ),
            ),
            $extra_data
        );
    }

    public function test_meta_validator_accepts_custom_taxonomies(): void
    {
        $validator = new Marklane_Frontmatter_Validator();
        $logger = new Marklane_Logger();

        $extra_data = $validator->validate(
            array(
                'postType' => 'post',
                'taxonomies' => array(
                    'plugin_type' => array('featured', 'beta'),
                ),
            ),
            array(
                'taxonomies' => array('category', 'post_tag', 'plugin_type'),
            ),
            $logger
        );

        self::assertSame(
            array(
                'taxonomies' => array(
                    'plugin_type' => array('featured', 'beta'),
                ),
            ),
            $extra_data
        );
    }

    public function test_meta_validator_rejects_taxonomies_category_alias(): void
    {
        $validator = new Marklane_Frontmatter_Validator();
        $logger = new Marklane_Logger();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Use `category` instead of `taxonomies.category`.');

        $validator->validate(
            array(
                'postType' => 'post',
                'taxonomies' => array(
                    'category' => array('tips'),
                ),
            ),
            array(
                'taxonomies' => array('category', 'post_tag', 'plugin_type'),
            ),
            $logger
        );
    }
    public function test_taxonomy_normalization_collision_is_rejected(): void
    {
        $validator = new Marklane_Frontmatter_Validator();
        $this->expectException(Marklane_Frontmatter_Exception::class);
        $this->expectExceptionMessage('duplicate normalized keys');
        $validator->validate(
            array('taxonomies' => array(
                'plugin type' => array('featured'),
                'plugintype' => array('beta'),
            )),
            array('taxonomies' => array('plugintype')),
            new Marklane_Logger()
        );
    }

    public function test_it_rejects_subcategory_without_category_and_reports_subcategory_field(): void
    {
        $validator = new Marklane_Validator();

        try {
            $validator->validate(
                array(
                    'title' => 'Sample Post',
                    'slug' => 'sample-post',
                    'subCategory' => 'plugin',
                ),
                array(
                    'post_types' => array('post'),
                    'taxonomies' => array('category', 'post_tag'),
                ),
                new Marklane_Logger()
            );
            self::fail('Expected Marklane_Frontmatter_Exception for subCategory.');
        } catch (Marklane_Frontmatter_Exception $exception) {
            self::assertSame('`subCategory` is no longer supported. Use `category` instead.', $exception->getMessage());
            self::assertSame(array('subCategory'), $exception->get_fields());
        }
    }

    public function test_it_rejects_non_string_values_for_excerpt_post_type_and_status(): void
    {
        $validator = new Marklane_Validator();
        $whitelist = array(
            'post_types' => array('post'),
            'taxonomies' => array('category', 'post_tag'),
        );

        foreach (array(
            'excerpt' => '`excerpt` must be a string.',
            'postType' => '`postType` must be a string.',
            'status' => '`status` must be either `draft` or `publish`.',
        ) as $field => $expected_message) {
            try {
                $validator->validate(
                    array(
                        'title' => 'Sample Post',
                        'slug' => 'sample-post',
                        $field => array('not-a-string'),
                    ),
                    $whitelist,
                    new Marklane_Logger()
                );
                self::fail('Expected Marklane_Frontmatter_Exception for ' . $field);
            } catch (Marklane_Frontmatter_Exception $exception) {
                self::assertSame($expected_message, $exception->getMessage());
                self::assertSame(array($field), $exception->get_fields());
            }
        }
    }
}
