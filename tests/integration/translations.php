<?php

require __DIR__ . '/helpers.php';

$options = array('allow_update' => true, 'date_mode' => 'keep_existing');
$ja = marklane_integration_import('marklane-ja', 'Japanese article.', $options, "lang: ja\n");
marklane_integration_expect($ja['success'], 'Japanese import must succeed.', $ja);
$en = marklane_integration_import('marklane-en', 'English article.', $options, "lang: en\ntranslations:\n  ja: marklane-ja\n");
marklane_integration_expect($en['success'], 'English import must succeed.', $en);
$ja_id = (int) $ja['post_id'];
$en_id = (int) $en['post_id'];
marklane_integration_expect(pll_get_post_language($ja_id) === 'ja', 'Japanese language must persist.');
marklane_integration_expect(pll_get_post_language($en_id) === 'en', 'English language must persist.');
$linked = pll_get_post_translations($en_id);
marklane_integration_expect((int) ($linked['ja'] ?? 0) === $ja_id && (int) ($linked['en'] ?? 0) === $en_id, 'Translations must be linked.');
echo "Marklane Polylang integration passed.\n";
