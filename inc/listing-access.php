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
 *   - [topten_pricing] shortcode for the pricing page (packages + the user's remaining listings).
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

/* ---------- [topten_pricing] ---------- */

add_shortcode('topten_pricing', function ($atts) {
    $a = shortcode_atts([
        'title'    => __('Choose a plan to list your business', 'topten'),
        'subtitle' => __('Pick a package, pay securely with PayPal, and add your listing right away.', 'topten'),
        'columns'  => 3,
        'number'   => 12,
    ], $atts, 'topten_pricing');

    if (!topten_paid_listings_active()) {
        return current_user_can('manage_options')
            ? '<p><strong>' . esc_html__('Pricing: install HivePress Paid Listings and publish at least one listing package.', 'topten') . '</strong></p>'
            : '';
    }

    $user_id  = get_current_user_id();
    $left     = topten_listings_left($user_id);
    $required = isset($_GET['plan']) && $_GET['plan'] === 'required';
    $submit   = function_exists('hivepress') ? hivepress()->router->get_url('listing_submit_page') : home_url('/submit-listing/');

    ob_start();
    ?>
    <style>
    .ttpr{--ttpr-ink:#1a1a1a;--ttpr-muted:#5c5c5c;--ttpr-mint:#34e0a1;--ttpr-mint-soft:#e1f8ee;max-width:1180px;margin:2.5rem auto;padding-inline:1rem;color:var(--ttpr-ink)}
    .ttpr__head{text-align:center;margin-block-end:2rem}
    .ttpr__head h2{font-size:clamp(1.8rem,4vw,2.75rem);line-height:1.1;font-weight:800;letter-spacing:-.03em;margin:0 0 .6rem}
    .ttpr__head p{color:var(--ttpr-muted);font-size:1.1rem;margin:0 auto;max-width:36rem}
    .ttpr__note{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin:0 auto 2rem;max-width:760px;padding:1rem 1.25rem;border-radius:14px;background:var(--ttpr-mint-soft);font-weight:600}
    .ttpr__note--warn{background:#fff4e0}
    .ttpr__btn{display:inline-flex;align-items:center;padding:.6rem 1.2rem;border-radius:999px;background:var(--ttpr-ink);color:#fff!important;font-weight:700;text-decoration:none}
    .ttpr__trust{display:flex;justify-content:center;flex-wrap:wrap;gap:.5rem 1.5rem;margin-block-start:1.75rem;color:var(--ttpr-muted);font-size:.92rem}
    .ttpr .hp-listing-package{border-radius:16px!important;transition:box-shadow .2s}
    .ttpr .hp-listing-package:hover{box-shadow:0 6px 24px rgba(0,0,0,.1)}
    .ttpr .hp-listing-package__button.button--primary{background:var(--ttpr-ink)!important;border-color:var(--ttpr-ink)!important;color:#fff!important;border-radius:999px!important}
    </style>
    <section class="ttpr">
        <header class="ttpr__head">
            <h2><?php echo esc_html($a['title']); ?></h2>
            <p><?php echo esc_html($a['subtitle']); ?></p>
        </header>

        <?php if ($left > 0) : ?>
            <div class="ttpr__note">
                <span><?php echo esc_html(sprintf(_n('You can add %d more listing with your plan.', 'You can add %d more listings with your plan.', $left, 'topten'), $left)); ?></span>
                <a class="ttpr__btn" href="<?php echo esc_url($submit); ?>"><?php esc_html_e('Add a listing', 'topten'); ?></a>
            </div>
        <?php elseif ($required) : ?>
            <div class="ttpr__note ttpr__note--warn">
                <span><?php esc_html_e('You need an active plan before you can add a listing.', 'topten'); ?></span>
            </div>
        <?php elseif (!is_user_logged_in()) : ?>
            <div class="ttpr__note">
                <span><?php esc_html_e('Sign in or create an account, then choose a plan.', 'topten'); ?></span>
                <a class="ttpr__btn" href="<?php echo esc_url(wp_login_url(get_permalink())); ?>"><?php esc_html_e('Sign in', 'topten'); ?></a>
            </div>
        <?php endif; ?>

        <?php echo do_shortcode('[hivepress_listing_packages columns="' . (int) $a['columns'] . '" number="' . (int) $a['number'] . '"]'); ?>

        <div class="ttpr__trust">
            <span><?php esc_html_e('Secure payment with PayPal', 'topten'); ?></span>
            <span><?php esc_html_e('Your listing is submitted as soon as payment is confirmed', 'topten'); ?></span>
        </div>
    </section>
    <?php
    return ob_get_clean();
});
