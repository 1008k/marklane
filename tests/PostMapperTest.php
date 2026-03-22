<?php

use PHPUnit\Framework\TestCase;

final class PostMapperTest extends TestCase
{
    protected function setUp(): void
    {
        global $mui_test_terms, $mui_test_next_term_id;

        $mui_test_next_term_id = 100;
        $mui_test_terms = array(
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
        $mapper = new MUI_Post_Mapper();
        $logger = new MUI_Logger();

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
        $mapper = new MUI_Post_Mapper();
        $logger = new MUI_Logger();

        $resolved = $mapper->resolve_terms(
            array(
                'category' => array('プラグイン制御'),
            ),
            'post',
            true,
            $logger
        );

        self::assertSame(array(101), $resolved['category']);
        self::assertSame('プラグイン制御', $GLOBALS['mui_test_terms']['category']['%e3%83%97%e3%83%a9%e3%82%b0%e3%82%a4%e3%83%b3%e5%88%b6%e5%be%a1']->name);
    }

    public function test_it_rejects_missing_terms_for_custom_taxonomy(): void
    {
        $mapper = new MUI_Post_Mapper();
        $logger = new MUI_Logger();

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
}
