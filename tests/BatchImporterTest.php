<?php

final class BatchImporterTest extends ImporterTestCase
{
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

        $batchImporter = new Marklane_Batch_Importer($this->createImporter());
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

    public function test_dry_run_reconciles_reciprocal_batch_translations_without_saving(): void
    {
        $files = $this->translationFiles(
            "---\ntitle: Japanese\nslug: batch-ja\nlang: ja\ntranslations:\n  en: batch-en\n  fr: missing-fr\n---\nBody",
            "---\ntitle: English\nslug: batch-en\nlang: en\ntranslations:\n  ja: batch-ja\n---\nBody"
        );

        try {
            $batch = new Marklane_Batch_Importer($this->createImporter());
            $result = $batch->process($files, array('dry_run' => true));
            self::assertTrue($result['success']);
            self::assertSame(1, $result['warning_count']);
            self::assertSame('batch_pending', $result['results'][0]['preview']['translation_targets']['en']['status']);
            self::assertSame('batch_pending', $result['results'][1]['preview']['translation_targets']['ja']['status']);
            self::assertSame(0, $result['results'][0]['preview']['translation_targets']['en']['post_id']);
            self::assertContains('Translation targets: ja, en', array_column($result['results'][0]['logs'], 'message'));
            self::assertContains('Translation targets: en, ja', array_column($result['results'][1]['logs'], 'message'));
            self::assertNotContains(
                'Translation target for language `en` with slug `batch-en` was not found.',
                array_column($result['results'][0]['logs'], 'message')
            );
            self::assertSame('missing', $result['results'][0]['preview']['translation_targets']['fr']['status']);
            self::assertSame(array(), $GLOBALS['Marklane_test_polylang_translations']);
            self::assertArrayNotHasKey(200, $GLOBALS['Marklane_test_posts']);

            $result = $batch->process($files, array('dry_run' => false));
            self::assertTrue($result['success']);
            $jaId = $result['results'][0]['post_id'];
            $enId = $result['results'][1]['post_id'];
            self::assertSame('matched', $result['results'][0]['preview']['translation_targets']['en']['status']);
            self::assertSame($enId, $result['results'][0]['preview']['translation_targets']['en']['post_id']);
            self::assertSame('missing', $result['results'][0]['preview']['translation_targets']['fr']['status']);
            self::assertSame(1, $result['warning_count']);
            self::assertNotContains(
                'Translation target for language `en` with slug `batch-en` was not found.',
                array_column($result['results'][0]['logs'], 'message')
            );
            self::assertContains(
                'Translation target for language `fr` with slug `missing-fr` was not found.',
                array_column($result['results'][0]['logs'], 'message')
            );
            self::assertContains(array('en' => $enId, 'ja' => $jaId), $GLOBALS['Marklane_test_polylang_translations']);
        } finally {
            foreach ($files as $file) {
                unlink($file['tmp_name']);
            }
        }
    }

    public function test_dry_run_combines_existing_and_planned_translation_targets(): void
    {
        $files = $this->translationFiles(
            "---\ntitle: Japanese\nslug: batch-ja\nlang: ja\ntranslations:\n  en: batch-en\n  fr: existing-fr\n---\nBody",
            "---\ntitle: English\nslug: batch-en\nlang: en\ntranslations:\n  ja: batch-ja\n---\nBody"
        );
        $GLOBALS['Marklane_test_posts'][50] = new WP_Post(50, 'existing-fr', 'post', 'French', 'publish');
        $GLOBALS['Marklane_test_post_languages'][50] = 'fr';

        try {
            $result = (new Marklane_Batch_Importer($this->createImporter()))->process($files, array('dry_run' => true));
            self::assertTrue($result['success']);
            self::assertSame(0, $result['warning_count']);
            $summaries = array_values(array_filter(
                $result['results'][0]['logs'],
                static fn (array $log): bool => isset($log['translation_languages'])
            ));
            self::assertCount(1, $summaries);
            self::assertSame(array('ja', 'fr', 'en'), $summaries[0]['translation_languages']);
        } finally {
            foreach ($files as $file) {
                unlink($file['tmp_name']);
            }
        }
    }

    public function test_dry_run_keeps_conflicting_translation_warnings_without_affecting_other_pairs(): void
    {
        $files = $this->translationFiles(
            "---\ntitle: Japanese A\nslug: batch-ja\nlang: ja\ntranslations:\n  en: batch-en\n---\nBody",
            "---\ntitle: English\nslug: batch-en\nlang: en\ntranslations:\n  ja: batch-ja\n---\nBody"
        );
        $other = $this->translationFiles(
            "---\ntitle: Other Japanese\nslug: other-ja\nlang: ja\ntranslations:\n  en: other-en\n---\nBody",
            "---\ntitle: Other English\nslug: other-en\nlang: en\ntranslations:\n  ja: other-ja\n---\nBody"
        );
        $path = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents($path, "---\ntitle: Japanese C\nslug: batch-ja-c\nlang: ja\ntranslations:\n  en: batch-en\n---\nBody");
        $files[] = array('name' => 'batch-ja-c.md', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK);
        $files = array_merge($files, $other);

        try {
            $result = (new Marklane_Batch_Importer($this->createImporter()))->process($files, array('dry_run' => true));
            self::assertTrue($result['success']);
            self::assertSame(3, $result['warning_count']);
            self::assertSame('missing', $result['results'][0]['preview']['translation_targets']['en']['status']);
            self::assertSame('missing', $result['results'][1]['preview']['translation_targets']['ja']['status']);
            self::assertSame('missing', $result['results'][2]['preview']['translation_targets']['en']['status']);
            self::assertSame('batch_pending', $result['results'][3]['preview']['translation_targets']['en']['status']);
            self::assertSame('batch_pending', $result['results'][4]['preview']['translation_targets']['ja']['status']);
        } finally {
            foreach ($files as $file) {
                unlink($file['tmp_name']);
            }
        }
    }

    public function test_dry_run_detects_conflict_through_existing_translation_set(): void
    {
        $GLOBALS['Marklane_test_polylang_languages'][] = 'de';
        $GLOBALS['Marklane_test_posts'][50] = new WP_Post(50, 'existing-fr', 'post', 'French', 'publish');
        $GLOBALS['Marklane_test_posts'][51] = new WP_Post(51, 'existing-de', 'post', 'German', 'publish');
        $GLOBALS['Marklane_test_post_languages'][50] = 'fr';
        $GLOBALS['Marklane_test_post_languages'][51] = 'de';
        $GLOBALS['Marklane_test_polylang_translations'][] = array('fr' => 50, 'de' => 51);
        $files = $this->translationFiles(
            "---\ntitle: Japanese A\nslug: batch-ja\nlang: ja\ntranslations:\n  en: batch-en\n  fr: existing-fr\n---\nBody",
            "---\ntitle: English\nslug: batch-en\nlang: en\ntranslations:\n  ja: batch-ja\n---\nBody"
        );
        $path = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents($path, "---\ntitle: Japanese C\nslug: batch-ja-c\nlang: ja\ntranslations:\n  de: existing-de\n---\nBody");
        $files[] = array('name' => 'batch-ja-c.md', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK);

        try {
            $result = (new Marklane_Batch_Importer($this->createImporter()))->process($files, array('dry_run' => true));
            self::assertTrue($result['success']);
            self::assertSame(2, $result['warning_count']);
            self::assertSame('missing', $result['results'][0]['preview']['translation_targets']['en']['status']);
            self::assertSame('missing', $result['results'][1]['preview']['translation_targets']['ja']['status']);
            self::assertSame(51, $result['results'][0]['preview']['translation_map']['de']);
            self::assertSame(50, $result['results'][2]['preview']['translation_map']['fr']);
            self::assertSame(array(array('fr' => 50, 'de' => 51)), $GLOBALS['Marklane_test_polylang_translations']);
        } finally {
            foreach ($files as $file) {
                unlink($file['tmp_name']);
            }
        }
    }

    public function test_dry_run_excludes_unlinkable_reference_from_conflict_detection(): void
    {
        $files = $this->translationFiles(
            "---\ntitle: Japanese A\nslug: batch-ja\nlang: ja\ntranslations:\n  en: batch-en\n---\nBody",
            "---\ntitle: English\nslug: batch-en\nlang: en\ntranslations:\n  ja: batch-ja-c\n---\nBody"
        );
        $path = tempnam(sys_get_temp_dir(), 'mui');
        file_put_contents($path, "---\ntitle: Japanese C\nslug: batch-ja-c\nlang: ja\ntranslations:\n  en: batch-en\n---\nBody");
        $files[] = array('name' => 'batch-ja-c.md', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK);

        try {
            $result = (new Marklane_Batch_Importer($this->createImporter()))->process($files, array('dry_run' => true));
            self::assertTrue($result['success']);
            self::assertSame(1, $result['warning_count']);
            self::assertSame('missing', $result['results'][0]['preview']['translation_targets']['en']['status']);
            self::assertSame('batch_pending', $result['results'][1]['preview']['translation_targets']['ja']['status']);
            self::assertSame('batch_pending', $result['results'][2]['preview']['translation_targets']['en']['status']);
        } finally {
            foreach ($files as $file) {
                unlink($file['tmp_name']);
            }
        }
    }

    public function test_batch_keeps_warning_when_later_translation_cannot_link(): void
    {
        foreach (array(
            "---\ntitle: English\nslug: batch-en\nlang: en\n---\nBody",
            "---\ntitle: Wrong language\nslug: batch-en\nlang: fr\ntranslations:\n  ja: batch-ja\n---\nBody",
            "---\ntitle: Invalid\nslug: batch-en\nlang: en\npostType: invalid\ntranslations:\n  ja: batch-ja\n---\nBody",
        ) as $english) {
            $files = $this->translationFiles(
                "---\ntitle: Japanese\nslug: batch-ja\nlang: ja\ntranslations:\n  en: batch-en\n---\nBody",
                $english
            );

            try {
                $batch = new Marklane_Batch_Importer($this->createImporter());
                $result = $batch->process($files, array('dry_run' => true));
                self::assertSame('missing', $result['results'][0]['preview']['translation_targets']['en']['status']);
                $warning = array('level' => 'warning', 'message' => 'Translation target for language `en` with slug `batch-en` was not found.', 'translation_language' => 'en');
                self::assertContains($warning, $result['results'][0]['logs']);

                $posts = $GLOBALS['Marklane_test_posts'];
                $languages = $GLOBALS['Marklane_test_post_languages'];
                $translations = $GLOBALS['Marklane_test_polylang_translations'];
                $result = $batch->process($files, array('dry_run' => false));
                self::assertSame('missing', $result['results'][0]['preview']['translation_targets']['en']['status']);
                self::assertContains($warning, $result['results'][0]['logs']);
                $GLOBALS['Marklane_test_posts'] = $posts;
                $GLOBALS['Marklane_test_post_languages'] = $languages;
                $GLOBALS['Marklane_test_polylang_translations'] = $translations;
            } finally {
                foreach ($files as $file) {
                    unlink($file['tmp_name']);
                }
            }
        }
    }

    private function translationFiles(string $japanese, string $english): array
    {
        $files = array();
        foreach (array('ja' => $japanese, 'en' => $english) as $language => $markdown) {
            $path = tempnam(sys_get_temp_dir(), 'mui');
            file_put_contents($path, $markdown);
            $files[] = array(
                'name' => 'batch-' . $language . '.md',
                'tmp_name' => $path,
                'error' => UPLOAD_ERR_OK,
            );
        }

        return $files;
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

        $batchImporter = new Marklane_Batch_Importer($this->createImporter());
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
        $batchImporter = new Marklane_Batch_Importer($this->createImporter());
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
