<?php
// Translations for the theme's own text (home page, pricing, map picker…): languages/{locale}.mo.
// Arabic variants such as ar_AE fall back to languages/ar.mo.
add_action('after_setup_theme', function () {
    $dir = get_stylesheet_directory() . '/languages';
    if (!load_child_theme_textdomain('topten', $dir)) {
        $lang = strtok(determine_locale(), '_');
        if ($lang && is_readable("$dir/$lang.mo")) {
            load_textdomain('topten', "$dir/$lang.mo");
        }
    }
});

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('listinghive-parent', get_template_directory_uri() . '/style.css');
    wp_enqueue_style('listinghive-child', get_stylesheet_uri(), ['listinghive-parent']);
});

// Arabic translations for HivePress, its extensions and ListingHive, installed into wp-content/languages.
require_once get_stylesheet_directory() . '/inc/bundled-translations.php';

// Top 10 ranking shortcode: [top_ten category="salons-spas"]
require_once get_stylesheet_directory() . '/inc/top-ten.php';

// Yelp-style directory page: [topten_directory]
require_once get_stylesheet_directory() . '/inc/topten-directory.php';

// Lets the HivePress Location field accept typed addresses when no map API key is set.
require_once get_stylesheet_directory() . '/inc/location-fallback.php';

// "Pick on map" button that fills the listing Location and coordinates.
require_once get_stylesheet_directory() . '/inc/location-picker.php';

// Paid access to adding listings (HivePress Paid Listings) and the [topten_pricing] page.
require_once get_stylesheet_directory() . '/inc/listing-access.php';

// The [topten_pricing] page: plan cards, what's included, how it works, FAQ.
require_once get_stylesheet_directory() . '/inc/pricing-page.php';

// Keeps the visitor's language (Polylang) on listing, vendor and category pages.
require_once get_stylesheet_directory() . '/inc/listing-language.php';

// Arabic title, description and location for listings (fields on the listing, shown when the site is in Arabic).
require_once get_stylesheet_directory() . '/inc/listing-ar.php';

// Arabic names for listing categories (field on the category screen, shown when the site is in Arabic).
require_once get_stylesheet_directory() . '/inc/category-names-ar.php';

// Tools > TopTen Import: starter UAE listings (admin only).
if (is_admin()) {
    require_once get_stylesheet_directory() . '/inc/seed/importer.php';
    require_once get_stylesheet_directory() . '/inc/seed/plans.php';
}
