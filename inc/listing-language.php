<?php
/**
 * Keeps the visitor's language on listing, vendor and category pages (Polylang).
 *
 * Polylang doesn't translate HivePress listings, so their addresses have no /en/ and it shows them
 * in the default language (Arabic), even after a click on the English site. This:
 *   - adds ?lang=xx to listing, vendor and category links on pages in a non-default language;
 *   - installs inc/mu/topten-listing-language.php as a must-use plugin, which tells Polylang to use
 *     that language. It has to run before Polylang picks the language, which a theme can't do.
 * Links in the default language stay unchanged. The language is in the address, so page caches
 * (Hostinger CDN) keep the English and Arabic versions apart.
 */

if (!defined('ABSPATH')) {
    exit;
}

function topten_pll_ready() {
    return function_exists('pll_current_language') && function_exists('pll_default_language');
}

/* ---------- Install the must-use plugin ---------- */

function topten_sync_mu_plugin() {
    // Polylang's helper functions may not exist yet this early; its version constant does.
    if (!(defined('POLYLANG_VERSION') || class_exists('Polylang')) || !defined('WPMU_PLUGIN_DIR')) {
        return;
    }
    $from = get_stylesheet_directory() . '/inc/mu/topten-listing-language.php';
    $to   = trailingslashit(WPMU_PLUGIN_DIR) . 'topten-listing-language.php';
    if (!is_readable($from) || (is_readable($to) && md5_file($to) === md5_file($from))) {
        delete_option('topten_mu_failed');
        return;
    }
    if (wp_mkdir_p(WPMU_PLUGIN_DIR) && @copy($from, $to)) {
        delete_option('topten_mu_failed');
    } else {
        update_option('topten_mu_failed', $to, false);
    }
}
add_action('admin_init', 'topten_sync_mu_plugin');
// On the front end, check at most once an hour (or right away when the theme files change).
add_action('wp_loaded', function () {
    $from = get_stylesheet_directory() . '/inc/mu/topten-listing-language.php';
    $sig  = is_readable($from) ? filesize($from) . ':' . filemtime($from) : '';
    if (get_transient('topten_mu_checked') !== $sig) {
        topten_sync_mu_plugin();
        set_transient('topten_mu_checked', $sig, HOUR_IN_SECONDS);
    }
});

add_action('admin_notices', function () {
    $failed = get_option('topten_mu_failed');
    if ($failed && current_user_can('manage_options')) {
        echo '<div class="notice notice-warning"><p>'
            . esc_html__('TopTen could not install the listing language helper, so English listing pages may show in Arabic. WordPress cannot write this file:', 'topten')
            . ' <code>' . esc_html($failed) . '</code></p></div>';
    }
});

/* ---------- Carry the language in links ---------- */

function topten_link_lang() {
    if (is_admin() || !topten_pll_ready()) {
        return '';
    }
    $current = pll_current_language('slug');
    return ($current && $current !== pll_default_language('slug')) ? $current : '';
}

function topten_add_lang_arg($url) {
    $lang = topten_link_lang();
    return ($lang && strpos($url, 'lang=') === false) ? add_query_arg('lang', $lang, $url) : $url;
}

add_filter('post_type_link', function ($url, $post) {
    return in_array($post->post_type, ['hp_listing', 'hp_vendor'], true) ? topten_add_lang_arg($url) : $url;
}, 20, 2);

add_filter('term_link', function ($url, $term, $taxonomy) {
    return in_array($taxonomy, ['hp_listing_category', 'hp_vendor_category'], true) ? topten_add_lang_arg($url) : $url;
}, 20, 3);

// Language switcher on a listing/vendor/category page: stay on the same page in the other language
// (Polylang would otherwise send visitors to the home page, since these pages have no translations).
add_filter('pll_the_language_link', function ($url, $slug) {
    if (!topten_pll_ready()) {
        return $url;
    }
    $object = get_queried_object();
    $plain  = '';
    if ($object instanceof WP_Post && in_array($object->post_type, ['hp_listing', 'hp_vendor'], true)) {
        $plain = remove_query_arg('lang', get_permalink($object));
    } elseif ($object instanceof WP_Term && in_array($object->taxonomy, ['hp_listing_category', 'hp_vendor_category'], true)) {
        $plain = remove_query_arg('lang', get_term_link($object));
    }
    if (!$plain || is_wp_error($plain)) {
        return $url;
    }
    return $slug === pll_default_language('slug') ? $plain : add_query_arg('lang', $slug, $plain);
}, 20, 2);
