<?php
/**
 * Paid access to adding listings (HivePress Paid Listings + WooCommerce + PayPal).
 *
 * Payments, packages and expiry are handled by the HivePress Paid Listings extension:
 * each package is linked to a WooCommerce product, paid with WooCommerce PayPal Payments,
 * and gives a number of listings that stay live for the package's expiration period
 * (then HivePress sets them to draft, hiding them until renewed).
 *
 * This file adds:
 *   - A paywall before the form: users without listings left in a package are sent to the
 *     pricing page instead of the "Add listing" form. Administrators are never blocked.
 *   - Login before buying, so the purchase is attached to the user's account.
 *   - The pricing page URL used by the paywall ([topten_pricing] is in inc/pricing-page.php).
 *
 * The pricing page is the page with the slug "pricing"; change it with:
 *   add_filter('topten_pricing_url', fn () => home_url('/plans/'));
 *
 * Nothing here runs unless Paid Listings is active and at least one package is published.
 */

if (!defined('ABSPATH')) {
    exit;
}

function topten_paid_listings_active() {
    static $active = null;
    if ($active === null) {
        $active = class_exists('\HivePress\Models\Listing_Package')
            && class_exists('\HivePress\Models\User_Listing_Package')
            && (bool) get_posts([
                'post_type'      => 'hp_listing_package',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ]);
    }
    return $active;
}

/** Listings the user can still add with their packages. */
function topten_listings_left($user_id) {
    if (!$user_id || !topten_paid_listings_active()) {
        return 0;
    }
    $left = 0;
    foreach (\HivePress\Models\User_Listing_Package::query()->filter(['user' => $user_id])->get() as $user_package) {
        $left += (int) $user_package->get_submit_limit();
    }
    return $left;
}

function topten_can_add_listing($user_id) {
    return !topten_paid_listings_active()
        || user_can($user_id, 'edit_others_posts')
        || topten_listings_left($user_id) > 0;
}

function topten_pricing_url($args = []) {
    $page = get_page_by_path('pricing');
    $url  = apply_filters('topten_pricing_url', $page ? get_permalink($page) : home_url('/pricing/'));
    return $args ? add_query_arg($args, $url) : $url;
}

function topten_current_route() {
    return function_exists('hivepress') && isset(hivepress()->router) ? (string) hivepress()->router->get_current_route_name() : '';
}

add_action('template_redirect', function () {
    if (!topten_paid_listings_active()) {
        return;
    }
    $route = topten_current_route();

    // Buying a package: sign in first, otherwise the order has no user and grants nothing.
    if ($route === 'listing_package_select_page' && !is_user_logged_in()) {
        wp_safe_redirect(wp_login_url(hivepress()->router->get_current_url()));
        exit;
    }

    // Adding a listing: no package with listings left means the pricing page.
    // The package and complete steps stay open so the built-in checkout flow still works.
    $gated = ['listing_submit_page', 'listing_submit_profile_page', 'listing_submit_category_page', 'listing_submit_details_page'];
    if (in_array($route, $gated, true) && is_user_logged_in() && !topten_can_add_listing(get_current_user_id())) {
        wp_safe_redirect(topten_pricing_url(['plan' => 'required']));
        exit;
    }
}, 1);

// The [topten_pricing] page itself lives in inc/pricing-page.php.
