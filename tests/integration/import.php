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

// Link cards leave saved content and import independent, including through real WordPress KSES.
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
marklane_integration_expect(!str_contains($card_post->post_content, 'data-marklane-'), 'Saved content must not have card attributes.');
marklane_integration_expect(!str_contains($card_post->post_content, 'class="marklane-link-card"') && !str_contains($card_post->post_content, 'Card description'), 'Saved content must contain ordinary links only.');
marklane_integration_expect(!metadata_exists('post', $card_id, '_marklane_link_cards'), 'Import must not save card metadata.');

// Main-query detection must enqueue the stylesheet before the_content runs.
$previous_query = $GLOBALS['wp_query'] ?? null;
$query = new WP_Query();
$inline_post = clone $card_post;
$inline_post->post_content = '<p>See <a href="' . esc_attr($card_url) . '">article</a>.</p>';
$protected_post = clone $card_post;
$protected_post->post_password = 'secret';
$query->posts = array($inline_post, $protected_post);
$GLOBALS['wp_query'] = $query;
do_action('wp_enqueue_scripts');
marklane_integration_expect(!wp_style_is('marklane-link-cards', 'enqueued'), 'Inline and protected links must not enqueue card assets.');

$query->posts = array($card_post);
Marklane_Link_Cards::update_enabled(false);
do_action('wp_enqueue_scripts');
marklane_integration_expect(!wp_style_is('marklane-link-cards', 'enqueued'), 'Disabled cards must not enqueue assets.');
Marklane_Link_Cards::update_enabled(true);
do_action('wp_enqueue_scripts');
marklane_integration_expect(wp_style_is('marklane-link-cards', 'enqueued'), 'Card CSS must be enqueued before rendering post content.');
marklane_integration_expect(wp_script_is('marklane-link-cards', 'enqueued'), 'Card JS must be enqueued for the main query.');
$GLOBALS['wp_query'] = $previous_query;

$previous_post = $GLOBALS['post'] ?? null;
$GLOBALS['post'] = $card_post;
$rendered = (new Marklane_Link_Cards())->enqueue_for_content($card_post->post_content);
$GLOBALS['post'] = $previous_post;
$processor = new WP_HTML_Tag_Processor($rendered);
$rendered_count = 0;
while ($processor->next_tag(array('tag_name' => 'A'))) {
    if ($processor->get_attribute('data-marklane-card-post') === (string) $card_id) {
        ++$rendered_count;
    }
}
marklane_integration_expect($rendered_count === 2, 'Both rendered links must receive a post ID for frontend JS.');
marklane_integration_expect(!str_contains($rendered, 'data-marklane-card-title') && !str_contains($rendered, 'Card description'), 'Rendered HTML must not embed cached metadata.');
marklane_integration_expect(wp_script_is('marklane-link-cards', 'enqueued'), 'Card rendering JS must be enqueued.');
marklane_integration_expect(!str_contains(get_post($card_id)->post_content, 'data-marklane-'), 'Frontend metadata must not be saved in content.');

// Existing posts resolve cache misses on demand without changing post_content.
$cold_url = 'https://93.184.216.34/cold';
$inline_url = 'https://93.184.216.34/inline';
$private_url = 'https://93.184.216.34/private';
$cold_key = 'marklane_card_v3_' . hash('sha256', $cold_url);
delete_transient($cold_key);
$make_post = static function (string $html, string $status = 'publish', string $password = ''): int {
    $id = wp_insert_post(array(
        'post_title' => 'Existing card integration',
        'post_content' => wp_slash($html),
        'post_status' => $status,
        'post_password' => $password,
        'post_type' => 'post',
    ), true);
    marklane_integration_expect(is_int($id) && $id > 0, 'Post fixture must be created.');
    return $id;
};
$existing_id = $make_post('<p><a href="' . $cold_url . '">Existing article</a></p><p>See <a href="' . $inline_url . '">inline link</a>.</p>');
$private_id = $make_post('<p><a href="' . $private_url . '">Private</a></p>', 'private');
$protected_id = $make_post('<p><a href="' . $private_url . '">Protected</a></p>', 'publish', 'secret');
$existing = get_post($existing_id);
$GLOBALS['post'] = $existing;
$service = new Marklane_Link_Cards();
$pending = $service->enqueue_for_content($existing->post_content);
marklane_integration_expect(str_contains($pending, 'data-marklane-card-post'), 'Existing post must identify card candidates regardless of cache state.');
marklane_integration_expect(get_transient($cold_key) === false, 'Page rendering must not fetch remote metadata.');
marklane_integration_expect(get_post($existing_id)->post_content === $existing->post_content, 'Rendering must not change saved content.');

foreach (array($cold_url, $inline_url, $private_url) as $url) {
    set_transient('marklane_card_v3_' . hash('sha256', $url), $card_metadata, 3600);
}
$request = new WP_REST_Request('POST', '/marklane/v1/link-cards');
$request->set_param('post_ids', array($existing_id, $private_id, $protected_id));
$request->set_param('urls', array($inline_url, $private_url));
wp_set_current_user(0);
$response = rest_do_request($request);
marklane_integration_expect($response->get_status() === 200 && $response->get_data()['cards'] === array($cold_url => $card_metadata), 'Public REST endpoint must resolve only eligible links from public unprotected posts.');
marklane_integration_expect((array_change_key_case($response->get_headers())['cache-control'] ?? '') === 'no-store', 'REST responses must not be cached by browsers or proxies.');
wp_set_current_user($admin);
marklane_integration_expect(!metadata_exists('post', $existing_id, '_marklane_link_cards'), 'REST endpoint must not save post metadata.');
marklane_integration_expect($service->enqueue_for_content($existing->post_content) === $pending, 'Page HTML must not vary with successful metadata cache entries.');
set_transient($cold_key, array('title' => '', 'description' => '', 'image' => '', 'reason' => 'request-failed'), 3600);
marklane_integration_expect($service->enqueue_for_content($existing->post_content) === $pending, 'Failed metadata must not suppress card candidates in cached HTML.');
marklane_integration_expect(rest_do_request($request)->get_data()['cards'] === array(), 'A cached failure must leave the ordinary link.');
$updated_metadata = array_merge($card_metadata, array('title' => 'Updated title'));
set_transient($cold_key, $updated_metadata, 3600);
marklane_integration_expect(rest_do_request($request)->get_data()['cards'] === array($cold_url => $updated_metadata), 'The same request must return refreshed metadata.');
marklane_integration_expect($service->enqueue_for_content($existing->post_content) === $pending, 'Page HTML must not vary after metadata refresh.');
Marklane_Link_Cards::update_enabled(false);
marklane_integration_expect($service->enqueue_for_content($existing->post_content) === $existing->post_content, 'Disabling must immediately leave ordinary links.');
marklane_integration_expect(rest_do_request($request)->get_status() >= 400, 'Disabled endpoint must reject requests.');
Marklane_Link_Cards::update_enabled(true);
marklane_integration_expect($service->enqueue_for_content($existing->post_content) === $pending, 'Re-enabling must mark the same candidates.');
marklane_integration_expect(rest_do_request($request)->get_data()['cards'] === array($cold_url => $updated_metadata), 'Re-enabling must reuse URL cache.');
$GLOBALS['post'] = $previous_post;
Marklane_Link_Cards::update_enabled(false);
$card_update = marklane_integration_import('marklane-card-integration', $card_markdown, $options);
marklane_integration_expect($card_update['success'] && $card_update['action'] === 'no_change', 'Link card settings must not affect import fingerprint.');
foreach (array($card_url, $cold_url, $inline_url, $private_url) as $url) {
    delete_transient('marklane_card_v3_' . hash('sha256', $url));
}

echo "Marklane import integration passed.\n";
