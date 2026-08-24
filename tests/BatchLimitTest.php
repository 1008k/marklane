<?php

final class BatchLimitTest extends ImporterTestCase
{
    public function test_batch_rejects_more_than_default_limit_before_processing_any_item(): void
    {
        $files = array();
        for ($index = 0; $index < 51; ++$index) {
            $files[] = array(
                'name' => sprintf('batch-%d.md', $index),
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            );
        }

        $batch_importer = new Marklane_Pro_Batch_Importer($this->createImporter());
        $result = $batch_importer->process(
            $files,
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertFalse($result['success']);
        self::assertSame(0, $result['processed_count']);
        self::assertSame(0, $result['success_count']);
        self::assertSame(1, $result['error_count']);
        self::assertCount(1, $result['results']);
        self::assertSame('error', $result['results'][0]['action']);
        self::assertSame(
            'Batch import requested 51 Markdown files, but the per-request limit is 50.',
            $result['results'][0]['logs'][0]['message']
        );
    }

    public function test_batch_limit_can_be_adjusted_with_filter(): void
    {
        add_filter(
            'marklane_pro_batch_max_files',
            static function (): int {
                return 2;
            }
        );

        $batch_importer = new Marklane_Pro_Batch_Importer($this->createImporter());
        $result = $batch_importer->process(
            array(
                array(
                    'name' => 'one.md',
                    'tmp_name' => $this->markdownPath,
                    'error' => UPLOAD_ERR_OK,
                ),
                array(
                    'name' => 'two.md',
                    'tmp_name' => $this->markdownPath,
                    'error' => UPLOAD_ERR_OK,
                ),
                array(
                    'name' => 'three.md',
                    'tmp_name' => $this->markdownPath,
                    'error' => UPLOAD_ERR_OK,
                ),
            ),
            array('dry_run' => true)
        );

        self::assertFalse($result['success']);
        self::assertSame(0, $result['processed_count']);
        self::assertSame(
            'Batch import requested 3 Markdown files, but the per-request limit is 2.',
            $result['results'][0]['logs'][0]['message']
        );

        remove_all_filters('marklane_pro_batch_max_files');
    }
}
