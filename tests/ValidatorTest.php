<?php

use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function test_it_merges_category_and_taxonomies_category_without_error(): void
    {
        $validator = new MUI_Validator();
        $logger = new MUI_Logger();

        $frontmatter = $validator->validate(
            array(
                'title' => 'Sample Post',
                'slug' => 'sample-post',
                'category' => 'wordpress',
                'subCategory' => 'plugin',
                'excerpt' => 'excerpt',
                'postType' => 'post',
                'status' => 'draft',
                'taxonomies' => array(
                    'category' => array('tips'),
                ),
            ),
            array(
                'post_types' => array('post'),
                'meta_keys' => array(),
                'taxonomies' => array('category', 'post_tag'),
            ),
            $logger
        );

        self::assertSame(array('tips'), $frontmatter['taxonomies']['category']);
        self::assertTrue(
            count(
                array_filter(
                    $logger->all(),
                    static fn (array $entry): bool => $entry['level'] === 'warning'
                        && str_contains((string) $entry['message'], 'マージして処理します')
                )
            ) === 1
        );
    }
}
