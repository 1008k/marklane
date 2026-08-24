<?php

final class BoundedSlugLookupTest extends ImporterTestCase
{
    public function test_slug_lookup_uses_bounded_exact_fallback_instead_of_post_type_scan(): void
    {
        file_put_contents(
            $this->markdownPath,
            <<<MD
            ---
            title: English Post
            slug: ahrefs-web-analytics-en
            category:
              - plugin
            postType: post
            lang: en
            translations:
              ja: ahrefs-web-analytics-ja
            ---
            # Heading
            Body
            MD
        );

        $GLOBALS['Marklane_test_posts'][371] = new WP_Post(371, 'ahrefs-web-analytics-ja', 'post', 'Japanese Article', 'publish');
        $GLOBALS['Marklane_test_posts'][372] = new WP_Post(372, 'ahrefs-web-analytics-en', 'post', 'English Article', 'publish');
        $GLOBALS['Marklane_test_post_languages'][371] = 'ja';
        $GLOBALS['Marklane_test_post_languages'][372] = 'en';

        $seen_args = array();
        $GLOBALS['Marklane_test_get_posts_override'] = static function (array $args) use (&$seen_args): array {
            $seen_args[] = $args;
            $posts = $GLOBALS['Marklane_test_posts'] ?? array();

            if (($args['name'] ?? '') === 'ahrefs-web-analytics-en') {
                return array($posts[371]);
            }

            return array_values(
                array_filter(
                    $posts,
                    static function ($post) use ($args): bool {
                        if (!$post instanceof WP_Post) {
                            return false;
                        }

                        if (isset($args['post_type']) && $post->post_type !== $args['post_type']) {
                            return false;
                        }

                        if (isset($args['name']) && $post->post_name !== $args['name']) {
                            return false;
                        }

                        if (
                            isset($args['post_name__in'])
                            && is_array($args['post_name__in'])
                            && !in_array($post->post_name, $args['post_name__in'], true)
                        ) {
                            return false;
                        }

                        return true;
                    }
                )
            );
        };

        $result = $this->createImporter()->process(
            array(
                'name' => 'ahrefs-web-analytics-en.md',
                'tmp_name' => $this->markdownPath,
                'error' => UPLOAD_ERR_OK,
            ),
            array(
                'dry_run' => true,
                'allow_update' => true,
                'status_mode' => 'frontmatter',
            )
        );

        self::assertTrue($result['success']);
        self::assertSame('update', $result['action']);
        self::assertSame(372, $result['post_id']);

        $lookup_args = array_values(
            array_filter(
                $seen_args,
                static fn (array $args): bool => ($args['post_type'] ?? '') === 'post'
            )
        );
        self::assertNotEmpty($lookup_args);

        foreach ($lookup_args as $args) {
            self::assertSame(2, $args['posts_per_page'] ?? null);
            self::assertSame('', $args['lang'] ?? null);
            self::assertTrue(isset($args['name']) || isset($args['post_name__in']));
        }

        $fallback_queries = array_values(
            array_filter(
                $lookup_args,
                static fn (array $args): bool => isset($args['post_name__in'])
            )
        );
        self::assertNotEmpty($fallback_queries);
        self::assertSame(array('ahrefs-web-analytics-en'), $fallback_queries[0]['post_name__in']);
    }
}
