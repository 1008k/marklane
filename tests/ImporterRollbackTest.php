<?php

final class Marklane_Rollback_Test_Validator extends Marklane_Frontmatter_Validator
{
    /**
     * @param array<string, mixed> $frontmatter
     * @param array<string, mixed> $whitelist
     * @return array<string, mixed>
     */
    public function validate(array $frontmatter, array $whitelist, Marklane_Logger $logger): array
    {
        return array(
            'meta' => array(
                'subtitle' => 'Trigger downstream persistence',
            ),
        );
    }
}

final class ImporterRollbackTest extends ImporterTestCase
{
    public function test_new_post_is_removed_when_downstream_persistence_fails(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<'MD'
            ---
            title: Rollback Target
            slug: rollback-target
            category:
              - plugin
            postType: post
            ---
            # Rollback Target

            Body
            MD
        );

        $importer = $this->createImporter(
            new Marklane_Rollback_Test_Validator(),
            null,
            static function (): void {
                throw new RuntimeException('Injected persistence failure.');
            }
        );

        $result = $importer->process(
            array(
                'name' => 'rollback-target.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => false,
                'allow_update' => false,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertFalse($result['success']);
        self::assertSame('error', $result['action']);
        self::assertContains('Injected persistence failure.', array_column($result['logs'], 'message'));

        foreach ($GLOBALS['Marklane_test_posts'] as $post) {
            if ($post instanceof WP_Post) {
                self::assertNotSame('rollback-target', $post->post_name);
            }
        }
    }
}
