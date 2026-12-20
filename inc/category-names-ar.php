<?php
/**
 * Arabic names for listing categories.
 *
 * Category names are site content, so the theme's translation file doesn't cover them. Each
 * category gets an "Arabic name" field (Listings > Categories > edit). When the site is shown in
 * Arabic, that name replaces the English one everywhere on the front end: tabs, category tiles,
 * filters, headings, listing pages. Common category names have a built-in Arabic name, so they
 * work without filling the field; a filled field always wins.
 */

if (!defined('ABSPATH')) {
    exit;
}

const TOPTEN_TERM_AR_META = 'topten_name_ar';

/** Built-in Arabic names, matched by English name or slug (case-insensitive). */
function topten_term_ar_defaults() {
    return [
        'hotels'            => 'فنادق',
        'restaurants'       => 'مطاعم',
        'cafes'             => 'مقاهٍ',
        'coffee shops'      => 'مقاهٍ',
        'spas & wellness'   => 'منتجعات صحية وعافية',
        'spas'              => 'منتجعات صحية',
        'beauty & wellness' => 'الجمال والعافية',
        'beauty salons'     => 'صالونات تجميل',
        'salons'            => 'صالونات',
        'clinics'           => 'عيادات',
        'health'            => 'الصحة',
        'hospitals'         => 'مستشفيات',
        'dental'            => 'طب الأسنان',
        'dentists'          => 'أطباء الأسنان',
        'pharmacies'        => 'صيدليات',
        'gyms & fitness'    => 'صالات رياضية ولياقة',
        'gyms'              => 'صالات رياضية',
        'fitness'           => 'لياقة بدنية',
        'things to do'      => 'أنشطة ومعالم',
        'attractions'       => 'معالم سياحية',
        'shopping'          => 'تسوق',
        'education'         => 'تعليم',
        'automotive'        => 'سيارات',
        'real estate'       => 'عقارات',
        'services'          => 'خدمات',
        'nightlife'         => 'الحياة الليلية',
        'travel'            => 'سفر',
    ];
}

function topten_term_ar_name($term) {
    $saved = trim((string) get_term_meta($term->term_id, TOPTEN_TERM_AR_META, true));
    if ($saved !== '') {
        return $saved;
    }
    $defaults = topten_term_ar_defaults();
    foreach ([strtolower(html_entity_decode($term->name)), str_replace('-', ' ', strtolower($term->slug))] as $key) {
        if (isset($defaults[$key])) {
            return $defaults[$key];
        }
    }
    return '';
}

function topten_is_arabic() {
    return strpos(determine_locale(), 'ar') === 0;
}

/* ---------- Front end: show the Arabic name ---------- */

// get_term() runs for every way categories are loaded (get_terms, get_term_by, post terms),
// and returns a fresh copy each time, so nothing is changed in the database or cache.
add_filter('get_hp_listing_category', function ($term) {
    if (is_admin() || !($term instanceof WP_Term) || !topten_is_arabic()) {
        return $term;
    }
    $name = topten_term_ar_name($term);
    if ($name !== '') {
        $term->name = $name;
    }
    return $term;
});

/* ---------- Admin: "Arabic name" field on the category screens ---------- */

add_action('hp_listing_category_add_form_fields', function () {
    wp_nonce_field('topten_term_ar', 'topten_term_ar_nonce');
    ?>
    <div class="form-field">
        <label for="topten-name-ar"><?php esc_html_e('Arabic name', 'topten'); ?></label>
        <input type="text" id="topten-name-ar" name="topten_name_ar" dir="rtl" value="">
        <p><?php esc_html_e('Shown instead of the name when the site is in Arabic. Leave empty to use the built-in Arabic name, if there is one.', 'topten'); ?></p>
    </div>
    <?php
});

add_action('hp_listing_category_edit_form_fields', function ($term) {
    $saved   = (string) get_term_meta($term->term_id, TOPTEN_TERM_AR_META, true);
    $builtin = $saved === '' ? topten_term_ar_name($term) : '';
    ?>
    <tr class="form-field">
        <th scope="row"><label for="topten-name-ar"><?php esc_html_e('Arabic name', 'topten'); ?></label></th>
        <td>
            <?php wp_nonce_field('topten_term_ar', 'topten_term_ar_nonce'); ?>
            <input type="text" id="topten-name-ar" name="topten_name_ar" dir="rtl" value="<?php echo esc_attr($saved); ?>" placeholder="<?php echo esc_attr($builtin); ?>">
            <p class="description"><?php esc_html_e('Shown instead of the name when the site is in Arabic. Leave empty to use the built-in Arabic name, if there is one.', 'topten'); ?></p>
        </td>
    </tr>
    <?php
});

function topten_term_ar_save($term_id) {
    if (!isset($_POST['topten_term_ar_nonce'], $_POST['topten_name_ar'])
        || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['topten_term_ar_nonce'])), 'topten_term_ar')
        || !current_user_can('manage_categories')) {
        return;
    }
    $name = sanitize_text_field(wp_unslash($_POST['topten_name_ar']));
    if ($name === '') {
        delete_term_meta($term_id, TOPTEN_TERM_AR_META);
    } else {
        update_term_meta($term_id, TOPTEN_TERM_AR_META, $name);
    }
}
add_action('created_hp_listing_category', 'topten_term_ar_save');
add_action('edited_hp_listing_category', 'topten_term_ar_save');

// "Arabic name" column in the categories list.
add_filter('manage_edit-hp_listing_category_columns', function ($columns) {
    $columns['topten_name_ar'] = __('Arabic name', 'topten');
    return $columns;
});
add_filter('manage_hp_listing_category_custom_column', function ($content, $column, $term_id) {
    if ($column !== 'topten_name_ar') {
        return $content;
    }
    $term = get_term($term_id, 'hp_listing_category');
    return ($term && !is_wp_error($term)) ? esc_html(topten_term_ar_name($term)) : $content;
}, 10, 3);
