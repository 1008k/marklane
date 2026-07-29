<?php

use PHPUnit\Framework\TestCase;

final class PostMapperTest extends TestCase
{
    protected function setUp(): void
    {
        global $Marklane_test_terms, $Marklane_test_next_term_id;

        $Marklane_test_next_term_id = 100;
        $GLOBALS['Marklane_test_capabilities'] = array();
        $Marklane_test_terms = array(
            'category' => array(
                'plugin' => new WP_Term(10, 'plugin', 'category', 'plugin'),
            ),
            'post_tag' => array(
                'wordpress' => new WP_Term(20, 'wordpress', 'post_tag', 'wordpress'),
            ),
            'plugin_type' => array(),
        );
    }

    public function test_it_creates_missing_terms_for_category_and_post_tag(): void
    {
        $mapper = new Marklane_Post_Mapper();
        $logger = new Marklane_Logger();

        $resolved = $mapper->resolve_terms(
            array(
                'category' => array('plugin', 'new-category'),
                'post_tag' => array('wordpress', 'new-tag'),
            ),
            'post',
            true,
            $logger
        );

        self::assertSame(array(10, 101), $resolved['category']);
        self::assertSame(array(20, 102), $resolved['post_tag']);
        self::assertCount(2, array_filter($logger->all(), static fn ($entry) => $entry['level'] === 'warning'));
    }

    public function test_it_creates_missing_terms_from_japanese_name(): void
    {
        $mapper = new Marklane_Post_Mapper();
        $logger = new Marklane_Logger();

        $resolved = $mapper->resolve_terms(
            array(
                'category' => array('プラグイン制御'),
            ),
            'post',
            true,
            $logger
        );

        self::assertSame(array(101), $resolved['category']);
        self::assertSame('プラグイン制御', $GLOBALS['Marklane_test_terms']['category']['%e3%83%97%e3%83%a9%e3%82%b0%e3%82%a4%e3%83%b3%e5%88%b6%e5%be%a1']->name);
    }

    public function test_it_rejects_existing_term_assignment_without_taxonomy_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['assign_categories'] = false;

        $this->expectException(RuntimeException::class);
        (new Marklane_Post_Mapper())->resolve_terms(
            array('category' => array('plugin')),
            'post',
            true,
            new Marklane_Logger()
        );
    }

    public function test_it_rejects_missing_term_preview_without_management_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['manage_categories'] = false;

        $this->expectException(RuntimeException::class);
        (new Marklane_Post_Mapper())->resolve_terms(
            array('category' => array('new-category')),
            'post',
            false,
            new Marklane_Logger()
        );
    }

    public function test_it_rejects_missing_terms_for_custom_taxonomy(): void
    {
        $mapper = new Marklane_Post_Mapper();
        $logger = new Marklane_Logger();

        $this->expectException(RuntimeException::class);
        $mapper->resolve_terms(
            array(
                'plugin_type' => array('missing-term'),
            ),
            'post',
            true,
            $logger
        );
    }

    public function test_it_maps_optional_excerpt_and_date_fields(): void
    {
        $mapper = new Marklane_Post_Mapper();

        $mapping = $mapper->map(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'excerpt' => '',
                'postType' => 'post',
                'status' => 'draft',
                'featuredImage' => './hero.jpg',
                'category' => array(),
                'tags' => array(),
                'tags_defined' => false,
                'date' => array(
                    'post_date' => '2026-03-24 12:30:00',
                    'post_date_gmt' => '2026-03-24 03:30:00',
                ),
            ),
            'frontmatter'
        );

        self::assertSame('', $mapping['post']['post_excerpt']);
        self::assertSame('2026-03-24 12:30:00', $mapping['post']['post_date']);
        self::assertSame('2026-03-24 03:30:00', $mapping['post']['post_date_gmt']);
        self::assertSame('./hero.jpg', $mapping['featured_image']);
        self::assertArrayNotHasKey('category', $mapping['taxonomy_slugs']);
    }

    public function test_it_can_override_post_date_with_current_time(): void
    {
        $mapper = new Marklane_Post_Mapper();

        $mapping = $mapper->map(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'excerpt' => '',
                'postType' => 'post',
                'status' => 'draft',
                'category' => array(),
                'tags' => array(),
                'tags_defined' => false,
                'date' => array(
                    'post_date' => '2026-03-24 12:30:00',
                    'post_date_gmt' => '2026-03-24 03:30:00',
                ),
            ),
            'frontmatter',
            'current'
        );

        self::assertSame(current_time('mysql'), $mapping['post']['post_date']);
        self::assertSame(current_time('mysql', true), $mapping['post']['post_date_gmt']);
    }

    public function test_it_can_keep_existing_post_date_on_update(): void
    {
        $mapper = new Marklane_Post_Mapper();
        $existing_post = new WP_Post(21, 'sample-post', 'post', 'Sample Post', 'draft');
        $existing_post->post_date = '2025-01-02 03:04:05';
        $existing_post->post_date_gmt = '2025-01-01 18:04:05';

        $mapping = $mapper->map(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'excerpt' => '',
                'postType' => 'post',
                'status' => 'draft',
                'category' => array(),
                'tags' => array(),
                'tags_defined' => false,
            ),
            'frontmatter',
            'keep_existing',
            $existing_post
        );

        self::assertSame('2025-01-02 03:04:05', $mapping['post']['post_date']);
        self::assertSame('2025-01-01 18:04:05', $mapping['post']['post_date_gmt']);
    }

    public function test_it_merges_pro_taxonomies_from_extra_data(): void
    {
        $mapper = new Marklane_Post_Mapper();

        $mapping = $mapper->map(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'excerpt' => '',
                'postType' => 'post',
                'status' => 'draft',
                'category' => array('plugin'),
                'tags' => array('wordpress'),
                'tags_defined' => true,
                'extra_data' => array(
                    'taxonomies' => array(
                        'plugin_type' => array('featured'),
                    ),
                ),
            ),
            'frontmatter'
        );

        self::assertSame(array('plugin'), $mapping['taxonomy_slugs']['category']);
        self::assertSame(array('wordpress'), $mapping['taxonomy_slugs']['post_tag']);
        self::assertSame(array('featured'), $mapping['taxonomy_slugs']['plugin_type']);
    }
}
