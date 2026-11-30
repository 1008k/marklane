<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception and logger strings for server-side handling, not direct output.
final class Marklane_Post_Mapper
{
    private Marklane_Capability_Guard $capability_guard;

    public function __construct(?Marklane_Capability_Guard $capability_guard = null)
    {
        $this->capability_guard = $capability_guard ?? new Marklane_Capability_Guard();
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array{post: array<string, mixed>, taxonomy_slugs: array<string, array<int, string>>, featured_image: string, extra_data: array<string, mixed>}
     */
    public function map(array $frontmatter, string $status_mode, string $date_mode = 'frontmatter', ?WP_Post $existing_post = null): array
    {
        $post_status = $this->resolve_status($frontmatter, $status_mode);
        $post = array(
            'post_title' => $frontmatter['title'],
            'post_name' => $frontmatter['slug'],
            'post_excerpt' => $frontmatter['excerpt'] ?? '',
            'post_status' => $post_status,
            'post_type' => $frontmatter['postType'],
        );

        $post_date = $this->resolve_post_date($frontmatter, $date_mode, $existing_post);
        if (!empty($post_date)) {
            $post['post_date'] = $post_date['post_date'];
            $post['post_date_gmt'] = $post_date['post_date_gmt'];
        }

        return array(
            'post' => $post,
            'taxonomy_slugs' => $this->build_taxonomy_slugs($frontmatter),
            'featured_image' => isset($frontmatter['featuredImage']) ? (string) $frontmatter['featuredImage'] : '',
            'extra_data' => isset($frontmatter['extra_data']) && is_array($frontmatter['extra_data']) ? $frontmatter['extra_data'] : array(),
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
     * @return array{post_date: string, post_date_gmt: string}|null
     */
    private function resolve_post_date(array $frontmatter, string $date_mode, ?WP_Post $existing_post): ?array
    {
        if ($date_mode === 'current') {
            return array(
                'post_date' => current_time('mysql'),
                'post_date_gmt' => current_time('mysql', true),
            );
        }

        if ($date_mode === 'keep_existing') {
            if ($existing_post instanceof WP_Post) {
                return array(
                    'post_date' => (string) $existing_post->post_date,
                    'post_date_gmt' => (string) $existing_post->post_date_gmt,
                );
            }

            return array(
                'post_date' => current_time('mysql'),
                'post_date_gmt' => current_time('mysql', true),
            );
        }

        if (!empty($frontmatter['date']) && is_array($frontmatter['date'])) {
            return $frontmatter['date'];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $frontmatter
     * @return array<string, array<int, string>>
     */
    private function build_taxonomy_slugs(array $frontmatter): array
    {
        $taxonomy_slugs = array();

        if (!empty($frontmatter['category']) && is_array($frontmatter['category'])) {
            $taxonomy_slugs['category'] = array_values(array_unique($frontmatter['category']));
        }

        $extra_taxonomies = array();
        if (
            !empty($frontmatter['extra_data'])
            && is_array($frontmatter['extra_data'])
            && isset($frontmatter['extra_data']['taxonomies'])
            && is_array($frontmatter['extra_data']['taxonomies'])
        ) {
            $extra_taxonomies = $frontmatter['extra_data']['taxonomies'];
        }

        if ($extra_taxonomies !== array()) {
            foreach ($extra_taxonomies as $taxonomy => $terms) {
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
    public function resolve_terms(
        array $taxonomy_slugs,
        string $post_type,
        bool $allow_create,
        Marklane_Logger $logger,
        ?callable $on_term_created = null,
        ?callable $on_term_pending = null
    ): array {
        $resolved = array();

        foreach ($taxonomy_slugs as $taxonomy => $slugs) {
            if (!taxonomy_exists($taxonomy)) {
                /* translators: %s: taxonomy slug. */
                throw new Marklane_Frontmatter_Exception(
                    /* translators: %s: taxonomy slug. */
                    sprintf(__('Taxonomy `%s` does not exist.', 'marklane'), sanitize_key($taxonomy)),
                    array($this->frontmatter_field_for_taxonomy($taxonomy))
                );
            }

            if (!is_object_in_taxonomy($post_type, $taxonomy)) {
                throw new Marklane_Frontmatter_Exception(
                    /* translators: 1: post type slug, 2: taxonomy slug. */
                    sprintf(
                        /* translators: 1: WordPress post type slug, 2: taxonomy slug. */
                        __('Post type `%1$s` does not support taxonomy `%2$s`.', 'marklane'),
                        sanitize_key($post_type),
                        sanitize_key($taxonomy)
                    ),
                    array($this->frontmatter_field_for_taxonomy($taxonomy))
                );
            }

            $this->capability_guard->assert_can_assign_terms($taxonomy);
            $term_ids = array();
            $pending_terms = array();
            $created_terms = array();
            foreach ($slugs as $reference) {
                $term = $this->find_term($reference, $taxonomy);
                if (!$term || is_wp_error($term)) {
                    if ($this->can_create_terms($taxonomy)) {
                        $this->capability_guard->assert_can_manage_terms($taxonomy);
                        if (!$allow_create) {
                            $pending_terms[] = $reference;
                            if ($on_term_pending !== null) {
                                $on_term_pending();
                            }
                            continue;
                        }

                        $term = $this->create_term($reference, $taxonomy, $logger);
                        $created_terms[] = (string) $term->name;
                        if ($on_term_created !== null) {
                            $on_term_created((int) $term->term_id, $taxonomy);
                        }
                    } else {
                        $safe_reference = sanitize_text_field($reference);
                        $safe_taxonomy = sanitize_key($taxonomy);
                        throw new Marklane_Frontmatter_Exception(
                            /* translators: 1: term reference, 2: taxonomy slug. */
                            sprintf(__('Term `%1$s` does not exist in taxonomy `%2$s`.', 'marklane'), $safe_reference, $safe_taxonomy),
                            array($this->frontmatter_field_for_taxonomy($taxonomy))
                        );
                    }
                }

                if (!$term || is_wp_error($term)) {
                    $safe_reference = sanitize_text_field($reference);
                    /* translators: %s: term reference. */
                    throw new Marklane_Frontmatter_Exception(
                        /* translators: %s: term reference. */
                        sprintf(__('Failed to resolve term `%s`.', 'marklane'), $safe_reference),
                        array($this->frontmatter_field_for_taxonomy($taxonomy))
                    );
                }

                $term_ids[] = (int) $term->term_id;
            }

            if ($pending_terms !== array()) {
                /* translators: 1: comma-separated term references, 2: taxonomy slug. */
                $message = sprintf(
                    /* translators: 1: comma-separated term references, 2: taxonomy slug. */
                    __('Term `%1$s` will be created in taxonomy `%2$s`.', 'marklane'),
                    implode('`, `', $pending_terms),
                    $taxonomy
                );
                if (!in_array(array('level' => 'warning', 'message' => $message), $logger->all(), true)) {
                    $logger->warning($message);
                }
            }
            if ($created_terms !== array()) {
                /* translators: 1: comma-separated term names, 2: taxonomy slug. */
                $logger->warning(sprintf(
                    /* translators: 1: comma-separated term names, 2: taxonomy slug. */
                    __('Created term `%1$s` in taxonomy `%2$s`.', 'marklane'),
                    implode('`, `', $created_terms),
                    $taxonomy
                ));
            }

            $resolved[$taxonomy] = array_values(array_unique($term_ids));
        }

        return $resolved;
    }

    private function can_create_terms(string $taxonomy): bool
    {
        return in_array($taxonomy, array('category', 'post_tag'), true);
    }

    private function frontmatter_field_for_taxonomy(string $taxonomy): string
    {
        if ($taxonomy === 'category') {
            return 'category';
        }

        if ($taxonomy === 'post_tag') {
            return 'tags';
        }

        return 'taxonomies.' . sanitize_key($taxonomy);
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
    private function create_term(string $reference, string $taxonomy, Marklane_Logger $logger)
    {
        $name = trim($reference);
        $slug = sanitize_title($name);
        if ($name === '' || $slug === '') {
            $safe_reference = sanitize_text_field($reference);
            /* translators: %s: term reference. */
            throw new Marklane_Frontmatter_Exception(
                /* translators: %s: term reference. */
                sprintf(__('Invalid term value `%s`.', 'marklane'), $safe_reference),
                array($this->frontmatter_field_for_taxonomy($taxonomy))
            );
        }

        $result = wp_insert_term($name, $taxonomy, array('slug' => $slug));
        if (is_wp_error($result)) {
            $message = method_exists($result, 'get_error_message') ? $result->get_error_message() : __('Unknown error', 'marklane');
            $safe_reference = sanitize_text_field($reference);
            $safe_message = sanitize_text_field($message);
            throw new RuntimeException(
                /* translators: 1: term reference, 2: WordPress error message. */
                sprintf(__('Failed to create term `%1$s`. %2$s', 'marklane'), $safe_reference, $safe_message)
            );
        }

        $term_id = isset($result['term_id']) ? (int) $result['term_id'] : 0;
        $term = get_term($term_id, $taxonomy);
        if (!$term || is_wp_error($term)) {
            $safe_reference = sanitize_text_field($reference);
            /* translators: %s: term reference. */
            throw new RuntimeException(
                /* translators: %s: term reference. */
                sprintf(__('Could not load the created term `%s`.', 'marklane'), $safe_reference)
            );
        }

        return $term;
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
