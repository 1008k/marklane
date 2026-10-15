<?php

use PHPUnit\Framework\TestCase;

final class AdminRequestTest extends TestCase
{
    public function test_it_recognizes_posted_import_submissions(): void
    {
        $request = new Marklane_Admin_Request(
            array(
                'marklane_submit_import' => '1',
            ),
            array(),
            array(
                'REQUEST_METHOD' => 'POST',
            )
        );

        self::assertTrue($request->is_import_submission());
    }

    public function test_it_does_not_accept_unpublished_pro_action(): void
    {
        $request = new Marklane_Admin_Request(
            array('action' => 'marklane_pro_import_markdown'),
            array(),
            array('REQUEST_METHOD' => 'POST')
        );

        self::assertFalse($request->is_import_submission());
    }

    public function test_it_rejects_non_post_requests(): void
    {
        $request = new Marklane_Admin_Request(
            array(
                'marklane_submit_import' => '1',
            ),
            array(),
            array(
                'REQUEST_METHOD' => 'GET',
            )
        );

        self::assertFalse($request->is_import_submission());
    }

    public function test_it_sanitizes_import_options_and_attachment_id(): void
    {
        $request = new Marklane_Admin_Request(
            array(
                'action' => 'marklane_import_markdown',
                'marklane_status_mode' => 'invalid-mode',
                'marklane_date_mode' => 'invalid-date-mode',
                'marklane_allow_update' => '1',
                'marklane_recover_invalid_frontmatter' => '1',
                'marklane_execution_mode' => 'dry_run',
                'marklane_attachment_id' => '42abc',
                'marklane_attachment_ids' => '42abc,7,42',
                'marklane_selected_upload_count' => '30abc',
            ),
            array(),
            array(
                'REQUEST_METHOD' => 'POST',
            )
        );

        self::assertSame('frontmatter', $request->get_status_mode());
        self::assertSame('frontmatter', $request->get_date_mode());
        self::assertTrue($request->allow_update());
        self::assertTrue($request->recover_invalid_frontmatter());
        self::assertTrue($request->dry_run());
        self::assertSame(42, $request->get_attachment_id());
        self::assertSame(array(42, 7), $request->get_attachment_ids());
        self::assertSame(30, $request->get_selected_upload_count());
    }

    public function test_it_treats_dry_run_button_as_submission(): void
    {
        $request = new Marklane_Admin_Request(
            array(
                'marklane_submit_dry_run' => '1',
            ),
            array(),
            array(
                'REQUEST_METHOD' => 'POST',
            )
        );

        self::assertTrue($request->is_import_submission());
        self::assertTrue($request->dry_run());
    }

    public function test_it_returns_uploaded_file_payload_when_present(): void
    {
        $request = new Marklane_Admin_Request(
            array(
                'action' => 'marklane_import_markdown',
            ),
            array(
                'marklane_markdown_file' => array(
                    'name' => 'sample.md',
                    'tmp_name' => '/tmp/sample.md',
                    'error' => UPLOAD_ERR_OK,
                ),
            ),
            array(
                'REQUEST_METHOD' => 'POST',
            )
        );

        self::assertSame('sample.md', $request->get_uploaded_file()['name']);
    }

    public function test_it_normalizes_multiple_uploaded_files(): void
    {
        $request = new Marklane_Admin_Request(
            array(
                'action' => 'marklane_import_markdown',
            ),
            array(
                'marklane_markdown_file' => array(
                    'name' => array('first.md', 'second.md'),
                    'type' => array('text/plain', 'text/plain'),
                    'tmp_name' => array('/tmp/first.md', '/tmp/second.md'),
                    'error' => array(UPLOAD_ERR_OK, UPLOAD_ERR_OK),
                    'size' => array(10, 20),
                ),
            ),
            array(
                'REQUEST_METHOD' => 'POST',
            )
        );

        self::assertSame(
            array(
                array(
                    'name' => 'first.md',
                    'type' => 'text/plain',
                    'tmp_name' => '/tmp/first.md',
                    'error' => UPLOAD_ERR_OK,
                    'size' => 10,
                ),
                array(
                    'name' => 'second.md',
                    'type' => 'text/plain',
                    'tmp_name' => '/tmp/second.md',
                    'error' => UPLOAD_ERR_OK,
                    'size' => 20,
                ),
            ),
            $request->get_uploaded_files()
        );
    }
}
