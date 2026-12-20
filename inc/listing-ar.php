<?php
/**
 * Arabic text for listings.
 *
 * Adds three HivePress listing fields: Title in Arabic, Description in Arabic and Location in
 * Arabic (meta hp_title_ar, hp_description_ar, hp_location_ar). They show in wp-admin and in the
 * front-end submit/edit form, so owners can fill them in. When the site is shown in Arabic, the
 * filled ones replace the English title, description and location on every public page: the
 * directory cards, the Top 10 lists, HivePress listing pages and blocks.
 *
 * The English values are never changed: nothing is swapped in wp-admin, AJAX, REST requests or on
 * HivePress submit/edit/renew pages, so saving a listing while browsing in Arabic is safe.
 */

if (!defined('ABSPATH')) {
    exit;
}

const TOPTEN_LISTING_AR = [
    'title'       => 'hp_title_ar',
    'description' => 'hp_description_ar',
    'location'    => 'hp_location_ar',
];

/* ---------- Fields ---------- */

add_filter('hivepress/v1/models/listing/attributes', function ($attributes) {
    $fields = [
        'title_ar'       => [__('Title in Arabic', 'topten'), 'text', 256, 11],
        'description_ar' => [__('Description in Arabic', 'topten'), 'textarea', 10240, 61],
        'location_ar'    => [__('Location in Arabic', 'topten'), 'text', 256, 36],
    ];
    foreach ($fields as $name => list($label, $type, $max, $order)) {
        $attributes[$name] = [
            'editable'   => true,
            'edit_field' => [
                'label'      => $label,
                'type'       => $type,
                'max_length' => $max,
                'required'   => false,
                'attributes' => ['dir' => 'rtl'],
                '_order'     => $order,
            ],
        ];
    }
    return $attributes;
}, 20);

/* ---------- When to show Arabic ---------- */

function topten_listing_ar_active() {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return false;
    }
    if (strpos(determine_locale(), 'ar') !== 0) {
        return false;
    }
    // Forms that edit a listing must see the English values.
    $route = function_exists('hivepress') && isset(hivepress()->router) ? (string) hivepress()->router->get_current_route_name() : '';
    return !preg_match('/edit|submit|renew/', $route);
}

/** Reads post meta without the Arabic swap below. */
function topten_raw_meta($id, $key = '', $single = true) {
    $GLOBALS['topten_raw_meta'] = true;
    $value = get_post_meta($id, $key, $single);
    unset($GLOBALS['topten_raw_meta']);
    return $value;
}

/** The listing's Arabic title/description/location, or '' when not filled in. */
function topten_listing_ar($id, $what) {
    return isset(TOPTEN_LISTING_AR[$what]) ? trim((string) topten_raw_meta($id, TOPTEN_LISTING_AR[$what])) : '';
}

/** Text to show for a listing: Arabic when active and filled in, else $english. */
function topten_listing_text($id, $what, $english) {
    if (topten_listing_ar_active()) {
        $ar = topten_listing_ar($id, $what);
        if ($ar !== '') {
            return $ar;
        }
    }
    return $english;
}

/* ---------- Swap on public pages ---------- */

// Post objects loaded by queries: HivePress listing pages and blocks build listings from these.
add_filter('the_posts', function ($posts) {
    if (!$posts || !topten_listing_ar_active()) {
        return $posts;
    }
    foreach ($posts as $post) {
        if ($post instanceof WP_Post && $post->post_type === 'hp_listing') {
            $title = topten_listing_ar($post->ID, 'title');
            $desc  = topten_listing_ar($post->ID, 'description');
            if ($title !== '') {
                $post->post_title = $title;
            }
            if ($desc !== '') {
                $post->post_content = $desc;
            }
        }
    }
    return $posts;
});

// get_the_title() wherever it's used (cards, Top 10, page titles).
add_filter('the_title', function ($title, $id = 0) {
    if ($id && get_post_type($id) === 'hp_listing') {
        return topten_listing_text($id, 'title', $title);
    }
    return $title;
}, 10, 2);

// Location: HivePress reads hp_location from post meta.
add_filter('get_post_metadata', function ($value, $id, $key, $single) {
    if (!empty($GLOBALS['topten_raw_meta']) || ($key !== 'hp_location' && $key !== '')
        || get_post_type($id) !== 'hp_listing' || !topten_listing_ar_active()) {
        return $value;
    }
    $ar = topten_listing_ar($id, 'location');
    if ($ar === '') {
        return $value;
    }
    if ($key === 'hp_location') {
        return $single ? $ar : [$ar];
    }
    $all = (array) topten_raw_meta($id, '', false);  // all meta, as get_post_meta($id) returns it
    $all['hp_location'] = [$ar];
    return $all;
}, 10, 4);
