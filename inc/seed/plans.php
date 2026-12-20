<?php
/**
 * Tools > TopTen Plans: creates the standard listing packages in one click.
 *
 * Free Trial (1 listing, 7 days, no product: Paid Listings gives it only to accounts without a
 * package, so once per account), Starter (19, 1 listing, 30 days), Business (49, 3 listings,
 * 90 days, featured, recommended) and Premium (99, 10 listings, 365 days, featured). Paid plans get
 * a virtual, hidden WooCommerce product priced in the store currency. Each package also gets an
 * Arabic name and description. Existing packages are left alone; running it again only adds
 * what's missing, and "Remove" deletes only what this tool created.
 */

if (!defined('ABSPATH')) {
    exit;
}

const TOPTEN_PLAN_META = '_topten_plan';

function topten_standard_plans() {
    return [
        'free-trial' => [
            'name' => 'Free Trial', 'name_ar' => 'تجربة مجانية', 'price' => 0, 'limit' => 1, 'days' => 7, 'featured' => false, 'primary' => false, 'order' => 0,
            'description'    => 'Try TopTen free: one listing for 7 days. One trial per new account.',
            'description_ar' => 'جرّب TopTen مجانًا: قائمة واحدة لمدة 7 أيام. تجربة واحدة لكل حساب جديد.',
        ],
        'starter' => [
            'name' => 'Starter', 'name_ar' => 'البداية', 'price' => 19, 'limit' => 1, 'days' => 30, 'featured' => false, 'primary' => false, 'order' => 1,
            'description'    => 'For a single business getting started on TopTen.',
            'description_ar' => 'لنشاط تجاري واحد يبدأ رحلته على TopTen.',
        ],
        'business' => [
            'name' => 'Business', 'name_ar' => 'الأعمال', 'price' => 49, 'limit' => 3, 'days' => 90, 'featured' => true, 'primary' => true, 'order' => 2,
            'description'    => 'For growing businesses that want more visibility and a featured badge.',
            'description_ar' => 'للأنشطة المتنامية التي تريد ظهورًا أكبر وشارة التمييز.',
        ],
        'premium' => [
            'name' => 'Premium', 'name_ar' => 'المميزة', 'price' => 99, 'limit' => 10, 'days' => 365, 'featured' => true, 'primary' => false, 'order' => 3,
            'description'    => 'For brands with several locations, featured and live all year.',
            'description_ar' => 'للعلامات التجارية ذات الفروع المتعددة، مميّزة وظاهرة طوال العام.',
        ],
    ];
}

function topten_plan_post($key, $post_type) {
    $ids = get_posts([
        'post_type'      => $post_type,
        'post_status'    => 'any',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_key'       => TOPTEN_PLAN_META,
        'meta_value'     => $key,
        'no_found_rows'  => true,
    ]);
    return $ids ? (int) $ids[0] : 0;
}

/** Creates the missing plans. Returns log lines. */
function topten_create_plans() {
    $log = [];
    foreach (topten_standard_plans() as $key => $plan) {
        if (topten_plan_post($key, 'hp_listing_package')) {
            $log[] = sprintf(__('%s: already exists, skipped', 'topten'), $plan['name']);
            continue;
        }

        $product_id = 0;
        if ($plan['price'] > 0) {
            $product = new WC_Product_Simple();
            $product->set_name(sprintf(__('%s listing plan', 'topten'), $plan['name']));
            $product->set_regular_price((string) $plan['price']);
            $product->set_virtual(true);
            $product->set_sold_individually(true);
            $product->set_catalog_visibility('hidden');
            $product->set_status('publish');
            $product_id = $product->save();
            update_post_meta($product_id, TOPTEN_PLAN_META, $key);
        }

        $package_id = wp_insert_post([
            'post_type'    => 'hp_listing_package',
            'post_status'  => 'publish',
            'post_title'   => $plan['name'],
            'post_content' => $plan['description'],
            'menu_order'   => $plan['order'],
            'post_parent'  => $product_id,  // Paid Listings stores the product as the package parent
        ], true);
        if (is_wp_error($package_id)) {
            $log[] = sprintf(__('%1$s: could not be created (%2$s)', 'topten'), $plan['name'], $package_id->get_error_message());
            continue;
        }
        update_post_meta($package_id, TOPTEN_PLAN_META, $key);
        update_post_meta($package_id, 'hp_submit_limit', $plan['limit']);
        update_post_meta($package_id, 'hp_expire_period', $plan['days']);
        if ($plan['featured']) {
            update_post_meta($package_id, 'hp_featured', '1');
        }
        if ($plan['primary']) {
            update_post_meta($package_id, 'hp_primary', '1');
        }
        update_post_meta($package_id, '_topten_name_ar', $plan['name_ar']);
        update_post_meta($package_id, '_topten_description_ar', $plan['description_ar']);

        $log[] = $plan['price'] > 0
            ? sprintf(__('%1$s: created, %2$s', 'topten'), $plan['name'], html_entity_decode(wp_strip_all_tags(wc_price($plan['price']))))
            : sprintf(__('%s: created, free', 'topten'), $plan['name']);
    }
    return $log;
}

function topten_remove_plans() {
    $count = 0;
    foreach (['hp_listing_package', 'product'] as $type) {
        foreach (get_posts(['post_type' => $type, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => TOPTEN_PLAN_META, 'no_found_rows' => true]) as $id) {
            if (wp_delete_post($id, true) && $type === 'hp_listing_package') {
                $count++;
            }
        }
    }
    return $count;
}

/* ---------- Admin screen ---------- */

add_action('admin_menu', function () {
    add_management_page(__('TopTen Plans', 'topten'), __('TopTen Plans', 'topten'), 'manage_options', 'topten-plans', 'topten_plans_page');
});

function topten_plans_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $page   = admin_url('tools.php?page=topten-plans');
    $action = isset($_GET['topten_plans']) ? sanitize_key($_GET['topten_plans']) : '';
    $ready  = class_exists('WC_Product_Simple') && post_type_exists('hp_listing_package');

    echo '<div class="wrap"><h1>' . esc_html__('TopTen Plans', 'topten') . '</h1>';

    if (!$ready) {
        echo '<div class="notice notice-error"><p>' . esc_html__('Activate WooCommerce and HivePress Paid Listings first.', 'topten') . '</p></div></div>';
        return;
    }

    if ($action === 'create' && check_admin_referer('topten_plans_create')) {
        echo '<div class="notice notice-success"><ul style="list-style:disc;margin-inline-start:1.5em">';
        foreach (topten_create_plans() as $line) {
            echo '<li>' . esc_html($line) . '</li>';
        }
        echo '</ul></div>';
    } elseif ($action === 'remove' && check_admin_referer('topten_plans_remove')) {
        $removed = topten_remove_plans();
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(_n('Removed %d plan.', 'Removed %d plans.', $removed, 'topten'), $removed)) . '</p></div>';
    }

    $currency = get_woocommerce_currency();
    echo '<p>' . esc_html__('Creates four listing plans for the pricing page. Your existing packages are not changed.', 'topten') . '</p>';
    echo '<table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__('Plan', 'topten') . '</th><th>' . esc_html__('Price', 'topten') . '</th><th>' . esc_html__('Listings', 'topten') . '</th><th>' . esc_html__('Days live', 'topten') . '</th><th>' . esc_html__('Featured', 'topten') . '</th><th>' . esc_html__('Status', 'topten') . '</th></tr></thead><tbody>';
    foreach (topten_standard_plans() as $key => $plan) {
        echo '<tr><td><strong>' . esc_html($plan['name']) . '</strong>' . ($plan['primary'] ? ' — ' . esc_html__('Most popular', 'topten') : '') . '</td>'
            . '<td>' . ($plan['price'] > 0 ? wp_kses_post(wc_price($plan['price'])) : esc_html__('Free', 'topten')) . '</td>'
            . '<td>' . (int) $plan['limit'] . '</td><td>' . (int) $plan['days'] . '</td>'
            . '<td>' . ($plan['featured'] ? '✓' : '—') . '</td>'
            . '<td>' . (topten_plan_post($key, 'hp_listing_package') ? esc_html__('Created', 'topten') : esc_html__('Not created', 'topten')) . '</td></tr>';
    }
    echo '</tbody></table>';
    if ($currency !== 'USD') {
        echo '<p><strong>' . esc_html(sprintf(__('Prices use your store currency (%s). PayPal does not accept every currency; USD is the safest choice.', 'topten'), $currency)) . '</strong></p>';
    }
    echo '<p>' . esc_html__('You can change names, prices and limits afterwards in Listings > Packages and Products.', 'topten') . '</p>';
    echo '<p><a class="button button-primary" href="' . esc_url(wp_nonce_url(add_query_arg(['topten_plans' => 'create'], $page), 'topten_plans_create')) . '">' . esc_html__('Create plans', 'topten') . '</a> ';
    echo '<a class="button" href="' . esc_url(wp_nonce_url(add_query_arg(['topten_plans' => 'remove'], $page), 'topten_plans_remove')) . '" onclick="return confirm(' . esc_attr(wp_json_encode(__('Delete the plans and products this tool created?', 'topten'))) . ')">' . esc_html__('Remove these plans', 'topten') . '</a></p>';
    echo '</div>';
}

/* ---------- Arabic name and description on any package ---------- */

add_action('add_meta_boxes_hp_listing_package', function () {
    add_meta_box('topten-package-ar', __('Arabic', 'topten'), function ($post) {
        wp_nonce_field('topten_package_ar', 'topten_package_ar_nonce');
        ?>
        <p><label for="topten-package-name-ar"><strong><?php esc_html_e('Arabic name', 'topten'); ?></strong></label><br>
            <input type="text" id="topten-package-name-ar" name="topten_package_name_ar" dir="rtl" class="widefat" value="<?php echo esc_attr((string) get_post_meta($post->ID, '_topten_name_ar', true)); ?>"></p>
        <p><label for="topten-package-description-ar"><strong><?php esc_html_e('Description in Arabic', 'topten'); ?></strong></label><br>
            <textarea id="topten-package-description-ar" name="topten_package_description_ar" dir="rtl" class="widefat" rows="3"><?php echo esc_textarea((string) get_post_meta($post->ID, '_topten_description_ar', true)); ?></textarea></p>
        <?php
    }, 'hp_listing_package', 'side');
});

add_action('save_post_hp_listing_package', function ($post_id) {
    if (!isset($_POST['topten_package_ar_nonce'])
        || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['topten_package_ar_nonce'])), 'topten_package_ar')
        || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
        return;
    }
    foreach (['_topten_name_ar' => 'topten_package_name_ar', '_topten_description_ar' => 'topten_package_description_ar'] as $meta => $field) {
        $value = isset($_POST[$field]) ? sanitize_textarea_field(wp_unslash($_POST[$field])) : '';
        if (trim($value) === '') {
            delete_post_meta($post_id, $meta);
        } else {
            update_post_meta($post_id, $meta, $value);
        }
    }
});
