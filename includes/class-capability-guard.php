<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions are converted to escaped admin responses by the request boundary.
final class Marklane_Capability_Guard
{
    /**
     * @param array<string, mixed> $post_data
     */
    public function assert_can_save_post(array $post_data, ?WP_Post $existing_post): void
    {
        $post_type = isset($post_data['post_type']) ? sanitize_key((string) $post_data['post_type']) : 'post';
        $post_type_object = get_post_type_object($post_type);
        if (!is_object($post_type_object) || !isset($post_type_object->cap) || !is_object($post_type_object->cap)) {
            throw new RuntimeException(__('You do not have permission to import this post type.', 'marklane'));
        }

        if ($existing_post instanceof WP_Post) {
            if (!current_user_can('edit_post', (int) $existing_post->ID)) {
                throw new RuntimeException(__('You do not have permission to update this post.', 'marklane'));
            }
        } else {
            $edit_capability = isset($post_type_object->cap->edit_posts) ? (string) $post_type_object->cap->edit_posts : '';
            if ($edit_capability === '' || !current_user_can($edit_capability)) {
                throw new RuntimeException(__('You do not have permission to create this post.', 'marklane'));
            }
        }

        $post_status = isset($post_data['post_status']) ? sanitize_key((string) $post_data['post_status']) : 'draft';
        if ($post_status !== 'publish') {
            return;
        }

        $publish_capability = isset($post_type_object->cap->publish_posts) ? (string) $post_type_object->cap->publish_posts : '';
        if ($publish_capability === '' || !current_user_can($publish_capability)) {
            throw new RuntimeException(__('You do not have permission to publish this post.', 'marklane'));
        }
    }

    public function assert_can_assign_terms(string $taxonomy): void
    {
        $this->assert_taxonomy_capability(
            $taxonomy,
            'assign_terms',
            __('You do not have permission to assign terms in this taxonomy.', 'marklane')
        );
    }

    public function assert_can_manage_terms(string $taxonomy): void
    {
        $this->assert_taxonomy_capability(
            $taxonomy,
            'manage_terms',
            __('You do not have permission to create terms in this taxonomy.', 'marklane')
        );
    }

    public function assert_can_read_attachment(int $attachment_id): void
    {
        if ($attachment_id <= 0 || !current_user_can('read_post', $attachment_id)) {
            throw new RuntimeException(__('You do not have permission to use this attachment.', 'marklane'));
        }
    }

    private function assert_taxonomy_capability(string $taxonomy, string $capability_property, string $message): void
    {
        $taxonomy_object = get_taxonomy($taxonomy);
        if (!is_object($taxonomy_object) || !isset($taxonomy_object->cap) || !is_object($taxonomy_object->cap)) {
            throw new RuntimeException($message);
        }

        $capability = isset($taxonomy_object->cap->{$capability_property})
            ? (string) $taxonomy_object->cap->{$capability_property}
            : '';
        if ($capability === '' || !current_user_can($capability)) {
            throw new RuntimeException($message);
        }
    }
}
