<?php

if (!defined('ABSPATH')) {
    exit;
}

final class HMI_Post_Mapper
{
    /**
     * @param array<string, mixed> $frontmatter
     * @return array{post: array<string, mixed>, taxonomy_slugs: array<string, array<int, string>>, meta: array<string, scalar>}
     */
    public function map(array $frontmatter, string $status_mode): array
    {
        $post_status = $this->resolve_status($frontmatter, $status_mode);

        return array(
            'post' => array(
                'post_title' => $frontmatter['title'],
                'post_name' => $frontmatter['slug'],
                'post_excerpt' => $frontmatter['excerpt'],
                'post_status' => $post_status,
                'post_type' => $frontmatter['postType'],
            ),
            'taxonomy_slugs' => $this->build_taxonomy_slugs($frontmatter),
            'meta' => $frontmatter['meta'],
        );
    }

    /**
     * @param array<string, mixed> $frontmatter
     */
    private function resolve_status(array $frontmatter, string $status_mode): string
    {
        if (in_array($status_mode, array('draft', 'publish'), true)) {
            return $status_mode;
        }

        return isset($frontmatter['status']) ? (string) $frontmatter['status'] : 'draft';
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<string, array<int, string>>
     */
    private function build_taxonomy_slugs(array $frontmatter): array
    {
        $taxonomy_slugs = array();

        if (isset($frontmatter['subCategory']) && $frontmatter['subCategory'] !== '') {
            $taxonomy_slugs['category'] = array((string) $frontmatter['subCategory']);
        }

        if (!empty($frontmatter['taxonomies']) && is_array($frontmatter['taxonomies'])) {
            foreach ($frontmatter['taxonomies'] as $taxonomy => $terms) {
                $existing = $taxonomy_slugs[$taxonomy] ?? array();
                $taxonomy_slugs[$taxonomy] = array_values(array_unique(array_merge($existing, $terms)));
            }
        }

        if (!empty($frontmatter['tags_defined'])) {
            $existing = $taxonomy_slugs['post_tag'] ?? array();
            $taxonomy_slugs['post_tag'] = array_values(array_unique(array_merge($existing, $frontmatter['tags'])));
        }

        return $taxonomy_slugs;
    }

    /**
     * @param array<string, array<int, string>> $taxonomy_slugs
     * @return array<string, array<int, int>>
     */
    public function resolve_terms(array $taxonomy_slugs, string $post_type, bool $allow_create, HMI_Logger $logger): array
    {
        $resolved = array();

        foreach ($taxonomy_slugs as $taxonomy => $slugs) {
            if (!taxonomy_exists($taxonomy)) {
                throw new RuntimeException(sprintf('タクソノミー `%s` が存在しません。', sanitize_key($taxonomy)));
            }

            if (!is_object_in_taxonomy($post_type, $taxonomy)) {
                throw new RuntimeException(
                    sprintf(
                        '投稿タイプ `%s` はタクソノミー `%s` をサポートしていません。',
                        sanitize_key($post_type),
                        sanitize_key($taxonomy)
                    )
                );
            }

            $term_ids = array();
            foreach ($slugs as $reference) {
                $term = $this->find_term($reference, $taxonomy);
                if (!$term || is_wp_error($term)) {
                    if ($this->can_create_terms($taxonomy)) {
                        if (!$allow_create) {
                            $logger->warning(sprintf('ターム `%s` をタクソノミー `%s` に新規作成予定です。', $reference, $taxonomy));
                            continue;
                        }

                        $term = $this->create_term($reference, $taxonomy, $logger);
                    } else {
                        $safe_reference = sanitize_text_field($reference);
                        $safe_taxonomy = sanitize_key($taxonomy);
                        // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is handled server-side and not rendered directly.
                        throw new RuntimeException(
                            sprintf(
                                'ターム `%s` はタクソノミー `%s` に存在しません。',
                                $safe_reference,
                                $safe_taxonomy
                            )
                        );
                        // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
                    }
                }

                if (!$term || is_wp_error($term)) {
                    $safe_reference = sanitize_text_field($reference);
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is handled server-side and not rendered directly.
                    throw new RuntimeException(sprintf('ターム `%s` の解決に失敗しました。', $safe_reference));
                }

                $term_ids[] = (int) $term->term_id;
            }

            $resolved[$taxonomy] = array_values(array_unique($term_ids));
        }

        return $resolved;
    }

    private function can_create_terms(string $taxonomy): bool
    {
        return in_array($taxonomy, array('category', 'post_tag'), true);
    }

    /**
     * @return WP_Term|false
     */
    private function find_term(string $reference, string $taxonomy)
    {
        $candidates = array($reference);
        $normalized_slug = sanitize_title($reference);
        if ($normalized_slug !== '' && !in_array($normalized_slug, $candidates, true)) {
            $candidates[] = $normalized_slug;
        }

        foreach ($candidates as $candidate) {
            $term = get_term_by('slug', $candidate, $taxonomy);
            if ($term && !is_wp_error($term)) {
                return $term;
            }
        }

        $term = get_term_by('name', $reference, $taxonomy);
        if ($term && !is_wp_error($term)) {
            return $term;
        }

        return false;
    }

    /**
     * @return WP_Term
     */
    private function create_term(string $reference, string $taxonomy, HMI_Logger $logger)
    {
        $name = trim($reference);
        $slug = sanitize_title($name);
        if ($name === '' || $slug === '') {
            $safe_reference = sanitize_text_field($reference);
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is handled server-side and not rendered directly.
            throw new RuntimeException(sprintf('ターム `%s` の値が不正です。', $safe_reference));
        }

        $result = wp_insert_term($name, $taxonomy, array('slug' => $slug));
        if (is_wp_error($result)) {
            $message = method_exists($result, 'get_error_message') ? $result->get_error_message() : '不明なエラー';
            $safe_reference = sanitize_text_field($reference);
            $safe_message = sanitize_text_field($message);
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is handled server-side and not rendered directly.
            throw new RuntimeException(
                sprintf(
                    'ターム `%s` の作成に失敗しました。%s',
                    $safe_reference,
                    $safe_message
                )
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $term_id = isset($result['term_id']) ? (int) $result['term_id'] : 0;
        $term = get_term($term_id, $taxonomy);
        if (!$term || is_wp_error($term)) {
            $safe_reference = sanitize_text_field($reference);
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is handled server-side and not rendered directly.
            throw new RuntimeException(sprintf('作成したターム `%s` を取得できません。', $safe_reference));
        }

        $logger->warning(sprintf('ターム `%s` をタクソノミー `%s` に新規作成しました。', $name, $taxonomy));

        return $term;
    }
}
