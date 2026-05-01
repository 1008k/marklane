<?php

use PHPUnit\Framework\TestCase;

final class WhitelistTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['Marklane_test_registered_post_types']);
        unset($GLOBALS['Marklane_test_registered_taxonomies']);
        remove_all_filters('marklane_whitelist');
    }

    public function test_default_whitelist_allows_public_post_types_except_attachments(): void
    {
        $GLOBALS['Marklane_test_registered_post_types'] = array(
            'post' => (object) array('public' => true, 'show_ui' => true),
            'page' => (object) array('public' => true, 'show_ui' => true),
            'news' => (object) array('public' => true, 'show_ui' => true),
            'private_note' => (object) array('public' => false, 'show_ui' => true),
            'hidden_public' => (object) array('public' => true, 'show_ui' => false),
            'attachment' => (object) array('public' => true, 'show_ui' => true),
        );

        $whitelist = marklane_get_whitelist();

        $this->assertSame(array('post', 'page', 'news'), $whitelist['post_types']);
    }

    public function test_pro_whitelist_adds_public_custom_taxonomies(): void
    {
        require_once dirname(__DIR__) . '/pro/marklane-pro.php';

        $GLOBALS['Marklane_test_registered_taxonomies'] = array(
            'category' => (object) array('public' => true, 'show_ui' => true),
            'post_tag' => (object) array('public' => true, 'show_ui' => true),
            'plugin_type' => (object) array('public' => true, 'show_ui' => true),
            'internal_flag' => (object) array('public' => true, 'show_ui' => false),
            'private_tax' => (object) array('public' => false, 'show_ui' => true),
        );

        $whitelist = marklane_get_whitelist();

        $this->assertSame(array('category', 'post_tag', 'plugin_type'), $whitelist['taxonomies']);
    }
}
