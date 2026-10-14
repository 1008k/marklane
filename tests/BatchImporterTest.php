<?php

final class BatchImporterTest extends ImporterTestCase
{
    public function test_pro_batch_importer_reuses_core_implementation(): void
    {
        $importer = $this->createImporter();

        self::assertInstanceOf(
            Marklane_Batch_Importer::class,
            new Marklane_Pro_Batch_Importer($importer)
        );
        self::assertSame(
            (new Marklane_Batch_Importer($importer))->process(array(), array('dry_run' => true)),
            (new Marklane_Pro_Batch_Importer($importer))->process(array(), array('dry_run' => true))
        );
    }

    public function test_it_processes_multiple_files_and_continues_after_error(): void
    {
        $validPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $validPath,
            <<<MD
            ---
            title: New Garden Log
            slug: new-garden-log
            postType: post
            ---
            # Fresh Entry
            Body
            MD
        );

        $invalidPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $invalidPath,
            <<<MD
            ---
            title: Broken
            slug broken
            ---
            Body
            MD
        );

        $batchImporter = new Marklane_Pro_Batch_Importer($this->createImporter());
        $result = $batchImporter->process(
            array(
                array(
                    'name' => 'new-garden-log.md',
                    'tmp_name' => $validPath,
                    'error' => UPLOAD_ERR_OK,
                ),
                array(
                    'name' => 'broken.md',
                    'tmp_name' => $invalidPath,
                    'error' => UPLOAD_ERR_OK,
                ),
                array(
                    'name' => 'sample-post.md',
                    'tmp_name' => $this->markdownPath,
                    'error' => UPLOAD_ERR_OK,
                ),
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertFalse($result['success']);
        self::assertTrue($result['dry_run']);
        self::assertSame(3, $result['processed_count']);
        self::assertSame(2, $result['success_count']);
        self::assertSame(1, $result['error_count']);
        self::assertFalse($result['stopped_on_error']);
        self::assertSame('new-garden-log', $result['results'][0]['slug']);
        self::assertFalse($result['results'][1]['success']);
        self::assertSame('error', $result['results'][1]['action']);
        self::assertSame('sample-post', $result['results'][2]['slug']);

        unlink($validPath);
        unlink($invalidPath);
    }

    public function test_it_stops_on_error_when_requested(): void
    {
        $invalidPath = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents(
            $invalidPath,
            <<<MD
            ---
            title: Broken
            slug broken
            ---
            Body
            MD
        );

        $batchImporter = new Marklane_Pro_Batch_Importer($this->createImporter());
        $result = $batchImporter->process(
            array(
                array(
                    'name' => 'broken.md',
                    'tmp_name' => $invalidPath,
                    'error' => UPLOAD_ERR_OK,
                ),
                array(
                    'name' => 'sample-post.md',
                    'tmp_name' => $this->markdownPath,
                    'error' => UPLOAD_ERR_OK,
                ),
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
                'stop_on_error' => true,
            )
        );

        self::assertFalse($result['success']);
        self::assertSame(1, $result['processed_count']);
        self::assertSame(0, $result['success_count']);
        self::assertSame(1, $result['error_count']);
        self::assertTrue($result['stopped_on_error']);
        self::assertSame('broken.md', $result['results'][0]['source_name']);

        unlink($invalidPath);
    }

    public function test_it_reports_invalid_batch_item_without_calling_importer(): void
    {
        $batchImporter = new Marklane_Pro_Batch_Importer($this->createImporter());
        $result = $batchImporter->process(
            array(
                array(
                    'name' => 'broken-item.md',
                ),
            ),
            array(
                'dry_run' => true,
            )
        );

        self::assertFalse($result['success']);
        self::assertSame(1, $result['processed_count']);
        self::assertSame(1, $result['error_count']);
        self::assertSame('broken-item.md', $result['results'][0]['source_name']);
        self::assertSame(
            'Invalid batch item. Each item must include `name` and `tmp_name`.',
            $result['results'][0]['logs'][0]['message']
        );
    }
}
