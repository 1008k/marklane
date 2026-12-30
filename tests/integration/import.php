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

// Link cards use ordinary saved anchors and post metadata, including through real WordPress KSES.
$card_url = 'https://93.184.216.34/example?a=1&b=2';
$card_metadata = array('title' => 'Fetched & title', 'description' => 'Card description', 'image' => 'https://93.184.216.34/preview.jpg');
$card_cache_key = 'marklane_card_v3_' . hash('sha256', $card_url);
set_transient($card_cache_key, $card_metadata, 3600);
Marklane_Link_Cards::update_enabled(true);
$card_markdown = $card_url . "\n\n## Labeled link\n\n[Example Domain](" . $card_url . ')';
$card_import = marklane_integration_import('marklane-card-integration', $card_markdown, $options);
marklane_integration_expect($card_import['success'], 'Link card import must succeed.', $card_import);
$card_id = (int) $card_import['post_id'];
$card_post = get_post($card_id);
marklane_integration_expect($card_post instanceof WP_Post, 'Card post must exist.');
marklane_integration_expect(substr_count($card_post->post_content, 'data-marklane-link-card=') === 2, 'KSES must preserve the card markers.');
marklane_integration_expect(!str_contains($card_post->post_content, 'class="marklane-link-card"') && !str_contains($card_post->post_content, 'Card description'), 'Saved content must contain ordinary links only.');
marklane_integration_expect(Marklane_Link_Cards::get_saved_metadata($card_id) === array($card_url => $card_metadata), 'Metadata must persist separately.');

$previous_post = $GLOBALS['post'] ?? null;
$GLOBALS['post'] = $card_post;
$rendered = (new Marklane_Link_Cards())->enqueue_for_content($card_post->post_content);
$GLOBALS['post'] = $previous_post;
$processor = new WP_HTML_Tag_Processor($rendered);
$rendered_count = 0;
while ($processor->next_tag(array('tag_name' => 'A'))) {
    if ($processor->get_attribute('data-marklane-card-title') === 'Fetched & title') {
        ++$rendered_count;
    }
}
marklane_integration_expect($rendered_count === 2, 'Both rendered links must receive metadata for frontend JS.');
marklane_integration_expect(wp_script_is('marklane-link-cards', 'enqueued'), 'Card rendering JS must be enqueued.');
marklane_integration_expect(!str_contains(get_post($card_id)->post_content, 'data-marklane-card-title'), 'Frontend metadata must not be saved in content.');

Marklane_Link_Cards::update_enabled(false);
$card_update = marklane_integration_import('marklane-card-integration', $card_markdown, $options);
marklane_integration_expect($card_update['success'] && $card_update['action'] === 'update', 'Disabled card import must update the post.');
marklane_integration_expect(!metadata_exists('post', $card_id, Marklane_Link_Cards::META_KEY) && !str_contains(get_post($card_id)->post_content, 'data-marklane-link-card'), 'Disabled reimport must remove the marker and metadata.');
delete_transient($card_cache_key);

echo "Marklane import integration passed.\n";
