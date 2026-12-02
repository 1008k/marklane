<?php

use PHPUnit\Framework\TestCase;

final class AdminResultRendererTest extends TestCase
{
    private Marklane_Admin_Result_Renderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new Marklane_Admin_Result_Renderer();
    }

    public function testRenderResultsMarkupForDryRunIncludesPreviewAndLogs(): void
    {
        $html = $this->renderer->render_results_markup(
            array(
                'success' => true,
                'action' => 'update',
                'dry_run' => true,
                'post_id' => 21,
                'preview' => array(
                    'mode' => 'update',
                    'mode_label' => 'Allow updating existing post',
                    'title' => 'Sample Post',
                    'slug' => 'sample-post',
                    'post_type' => 'post',
                    'post_status' => 'draft',
                    'post_date' => '2026-03-24 00:00:00',
                    'lang' => 'ja',
                    'update_enabled' => true,
                    'existing_post_id' => 21,
                    'existing_post_title' => 'Japanese Post',
                    'existing_post_status' => 'draft',
                    'existing_post_edit_link' => 'https://example.com/wp-admin/post.php?post=21',
                    'translation_targets' => array(
                        'ja' => array(
                            'slug' => 'sample-post',
                            'post_id' => 21,
                            'status' => 'matched_current',
                        ),
                    ),
                    'lookup_debug' => array(
                        'slug' => 'sample-post',
                        'post_type' => 'post',
                        'lang' => 'ja',
                        'uses_language_filter' => true,
                        'matched_post_id' => 21,
                        'matched_via' => 'direct',
                        'candidates' => array(
                            array(
                                'post_id' => 21,
                                'slug' => 'sample-post',
                                'title' => 'Japanese Post',
                                'status' => 'draft',
                                'lang' => 'ja',
                                'returned_by_name_query' => true,
                                'matches_lookup' => true,
                            ),
                            array(
                                'post_id' => 22,
                                'slug' => 'sample-post',
                                'title' => 'English Post',
                                'status' => 'publish',
                                'lang' => 'en',
                                'returned_by_name_query' => true,
                                'matches_lookup' => false,
                            ),
                        ),
                    ),
                    'taxonomy_slugs' => array('category' => array('plugin')),
                    'resolved_terms' => array('category' => array(10)),
                    'resolved_images' => array(),
                    'featured_image' => array(),
                    'extra_data' => array('key' => 'value'),
                ),
                'logs' => array(
                    array(
                        'level' => 'info',
                        'message' => 'Dry run only. No content was saved.',
                    ),
                ),
            )
        );

        self::assertStringContainsString('Results', $html);
        self::assertStringContainsString('Showing dry run results.', $html);
        self::assertStringContainsString('Sample Post', $html);
        self::assertStringContainsString('Update lookup', $html);
        self::assertStringContainsString('matched_post_id: 21', $html);
        self::assertStringContainsString('#22 slug=sample-post English Post [publish] lang=en name_query=yes match=no', $html);
        self::assertStringContainsString('Custom fields', $html);
        self::assertStringContainsString('&quot;key&quot;: &quot;value&quot;', $html);
        self::assertStringContainsString('Execution log', $html);
        self::assertStringContainsString('Import another Markdown', $html);
        self::assertStringContainsString('data-marklane-confirm-import', $html);
    }

    public function testBlockedDryRunDoesNotOfferImportAction(): void
    {
        $html = $this->renderer->render_results_markup(
            array(
                'success' => true,
                'action' => 'update_blocked',
                'dry_run' => true,
                'preview' => array(
                    'mode' => 'update',
                    'mode_label' => 'Allow updating existing post',
                    'title' => 'Sample Post',
                    'slug' => 'sample-post',
                    'post_type' => 'post',
                    'post_status' => 'draft',
                    'taxonomy_slugs' => array(),
                    'resolved_terms' => array(),
                ),
            )
        );

        self::assertStringNotContainsString('data-marklane-confirm-import', $html);
        self::assertStringContainsString('Import another Markdown', $html);
    }

    public function testRenderResultsMarkupForBatchIncludesSummaryAndRows(): void
    {
        $html = $this->renderer->render_results_markup(
            array(
                'success' => false,
                'dry_run' => true,
                'processed_count' => 3,
                'success_count' => 2,
                'error_count' => 1,
                'warning_count' => 0,
                'results' => array(
                    array(
                        'success' => true,
                        'source_name' => 'first.md',
                        'action' => 'create',
                        'slug' => 'first',
                        'post_type' => 'post',
                        'attachment_id' => 501,
                    ),
                    array(
                        'success' => true,
                        'source_name' => 'unchanged.md',
                        'action' => 'no_change',
                        'slug' => 'unchanged',
                        'post_type' => 'post',
                        'attachment_id' => 0,
                    ),
                    array(
                        'success' => false,
                        'source_name' => 'second.md',
                        'action' => 'error',
                        'slug' => 'second',
                        'post_type' => 'post',
                        'attachment_id' => 0,
                    ),
                ),
            )
        );

        self::assertStringContainsString('Batch import results', $html);
        self::assertStringContainsString('Batch processed 3 items. Success: 2, Errors: 1, Warnings: 0.', $html);
        self::assertStringContainsString('first.md', $html);
        self::assertStringContainsString('Create', $html);
        self::assertStringContainsString('unchanged.md', $html);
        self::assertStringContainsString('No changes', $html);
        self::assertStringNotContainsString('no_change', $html);
        self::assertStringContainsString('second.md', $html);
        self::assertStringNotContainsString('Import another Markdown', $html);
    }

    public function testRenderSuccessfulBatchDryRunIncludesImportAction(): void
    {
        $html = $this->renderer->render_results_markup(
            array(
                'success' => true,
                'dry_run' => true,
                'processed_count' => 2,
                'success_count' => 2,
                'error_count' => 0,
                'warning_count' => 0,
                'results' => array(
                    array(
                        'success' => true,
                        'source_name' => 'first.md',
                        'action' => 'create',
                        'slug' => 'first',
                        'post_type' => 'post',
                        'attachment_id' => 0,
                    ),
                    array(
                        'success' => true,
                        'source_name' => 'second.md',
                        'action' => 'update',
                        'slug' => 'second',
                        'post_type' => 'post',
                        'attachment_id' => 0,
                    ),
                ),
            )
        );

        self::assertStringContainsString('data-marklane-confirm-import', $html);
        self::assertStringContainsString('Import another Markdown', $html);
    }

    public function testBatchDryRunImportActionWithUnchangedEntries(): void
    {
        $cases = array(
            array(array('update', 'no_change'), true),
            array(array('no_change', 'create'), true),
            array(array('no_change', 'no_change'), false),
            array(array('update', 'no_change', 'update_blocked'), false),
            array(array('update', 'no_change', 'error'), false),
            array(array(), false),
        );

        foreach ($cases as [$actions, $expected]) {
            $entries = array_map(
                static fn (string $action): array => array(
                    'success' => $action !== 'error',
                    'action' => $action,
                    'dry_run' => true,
                ),
                $actions
            );
            $html = $this->renderer->render_results_markup(array(
                'success' => !in_array('error', $actions, true),
                'dry_run' => true,
                'results' => $entries,
            ));

            self::assertSame($expected, str_contains($html, 'data-marklane-confirm-import'), implode(', ', $actions));
        }
    }

    public function testRenderResultsMarkupForBatchIncludesUploadLimitWarning(): void
    {
        $html = $this->renderer->render_results_markup(
            array(
                'success' => true,
                'processed_count' => 20,
                'success_count' => 20,
                'error_count' => 0,
                'warning_count' => 0,
                'upload_limit_warning' => array(
                    'selected_count' => 30,
                    'received_count' => 20,
                    'max_file_uploads' => 20,
                ),
                'results' => array(),
            )
        );

        self::assertStringContainsString('You selected 30 files, but the server received only 20.', $html);
        self::assertStringContainsString('max_file_uploads', $html);
    }

    public function testRenderResultsMarkupForSingleResultIncludesUploadLimitWarning(): void
    {
        $html = $this->renderer->render_results_markup(
            array(
                'success' => true,
                'action' => 'create',
                'dry_run' => false,
                'upload_limit_warning' => array(
                    'selected_count' => 30,
                    'received_count' => 20,
                    'max_file_uploads' => 20,
                ),
                'preview' => array(
                    'mode' => 'create',
                    'mode_label' => 'Create new post',
                    'title' => 'Sample Post',
                    'slug' => 'sample-post',
                    'post_type' => 'post',
                    'post_status' => 'draft',
                    'taxonomy_slugs' => array(),
                    'resolved_terms' => array(),
                ),
            )
        );

        self::assertStringContainsString('New post created.', $html);
        self::assertStringContainsString('You selected 30 files, but the server received only 20.', $html);
        self::assertStringContainsString('max_file_uploads', $html);
        self::assertStringContainsString('Import another Markdown', $html);
        self::assertStringNotContainsString('Finished with this Markdown?', $html);
        self::assertStringNotContainsString('Import this Markdown', $html);
    }

    public function testSuccessfulImportLinksToCreatedPostEditor(): void
    {
        $html = $this->renderer->render_results_markup(array(
            'success' => true,
            'dry_run' => false,
            'action' => 'create',
            'post_id' => 123,
            'preview' => array(),
        ));

        self::assertStringContainsString('post.php?post=123', $html);
        self::assertStringContainsString('Edit post', $html);
        self::assertStringContainsString('Import another Markdown', $html);
    }

    public function testBatchShowsLinksOnlyForSuccessfullyImportedPosts(): void
    {
        $html = $this->renderer->render_results_markup(array(
            'success' => false,
            'dry_run' => false,
            'processed_count' => 3,
            'success_count' => 1,
            'error_count' => 1,
            'results' => array(
                array('success' => true, 'dry_run' => false, 'source_name' => 'ok.md', 'action' => 'create', 'post_id' => 123),
                array('success' => true, 'dry_run' => true, 'source_name' => 'preview.md', 'action' => 'update', 'post_id' => 124),
                array('success' => false, 'dry_run' => false, 'source_name' => 'failed.md', 'action' => 'error', 'post_id' => 125),
            ),
        ));

        self::assertStringContainsString('post.php?post=123', $html);
        self::assertStringNotContainsString('post.php?post=124', $html);
        self::assertStringNotContainsString('post.php?post=125', $html);
    }

    public function testBuildUnexpectedOutputMessageSanitizesMarkup(): void
    {
        $message = $this->renderer->build_unexpected_output_message("<b>Warning</b>\n\nextra");

        self::assertSame('The server returned unexpected output during import: Warning extra', $message);
    }
}
