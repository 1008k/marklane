<?php

final class CreatedTermRollbackTest extends ImporterTestCase
{
    public function test_failed_import_removes_term_created_during_same_request_when_unused(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: Term Rollback
            slug: term-rollback
            category:
              - temporary-category
            postType: post
            ---
            # Term Rollback

            Body
            MD
        );

        $validator = new class extends Marklane_Frontmatter_Validator {
            public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
            {
                return array(
                    'taxonomies' => array(
                        'plugin_type' => array('missing-plugin-type'),
                    ),
                );
            }
        };

        $result = $this->createImporter($validator)->process(
            array(
                'name' => 'term-rollback.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertFalse($result['success']);
        self::assertFalse(get_term_by('slug', 'temporary-category', 'category'));
        self::assertContains(
            'Rolled back term `temporary-category` in taxonomy `category`.',
            array_column($result['logs'], 'message')
        );
    }
}
