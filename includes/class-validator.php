<?php

if (!defined('ABSPATH')) {
    exit;
}

final class HMI_Validator
{
    private const REQUIRED_FIELDS = array('title', 'slug', 'category', 'subCategory', 'excerpt');
    private const ALLOWED_STATUSES = array('draft', 'publish');

    /**
     * @param array<string, mixed> $frontmatter
     * @param array{post_types: array<int, string>, meta_keys: array<int, string>, taxonomies: array<int, string>} $whitelist
     * @return array<string, mixed>
     */
    public function validate(array $frontmatter, array $whitelist, HMI_Logger $logger): array
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (!isset($frontmatter[$field]) || !is_string($frontmatter[$field]) || trim($frontmatter[$field]) === '') {
                throw new RuntimeException(sprintf('frontmatter の必須項目 `%s` が不足しています。', sanitize_key($field)));
            }
        }

        $normalized = array(
            'title' => wp_strip_all_tags(trim((string) $frontmatter['title'])),
            'slug' => sanitize_title((string) $frontmatter['slug']),
            'category' => $this->normalize_term_reference((string) $frontmatter['category']),
            'subCategory' => $this->normalize_term_reference((string) $frontmatter['subCategory']),
            'excerpt' => sanitize_textarea_field((string) $frontmatter['excerpt']),
            'postType' => array_key_exists('postType', $frontmatter) ? sanitize_key((string) $frontmatter['postType']) : 'post',
        );

        if ($normalized['slug'] === '') {
            throw new RuntimeException('`slug` の値が不正です。');
        }

        if ($normalized['category'] === '' || $normalized['subCategory'] === '') {
            throw new RuntimeException('`category` と `subCategory` は空でない文字列である必要があります。');
        }

        if (!in_array($normalized['postType'], $whitelist['post_types'], true)) {
            throw new RuntimeException(sprintf('`postType` `%s` はホワイトリスト外です。', sanitize_key($normalized['postType'])));
        }

        $status = array_key_exists('status', $frontmatter) ? sanitize_key((string) $frontmatter['status']) : 'draft';
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new RuntimeException('`status` は `draft` または `publish` のみ指定できます。');
        }

        $normalized['status'] = $status;
        $normalized['tags'] = $this->validate_tags($frontmatter);
        $normalized['tags_defined'] = array_key_exists('tags', $frontmatter);
        $normalized['meta'] = $this->validate_meta($frontmatter, $whitelist, $logger);
        $normalized['taxonomies'] = $this->validate_taxonomies($frontmatter, $whitelist, $logger);

        if (array_key_exists('date', $frontmatter)) {
            $logger->warning('`date` は受理しましたが、MVP では保存しません。');
            $normalized['date'] = is_scalar($frontmatter['date']) ? (string) $frontmatter['date'] : '';
        }

        if (isset($normalized['taxonomies']['category'])) {
            $logger->warning('`category` / `subCategory` と `taxonomies.category` はマージして処理します。');
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<int, string>
     */
    private function validate_tags(array $frontmatter): array
    {
        if (!array_key_exists('tags', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['tags'])) {
            throw new RuntimeException('`tags` は配列のみ指定できます。');
        }

        $tags = array();
        foreach ($frontmatter['tags'] as $tag) {
            if (!is_string($tag)) {
                throw new RuntimeException('`tags` の各要素は文字列である必要があります。');
            }

            $normalized = $this->normalize_term_reference($tag);
            if ($normalized === '') {
                throw new RuntimeException('`tags` に空の値が含まれています。');
            }

            $tags[] = $normalized;
        }

        return array_values(array_unique($tags));
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @param array{post_types: array<int, string>, meta_keys: array<int, string>, taxonomies: array<int, string>} $whitelist
     * @return array<string, scalar>
     */
    private function validate_meta(array $frontmatter, array $whitelist, HMI_Logger $logger): array
    {
        if (!array_key_exists('meta', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['meta'])) {
            throw new RuntimeException('`meta` は連想配列である必要があります。');
        }

        $meta = array();
        foreach ($frontmatter['meta'] as $key => $value) {
            $normalized_key = sanitize_key((string) $key);
            if ($normalized_key === '') {
                throw new RuntimeException('`meta` に不正なキーが含まれています。');
            }

            if (!in_array($normalized_key, $whitelist['meta_keys'], true)) {
                $logger->warning(sprintf('未許可のメタキー `%s` をスキップしました。', $normalized_key));
                continue;
            }

            if (!is_scalar($value)) {
                throw new RuntimeException(sprintf('`meta.%s` は scalar 値のみ保存できます。', sanitize_key($normalized_key)));
            }

            $meta[$normalized_key] = is_string($value) ? trim($value) : $value;
        }

        return $meta;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @param array{post_types: array<int, string>, meta_keys: array<int, string>, taxonomies: array<int, string>} $whitelist
     * @return array<string, array<int, string>>
     */
    private function validate_taxonomies(array $frontmatter, array $whitelist, HMI_Logger $logger): array
    {
        if (!array_key_exists('taxonomies', $frontmatter)) {
            return array();
        }

        if (!is_array($frontmatter['taxonomies'])) {
            throw new RuntimeException('`taxonomies` は連想配列である必要があります。');
        }

        $taxonomies = array();
        foreach ($frontmatter['taxonomies'] as $taxonomy => $terms) {
            $taxonomy_key = sanitize_key((string) $taxonomy);
            if ($taxonomy_key === '') {
                throw new RuntimeException('`taxonomies` に不正なキーが含まれています。');
            }

            if (!in_array($taxonomy_key, $whitelist['taxonomies'], true)) {
                $logger->warning(sprintf('未許可のタクソノミー `%s` をスキップしました。', $taxonomy_key));
                continue;
            }

            if (!is_array($terms)) {
                throw new RuntimeException(sprintf('`taxonomies.%s` は配列のみ指定できます。', sanitize_key($taxonomy_key)));
            }

            $normalized_terms = array();
            foreach ($terms as $term) {
                if (!is_string($term)) {
                    throw new RuntimeException(sprintf('`taxonomies.%s` の各要素は文字列である必要があります。', sanitize_key($taxonomy_key)));
                }

                $term_reference = $this->normalize_term_reference($term);
                if ($term_reference === '') {
                    throw new RuntimeException(sprintf('`taxonomies.%s` に空の値が含まれています。', sanitize_key($taxonomy_key)));
                }

                $normalized_terms[] = $term_reference;
            }

            $taxonomies[$taxonomy_key] = array_values(array_unique($normalized_terms));
        }

        return $taxonomies;
    }

    private function normalize_term_reference(string $value): string
    {
        return trim(wp_strip_all_tags($value));
    }
}
