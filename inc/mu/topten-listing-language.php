<?php
/**
 * Plugin Name: TopTen listing language
 * Description: Lets Polylang show listing, vendor and category pages in the language given by ?lang= (e.g. ?lang=en). Installed and kept up to date by the TopTen theme (inc/listing-language.php); safe to delete if you stop using that theme.
 * Version: 1.0.0
 *
 * Polylang doesn't translate HivePress listings, so their addresses carry no language and it shows
 * them in the default language. Polylang picks the language while plugins load, before any theme
 * code runs, so this has to be a must-use plugin.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('pll_get_current_language', function ($language) {
    if (empty($_GET['lang']) || !is_string($_GET['lang']) || !function_exists('PLL') || !isset(PLL()->model)) {
        return $language;
    }

    // Only pages Polylang doesn't translate: HivePress listings, vendors and their categories.
    $path  = trim((string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '', PHP_URL_PATH), '/');
    $home  = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
    $path  = ($home !== '' && strpos($path, $home . '/') === 0) ? substr($path, strlen($home) + 1) : $path;
    $first = strtok($path, '/');
    $bases = apply_filters('topten_untranslated_bases', ['listing', 'vendor', 'listing-category', 'vendor-category']);
    if ($first === false || !in_array($first, $bases, true)) {
        return $language;
    }

    $requested = PLL()->model->get_language(sanitize_key(wp_unslash($_GET['lang'])));
    return $requested ? $requested : $language;
});
