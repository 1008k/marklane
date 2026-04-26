<?php

use PHPUnit\Framework\TestCase;

final class WhitelistTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['Marklane_test_registered_post_types']);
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
}
