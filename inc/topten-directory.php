<?php
/**
 * TopTen directory / home page (Tripadvisor-style):
 * hero with category tabs and search, category carousel, filters sidebar,
 * ranked horizontal results with bubble ratings, a map, and a "why trust us" section.
 * The hero, carousel and trust sections show in full only before the visitor searches or filters.
 * The site header, menu and footer come from the WordPress theme.
 * Map pins use the listing's coordinates, or its address geocoded once with OpenStreetMap.
 * "Near me" asks for the visitor's position and lists businesses within 5 or 10 km, nearest first.
 *
 * Usage:
 *   [topten_directory]
 *   [topten_directory category="spas" city="Dubai" per_page="10" center="25.2,55.27"]
 *
 * Attributes:
 *   category     Category slug selected by default (visitors can change it).
 *   city         Place name used in the heading when the visitor hasn't typed a location.
 *   per_page     Results per page (default 10).
 *   min_reviews  Weight "m" in the ranking formula (default 5).
 *   hero         "yes" (default) shows the hero with category tabs and search. "no" hides it.
 *   map          "yes" (default) shows the map. "no" hides it.
 *   center       "lat,lng" for the map when no listing has coordinates.
 *   price_field  HivePress attribute holding the price (default "price").
 *   currency     Symbol before the price (default "$").
 *   fullwidth    "yes" (default) stretches the page edge to edge, even inside a boxed
 *                container. "no" keeps it inside the container.
 *
 * Requires inc/top-ten.php (uses topten_collect_ratings()).
 */

if (!defined('ABSPATH')) {
    exit;
}

const TTD_PARAMS = ['tt_q', 'tt_loc', 'tt_cat', 'tt_rating', 'tt_sort', 'tt_featured', 'tt_reviewed', 'tt_lat', 'tt_lng', 'tt_km'];
const TTD_RADII  = [5, 10];  // "Near me" distances in km

function ttd_param($key, $default = '') {
    return isset($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : $default;
}

/** Builds a link to this page keeping current filters, overridden by $params. Page resets unless given. */
function ttd_url($base, $params = []) {
    $query = [];
    foreach (TTD_PARAMS as $key) {
        $value = ttd_param($key);
        if ($value !== '') {
            $query[$key] = $value;
        }
    }
    $query = array_filter(array_merge($query, $params), function ($v) {
        return $v !== '' && $v !== null;
    });
    return add_query_arg(urlencode_deep($query), $base);
}

/* ---------- Search & ranking ---------- */

function ttd_search($f, $min_reviews) {
    $args = [
        'post_type'      => 'hp_listing',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ];

    if ($f['q'] !== '') {
        $args['s'] = $f['q'];
    }

    if ($f['cat'] !== '') {
        $args['tax_query'] = [[
            'taxonomy'         => 'hp_listing_category',
            'field'            => 'slug',
            'terms'            => [$f['cat']],
            'include_children' => true,
        ]];
    }

    $meta_query = [];
    if ($f['loc'] !== '' && !$f['near']) {
        $meta_query[] = [
            'relation' => 'OR',
            ['key' => 'hp_location', 'value' => $f['loc'], 'compare' => 'LIKE'],
            ['key' => 'hp_location_ar', 'value' => $f['loc'], 'compare' => 'LIKE'],
        ];
    }
    if ($f['featured']) {
        $meta_query[] = ['key' => 'hp_featured', 'value' => ['', '0'], 'compare' => 'NOT IN'];
    }
    if ($meta_query) {
        $args['meta_query'] = $meta_query;
    }

    $ids = get_posts($args);

    // Keywords typed in Arabic: also match the listings' Arabic title and description.
    if ($f['q'] !== '') {
        $ar_args = $args;
        unset($ar_args['s']);
        $ar_args['meta_query']   = isset($args['meta_query']) ? $args['meta_query'] : [];
        $ar_args['meta_query'][] = [
            'relation' => 'OR',
            ['key' => 'hp_title_ar', 'value' => $f['q'], 'compare' => 'LIKE'],
            ['key' => 'hp_description_ar', 'value' => $f['q'], 'compare' => 'LIKE'],
        ];
        $ids = array_values(array_unique(array_merge($ids, get_posts($ar_args))));
    }

    if (!$ids) {
        return [];
    }

    $ratings       = topten_collect_ratings($ids);
    $rows          = [];
    $rating_sum    = 0;
    $reviews_total = 0;

    foreach ($ids as $id) {
        $r = isset($ratings[$id]) ? $ratings[$id] : ['rating' => 0, 'count' => 0];
        $rows[] = [
            'id'       => $id,
            'rating'   => (float) $r['rating'],
            'count'    => (int) $r['count'],
            'featured' => (bool) get_post_meta($id, 'hp_featured', true),
            'date'     => (int) get_post_time('U', true, $id),
        ];
        if ($r['count'] > 0) {
            $rating_sum    += $r['rating'] * $r['count'];
            $reviews_total += $r['count'];
        }
    }

    $avg = $reviews_total ? $rating_sum / $reviews_total : 0;
    $m   = max(0, $min_reviews);

    foreach ($rows as &$row) {
        $v            = $row['count'];
        $row['score'] = $v > 0 ? ($v / ($v + $m)) * $row['rating'] + ($m / ($v + $m)) * $avg : -1;
    }
    unset($row);

    // Near me: keep listings within the radius, using saved coordinates only (no lookups here).
    if ($f['near']) {
        list($lat, $lng, $km) = $f['near'];
        foreach ($rows as $i => &$row) {
            $point = ttd_coords($row['id'], false);
            $row['distance'] = $point ? ttd_distance_km($lat, $lng, $point[0], $point[1]) : null;
            if ($row['distance'] === null || $row['distance'] > $km) {
                unset($rows[$i]);
            }
        }
        unset($row);
    }

    $min_rating = (float) $f['rating'];
    $rows = array_values(array_filter($rows, function ($row) use ($f, $min_rating) {
        if (($f['reviewed'] || $min_rating > 0) && $row['count'] < 1) {
            return false;
        }
        return $row['rating'] >= $min_rating;
    }));

    $sorters = [
        'recommended' => function ($r) { return [$r['score'], (int) $r['featured'], $r['count'], $r['date']]; },
        'rating'      => function ($r) { return [$r['rating'], $r['count'], $r['date']]; },
        'reviews'     => function ($r) { return [$r['count'], $r['rating'], $r['date']]; },
        'newest'      => function ($r) { return [$r['date']]; },
        'distance'    => function ($r) { return [isset($r['distance']) ? -$r['distance'] : 0, $r['score']]; },
    ];
    $key = isset($sorters[$f['sort']]) ? $sorters[$f['sort']] : $sorters['recommended'];

    usort($rows, function ($a, $b) use ($key) {
        return $key($b) <=> $key($a);
    });

    return $rows;
}

/* ---------- Helpers ---------- */

/** Straight-line distance in km between two points (haversine). */
function ttd_distance_km($lat1, $lng1, $lat2, $lng2) {
    $d_lat = deg2rad($lat2 - $lat1);
    $d_lng = deg2rad($lng2 - $lng1);
    $a     = sin($d_lat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($d_lng / 2) ** 2;
    return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/** Visitor position from the "Near me" button: [lat, lng, km] or null. */
function ttd_near_param() {
    $lat = ttd_param('tt_lat');
    $lng = ttd_param('tt_lng');
    if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
        return null;
    }
    $km = (int) ttd_param('tt_km', (string) TTD_RADII[0]);
    return [(float) $lat, (float) $lng, in_array($km, TTD_RADII, true) ? $km : TTD_RADII[0]];
}

function ttd_format_km($km) {
    return $km < 1
        ? sprintf(__('%d m away', 'topten'), max(10, round($km * 1000 / 10) * 10))
        : sprintf(__('%s km away', 'topten'), number_format_i18n($km, $km < 10 ? 1 : 0));
}

function ttd_icon($name) {
    $icons = [
        'search'   => '<path d="m21 21-4.3-4.3"/><circle cx="11" cy="11" r="7"/>',
        'pin'      => '<path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
        'place'    => '<path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'home'     => '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'bed'      => '<path d="M3 18V6M3 14h18v4M21 14v-2a3 3 0 0 0-3-3h-7v5"/><circle cx="7" cy="11" r="2"/>',
        'food'     => '<path d="M7 3v8M4 3v5a3 3 0 0 0 6 0V3M7 11v10M17 21V3c-2.2 0-4 2.2-4 6v5h4"/>',
        'coffee'   => '<path d="M4 9h13v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V9zM17 11h1.5a2.5 2.5 0 0 1 0 5H17M8 3v3M12 3v3"/>',
        'spa'      => '<path d="M12 21c-4.4 0-8-3.1-8-7 2.5 0 5 1 8 4 3-3 5.5-4 8-4 0 3.9-3.6 7-8 7z"/><path d="M12 18c-2-2.5-2.5-5.5 0-10 2.5 4.5 2 7.5 0 10z"/>',
        'health'   => '<rect x="3" y="3" width="18" height="18" rx="4"/><path d="M12 8v8M8 12h8"/>',
        'scissors' => '<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M20 4 8.1 15.9M14.5 14.5 20 20M8.1 8.1 12 12"/>',
        'fitness'  => '<path d="M6 7v10M18 7v10M3 10v4M21 10v4M6 12h12"/>',
        'shop'     => '<path d="M5 8h14l-1 13H6L5 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'car'      => '<path d="M5 17h14v-5l-2-5H7l-2 5v5zM5 12h14"/><circle cx="8" cy="17" r="2"/><circle cx="16" cy="17" r="2"/>',
        'ticket'   => '<path d="M3 8a2 2 0 0 0 0 4v0a2 2 0 0 1 0 4v2h18v-2a2 2 0 0 1 0-4 2 2 0 0 1 0-4V6H3v2z"/><path d="M14 6v12"/>',
        'school'   => '<path d="m2 9 10-5 10 5-10 5L2 9z"/><path d="M6 11v5c3 2 9 2 12 0v-5"/>',
        'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'award'    => '<circle cx="12" cy="9" r="6"/><path d="m8.5 14-1.5 7 5-3 5 3-1.5-7"/>',
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'scale'    => '<path d="M12 3v18M5 7h14M5 7l-3 7a3 3 0 0 0 6 0L5 7zM19 7l-3 7a3 3 0 0 0 6 0l-3-7zM8 21h8"/>',
        'refresh'  => '<path d="M21 12a9 9 0 1 1-2.6-6.4L21 8"/><path d="M21 3v5h-5"/>',
        'prev'     => '<path d="m15 18-6-6 6-6"/>',
        'locate'   => '<circle cx="12" cy="12" r="4"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
        'next'     => '<path d="m9 18 6-6-6-6"/>',
    ];
    return '<svg class="ttd-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . (isset($icons[$name]) ? $icons[$name] : '') . '</svg>';
}

/** Picks an icon for a category from words in its slug. */
function ttd_term_icon($term) {
    $map = [
        'bed'      => ['hotel', 'stay', 'resort', 'hostel', 'apartment', 'villa', 'lodg', 'accommodation'],
        'food'     => ['restaurant', 'food', 'dining', 'eat', 'kitchen', 'grill', 'burger', 'pizza'],
        'coffee'   => ['cafe', 'coffee', 'bakery', 'dessert', 'tea'],
        'spa'      => ['spa', 'wellness', 'massage', 'yoga'],
        'scissors' => ['salon', 'barber', 'beauty', 'hair', 'nail'],
        'health'   => ['clinic', 'doctor', 'dental', 'dentist', 'medical', 'health', 'hospital', 'pharmac'],
        'fitness'  => ['gym', 'fitness', 'sport', 'training'],
        'shop'     => ['shop', 'store', 'retail', 'mall', 'market', 'boutique'],
        'car'      => ['car', 'auto', 'garage', 'rental', 'transport'],
        'ticket'   => ['things', 'activit', 'event', 'tour', 'attraction', 'entertain', 'fun'],
        'school'   => ['school', 'education', 'course', 'academy', 'training', 'tutor'],
    ];
    $slug = strtolower($term->slug . ' ' . $term->name);
    foreach ($map as $icon => $words) {
        foreach ($words as $word) {
            if (strpos($slug, $word) !== false) {
                return ttd_icon($icon);
            }
        }
    }
    return ttd_icon('grid');
}

/** Category image: the HivePress category image, or the photo of a listing in it. */
function ttd_term_image($term) {
    $image_id = (int) get_term_meta($term->term_id, 'hp_image', true);
    if (!$image_id) {
        $ids = get_posts([
            'post_type'      => 'hp_listing',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => '_thumbnail_id',
            'tax_query'      => [[
                'taxonomy' => 'hp_listing_category',
                'field'    => 'term_id',
                'terms'    => [$term->term_id],
            ]],
        ]);
        $image_id = $ids ? (int) get_post_thumbnail_id($ids[0]) : 0;
    }
    return $image_id ? wp_get_attachment_image($image_id, 'medium_large', false, ['loading' => 'lazy', 'alt' => '']) : '';
}

function ttd_listing($id, $price_key) {
    $vendor_id = (int) wp_get_post_parent_id($id);
    $terms     = wp_get_post_terms($id, 'hp_listing_category');
    $content   = wp_strip_all_tags(strip_shortcodes(topten_listing_text($id, 'description', get_post_field('post_content', $id))));

    return [
        'url'      => get_permalink($id),
        'title'    => get_the_title($id),
        'image'    => has_post_thumbnail($id) ? get_the_post_thumbnail($id, 'medium_large', ['loading' => 'lazy', 'alt' => '']) : '',
        'location' => (string) get_post_meta($id, 'hp_location', true),
        'price'    => get_post_meta($id, $price_key, true),
        'desc'     => wp_trim_words($content, 30, '…'),
        'terms'    => is_wp_error($terms) ? [] : $terms,
        'vendor'   => ($vendor_id && get_post_type($vendor_id) === 'hp_vendor') ? get_the_title($vendor_id) : '',
    ];
}

/* ---------- Locations ---------- */

/**
 * Places visitors can pick from: the parts of every listing address ("Dubai Marina", "Dubai"),
 * plus HivePress regions when the Geolocation extension creates them. Most used first.
 */
function ttd_locations($limit = 60) {
    // Arabic pages suggest places from the listings' Arabic locations, when there are any.
    $meta_key  = function_exists('topten_listing_ar_active') && topten_listing_ar_active() ? 'hp_location_ar' : 'hp_location';
    $cache_key = 'ttd_locations_' . $meta_key . '_' . topten_cache_version();
    $cached    = get_transient($cache_key);
    if ($cached !== false) {
        return array_slice($cached, 0, $limit);
    }

    global $wpdb;
    $query = "SELECT pm.meta_value FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = %s AND pm.meta_value <> ''
           AND p.post_type = 'hp_listing' AND p.post_status = 'publish'";
    $addresses = $wpdb->get_col($wpdb->prepare($query, $meta_key));
    if (!$addresses && $meta_key !== 'hp_location') {
        $addresses = $wpdb->get_col($wpdb->prepare($query, 'hp_location'));
    }

    $counts = [];
    foreach ((array) $addresses as $address) {
        foreach (array_unique(array_map('trim', preg_split('/[,،]/u', $address))) as $part) {
            // Skip street numbers, postcodes and other fragments that aren't place names.
            if (mb_strlen($part) < 2 || preg_match('/\d/', $part)) {
                continue;
            }
            $counts[$part] = (isset($counts[$part]) ? $counts[$part] : 0) + 1;
        }
    }

    if (taxonomy_exists('hp_listing_region')) {
        $regions = get_terms(['taxonomy' => 'hp_listing_region', 'hide_empty' => true]);
        foreach (is_wp_error($regions) ? [] : $regions as $region) {
            $counts[$region->name] = max(isset($counts[$region->name]) ? $counts[$region->name] : 0, (int) $region->count);
        }
    }

    arsort($counts);
    $places = array_slice(array_keys($counts), 0, 200);
    set_transient($cache_key, $places, DAY_IN_SECONDS);

    return array_slice($places, 0, $limit);
}

/* ---------- Map coordinates ---------- */

/**
 * Looks up an address with OpenStreetMap Nominatim. Returns [lat, lng] or null.
 */
function ttd_geocode($address) {
    static $last = 0.0;
    $wait = $last + 1.0 - microtime(true);
    if ($wait > 0) {
        usleep((int) ($wait * 1000000));  // Nominatim allows one request a second
    }
    $last = microtime(true);

    $response = wp_remote_get(add_query_arg([
        'format' => 'json',
        'limit'  => 1,
        'q'      => rawurlencode($address),
    ], 'https://nominatim.openstreetmap.org/search'), [
        'timeout' => 5,
        'headers' => [
            'User-Agent'      => 'TopTen directory (' . home_url('/') . ')',
            'Accept-Language' => get_locale() ? str_replace('_', '-', get_locale()) : 'en',
        ],
    ]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($data[0]['lat']) || empty($data[0]['lon'])) {
        return null;
    }
    return [(float) $data[0]['lat'], (float) $data[0]['lon']];
}

/**
 * Map position for a listing: its HivePress coordinates, or its address geocoded once and saved.
 * $allow_lookup = false only reads what is saved; $looked_up tells whether an address lookup ran.
 * Failed lookups are retried after a day.
 */
function ttd_coords($id, $allow_lookup = true, &$looked_up = false) {
    $looked_up = false;
    // HivePress coordinates, then custom "lat"/"long" listing attributes.
    foreach ([['hp_latitude', 'hp_longitude'], ['hp_lat', 'hp_long']] as $keys) {
        $lat = get_post_meta($id, $keys[0], true);
        $lng = get_post_meta($id, $keys[1], true);
        if (is_numeric($lat) && is_numeric($lng) && ((float) $lat || (float) $lng)) {
            return [(float) $lat, (float) $lng];
        }
    }

    $address = trim((string) topten_raw_meta($id, 'hp_location'));  // English address, even on Arabic pages
    if ($address === '') {
        return null;
    }

    $saved = get_post_meta($id, '_ttd_geo', true);
    if (is_array($saved) && isset($saved['key']) && $saved['key'] === md5($address)) {
        if (isset($saved['lat'], $saved['lng'])) {
            return [(float) $saved['lat'], (float) $saved['lng']];
        }
        if (isset($saved['time']) && $saved['time'] > time() - DAY_IN_SECONDS) {
            return null;
        }
    }

    if (!$allow_lookup) {
        return null;
    }

    $looked_up = true;
    $point     = ttd_geocode($address);
    update_post_meta($id, '_ttd_geo', $point
        ? ['key' => md5($address), 'lat' => $point[0], 'lng' => $point[1]]
        : ['key' => md5($address), 'time' => time()]);

    return $point;
}

// Geocode a listing as soon as it is saved, so the map is ready before anyone visits.
add_action('save_post_hp_listing', function ($id, $post) {
    if (wp_is_post_revision($id) || $post->post_status !== 'publish') {
        return;
    }
    ttd_coords($id);
}, 20, 2);

/* ---------- Assets ---------- */

function ttd_enqueue($with_map) {
    $arabic = strpos(determine_locale(), 'ar') === 0;  // Arabic letters come from Tajawal
    wp_enqueue_style('topten-font', 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800'
        . ($arabic ? '&family=Tajawal:wght@400;500;700;800' : '') . '&display=swap', [], null);
    if ($with_map) {
        wp_enqueue_style('leaflet', 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css', [], '1.9.4');
        wp_enqueue_script('leaflet', 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js', [], '1.9.4', true);
    }
    wp_register_script('topten-directory', false, $with_map ? ['leaflet'] : [], '2.0', true);
    wp_enqueue_script('topten-directory');
    wp_add_inline_script('topten-directory', <<<'JS'
(function () {
  document.querySelectorAll('.ttd-autosubmit').forEach(function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });

  // Near me: ask for the visitor's position, then search around it.
  var nearBtn = document.querySelector('[data-ttd-near]');
  if (nearBtn) {
    var form = nearBtn.form, msg = document.querySelector('[data-ttd-near-msg]');
    var say = function (text) { if (msg) { msg.textContent = text; msg.hidden = !text; } };
    // Keep the URL clean: don't send empty fields.
    var skipEmpty = function () {
      Array.prototype.forEach.call(form.elements, function (el) { if (el.name && el.value === '') { el.disabled = true; } });
    };
    var send = function () { skipEmpty(); form.submit(); };
    nearBtn.addEventListener('click', function () {
      if (nearBtn.classList.contains('is-on')) {        // turn off
        form.tt_lat.value = form.tt_lng.value = form.tt_km.value = '';
        send();
        return;
      }
      if (!navigator.geolocation) { say(nearBtn.getAttribute('data-unsupported')); return; }
      nearBtn.classList.add('is-busy');
      say('');
      navigator.geolocation.getCurrentPosition(function (pos) {
        form.tt_lat.value = pos.coords.latitude.toFixed(4);
        form.tt_lng.value = pos.coords.longitude.toFixed(4);
        form.tt_km.value = form.tt_km.value || nearBtn.getAttribute('data-km');
        form.tt_loc.value = '';
        send();
      }, function (err) {
        nearBtn.classList.remove('is-busy');
        say(nearBtn.getAttribute(err.code === 1 ? 'data-denied' : 'data-failed'));
      }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 300000 });
    });
    // Typing a place replaces "near me".
    form.tt_loc.addEventListener('input', function () {
      if (form.tt_loc.value) { form.tt_lat.value = form.tt_lng.value = form.tt_km.value = ''; nearBtn.classList.remove('is-on'); }
    });
    form.addEventListener('submit', skipEmpty);
    window.addEventListener('pageshow', function () {
      Array.prototype.forEach.call(form.elements, function (el) { el.disabled = false; });
      nearBtn.classList.remove('is-busy');
    });
  }

  var filters = document.querySelector('.ttd-filters');
  if (filters && window.matchMedia('(max-width: 800px)').matches) { filters.removeAttribute('open'); }

  // Category carousel arrows
  document.querySelectorAll('[data-ttd-rail]').forEach(function (wrap) {
    var rail = wrap.querySelector('.ttd-rail');
    var prev = wrap.querySelector('[data-dir="prev"]');
    var next = wrap.querySelector('[data-dir="next"]');
    if (!rail || !prev || !next) { return; }
    var rtl = getComputedStyle(rail).direction === 'rtl';
    function update() {
      var max = rail.scrollWidth - rail.clientWidth;
      var pos = Math.abs(rail.scrollLeft);
      prev.disabled = pos < 4;
      next.disabled = pos > max - 4;
      wrap.classList.toggle('has-overflow', max > 4);
    }
    function go(dir) {
      var step = rail.clientWidth * 0.8 * dir * (rtl ? -1 : 1);
      rail.scrollBy({ left: step, behavior: 'smooth' });
    }
    prev.addEventListener('click', function () { go(-1); });
    next.addEventListener('click', function () { go(1); });
    rail.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    update();
  });

  var el = document.getElementById('ttd-map');
  if (!el || !window.L) { return; }

  var points = [];
  try { points = JSON.parse(el.getAttribute('data-points') || '[]'); } catch (e) {}

  var map = L.map(el, { scrollWheelZoom: false });
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
  }).addTo(map);

  var markers = {}, bounds = [];
  points.forEach(function (p) {
    var marker = L.marker([p.lat, p.lng], {
      title: p.title,
      icon: L.divIcon({
        className: 'ttd-pin' + (p.featured ? ' is-featured' : ''),
        html: '<span><b>' + p.n + '</b></span>',
        iconSize: [30, 38], iconAnchor: [15, 38], popupAnchor: [0, -34]
      })
    }).addTo(map);
    var link = document.createElement('a');
    link.href = p.url;
    link.textContent = p.n + '. ' + p.title;
    marker.bindPopup(link);
    markers[p.id] = marker;
    bounds.push([p.lat, p.lng]);
  });

  var me = (el.getAttribute('data-me') || '').split(',').map(parseFloat);
  if (me.length === 3 && !isNaN(me[0]) && !isNaN(me[1])) {
    var ring = L.circle([me[0], me[1]], { radius: me[2] * 1000, color: '#2b6cff', weight: 1.5, fillOpacity: 0.06 }).addTo(map);
    L.marker([me[0], me[1]], { icon: L.divIcon({ className: '', html: '<div class="ttd-me"></div>', iconSize: [16, 16], iconAnchor: [8, 8] }), zIndexOffset: -100, keyboard: false }).addTo(map);
    var rb = ring.getBounds();
    bounds.push([rb.getSouth(), rb.getWest()], [rb.getNorth(), rb.getEast()]);
  }

  if (bounds.length) {
    map.fitBounds(bounds, { padding: [40, 40], maxZoom: 14 });
  } else {
    var c = (el.getAttribute('data-center') || '').split(',');
    if (c.length === 2 && !isNaN(parseFloat(c[0]))) { map.setView([parseFloat(c[0]), parseFloat(c[1])], 11); }
    else { map.setView([20, 10], 2); }
  }

  document.querySelectorAll('[data-ttd-id]').forEach(function (card) {
    var marker = markers[card.getAttribute('data-ttd-id')];
    if (!marker) { return; }
    function toggle(on) {
      var node = marker.getElement();
      if (node) { node.classList.toggle('is-active', on); }
      marker.setZIndexOffset(on ? 1000 : 0);
    }
    card.addEventListener('mouseenter', function () { toggle(true); });
    card.addEventListener('mouseleave', function () { toggle(false); });
    card.addEventListener('focusin', function () { toggle(true); });
    card.addEventListener('focusout', function () { toggle(false); });
  });
})();
JS
    );
}

function ttd_print_styles() {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    ?>
    <style>
    body{overflow-x:clip}
    .ttd{--ttd-ink:#1a1a1a;--ttd-muted:#5c5c5c;--ttd-line:#e0e0e0;--ttd-soft:#f2f2f2;--ttd-mint:#34e0a1;--ttd-mint-soft:#e1f8ee;--ttd-green:#00aa6c;
         --ttd-gutter:clamp(1rem,3vw,2.5rem);--ttd-radius:14px;
         container:ttd/inline-size;color:var(--ttd-ink);background:#fff;
         font-family:"Plus Jakarta Sans","Tajawal",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;line-height:1.5;-webkit-font-smoothing:antialiased}
    .ttd--bleed{width:100vw;max-width:100vw;margin-inline:calc(50% - 50vw)}
    .ttd *{box-sizing:border-box}
    .ttd a{color:inherit}
    .ttd h1,.ttd h2,.ttd h3{font-family:inherit;color:var(--ttd-ink)}
    .ttd .ttd-i{width:1.15em;height:1.15em;flex:none}
    .ttd :focus-visible{outline:2px solid var(--ttd-ink);outline-offset:2px}
    .ttd-wrap{max-width:1280px;margin-inline:auto;padding-inline:var(--ttd-gutter)}

    /* Buttons */
    .ttd-btn{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;padding:.65rem 1.2rem;border-radius:999px;font:inherit;font-weight:700;font-size:.95rem;line-height:1.2;text-decoration:none;border:1.5px solid var(--ttd-ink);background:#fff;color:var(--ttd-ink)!important;cursor:pointer;white-space:nowrap;transition:background .15s,color .15s}
    .ttd-btn:hover{background:var(--ttd-soft)}
    .ttd-btn--dark{background:var(--ttd-ink);color:#fff!important}
    .ttd-btn--dark:hover{background:#333}

    /* Hero */
    .ttd-hero{padding-block:clamp(2.25rem,6vw,4.5rem) clamp(1.5rem,3vw,2.5rem);text-align:center}
    .ttd-hero--compact{padding-block:1.5rem 1.25rem;border-block-end:1px solid var(--ttd-line)}
    .ttd-hero__title{font-size:clamp(2rem,5vw,3.5rem);line-height:1.08;font-weight:800;letter-spacing:-.035em;margin:0 0 .6rem}
    .ttd-hero__sub{margin:0 auto 1.75rem;max-width:40rem;color:var(--ttd-muted);font-size:clamp(1rem,1.4vw,1.15rem)}
    .ttd-tabs{display:flex;justify-content:safe center;gap:.25rem clamp(.75rem,2vw,1.75rem);overflow-x:auto;scrollbar-width:none;margin:0 auto 1.25rem;max-width:960px}
    .ttd-tabs::-webkit-scrollbar{display:none}
    .ttd-tab{display:inline-flex;align-items:center;gap:.5rem;padding:.6rem .15rem;font-weight:700;font-size:1rem;text-decoration:none;white-space:nowrap;border-block-end:3px solid transparent;color:var(--ttd-muted)!important}
    .ttd-tab .ttd-i{width:1.35rem;height:1.35rem}
    .ttd-tab:hover{color:var(--ttd-ink)!important}
    .ttd-tab.is-on{color:var(--ttd-ink)!important;border-color:var(--ttd-ink)}
    .ttd-search{display:flex;align-items:center;max-width:820px;margin-inline:auto;padding:6px;background:#fff;border:1px solid var(--ttd-line);border-radius:999px;box-shadow:0 4px 16px rgba(0,0,0,.1);text-align:start}
    .ttd-search:focus-within{box-shadow:0 6px 22px rgba(0,0,0,.16)}
    .ttd-search__field{flex:1;min-width:0;display:flex;align-items:center;gap:.6rem;padding-inline:1.1rem .5rem;color:var(--ttd-muted)}
    .ttd-search__field + .ttd-search__field{border-inline-start:1px solid var(--ttd-line)}
    .ttd-search input{flex:1;min-width:0;width:100%;border:0!important;background:transparent!important;padding:.85rem 0!important;margin:0;font:inherit;font-size:1.02rem;color:var(--ttd-ink);box-shadow:none!important;outline:none}
    .ttd-search input::placeholder{color:#767676}
    .ttd-search .ttd-near{flex:none;display:inline-flex;align-items:center;gap:.35rem;padding:.45rem .8rem;border:1px solid var(--ttd-line);border-radius:999px;background:#fff;color:var(--ttd-ink);font:inherit;font-size:.88rem;font-weight:700;cursor:pointer;white-space:nowrap;transition:background .15s,border-color .15s}
    .ttd-search .ttd-near:hover{border-color:var(--ttd-ink)}
    .ttd-search .ttd-near.is-on{background:var(--ttd-ink);border-color:var(--ttd-ink);color:#fff}
    .ttd-search .ttd-near.is-busy{opacity:.6;cursor:progress}
    .ttd-near-msg{max-width:820px;margin:.75rem auto 0;padding:.6rem 1rem;border-radius:10px;background:#fff4e0;font-size:.92rem}
    .ttd-meta__dist{color:var(--ttd-ink);font-weight:700}
    .ttd-me{width:16px;height:16px;border-radius:50%;background:#2b6cff;border:3px solid #fff;box-shadow:0 0 0 2px rgba(43,108,255,.35),0 1px 4px rgba(0,0,0,.3)}
    .ttd-search button[type=submit]{flex:none;display:inline-flex;align-items:center;gap:.5rem;border:0;border-radius:999px;background:var(--ttd-mint);color:var(--ttd-ink);padding:.9rem 1.75rem;font:inherit;font-weight:800;font-size:1rem;cursor:pointer;transition:filter .15s}
    .ttd-search button[type=submit]:hover{filter:brightness(.95)}

    /* Sections */
    .ttd-section{padding-block:clamp(1.75rem,4vw,3rem)}
    .ttd-section__head{display:flex;align-items:flex-end;justify-content:space-between;gap:1rem;margin-block-end:1.25rem}
    .ttd-section__title{font-size:clamp(1.35rem,2.4vw,1.75rem);line-height:1.2;font-weight:800;letter-spacing:-.02em;margin:0}
    .ttd-section__sub{margin:.3rem 0 0;color:var(--ttd-muted)}

    /* Category carousel */
    .ttd-railnav{display:none;gap:.5rem}
    .has-overflow .ttd-railnav{display:flex}
    .ttd-railnav button{width:40px;height:40px;display:grid;place-items:center;border-radius:50%;border:1px solid var(--ttd-line);background:#fff;color:var(--ttd-ink);cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,.08)}
    .ttd-railnav button:hover:not(:disabled){background:var(--ttd-soft)}
    .ttd-railnav button:disabled{opacity:.35;cursor:default}
    .rtl .ttd-railnav .ttd-i,[dir="rtl"] .ttd-railnav .ttd-i{transform:scaleX(-1)}
    .ttd-rail{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(200px,calc((100% - 3 * 1.25rem) / 4));gap:1.25rem;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;padding-block-end:.25rem}
    .ttd-rail::-webkit-scrollbar{display:none}
    .ttd-tile{scroll-snap-align:start;text-decoration:none;display:block}
    .ttd-tile__img{position:relative;display:block;aspect-ratio:4/3;border-radius:12px;overflow:hidden;background:linear-gradient(135deg,var(--ttd-mint-soft),#c9f2df)}
    .ttd-tile__img img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .35s}
    .ttd-tile:hover .ttd-tile__img img{transform:scale(1.05)}
    .ttd-tile__ph{position:absolute;inset:0;display:grid;place-items:center;color:var(--ttd-green)}
    .ttd-tile__ph .ttd-i{width:56px;height:56px;stroke-width:1.5}
    .ttd-tile__name{display:block;margin-block-start:.65rem;font-weight:800;font-size:1.05rem}
    .ttd-tile:hover .ttd-tile__name{text-decoration:underline}
    .ttd-tile__count{display:block;color:var(--ttd-muted);font-size:.9rem}

    /* Layout: sidebar | results | map */
    .ttd-results{border-block-start:1px solid var(--ttd-line)}
    .ttd-hero--compact + .ttd-results{border-block-start:0}
    .ttd-layout{display:grid;grid-template-columns:240px minmax(0,1fr) minmax(280px,27%);grid-template-areas:"side main map";column-gap:clamp(1.25rem,2vw,2rem);align-items:start;max-width:1440px;margin-inline:auto;padding:1.75rem var(--ttd-gutter) 2.5rem}
    .ttd--nomap .ttd-layout{grid-template-columns:240px minmax(0,1fr);grid-template-areas:"side main";max-width:1280px}
    .ttd-side{grid-area:side;min-width:0}
    .ttd-main{grid-area:main;min-width:0;container:ttdmain/inline-size}
    .ttd-mapwrap{grid-area:map;position:sticky;top:1.5rem;height:calc(100vh - 3rem);max-height:820px;border:1px solid var(--ttd-line);border-radius:var(--ttd-radius);overflow:hidden}
    .admin-bar .ttd-mapwrap{top:calc(32px + 1.5rem);height:calc(100vh - 32px - 3rem)}
    .ttd-filters{border:1px solid var(--ttd-line);border-radius:var(--ttd-radius);padding:1.1rem 1.1rem .2rem;background:#fff}
    #ttd-map{width:100%;height:100%;background:#eef1f4}

    /* Filters */
    .ttd-filters summary{list-style:none;cursor:pointer;display:flex;justify-content:space-between;align-items:baseline;gap:.5rem;padding-block-end:1rem}
    .ttd-filters summary::-webkit-details-marker{display:none}
    .ttd-filters__title{font-size:1.15rem;font-weight:800}
    .ttd-filters__summary{color:var(--ttd-muted);font-size:.9rem}
    .ttd-clear{font-size:.9rem;font-weight:700;text-decoration:underline}
    .ttd-group{padding-block:1.1rem;border-block-start:1px solid var(--ttd-line);margin:0}
    .ttd-group h3{font-size:1rem;font-weight:800;margin:0 0 .7rem}
    .ttd-opt{display:flex;align-items:center;gap:.65rem;padding:.35rem 0;text-decoration:none;font-size:.95rem}
    .ttd-radio{width:20px;height:20px;border-radius:50%;border:2px solid #8c8c8c;flex:none;transition:border-color .15s}
    .ttd-opt:hover .ttd-radio{border-color:var(--ttd-ink)}
    .ttd-opt.is-on .ttd-radio{border:6px solid var(--ttd-ink)}
    .ttd-opt.is-on{font-weight:700}
    .ttd-check{display:flex;align-items:center;gap:.65rem;padding:.35rem 0;cursor:pointer;font-size:.95rem}
    .ttd-check input{width:20px;height:20px;accent-color:var(--ttd-ink);margin:0}
    .ttd-chips{display:flex;flex-wrap:wrap;gap:.5rem}
    .ttd-chip{display:inline-block;padding:.4rem .9rem;border:1px solid var(--ttd-line);border-radius:999px;font-size:.88rem;font-weight:600;text-decoration:none;background:#fff}
    .ttd-chip:hover{border-color:var(--ttd-ink)}
    .ttd-chip.is-on{background:var(--ttd-ink);border-color:var(--ttd-ink);color:#fff!important}

    /* Results header */
    .ttd-crumbs{display:flex;flex-wrap:wrap;gap:.4rem;font-size:.88rem;color:var(--ttd-muted);margin-block-end:.5rem}
    .ttd-crumbs a{text-decoration:underline;color:var(--ttd-ink)}
    .ttd-head{display:flex;justify-content:space-between;align-items:flex-end;gap:1.5rem;margin-block-end:1.25rem}
    .ttd-h1{font-size:clamp(1.45rem,2.4vw,2.1rem);line-height:1.2;font-weight:800;letter-spacing:-.025em;margin:0}
    .ttd-count{margin:.35rem 0 0;color:var(--ttd-muted)}
    .ttd-sort{display:flex;align-items:center;gap:.25rem;white-space:nowrap;border:1px solid var(--ttd-line);border-radius:999px;padding:.15rem .4rem .15rem 1rem;font-size:.92rem}
    .ttd-sort select{font:inherit;font-weight:800;border:0;background:transparent;padding:.35rem;cursor:pointer;color:var(--ttd-ink)}

    /* Horizontal cards */
    .ttd-list{list-style:none;margin:0;padding:0;display:grid;gap:1rem}
    .ttd-card{position:relative;display:grid;grid-template-columns:220px minmax(0,1fr) auto;gap:1.35rem;align-items:center;padding:.85rem;background:#fff;border:1px solid var(--ttd-line);border-radius:var(--ttd-radius);transition:box-shadow .2s,border-color .2s}
    .ttd-card:hover{border-color:transparent;box-shadow:0 4px 20px rgba(0,0,0,.12)}
    .ttd-card__media{position:relative;display:block;width:220px;aspect-ratio:4/3;border-radius:10px;overflow:hidden;background:var(--ttd-soft);color:#b5b5b5}
    .ttd-card__media img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .35s}
    .ttd-card:hover .ttd-card__media img{transform:scale(1.05)}
    .ttd-card__ph{width:100%;height:100%;display:grid;place-items:center}
    .ttd-card__ph .ttd-i{width:48px;height:48px;stroke-width:1.5}
    .ttd-rank{position:absolute;inset-block-start:10px;inset-inline-start:10px;min-width:32px;height:32px;padding:0 8px;display:grid;place-items:center;border-radius:999px;background:var(--ttd-ink);color:#fff;font-weight:800;font-size:.95rem;font-variant-numeric:tabular-nums;box-shadow:0 2px 6px rgba(0,0,0,.2)}
    .ttd-card.is-top .ttd-rank{background:var(--ttd-mint);color:var(--ttd-ink)}
    .ttd-badge{position:absolute;inset-block-end:10px;inset-inline-start:10px;display:inline-flex;align-items:center;gap:.3rem;padding:.25rem .65rem;border-radius:999px;background:#fff;color:var(--ttd-ink);font-size:.75rem;font-weight:800;box-shadow:0 1px 4px rgba(0,0,0,.15)}
    .ttd-badge .ttd-i{color:var(--ttd-green)}
    .ttd-card__title{font-size:1.2rem;line-height:1.3;font-weight:800;letter-spacing:-.01em;margin:0 0 .35rem}
    .ttd-card__title a{text-decoration:none}
    .ttd-card__title a:hover{text-decoration:underline}
    .ttd-rating{display:flex;flex-wrap:wrap;align-items:center;gap:.45rem;margin-block-end:.4rem;font-size:.92rem}
    .ttd-rating strong{font-weight:800}
    .ttd-rating span{color:var(--ttd-muted)}
    .ttd-meta{display:flex;flex-wrap:wrap;align-items:center;gap:.25rem 1rem;font-size:.9rem;color:var(--ttd-muted);margin-block-end:.45rem}
    .ttd-meta__loc{display:inline-flex;align-items:center;gap:.25rem}
    .ttd-tag{text-decoration:none}
    .ttd-tag:hover{color:var(--ttd-ink);text-decoration:underline}
    .ttd-desc{margin:0;color:#3d3d3d;font-size:.93rem;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
    .ttd-card__aside{display:flex;flex-direction:column;align-items:flex-end;gap:.6rem;text-align:end;padding-inline-end:.35rem}
    .ttd-price small{display:block;color:var(--ttd-muted);font-size:.82rem}
    .ttd-price strong{font-size:1.3rem;font-weight:800}
    .ttd-review-link{font-size:.88rem;font-weight:700;text-decoration:underline;white-space:nowrap}

    /* Bubble rating */
    .tt-bubbles{display:inline-flex;gap:3px;vertical-align:middle}
    .tt-bubbles span{width:14px;height:14px;border-radius:50%;border:1.5px solid var(--ttd-green,#00aa6c);background:linear-gradient(to right,var(--ttd-green,#00aa6c) var(--f),transparent 0)}
    .rtl .tt-bubbles span,[dir="rtl"] .tt-bubbles span{background:linear-gradient(to left,var(--ttd-green,#00aa6c) var(--f),transparent 0)}
    .ttd-opt .tt-bubbles span{width:13px;height:13px}

    /* Empty & pagination */
    .ttd-empty{padding:3rem 1.5rem;text-align:center;background:var(--ttd-soft);border-radius:var(--ttd-radius)}
    .ttd-empty h2{font-size:1.3rem;font-weight:800;margin:0 0 .5rem}
    .ttd-empty p{color:var(--ttd-muted);margin:0 0 1.25rem}
    .ttd-pages{display:flex;flex-wrap:wrap;justify-content:center;gap:.4rem;margin-block-start:2rem}
    .ttd-pages a,.ttd-pages span{min-width:42px;height:42px;padding:0 .75rem;display:inline-grid;place-items:center;border-radius:999px;text-decoration:none;font-weight:700}
    .ttd-pages a:hover{background:var(--ttd-soft)}
    .ttd-pages span[aria-current]{background:var(--ttd-ink);color:#fff}

    /* How it works + call to action */
    .ttd-how{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1.5rem}
    .ttd-how__item{padding:1.5rem;border-radius:var(--ttd-radius);background:var(--ttd-soft)}
    .ttd-how__icon{width:48px;height:48px;border-radius:50%;display:grid;place-items:center;background:var(--ttd-mint);margin-block-end:1rem}
    .ttd-how__icon .ttd-i{width:24px;height:24px}
    .ttd-how__item h3{font-size:1.1rem;font-weight:800;margin:0 0 .35rem}
    .ttd-how__item p{margin:0;color:var(--ttd-muted)}
    .ttd-cta{display:flex;align-items:center;justify-content:space-between;gap:1.5rem;padding:clamp(1.75rem,4vw,3rem);border-radius:20px;background:var(--ttd-mint-soft);overflow:hidden;position:relative}
    .ttd-cta::after{content:"";position:absolute;inset-inline-end:-60px;inset-block-start:-60px;width:220px;height:220px;border-radius:50%;background:var(--ttd-mint);opacity:.35}
    .ttd-cta > *{position:relative;z-index:1}
    .ttd-cta h2{font-size:clamp(1.5rem,3vw,2.25rem);line-height:1.15;font-weight:800;letter-spacing:-.025em;margin:0 0 .4rem}
    .ttd-cta p{margin:0;color:#3d3d3d;max-width:36rem}

    /* Map pins */
    .ttd-pin{background:none;border:0}
    .ttd-pin span{display:grid;place-items:center;width:30px;height:30px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);background:#1a1a1a;border:2px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.3);transition:transform .15s,background .15s}
    .ttd-pin b{transform:rotate(45deg);color:#fff;font:700 13px/1 system-ui,sans-serif}
    .ttd-pin.is-featured span,.ttd-pin.is-active span{background:#34e0a1}
    .ttd-pin.is-featured b,.ttd-pin.is-active b{color:#1a1a1a}
    .ttd-pin.is-active span{transform:rotate(-45deg) scale(1.25)}
    .leaflet-popup-content a{font-weight:700;color:#1a1a1a;text-decoration:underline}

    /* Responsive: based on the space the page actually has, not the screen size */
    @container ttd (max-width:1150px){
      .ttd-layout{grid-template-columns:240px minmax(0,1fr);grid-template-areas:"side map" "side main"}
      .ttd-mapwrap{position:relative;top:auto!important;height:300px!important;max-height:none;margin-block-end:1.5rem}
      .ttd-rail{grid-auto-columns:minmax(200px,calc((100% - 2 * 1.25rem) / 3))}
    }
    @container ttd (max-width:760px){
      .ttd-search{flex-wrap:wrap;border-radius:18px;padding:.4rem}
      .ttd-search__field{flex-basis:100%;padding-inline:.75rem}
      .ttd-search__field + .ttd-search__field{border-inline-start:0;border-block-start:1px solid var(--ttd-line)}
      .ttd-search button[type=submit]{flex-basis:100%;justify-content:center;border-radius:12px}
      .ttd-tabs{justify-content:flex-start}
      .ttd-layout,.ttd--nomap .ttd-layout{grid-template-columns:minmax(0,1fr);grid-template-areas:"side" "map" "main"}
      .ttd-layout{padding-block-start:1.25rem}
      .ttd-mapwrap{height:240px!important;margin-block:1rem 1.5rem}
      .ttd-head{flex-direction:column;align-items:flex-start;gap:.75rem}
      .ttd-rail{grid-auto-columns:minmax(160px,62%)}
      .ttd-how{grid-template-columns:1fr}
      .ttd-cta{flex-direction:column;align-items:flex-start}
    }
    @container ttdmain (max-width:760px){
      .ttd-card{grid-template-columns:170px minmax(0,1fr) auto;gap:1.1rem}
      .ttd-card__media{width:170px}
    }
    @container ttdmain (max-width:560px){
      .ttd-card{grid-template-columns:120px minmax(0,1fr);gap:.9rem;align-items:start}
      .ttd-card__media{width:120px;aspect-ratio:1}
      .ttd-card__aside{grid-column:1/-1;flex-direction:row;justify-content:space-between;align-items:center;text-align:start;padding:0}
      .ttd-card__title{font-size:1.05rem}
      .ttd-desc{-webkit-line-clamp:1}
      .ttd-rank{min-width:26px;height:26px;font-size:.8rem;inset-block-start:6px;inset-inline-start:6px}
      .ttd-badge{display:none}
    }
    @media (prefers-reduced-motion:reduce){.ttd *{transition:none!important}}
    /* Arabic: tight letter-spacing breaks joined letters */
    .rtl .ttd *,[dir="rtl"] .ttd *,.ttd:lang(ar) *{letter-spacing:normal}
    </style>
    <?php
}

/* ---------- Shortcode ---------- */

add_shortcode('topten_directory', function ($atts) {
    $a = shortcode_atts([
        'category'    => '',
        'city'        => '',
        'per_page'    => 10,
        'min_reviews' => 5,
        'hero'        => 'yes',
        'map'         => 'yes',
        'center'      => '',
        'price_field' => 'price',
        'currency'    => '$',
        'fullwidth'   => 'yes',
    ], $atts, 'topten_directory');

    $base      = get_permalink(get_queried_object_id()) ?: home_url('/');
    $per_page  = max(1, min(50, (int) $a['per_page']));
    $with_map  = $a['map'] !== 'no';
    $price_key = 'hp_' . sanitize_key($a['price_field']);

    $f = [
        'q'        => ttd_param('tt_q'),
        'loc'      => ttd_param('tt_loc'),
        'cat'      => sanitize_title(ttd_param('tt_cat', $a['category'])),  // 'all' = no category
        'rating'   => ttd_param('tt_rating'),
        'sort'     => ttd_param('tt_sort', 'recommended'),
        'featured' => ttd_param('tt_featured') === '1',
        'reviewed' => ttd_param('tt_reviewed') === '1',
        'near'     => ttd_near_param(),
    ];
    if ($f['near'] && ttd_param('tt_sort') === '') {
        $f['sort'] = 'distance';
    }
    $near_off = ['tt_lat' => null, 'tt_lng' => null, 'tt_km' => null];
    if ($f['cat'] === 'all') {
        $f['cat'] = '';
    }
    $all_cats = $a['category'] !== '' ? 'all' : '';  // lets visitors leave a default category
    $page = max(1, (int) ttd_param('tt_pg', '1'));

    // Landing view: nothing searched or filtered yet. Shows the big hero and the discovery sections.
    $landing = $page === 1;
    foreach (TTD_PARAMS as $key) {
        if (ttd_param($key) !== '') {
            $landing = false;
        }
    }

    $rows   = ttd_search($f, (int) $a['min_reviews']);
    $total  = count($rows);
    $pages  = max(1, (int) ceil($total / $per_page));
    $page   = min($page, $pages);
    $offset = ($page - 1) * $per_page;
    $shown  = array_slice($rows, $offset, $per_page);

    $term       = $f['cat'] !== '' ? get_term_by('slug', $f['cat'], 'hp_listing_category') : null;
    $term       = ($term && !is_wp_error($term)) ? $term : null;
    $what       = $term ? $term->name : ($f['q'] !== '' ? $f['q'] : __('Businesses', 'topten'));
    $where      = $f['loc'] !== '' ? $f['loc'] : $a['city'];
    $heading    = $f['near']
        ? sprintf(__('Top %1$d Best %2$s Near You – Within %3$d km', 'topten'), $per_page, $what, $f['near'][2])
        : ($where !== ''
        ? sprintf(__('Top %1$d Best %2$s Near %3$s – With Real Reviews', 'topten'), $per_page, $what, $where)
        : sprintf(__('Top %1$d Best %2$s – With Real Reviews', 'topten'), $per_page, $what));

    $show_hero = $a['hero'] !== 'no';
    $big_hero  = $show_hero && $landing;
    $h_tag     = $big_hero ? 'h2' : 'h1';   // the page has one h1: the hero title or the results heading
    $card_tag  = $big_hero ? 'h3' : 'h2';

    $top_terms = get_terms(['taxonomy' => 'hp_listing_category', 'parent' => 0, 'hide_empty' => false]);
    $top_terms = is_wp_error($top_terms) ? [] : $top_terms;

    // Category chips: children of the current category, or top-level categories.
    $chip_terms = [];
    if ($term) {
        $chip_terms = get_terms(['taxonomy' => 'hp_listing_category', 'parent' => $term->term_id, 'hide_empty' => false]);
        if (!$chip_terms || is_wp_error($chip_terms)) {
            $chip_terms = $term->parent
                ? get_terms(['taxonomy' => 'hp_listing_category', 'parent' => $term->parent, 'hide_empty' => false])
                : $top_terms;
        }
    } else {
        $chip_terms = $top_terms;
    }
    $chip_terms = is_wp_error($chip_terms) ? [] : $chip_terms;

    $active_filters = (int) ($f['rating'] !== '') + (int) $f['featured'] + (int) $f['reviewed'] + (int) ($f['cat'] !== '') + (int) (bool) $f['near'];
    $clear_url      = add_query_arg(urlencode_deep(array_filter(['tt_q' => $f['q'], 'tt_loc' => $f['loc'], 'tt_cat' => $all_cats])), $base);
    $submit_url     = home_url('/submit-listing/');

    $points  = [];
    $cards   = [];
    $lookups = 3;  // new address lookups per page view; the rest are done on later views
    foreach ($shown as $i => $row) {
        $data         = ttd_listing($row['id'], $price_key);
        $data['row']  = $row;
        $data['rank'] = $offset + $i + 1;
        $cards[]      = $data;
        if (!$with_map) {
            continue;
        }
        $coords = ttd_coords($row['id'], $lookups > 0, $looked_up);
        $lookups -= (int) $looked_up;
        if ($coords) {
            $points[] = [
                'id'       => $row['id'],
                'n'        => $data['rank'],
                'lat'      => $coords[0],
                'lng'      => $coords[1],
                'title'    => $data['title'],
                'url'      => $data['url'],
                'featured' => $row['featured'],
            ];
        }
    }

    $places = ttd_locations();

    ttd_enqueue($with_map);

    ob_start();
    ttd_print_styles();
    ?>
    <div class="ttd<?php echo $with_map ? '' : ' ttd--nomap'; ?><?php echo $a['fullwidth'] !== 'no' ? ' ttd--bleed' : ''; ?>">

        <?php if ($show_hero) : ?>
            <section class="ttd-hero<?php echo $big_hero ? '' : ' ttd-hero--compact'; ?>">
                <div class="ttd-wrap">
                    <?php if ($big_hero) : ?>
                        <h1 class="ttd-hero__title">
                            <?php echo esc_html($a['city'] !== ''
                                ? sprintf(__('Discover the best of %s', 'topten'), $a['city'])
                                : __('Discover the best places near you', 'topten')); ?>
                        </h1>
                        <p class="ttd-hero__sub"><?php esc_html_e('Top 10 rankings built from real reviews, so you can choose with confidence.', 'topten'); ?></p>
                    <?php endif; ?>

                    <?php if ($top_terms) : ?>
                        <nav class="ttd-tabs" aria-label="<?php esc_attr_e('Categories', 'topten'); ?>">
                            <a class="ttd-tab<?php echo $term ? '' : ' is-on'; ?>" href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $all_cats])); ?>"<?php echo $term ? '' : ' aria-current="page"'; ?>><?php echo ttd_icon('home'); ?><?php esc_html_e('Search all', 'topten'); ?></a>
                            <?php foreach (array_slice($top_terms, 0, 7) as $t) :
                                $is_current = $term && ($term->term_id === $t->term_id || $term->parent === $t->term_id); ?>
                                <a class="ttd-tab<?php echo $is_current ? ' is-on' : ''; ?>" href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $t->slug])); ?>"<?php echo $is_current ? ' aria-current="page"' : ''; ?>><?php echo ttd_term_icon($t); ?><?php echo esc_html($t->name); ?></a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>

                    <form class="ttd-search" role="search" method="get" action="<?php echo esc_url($base); ?>">
                        <div class="ttd-search__field">
                            <?php echo ttd_icon('search'); ?>
                            <label class="screen-reader-text" for="ttd-q"><?php esc_html_e('What are you looking for?', 'topten'); ?></label>
                            <input id="ttd-q" type="search" name="tt_q" value="<?php echo esc_attr($f['q']); ?>" placeholder="<?php echo esc_attr($term ? sprintf(__('Search %s…', 'topten'), $term->name) : __('Spas, clinics, hotels, restaurants…', 'topten')); ?>">
                        </div>
                        <div class="ttd-search__field">
                            <?php echo ttd_icon('pin'); ?>
                            <label class="screen-reader-text" for="ttd-loc"><?php esc_html_e('Location', 'topten'); ?></label>
                            <input id="ttd-loc" type="text" name="tt_loc" list="ttd-places" autocomplete="off" value="<?php echo esc_attr($f['near'] ? '' : $f['loc']); ?>" placeholder="<?php echo esc_attr($f['near'] ? __('Near you', 'topten') : ($a['city'] !== '' ? $a['city'] : __('City or area', 'topten'))); ?>">
                            <button type="button" class="ttd-near<?php echo $f['near'] ? ' is-on' : ''; ?>" data-ttd-near data-km="<?php echo (int) TTD_RADII[0]; ?>" data-denied="<?php esc_attr_e('Location access is blocked. Allow it in your browser settings, or type a city or area.', 'topten'); ?>" data-failed="<?php esc_attr_e('We couldn’t find your location. Please try again or type a city or area.', 'topten'); ?>" data-unsupported="<?php esc_attr_e('Your browser can’t share your location. Please type a city or area.', 'topten'); ?>" aria-pressed="<?php echo $f['near'] ? 'true' : 'false'; ?>"><?php echo ttd_icon('locate'); ?><span><?php esc_html_e('Near me', 'topten'); ?></span></button>
                            <?php if ($places) : ?>
                                <datalist id="ttd-places">
                                    <?php foreach ($places as $place) : ?>
                                        <option value="<?php echo esc_attr($place); ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                            <?php endif; ?>
                        </div>
                        <?php if ($f['cat'] !== '') : ?>
                            <input type="hidden" name="tt_cat" value="<?php echo esc_attr($f['cat']); ?>">
                        <?php elseif ($all_cats !== '') : ?>
                            <input type="hidden" name="tt_cat" value="<?php echo esc_attr($all_cats); ?>">
                        <?php endif; ?>
                        <input type="hidden" name="tt_lat" value="<?php echo $f['near'] ? esc_attr($f['near'][0]) : ''; ?>">
                        <input type="hidden" name="tt_lng" value="<?php echo $f['near'] ? esc_attr($f['near'][1]) : ''; ?>">
                        <input type="hidden" name="tt_km" value="<?php echo $f['near'] ? (int) $f['near'][2] : ''; ?>">
                        <button type="submit"><?php echo ttd_icon('search'); ?><?php esc_html_e('Search', 'topten'); ?></button>
                    </form>
                    <p class="ttd-near-msg" data-ttd-near-msg role="status" hidden></p>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($big_hero && $top_terms) : ?>
            <section class="ttd-section" aria-labelledby="ttd-explore">
                <div class="ttd-wrap" data-ttd-rail>
                    <div class="ttd-section__head">
                        <div>
                            <h2 class="ttd-section__title" id="ttd-explore"><?php esc_html_e('Explore by category', 'topten'); ?></h2>
                            <p class="ttd-section__sub"><?php esc_html_e('See the top-ranked places in every category.', 'topten'); ?></p>
                        </div>
                        <div class="ttd-railnav">
                            <button type="button" data-dir="prev" aria-label="<?php esc_attr_e('Previous', 'topten'); ?>"><?php echo ttd_icon('prev'); ?></button>
                            <button type="button" data-dir="next" aria-label="<?php esc_attr_e('Next', 'topten'); ?>"><?php echo ttd_icon('next'); ?></button>
                        </div>
                    </div>
                    <div class="ttd-rail">
                        <?php foreach (array_slice($top_terms, 0, 12) as $t) :
                            $img = ttd_term_image($t); ?>
                            <a class="ttd-tile" href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $t->slug])); ?>">
                                <span class="ttd-tile__img">
                                    <?php echo $img ? $img : '<span class="ttd-tile__ph">' . ttd_term_icon($t) . '</span>'; ?>
                                </span>
                                <span class="ttd-tile__name"><?php echo esc_html($t->name); ?></span>
                                <span class="ttd-tile__count"><?php echo esc_html(sprintf(_n('%s place', '%s places', $t->count, 'topten'), number_format_i18n($t->count))); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <div class="ttd-results" id="ttd-results">
            <div class="ttd-layout">

                <aside class="ttd-side">
                    <details class="ttd-filters" open>
                        <summary>
                            <span>
                                <span class="ttd-filters__title"><?php echo $active_filters ? esc_html(sprintf(_n('%d filter', '%d filters', $active_filters, 'topten'), $active_filters)) : esc_html__('Filters', 'topten'); ?></span>
                                <?php if ($term) : ?><br><span class="ttd-filters__summary"><?php echo esc_html($term->name); ?></span><?php endif; ?>
                            </span>
                            <?php if ($active_filters) : ?>
                                <a class="ttd-clear" href="<?php echo esc_url($clear_url); ?>"><?php esc_html_e('Clear all', 'topten'); ?></a>
                            <?php endif; ?>
                        </summary>

                        <?php if ($f['near']) : ?>
                            <div class="ttd-group">
                                <h3><?php esc_html_e('Distance from you', 'topten'); ?></h3>
                                <?php foreach (TTD_RADII as $km) :
                                    $on = $f['near'][2] === $km; ?>
                                    <a class="ttd-opt<?php echo $on ? ' is-on' : ''; ?>" href="<?php echo esc_url(ttd_url($base, ['tt_km' => $km])); ?>"<?php echo $on ? ' aria-current="true"' : ''; ?>>
                                        <span class="ttd-radio" aria-hidden="true"></span>
                                        <span><?php echo esc_html(sprintf(__('Within %d km', 'topten'), $km)); ?></span>
                                    </a>
                                <?php endforeach; ?>
                                <a class="ttd-opt" href="<?php echo esc_url(ttd_url($base, $near_off + ['tt_sort' => ttd_param('tt_sort') === 'distance' ? null : ttd_param('tt_sort')])); ?>">
                                    <span class="ttd-radio" aria-hidden="true"></span>
                                    <span><?php esc_html_e('Anywhere', 'topten'); ?></span>
                                </a>
                            </div>
                        <?php endif; ?>

                        <div class="ttd-group">
                            <h3><?php esc_html_e('Traveler rating', 'topten'); ?></h3>
                            <?php foreach (['' => 0, '4.5' => 4.5, '4' => 4, '3' => 3] as $value => $min) :
                                $on = $f['rating'] === (string) $value; ?>
                                <a class="ttd-opt<?php echo $on ? ' is-on' : ''; ?>" href="<?php echo esc_url(ttd_url($base, ['tt_rating' => $value])); ?>"<?php echo $on ? ' aria-current="true"' : ''; ?>>
                                    <span class="ttd-radio" aria-hidden="true"></span>
                                    <?php if ($min) : ?>
                                        <?php echo topten_bubbles($min); ?>
                                        <span><?php echo esc_html(sprintf(__('%s & up', 'topten'), number_format_i18n($min, $min == (int) $min ? 0 : 1))); ?></span>
                                    <?php else : ?>
                                        <span><?php esc_html_e('Any rating', 'topten'); ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <form class="ttd-group" method="get" action="<?php echo esc_url($base); ?>#ttd-results">
                            <h3><?php esc_html_e('Suggested', 'topten'); ?></h3>
                            <?php foreach (['tt_q', 'tt_loc', 'tt_cat', 'tt_rating', 'tt_sort', 'tt_lat', 'tt_lng', 'tt_km'] as $keep) :
                                $value = $keep === 'tt_cat' ? $f['cat'] : ttd_param($keep);
                                if ($value !== '') : ?>
                                    <input type="hidden" name="<?php echo esc_attr($keep); ?>" value="<?php echo esc_attr($value); ?>">
                                <?php endif;
                            endforeach; ?>
                            <label class="ttd-check"><input class="ttd-autosubmit" type="checkbox" name="tt_reviewed" value="1" <?php checked($f['reviewed']); ?>> <?php esc_html_e('Has reviews', 'topten'); ?></label>
                            <label class="ttd-check"><input class="ttd-autosubmit" type="checkbox" name="tt_featured" value="1" <?php checked($f['featured']); ?>> <?php esc_html_e('Featured', 'topten'); ?></label>
                            <noscript><button class="ttd-btn" type="submit"><?php esc_html_e('Apply', 'topten'); ?></button></noscript>
                        </form>

                        <?php if ($places || $f['loc'] !== '') : ?>
                            <div class="ttd-group">
                                <h3><?php esc_html_e('Location', 'topten'); ?></h3>
                                <div class="ttd-chips">
                                    <?php if ($f['loc'] !== '') : ?>
                                        <a class="ttd-chip is-on" href="<?php echo esc_url(ttd_url($base, ['tt_loc' => null])); ?>" aria-label="<?php echo esc_attr(sprintf(__('Remove location %s', 'topten'), $f['loc'])); ?>"><?php echo esc_html($f['loc']); ?> &times;</a>
                                    <?php endif; ?>
                                    <?php foreach (array_slice($places, 0, 10) as $place) :
                                        if (strcasecmp($place, $f['loc']) === 0) {
                                            continue;
                                        } ?>
                                        <a class="ttd-chip" href="<?php echo esc_url(ttd_url($base, ['tt_loc' => $place])); ?>"><?php echo esc_html($place); ?></a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($chip_terms) : ?>
                            <div class="ttd-group">
                                <h3><?php esc_html_e('Category', 'topten'); ?></h3>
                                <div class="ttd-chips">
                                    <?php if ($term) : ?>
                                        <a class="ttd-chip is-on" href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $term->slug])); ?>"><?php echo esc_html($term->name); ?></a>
                                    <?php endif; ?>
                                    <?php foreach ($chip_terms as $t) :
                                        if ($term && $t->term_id === $term->term_id) {
                                            continue;
                                        } ?>
                                        <a class="ttd-chip" href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $t->slug])); ?>"><?php echo esc_html($t->name); ?></a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </details>
                </aside>

                <?php if ($with_map) : ?>
                    <div class="ttd-mapwrap">
                        <div id="ttd-map" role="region" aria-label="<?php esc_attr_e('Map of results', 'topten'); ?>"
                             data-points="<?php echo esc_attr(wp_json_encode($points)); ?>"
                             data-center="<?php echo esc_attr($a['center']); ?>"
                             data-me="<?php echo $f['near'] ? esc_attr(implode(',', $f['near'])) : ''; ?>"></div>
                    </div>
                <?php endif; ?>

                <main class="ttd-main">
                    <nav class="ttd-crumbs" aria-label="<?php esc_attr_e('Breadcrumb', 'topten'); ?>">
                        <a href="<?php echo esc_url($clear_url); ?>"><?php esc_html_e('All categories', 'topten'); ?></a>
                        <?php if ($term) :
                            if ($term->parent) {
                                $parent = get_term($term->parent, 'hp_listing_category');
                                if ($parent && !is_wp_error($parent)) : ?>
                                    <span aria-hidden="true">›</span>
                                    <a href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $parent->slug])); ?>"><?php echo esc_html($parent->name); ?></a>
                                <?php endif;
                            } ?>
                            <span aria-hidden="true">›</span>
                            <span><?php echo esc_html($term->name); ?></span>
                        <?php endif; ?>
                    </nav>

                    <div class="ttd-head">
                        <div>
                            <<?php echo $h_tag; ?> class="ttd-h1"><?php echo esc_html($heading); ?></<?php echo $h_tag; ?>>
                            <p class="ttd-count"><?php echo esc_html(sprintf(_n('%s business', '%s businesses', $total, 'topten'), number_format_i18n($total))); ?></p>
                        </div>
                        <form class="ttd-sort" method="get" action="<?php echo esc_url($base); ?>#ttd-results">
                            <?php foreach (TTD_PARAMS as $keep) :
                                if ($keep === 'tt_sort') {
                                    continue;
                                }
                                $value = $keep === 'tt_cat' ? $f['cat'] : ttd_param($keep);
                                if ($value !== '') : ?>
                                    <input type="hidden" name="<?php echo esc_attr($keep); ?>" value="<?php echo esc_attr($value); ?>">
                                <?php endif;
                            endforeach; ?>
                            <label for="ttd-sort"><?php esc_html_e('Sort by', 'topten'); ?></label>
                            <select id="ttd-sort" class="ttd-autosubmit" name="tt_sort">
                                <?php foreach ([
                                    'recommended' => __('Recommended', 'topten'),
                                    'rating'      => __('Highest rated', 'topten'),
                                    'reviews'     => __('Most reviewed', 'topten'),
                                    'newest'      => __('Newest', 'topten'),
                                ] + ($f['near'] ? ['distance' => __('Nearest', 'topten')] : []) as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>" <?php selected($f['sort'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <noscript><button class="ttd-btn" type="submit"><?php esc_html_e('Apply', 'topten'); ?></button></noscript>
                        </form>
                    </div>

                    <?php if (!$cards) : ?>
                        <div class="ttd-empty">
                            <h2><?php esc_html_e('No businesses match these filters', 'topten'); ?></h2>
                            <p><?php esc_html_e('Try a different category or location, or clear the filters to see every business.', 'topten'); ?></p>
                            <a class="ttd-btn ttd-btn--dark" href="<?php echo esc_url($base); ?>"><?php esc_html_e('Clear filters', 'topten'); ?></a>
                        </div>
                    <?php else : ?>
                        <ol class="ttd-list">
                            <?php foreach ($cards as $c) :
                                $row = $c['row']; ?>
                                <li class="ttd-card<?php echo $c['rank'] <= 3 ? ' is-top' : ''; ?>" data-ttd-id="<?php echo (int) $row['id']; ?>">
                                    <a class="ttd-card__media" href="<?php echo esc_url($c['url']); ?>" tabindex="-1" aria-hidden="true">
                                        <?php echo $c['image'] ? $c['image'] : '<span class="ttd-card__ph">' . ttd_icon('place') . '</span>'; ?>
                                        <span class="ttd-rank"><?php echo (int) $c['rank']; ?></span>
                                        <?php if ($row['featured']) : ?><span class="ttd-badge"><?php echo ttd_icon('award'); ?><?php esc_html_e('Featured', 'topten'); ?></span><?php endif; ?>
                                    </a>

                                    <div class="ttd-card__body">
                                        <<?php echo $card_tag; ?> class="ttd-card__title">
                                            <a href="<?php echo esc_url($c['url']); ?>"><span class="screen-reader-text"><?php echo esc_html(sprintf(__('Rank %d:', 'topten'), $c['rank'])); ?> </span><?php echo esc_html($c['title']); ?></a>
                                        </<?php echo $card_tag; ?>>

                                        <div class="ttd-rating">
                                            <?php echo topten_bubbles($row['rating'], $row['count']); ?>
                                            <?php if ($row['count'] > 0) : ?>
                                                <strong><?php echo esc_html(number_format_i18n($row['rating'], 1)); ?></strong>
                                                <span><?php echo esc_html(sprintf(_n('%s review', '%s reviews', $row['count'], 'topten'), number_format_i18n($row['count']))); ?></span>
                                            <?php else : ?>
                                                <span><?php esc_html_e('No reviews yet', 'topten'); ?></span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="ttd-meta">
                                            <?php foreach (array_slice($c['terms'], 0, 2) as $t) : ?>
                                                <a class="ttd-tag" href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $t->slug])); ?>"><?php echo esc_html($t->name); ?></a>
                                            <?php endforeach; ?>
                                            <?php if (isset($row['distance'])) : ?>
                                                <strong class="ttd-meta__dist"><?php echo esc_html(ttd_format_km($row['distance'])); ?></strong>
                                            <?php endif; ?>
                                            <?php if ($c['location'] !== '') : ?>
                                                <span class="ttd-meta__loc"><?php echo ttd_icon('pin'); ?><?php echo esc_html($c['location']); ?></span>
                                            <?php endif; ?>
                                            <?php if ($c['vendor'] !== '') : ?>
                                                <span><?php echo esc_html(sprintf(__('By %s', 'topten'), $c['vendor'])); ?></span>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($c['desc'] !== '') : ?>
                                            <p class="ttd-desc"><?php echo esc_html($c['desc']); ?></p>
                                        <?php endif; ?>
                                    </div>

                                    <div class="ttd-card__aside">
                                        <?php if ($c['price'] !== '' && is_scalar($c['price'])) : ?>
                                            <div class="ttd-price">
                                                <small><?php esc_html_e('From', 'topten'); ?></small>
                                                <strong><?php echo esc_html($a['currency'] . (is_numeric($c['price']) ? number_format_i18n((float) $c['price']) : $c['price'])); ?></strong>
                                            </div>
                                        <?php endif; ?>
                                        <a class="ttd-btn ttd-btn--dark" href="<?php echo esc_url($c['url']); ?>"><?php esc_html_e('View details', 'topten'); ?></a>
                                        <a class="ttd-review-link" href="<?php echo esc_url($c['url']); ?>#reviews"><?php esc_html_e('Write a review', 'topten'); ?></a>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ol>

                        <?php if ($pages > 1) : ?>
                            <nav class="ttd-pages" aria-label="<?php esc_attr_e('Pages', 'topten'); ?>">
                                <?php if ($page > 1) : ?>
                                    <a href="<?php echo esc_url(ttd_url($base, ['tt_pg' => $page - 1])); ?>" aria-label="<?php esc_attr_e('Previous page', 'topten'); ?>">‹</a>
                                <?php endif; ?>
                                <?php for ($n = 1; $n <= $pages; $n++) : ?>
                                    <?php if ($n === $page) : ?>
                                        <span aria-current="page"><?php echo (int) $n; ?></span>
                                    <?php else : ?>
                                        <a href="<?php echo esc_url(ttd_url($base, ['tt_pg' => $n > 1 ? $n : ''])); ?>"><?php echo (int) $n; ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                <?php if ($page < $pages) : ?>
                                    <a href="<?php echo esc_url(ttd_url($base, ['tt_pg' => $page + 1])); ?>" aria-label="<?php esc_attr_e('Next page', 'topten'); ?>">›</a>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                </main>
            </div>
        </div>

        <?php if ($big_hero) : ?>
            <section class="ttd-section" aria-labelledby="ttd-how">
                <div class="ttd-wrap">
                    <div class="ttd-section__head">
                        <h2 class="ttd-section__title" id="ttd-how"><?php esc_html_e('Why trust our Top 10 rankings', 'topten'); ?></h2>
                    </div>
                    <div class="ttd-how">
                        <div class="ttd-how__item">
                            <span class="ttd-how__icon"><?php echo ttd_icon('check'); ?></span>
                            <h3><?php esc_html_e('Real reviews only', 'topten'); ?></h3>
                            <p><?php esc_html_e('Every ranking comes from approved reviews written by real customers.', 'topten'); ?></p>
                        </div>
                        <div class="ttd-how__item">
                            <span class="ttd-how__icon"><?php echo ttd_icon('scale'); ?></span>
                            <h3><?php esc_html_e('Fair scoring', 'topten'); ?></h3>
                            <p><?php esc_html_e('We weigh the rating by the number of reviews, so a few lucky scores can’t top the list.', 'topten'); ?></p>
                        </div>
                        <div class="ttd-how__item">
                            <span class="ttd-how__icon"><?php echo ttd_icon('refresh'); ?></span>
                            <h3><?php esc_html_e('Always up to date', 'topten'); ?></h3>
                            <p><?php esc_html_e('Rankings refresh as soon as new reviews come in.', 'topten'); ?></p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="ttd-section">
                <div class="ttd-wrap">
                    <div class="ttd-cta">
                        <div>
                            <h2><?php esc_html_e('Own a business? Get it ranked.', 'topten'); ?></h2>
                            <p><?php esc_html_e('List your business, collect reviews and climb to the Top 10.', 'topten'); ?></p>
                        </div>
                        <a class="ttd-btn ttd-btn--dark" href="<?php echo esc_url($submit_url); ?>"><?php echo ttd_icon('plus'); ?><?php esc_html_e('Add your business', 'topten'); ?></a>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
});
