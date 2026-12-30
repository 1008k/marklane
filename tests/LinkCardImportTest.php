<?php

final class LinkCardImportTest extends ImporterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients']);
        (new ReflectionProperty(Marklane_Link_Cards::class, 'requests'))->setValue(null, 0);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['Marklane_test_options'], $GLOBALS['Marklane_test_transients']);
        parent::tearDown();
    }

    public function test_failed_card_is_reported_in_import_log_without_failing_import(): void
    {
        $converter = new Marklane_Markdown_Converter(new Marklane_Link_Cards(
            static fn (): ?string => null
        ));
        $importer = new Marklane_Importer(
            new Marklane_Frontmatter_Parser(),
            $converter,
            new Marklane_Validator(),
            new Marklane_Post_Mapper(),
            array('post_types' => array('post'), 'taxonomies' => array(), 'meta_keys' => array())
        );
        Marklane_Link_Cards::update_enabled(true);
        $url = 'https://93.184.216.34/example';
        file_put_contents($this->markdownPath, "---\ntitle: Link card diagnostics\nslug: link-card-diagnostics\n---\n" . $url);
        $file = array('name' => 'link-card-diagnostics.md', 'tmp_name' => $this->markdownPath, 'error' => UPLOAD_ERR_OK);

        foreach (array(true, false) as $dry_run) {
            $result = $importer->process($file, array('dry_run' => $dry_run, 'allow_update' => true));
            self::assertTrue($result['success'], json_encode($result['logs']));
            self::assertStringContainsString('request-failed', (string) json_encode($result['logs']));
        }
    }

    public function test_reimport_keeps_saved_card_until_disabled(): void
    {
        $response = '<head><title>Saved card</title></head>';
        $converter = new Marklane_Markdown_Converter(new Marklane_Link_Cards(
            static function () use (&$response): ?string {
                return $response;
            }
        ));
        $importer = new Marklane_Importer(
            new Marklane_Frontmatter_Parser(),
            $converter,
            new Marklane_Validator(),
            new Marklane_Post_Mapper(),
            array('post_types' => array('post'), 'taxonomies' => array(), 'meta_keys' => array())
        );
        $url = 'https://93.184.216.34/example';
        file_put_contents($this->markdownPath, "---\ntitle: Link card fixture\nslug: link-card-fixture\n---\n" . $url);
        $file = array('name' => 'link-card-fixture.md', 'tmp_name' => $this->markdownPath, 'error' => UPLOAD_ERR_OK);
        $options = array('dry_run' => false, 'allow_update' => true);

        Marklane_Link_Cards::update_enabled(true);
        $initial = $importer->process($file, $options);
        self::assertTrue($initial['success'], json_encode($initial['logs']));
        $post_id = $initial['post_id'];
        self::assertStringNotContainsString('data-marklane-', get_post($post_id)->post_content);
        self::assertStringContainsString('href="' . $url . '"', get_post($post_id)->post_content);
        self::assertStringNotContainsString('class="marklane-link-card"', get_post($post_id)->post_content);
        self::assertStringNotContainsString('Saved card', get_post($post_id)->post_content);
        self::assertSame('Saved card', Marklane_Link_Cards::get_saved_metadata($post_id)[$url]['title']);

        unset($GLOBALS['Marklane_test_transients']);
        $response = null;
        $dry_run = $importer->process($file, array('dry_run' => true, 'allow_update' => true));
        self::assertSame('no_change', $dry_run['action']);
        self::assertSame('no_change', $importer->process($file, $options)['action']);

        // A changed title alone must update post metadata, even though the saved anchor is unchanged.
        unset($GLOBALS['Marklane_test_transients']);
        $response = '<head><title>Refreshed title</title></head>';
        $preview = $importer->process($file, array('dry_run' => true, 'allow_update' => true));
        self::assertSame('update', $preview['action']);
        self::assertSame('Saved card', Marklane_Link_Cards::get_saved_metadata($post_id)[$url]['title']);
        self::assertSame('update', $importer->process($file, $options)['action']);
        self::assertSame('Refreshed title', Marklane_Link_Cards::get_saved_metadata($post_id)[$url]['title']);

        Marklane_Link_Cards::update_enabled(false);
        $updated = $importer->process($file, $options);
        self::assertTrue($updated['success']);
        self::assertStringNotContainsString('marklane-link-card', get_post($post_id)->post_content);
        self::assertFalse(metadata_exists('post', $post_id, Marklane_Link_Cards::META_KEY));
        self::assertStringContainsString('href="' . $url . '"', get_post($post_id)->post_content);
    }
}
