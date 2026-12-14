<?php

// Configure languages in a disposable WordPress installation using Polylang's model.
if (!function_exists('PLL') || !function_exists('pll_languages_list')) {
    throw new RuntimeException('Polylang must be active.');
}

foreach (array(
    array('name' => 'English', 'slug' => 'en', 'locale' => 'en_US', 'rtl' => 0),
    array('name' => 'Japanese', 'slug' => 'ja', 'locale' => 'ja', 'rtl' => 0),
) as $language) {
    if (!in_array($language['slug'], pll_languages_list(array('fields' => 'slug')), true)) {
        $result = PLL()->model->add_language($language);
        if (is_wp_error($result)) {
            throw new RuntimeException($result->get_error_message());
        }
    }
}
if (!in_array('ja', pll_languages_list(array('fields' => 'slug')), true)
    || !in_array('en', pll_languages_list(array('fields' => 'slug')), true)) {
    throw new RuntimeException('Could not configure Polylang test languages.');
}
