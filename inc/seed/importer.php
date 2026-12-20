<?php
/**
 * Tools > TopTen Import: adds the starter UAE listings from uae-listings.php.
 *
 * - Runs in small batches (the page reloads itself) so hosts with short time limits cope.
 * - Creates missing categories, skips listings it already added, never touches other listings.
 * - Downloads a category photo (Unsplash, free licence) into the Media Library for each listing;
 *   if a download fails, uses a plain generated cover instead and says so in the log.
 * - Places each listing on the map by looking up its name and area with OpenStreetMap.
 * - "Remove imported listings" deletes only what this tool added, with their photos.
 */

if (!defined('ABSPATH')) {
    exit;
}

const TOPTEN_SEED_META  = '_topten_seed';
const TOPTEN_SEED_BATCH = 4;

function topten_seed_items() {
    $data  = require __DIR__ . '/uae-listings.php';
    $ar    = require __DIR__ . '/uae-listings-ar.php';
    $items = [];
    foreach ($data as $category => $group) {
        foreach ($group['items'] as $i => $item) {
            $items[] = [
                'key'         => sanitize_title($category . '-' . $item[0]),
                'category'    => $category,
                'name'        => $item[0],
                'location'    => $item[1] . ', United Arab Emirates',
                'geo'         => $item[2] . ', United Arab Emirates',
                'area'        => $item[1] . ', United Arab Emirates',
                'description' => $item[3],
                'photo'       => $group['photos'][$i % count($group['photos'])],
                'ar'          => isset($ar[$item[0]]) ? $ar[$item[0]] : null,  // [title, location, description]
            ];
        }
    }
    return $items;
}

function topten_seed_existing($key) {
    $ids = get_posts([
        'post_type'      => 'hp_listing',
        'post_status'    => 'any',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_key'       => TOPTEN_SEED_META,
        'meta_value'     => $key,
        'no_found_rows'  => true,
    ]);
    return $ids ? (int) $ids[0] : 0;
}

function topten_seed_category($name) {
    $term = get_term_by('name', $name, 'hp_listing_category');
    if ($term) {
        return (int) $term->term_id;
    }
    $made = wp_insert_term($name, 'hp_listing_category');
    return is_wp_error($made) ? 0 : (int) $made['term_id'];
}

/** Downloads the Unsplash photo into the Media Library, attached to the listing. */
function topten_seed_photo($listing_id, $item) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $url = 'https://images.unsplash.com/' . $item['photo'] . '?auto=format&fm=jpg&fit=crop&w=1200&h=800&q=80';
    $tmp = download_url($url, 30);
    if (!is_wp_error($tmp)) {
        $type = function_exists('mime_content_type') ? mime_content_type($tmp) : 'image/jpeg';
        if (strpos((string) $type, 'image/') === 0) {
            $id = media_handle_sideload(['name' => $item['key'] . '.jpg', 'tmp_name' => $tmp], $listing_id, $item['name']);
            if (!is_wp_error($id)) {
                update_post_meta($id, TOPTEN_SEED_META, $item['key']);
                update_post_meta($id, '_wp_attachment_image_alt', $item['name']);
                return [(int) $id, 'photo'];
            }
        }
        @unlink($tmp);
    }

    // Fallback: a plain generated cover.
    $id = topten_seed_cover($listing_id, $item);
    return [$id, $id ? 'generated cover (photo download failed)' : 'no image (photo download failed)'];
}

function topten_seed_cover($listing_id, $item) {
    if (!function_exists('imagecreatetruecolor')) {
        return 0;
    }
    $w   = 1200;
    $h   = 800;
    $img = imagecreatetruecolor($w, $h);
    $hue = hexdec(substr(md5($item['category']), 0, 2)) / 255;
    for ($y = 0; $y < $h; $y++) {
        $t = $y / $h;
        $c = imagecolorallocate($img, (int) (26 + 26 * $t), (int) (120 + 80 * $t * $hue), (int) (110 + 60 * (1 - $t)));
        imageline($img, 0, $y, $w, $y, $c);
    }
    $ring = imagecolorallocatealpha($img, 255, 255, 255, 100);
    imagefilledellipse($img, (int) ($w * 0.8), (int) ($h * 0.25), 520, 520, $ring);
    imagefilledellipse($img, (int) ($w * 0.15), (int) ($h * 0.85), 380, 380, $ring);

    $tmp = wp_tempnam($item['key'] . '.jpg');
    imagejpeg($img, $tmp, 85);
    imagedestroy($img);

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $id = media_handle_sideload(['name' => $item['key'] . '.jpg', 'tmp_name' => $tmp], $listing_id, $item['name']);
    if (is_wp_error($id)) {
        @unlink($tmp);
        return 0;
    }
    update_post_meta($id, TOPTEN_SEED_META, $item['key']);
    return (int) $id;
}

function topten_seed_one($item) {
    if (topten_seed_existing($item['key'])) {
        return sprintf('%s: already imported, skipped', $item['name']);
    }
    $category_id = topten_seed_category($item['category']);

    $id = wp_insert_post([
        'post_type'    => 'hp_listing',
        'post_status'  => 'publish',
        'post_title'   => $item['name'],
        'post_content' => $item['description'],
        'post_author'  => get_current_user_id(),
    ], true);
    if (is_wp_error($id)) {
        return sprintf('%s: could not be created (%s)', $item['name'], $id->get_error_message());
    }

    update_post_meta($id, TOPTEN_SEED_META, $item['key']);
    update_post_meta($id, 'hp_location', $item['location']);
    topten_seed_set_arabic($id, $item);
    if ($category_id) {
        wp_set_object_terms($id, [$category_id], 'hp_listing_category');
    }

    // Map position: the business itself, else its area.
    $where = 'no map position';
    $point = function_exists('ttd_geocode') ? ttd_geocode($item['geo']) : null;
    if ($point) {
        $where = 'placed on map';
    } elseif (function_exists('ttd_geocode') && ($point = ttd_geocode($item['area']))) {
        $where = 'placed at its area';
    }
    if ($point) {
        update_post_meta($id, 'hp_latitude', round($point[0], 6));
        update_post_meta($id, 'hp_longitude', round($point[1], 6));
    }

    list($image_id, $image) = topten_seed_photo($id, $item);
    if ($image_id) {
        set_post_thumbnail($id, $image_id);
    }

    return sprintf('%s: added to %s, %s, %s', $item['name'], $item['category'], $image, $where);
}

/** Fills the listing's Arabic title, location and description, keeping any already entered. */
function topten_seed_set_arabic($listing_id, $item) {
    if (empty($item['ar'])) {
        return false;
    }
    $changed = false;
    foreach (['hp_title_ar' => 0, 'hp_location_ar' => 1, 'hp_description_ar' => 2] as $key => $i) {
        if (trim((string) get_post_meta($listing_id, $key, true)) === '') {
            update_post_meta($listing_id, $key, $item['ar'][$i]);
            $changed = true;
        }
    }
    return $changed;
}

/** Adds the Arabic text to listings this tool imported earlier. Returns how many were updated. */
function topten_seed_add_arabic() {
    $count = 0;
    foreach (topten_seed_items() as $item) {
        $id = topten_seed_existing($item['key']);
        if ($id && topten_seed_set_arabic($id, $item)) {
            $count++;
        }
    }
    if (function_exists('topten_flush_cache')) {
        topten_flush_cache();
    }
    return $count;
}

function topten_seed_remove() {
    $ids = get_posts([
        'post_type'      => ['hp_listing', 'attachment'],
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_key'       => TOPTEN_SEED_META,
        'no_found_rows'  => true,
    ]);
    $count = 0;
    foreach ($ids as $id) {
        $listing = get_post_type($id) === 'hp_listing';
        if ($listing ? wp_delete_post($id, true) : wp_delete_attachment($id, true)) {
            $count += (int) $listing;
        }
    }
    if (function_exists('topten_flush_cache')) {
        topten_flush_cache();
    }
    return $count;
}

/* ---------- Admin screen ---------- */

add_action('admin_menu', function () {
    add_management_page(__('TopTen Import', 'topten'), __('TopTen Import', 'topten'), 'manage_options', 'topten-import', 'topten_seed_page');
});

function topten_seed_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $items  = topten_seed_items();
    $total  = count($items);
    $action = isset($_GET['topten_seed']) ? sanitize_key($_GET['topten_seed']) : '';
    $step   = isset($_GET['step']) ? max(0, (int) $_GET['step']) : 0;
    $page   = admin_url('tools.php?page=topten-import');
    $log    = get_option('topten_seed_log', []);

    echo '<div class="wrap"><h1>' . esc_html__('TopTen Import', 'topten') . '</h1>';

    if ($action === 'run' && check_admin_referer('topten_seed_run')) {
        if ($step === 0) {
            $log = [];
        }
        @set_time_limit(300);
        foreach (array_slice($items, $step, TOPTEN_SEED_BATCH) as $item) {
            $log[] = topten_seed_one($item);
        }
        update_option('topten_seed_log', $log, false);
        $next = $step + TOPTEN_SEED_BATCH;

        if ($next < $total) {
            // Plain URL for the redirect script: wp_nonce_url() returns it HTML-escaped (&amp;).
            $url = add_query_arg(['topten_seed' => 'run', 'step' => $next, '_wpnonce' => wp_create_nonce('topten_seed_run')], $page);
            echo '<p><strong>' . esc_html(sprintf(__('Importing… %1$d of %2$d done. Keep this page open.', 'topten'), $next, $total)) . '</strong></p>';
            echo '<progress max="' . (int) $total . '" value="' . (int) $next . '" style="width:100%;max-width:520px"></progress>';
            echo '<script>setTimeout(function(){location.href=' . wp_json_encode($url) . ';},400);</script>';
            echo '<noscript><p><a class="button button-primary" href="' . esc_url($url) . '">' . esc_html__('Continue', 'topten') . '</a></p></noscript>';
        } else {
            if (function_exists('topten_flush_cache')) {
                topten_flush_cache();
            }
            echo '<div class="notice notice-success"><p>' . esc_html__('Import finished.', 'topten') . '</p></div>';
        }
    } elseif ($action === 'arabic' && check_admin_referer('topten_seed_arabic')) {
        $updated = topten_seed_add_arabic();
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(_n('Added Arabic text to %d imported listing.', 'Added Arabic text to %d imported listings.', $updated, 'topten'), $updated)) . '</p></div>';
    } elseif ($action === 'remove' && check_admin_referer('topten_seed_remove')) {
        $removed = topten_seed_remove();
        delete_option('topten_seed_log');
        $log = [];
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(_n('Removed %d imported listing.', 'Removed %d imported listings.', $removed, 'topten'), $removed)) . '</p></div>';
    }

    $imported = count(get_posts([
        'post_type'      => 'hp_listing',
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_key'       => TOPTEN_SEED_META,
        'no_found_rows'  => true,
    ]));

    echo '<p>' . esc_html(sprintf(
        __('Adds %1$d well-known UAE businesses (10 per category) with a category photo and a map position. Listings start with no reviews. Imported so far: %2$d.', 'topten'),
        $total,
        $imported
    )) . '</p>';
    echo '<p>' . esc_html__('It takes a few minutes: each listing downloads a photo and looks up its map position (one lookup per second).', 'topten') . '</p>';

    echo '<p>';
    echo '<a class="button button-primary" href="' . esc_url(wp_nonce_url(add_query_arg(['topten_seed' => 'run', 'step' => 0], $page), 'topten_seed_run')) . '">'
        . esc_html($imported ? __('Import missing listings', 'topten') : __('Import listings', 'topten')) . '</a> ';
    if ($imported) {
        echo '<a class="button" href="' . esc_url(wp_nonce_url(add_query_arg(['topten_seed' => 'arabic'], $page), 'topten_seed_arabic')) . '">'
            . esc_html__('Add Arabic to imported listings', 'topten') . '</a> ';
        echo '<a class="button" href="' . esc_url(wp_nonce_url(add_query_arg(['topten_seed' => 'remove'], $page), 'topten_seed_remove')) . '" onclick="return confirm(' . esc_attr(wp_json_encode(__('Delete all imported listings and their photos?', 'topten'))) . ')">'
            . esc_html__('Remove imported listings', 'topten') . '</a>';
    }
    echo '</p>';

    if ($log) {
        echo '<h2>' . esc_html__('Log', 'topten') . '</h2><ol>';
        foreach ($log as $line) {
            echo '<li>' . esc_html($line) . '</li>';
        }
        echo '</ol>';
    }
    echo '<p style="color:#646970">' . esc_html__('Photos: Unsplash (free to use under the Unsplash License). Map positions: © OpenStreetMap contributors.', 'topten') . '</p>';
    echo '</div>';
}
