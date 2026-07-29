<?php

use PHPUnit\Framework\TestCase;

final class CapabilityGuardTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['Marklane_test_capabilities'] = array();
    }

    public function test_it_allows_draft_creation_with_post_type_capability(): void
    {
        $guard = new Marklane_Capability_Guard();

        $guard->assert_can_save_post(
            array(
                'post_type' => 'post',
                'post_status' => 'draft',
            ),
            null
        );

        self::assertTrue(true);
    }

    public function test_it_rejects_creation_without_post_type_edit_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['edit_posts'] = false;

        $this->expectException(RuntimeException::class);
        (new Marklane_Capability_Guard())->assert_can_save_post(
            array(
                'post_type' => 'post',
                'post_status' => 'draft',
            ),
            null
        );
    }

    public function test_it_rejects_existing_post_without_object_edit_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['edit_post:21'] = false;

        $this->expectException(RuntimeException::class);
        (new Marklane_Capability_Guard())->assert_can_save_post(
            array(
                'post_type' => 'post',
                'post_status' => 'draft',
            ),
            new WP_Post(21, 'sample-post', 'post')
        );
    }

    public function test_it_rejects_publish_without_post_type_publish_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['publish_posts'] = false;

        $this->expectException(RuntimeException::class);
        (new Marklane_Capability_Guard())->assert_can_save_post(
            array(
                'post_type' => 'post',
                'post_status' => 'publish',
            ),
            null
        );
    }

    public function test_it_rejects_term_assignment_without_taxonomy_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['assign_categories'] = false;

        $this->expectException(RuntimeException::class);
        (new Marklane_Capability_Guard())->assert_can_assign_terms('category');
    }

    public function test_it_rejects_term_creation_without_taxonomy_management_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['manage_categories'] = false;

        $this->expectException(RuntimeException::class);
        (new Marklane_Capability_Guard())->assert_can_manage_terms('category');
    }

    public function test_it_rejects_attachment_without_object_read_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['read_post:55'] = false;

        $this->expectException(RuntimeException::class);
        (new Marklane_Capability_Guard())->assert_can_read_attachment(55);
    }
}
