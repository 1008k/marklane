<?php

final class AdminPageAuthorizationTest extends ImporterTestCase
{
    public function test_requested_attachment_requires_object_read_capability(): void
    {
        $GLOBALS['Marklane_test_capabilities']['read_post:501'] = false;
        $admin_page = new Marklane_Admin_Page($this->createImporter());
        $method = new ReflectionMethod($admin_page, 'get_requested_attachment');
        $method->setAccessible(true);

        $this->expectException(RuntimeException::class);
        $method->invoke($admin_page, 501);
    }

    public function test_import_request_converts_attachment_permission_failure_to_error_result(): void
    {
        $GLOBALS['Marklane_test_capabilities']['read_post:501'] = false;
        $admin_page = new Marklane_Admin_Page($this->createImporter());
        $method = new ReflectionMethod($admin_page, 'process_import_request');
        $method->setAccessible(true);
        $request = new Marklane_Admin_Request(
            array(
                'marklane_submit_import' => '1',
                'marklane_attachment_ids' => '501',
            ),
            array(),
            array('REQUEST_METHOD' => 'POST')
        );

        $result = $method->invoke($admin_page, $request);

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertSame('You do not have permission to use this attachment.', $result['logs'][0]['message']);
    }
}
