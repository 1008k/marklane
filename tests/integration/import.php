<?php

require __DIR__ . '/helpers.php';

marklane_integration_expect(is_plugin_active('marklane/marklane.php'), 'Packaged plugin must be active.');
marklane_integration_expect(function_exists('marklane_create_importer'), 'Importer must load.');

$slug = 'marklane-integration';
$frontmatter = "category:\n  - integration-category\nmeta:\n  integration_value: example\n";
$options = array('allow_update' => true, 'date_mode' => 'keep_existing');
$preview = marklane_integration_import($slug, 'Hello **WordPress**.', $options + array('dry_run' => true), $frontmatter);
marklane_integration_expect($preview['success'] && $preview['action'] === 'create', 'Dry Run must plan creation.', $preview);
marklane_integration_expect(get_page_by_path($slug, OBJECT, 'post') === null, 'Dry Run must not create a post.');
marklane_integration_expect(!term_exists('integration-category', 'category'), 'Dry Run must not create a term.');

$created = marklane_integration_import($slug, 'Hello **WordPress**.', $options, $frontmatter);
marklane_integration_expect($created['success'] && $created['action'] === 'create', 'Import must create a post.', $created);
$id = (int) $created['post_id'];
$post = get_post($id);
marklane_integration_expect($post instanceof WP_Post && $post->post_status === 'publish', 'Post must be published.');
marklane_integration_expect(str_contains($post->post_content, '<strong>WordPress</strong>'), 'Markdown must be converted.');
marklane_integration_expect(has_term('integration-category', 'category', $id), 'Category must be saved.');
marklane_integration_expect(get_post_meta($id, 'integration_value', true) === 'example', 'Custom field must be saved.');

$updated = marklane_integration_import($slug, 'Updated body.', $options, $frontmatter);
marklane_integration_expect($updated['success'] && $updated['action'] === 'update' && (int) $updated['post_id'] === $id, 'Update must retain the post ID.', $updated);
marklane_integration_expect(str_contains(get_post($id)->post_content, 'Updated body.'), 'Updated content must persist.');
$unchanged = marklane_integration_import($slug, 'Updated body.', $options, $frontmatter);
marklane_integration_expect($unchanged['success'] && $unchanged['action'] === 'no_change', 'Identical import must be unchanged.', $unchanged);

$admin = get_current_user_id();
$subscriber = wp_insert_user(array('user_login' => 'integration-subscriber', 'user_pass' => wp_generate_password(), 'role' => 'subscriber'));
marklane_integration_expect(is_int($subscriber) && $subscriber > 0, 'Subscriber fixture must be created.');
wp_set_current_user($subscriber);
$denied = marklane_integration_import($slug, 'Unauthorized change.', $options, $frontmatter);
wp_set_current_user($admin);
marklane_integration_expect(!$denied['success'], 'Subscriber must not update posts.', $denied);
marklane_integration_expect(str_contains(get_post($id)->post_content, 'Updated body.'), 'Denied update must preserve content.');

// Exercise the actual uploads and attachment APIs, not just the PHPUnit stubs.
$image = imagecreatetruecolor(16, 16);
marklane_integration_expect($image !== false, 'Image fixture must be created.');
ob_start();
imagepng($image);
$png = ob_get_clean();
marklane_integration_expect(is_string($png) && $png !== '', 'PNG fixture must be encoded.');
$upload = wp_upload_bits('marklane-integration-image.png', null, $png);
marklane_integration_expect(empty($upload['error']), 'Image fixture must be uploaded.');
$attachment = wp_insert_attachment(array(
    'post_title' => 'Integration image',
    'post_mime_type' => 'image/png',
    'post_status' => 'inherit',
), $upload['file'], 0, true);
marklane_integration_expect(is_int($attachment) && $attachment > 0, 'Image attachment must be created.');
require_once ABSPATH . 'wp-admin/includes/image.php';
wp_update_attachment_metadata($attachment, wp_generate_attachment_metadata($attachment, $upload['file']));
$media = marklane_integration_import(
    'marklane-media-integration',
    '![Integration image](./marklane-integration-image.png)',
    $options,
    "featuredImage: ./marklane-integration-image.png\n"
);
marklane_integration_expect($media['success'], 'Media import must succeed.', $media);
$media_id = (int) $media['post_id'];
marklane_integration_expect(str_contains(get_post($media_id)->post_content, $upload['url']), 'Body image must resolve to the uploaded URL.');
marklane_integration_expect(get_post_thumbnail_id($media_id) === $attachment, 'Featured image must resolve to the attachment.');

echo "Marklane import integration passed.\n";
