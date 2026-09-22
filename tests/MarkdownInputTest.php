<?php

use PHPUnit\Framework\TestCase;

final class MarkdownInputTest extends TestCase
{
    public function test_it_preserves_uploaded_file_payload_for_legacy_importer_calls(): void
    {
        $file = array(
            'name' => 'sample.md',
            'type' => 'text/markdown',
            'tmp_name' => '/tmp/sample.md',
            'error' => UPLOAD_ERR_OK,
            'size' => 123,
            'attachment_id' => 42,
            'is_existing_attachment' => true,
        );

        $input = Marklane_Markdown_Input::from_uploaded_file($file);

        self::assertSame('sample.md', $input->get_name());
        self::assertSame('/tmp/sample.md', $input->get_local_path());
        self::assertSame($file, $input->to_uploaded_file());
    }

    public function test_it_can_materialize_a_local_file_for_future_input_adapters(): void
    {
        $input = Marklane_Markdown_Input::from_local_file(
            'remote.md',
            '/tmp/remote.md',
            array(
                'type' => 'text/markdown',
                'source' => 'github',
            )
        );

        self::assertSame(
            array(
                'type' => 'text/markdown',
                'source' => 'github',
                'name' => 'remote.md',
                'tmp_name' => '/tmp/remote.md',
                'error' => UPLOAD_ERR_OK,
                'is_cached' => true,
            ),
            $input->to_uploaded_file()
        );
    }

    public function test_admin_request_exposes_inputs_without_breaking_uploaded_file_api(): void
    {
        $request = new Marklane_Admin_Request(
            array(),
            array(
                'marklane_markdown_file' => array(
                    'name' => array('first.md', 'second.md'),
                    'type' => array('text/plain', 'text/plain'),
                    'tmp_name' => array('/tmp/first.md', '/tmp/second.md'),
                    'error' => array(UPLOAD_ERR_OK, UPLOAD_ERR_OK),
                    'size' => array(10, 20),
                ),
            ),
            array()
        );

        $inputs = $request->get_markdown_inputs();

        self::assertCount(2, $inputs);
        self::assertInstanceOf(Marklane_Markdown_Input::class, $inputs[0]);
        self::assertSame('first.md', $inputs[0]->get_name());
        self::assertSame('/tmp/second.md', $inputs[1]->get_local_path());
        self::assertSame($inputs[0]->to_uploaded_file(), $request->get_uploaded_files()[0]);
        self::assertSame($inputs[0]->to_uploaded_file(), $request->get_uploaded_file());
    }
}
