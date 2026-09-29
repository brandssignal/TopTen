<?php
/**
 * TopTen directory page (Yelp-style):
 * header with search, category menu, filters sidebar, ranked results and a map.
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
 *   header       "yes" (default) shows logo, search and account links. "no" hides them.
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

const TTD_PARAMS = ['tt_q', 'tt_loc', 'tt_cat', 'tt_rating', 'tt_sort', 'tt_featured', 'tt_reviewed'];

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
    if ($f['loc'] !== '') {
        $meta_query[] = ['key' => 'hp_location', 'value' => $f['loc'], 'compare' => 'LIKE'];
    }
    if ($f['featured']) {
        $meta_query[] = ['key' => 'hp_featured', 'value' => ['', '0'], 'compare' => 'NOT IN'];
    }
    if ($meta_query) {
        $args['meta_query'] = $meta_query;
    }

    $ids = get_posts($args);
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
    ];
    $key = isset($sorters[$f['sort']]) ? $sorters[$f['sort']] : $sorters['recommended'];

    usort($rows, function ($a, $b) use ($key) {
        return $key($b) <=> $key($a);
    });

    return $rows;
}

/* ---------- Helpers ---------- */

function ttd_icon($name) {
    $icons = [
        'search'  => '<path d="m21 21-4.3-4.3"/><circle cx="11" cy="11" r="7"/>',
        'pin'     => '<path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        'place'   => '<path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6"/>',
        'plus'    => '<path d="M12 5v14M5 12h14"/>',
    ];
    return '<svg class="ttd-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . (isset($icons[$name]) ? $icons[$name] : '') . '</svg>';
}

function ttd_stars($rating, $count) {
    $fill  = round(max(0, min(5, $rating)) / 5 * 100, 1);
    $label = $count > 0 ? sprintf(__('Rated %s out of 5', 'topten'), number_format_i18n($rating, 1)) : __('No reviews yet', 'topten');
    return '<span class="ttd-stars" style="--ttd-fill:' . esc_attr($fill) . '%" role="img" aria-label="' . esc_attr($label) . '"></span>';
}

function ttd_listing($id, $price_key) {
    $vendor_id = (int) wp_get_post_parent_id($id);
    $terms     = wp_get_post_terms($id, 'hp_listing_category');
    $content   = wp_strip_all_tags(strip_shortcodes(get_post_field('post_content', $id)));

    return [
        'url'      => get_permalink($id),
        'title'    => get_the_title($id),
        'image'    => has_post_thumbnail($id) ? get_the_post_thumbnail($id, 'medium', ['loading' => 'lazy', 'alt' => '']) : '',
        'location' => (string) get_post_meta($id, 'hp_location', true),
        'lat'      => get_post_meta($id, 'hp_latitude', true),
        'lng'      => get_post_meta($id, 'hp_longitude', true),
        'price'    => get_post_meta($id, $price_key, true),
        'desc'     => wp_trim_words($content, 30, '…'),
        'terms'    => is_wp_error($terms) ? [] : $terms,
        'vendor'   => ($vendor_id && get_post_type($vendor_id) === 'hp_vendor') ? get_the_title($vendor_id) : '',
    ];
}

/* ---------- Assets ---------- */

function ttd_enqueue($with_map) {
    if ($with_map) {
        wp_enqueue_style('leaflet', 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css', [], '1.9.4');
        wp_enqueue_script('leaflet', 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js', [], '1.9.4', true);
    }
    wp_register_script('topten-directory', false, $with_map ? ['leaflet'] : [], '1.0', true);
    wp_enqueue_script('topten-directory');
    wp_add_inline_script('topten-directory', <<<'JS'
(function () {
  document.querySelectorAll('.ttd-autosubmit').forEach(function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });

  var filters = document.querySelector('.ttd-filters');
  if (filters && window.matchMedia('(max-width: 800px)').matches) { filters.removeAttribute('open'); }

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
    .ttd{--ttd-accent:#4338ca;--ttd-accent-soft:#eef2ff;--ttd-star:#f5a300;--ttd-ink:#111827;--ttd-muted:#6b7280;--ttd-line:#e5e7eb;--ttd-bg:#f8f9fb;
         container:ttd/inline-size;color:var(--ttd-ink);background:var(--ttd-bg)}
    .ttd--bleed{width:100vw;max-width:100vw;margin-inline:calc(50% - 50vw)}
    .ttd *{box-sizing:border-box}
    .ttd a{color:inherit}
    .ttd .ttd-i{width:1.1em;height:1.1em;flex:none}
    .ttd :focus-visible{outline:2px solid var(--ttd-accent);outline-offset:2px}

    /* Header */
    .ttd-top{display:flex;align-items:center;gap:1.5rem;padding:1rem clamp(1rem,2.5vw,2rem);background:#fff}
    .ttd-logo{font-size:1.6rem;font-weight:800;letter-spacing:-.02em;text-decoration:none;white-space:nowrap}
    .ttd-logo img{max-height:44px;width:auto;display:block}
    .ttd-search{flex:1;max-width:760px;display:flex;align-items:stretch;border-radius:10px;background:#fff;box-shadow:0 1px 3px rgba(17,24,39,.14),0 0 0 1px rgba(17,24,39,.06)}
    .ttd-search input{flex:1;min-width:0;border:0!important;background:transparent;padding:.85rem 1rem;font:inherit;font-size:1rem;color:var(--ttd-ink);box-shadow:none!important}
    .ttd-search input:focus{outline:none}
    .ttd-search .ttd-search__loc{border-inline-start:1px solid var(--ttd-line)!important}
    .ttd-search button{border:0;background:var(--ttd-accent);color:#fff;padding:0 1.25rem;border-start-end-radius:10px;border-end-end-radius:10px;cursor:pointer;display:grid;place-items:center}
    .ttd-search button .ttd-i{width:1.35rem;height:1.35rem}
    .ttd-account{display:flex;align-items:center;gap:.75rem;margin-inline-start:auto;white-space:nowrap}
    .ttd-account a{text-decoration:none;font-weight:600}
    .ttd-btn{display:inline-flex;align-items:center;justify-content:center;gap:.35rem;padding:.6rem 1.1rem;border-radius:999px;font:inherit;font-weight:600;text-decoration:none;border:1px solid var(--ttd-line);background:#fff;cursor:pointer;white-space:nowrap}
    .ttd-btn:hover{border-color:#cbd5e1}
    .ttd-btn--primary{background:var(--ttd-accent);border-color:var(--ttd-accent);color:#fff!important}
    .ttd-btn--primary:hover{filter:brightness(1.1)}

    /* Category menu */
    .ttd-cats{display:flex;flex-wrap:wrap;gap:.25rem 1.75rem;padding:0 clamp(1rem,2.5vw,2rem) .9rem;background:#fff;border-block-end:1px solid var(--ttd-line)}
    .ttd-cats__item{position:relative}
    .ttd-cats__item>a{display:inline-flex;align-items:center;gap:.3rem;padding:.35rem 0;text-decoration:none;font-weight:500}
    .ttd-cats__item>a:hover,.ttd-cats__item.is-current>a{color:var(--ttd-accent)}
    .ttd-cats__menu{position:absolute;z-index:500;inset-block-start:100%;inset-inline-start:-.75rem;min-width:220px;padding:.5rem;background:#fff;border:1px solid var(--ttd-line);border-radius:10px;box-shadow:0 12px 32px rgba(17,24,39,.12);display:none}
    .ttd-cats__item:hover .ttd-cats__menu,.ttd-cats__item:focus-within .ttd-cats__menu{display:block}
    .ttd-cats__menu a{display:block;padding:.5rem .75rem;border-radius:6px;text-decoration:none}
    .ttd-cats__menu a:hover{background:var(--ttd-accent-soft)}

    /* Layout: sidebar | results | map */
    .ttd-layout{display:grid;grid-template-columns:260px minmax(0,1fr) minmax(300px,34%);grid-template-areas:"side main map";align-items:start}
    .ttd--nomap .ttd-layout{grid-template-columns:260px minmax(0,1fr);grid-template-areas:"side main"}
    .ttd-side{grid-area:side;padding:1.5rem clamp(1rem,1.5vw,1.5rem)}
    .ttd-main{grid-area:main;padding:1.5rem clamp(1rem,1.5vw,1.5rem);min-width:0;container:ttdmain/inline-size}
    .ttd-mapwrap{grid-area:map;position:sticky;top:0;height:100vh;border-inline-start:1px solid var(--ttd-line)}
    .admin-bar .ttd-mapwrap{top:32px;height:calc(100vh - 32px)}
    #ttd-map{width:100%;height:100%;background:#eef1f4}

    /* Filters */
    .ttd-filters{background:#fff;border:1px solid var(--ttd-line);border-radius:14px;padding:1.1rem 1.1rem .25rem}
    .ttd-filters summary{list-style:none;cursor:pointer;display:flex;justify-content:space-between;align-items:baseline;gap:.5rem;padding-block-end:.9rem}
    .ttd-filters summary::-webkit-details-marker{display:none}
    .ttd-filters__title{font-size:1.1rem;font-weight:700}
    .ttd-filters__summary{color:var(--ttd-muted);font-size:.9rem}
    .ttd-clear{font-size:.9rem;color:var(--ttd-accent)!important;text-decoration:none}
    .ttd-group{padding-block:1rem;border-block-start:1px solid var(--ttd-line);margin:0}
    .ttd-group h3{font-size:1rem;font-weight:700;margin:0 0 .75rem}
    .ttd-seg{display:flex;border:1px solid var(--ttd-line);border-radius:999px;overflow:hidden}
    .ttd-seg a{flex:1;text-align:center;padding:.45rem .2rem;text-decoration:none;font-size:.88rem;font-weight:600}
    .ttd-seg a+a{border-inline-start:1px solid var(--ttd-line)}
    .ttd-seg a:hover{background:#f9fafb}
    .ttd-seg a.is-on{background:var(--ttd-accent-soft);color:var(--ttd-accent)}
    .ttd-check{display:flex;align-items:center;gap:.6rem;padding:.3rem 0;cursor:pointer}
    .ttd-check input{width:18px;height:18px;accent-color:var(--ttd-accent);margin:0}
    .ttd-chips{display:flex;flex-wrap:wrap;gap:.5rem}
    .ttd-chip{display:inline-block;padding:.35rem .8rem;border:1px solid var(--ttd-line);border-radius:999px;font-size:.88rem;text-decoration:none;background:#fff}
    .ttd-chip:hover{border-color:#cbd5e1}
    .ttd-chip.is-on{background:var(--ttd-accent-soft);border-color:#c7d2fe;color:var(--ttd-accent);font-weight:600}

    /* Results header */
    .ttd-crumbs{display:flex;flex-wrap:wrap;gap:.4rem;font-size:.9rem;color:var(--ttd-muted);margin-block-end:.4rem}
    .ttd-crumbs a{text-decoration:none;font-weight:600;color:var(--ttd-ink)}
    .ttd-crumbs a:hover{text-decoration:underline}
    .ttd-head{display:flex;justify-content:space-between;align-items:flex-start;gap:1.5rem;margin-block-end:1.25rem}
    .ttd-h1{font-size:clamp(1.4rem,2.2vw,2rem);line-height:1.2;font-weight:800;letter-spacing:-.015em;margin:0}
    .ttd-count{margin:.35rem 0 0;color:var(--ttd-muted)}
    .ttd-sort{display:flex;align-items:center;gap:.4rem;white-space:nowrap;background:#fff;border:1px solid var(--ttd-line);border-radius:999px;padding:.2rem .4rem .2rem .9rem}
    .ttd-sort select{font:inherit;font-weight:700;border:0;background:transparent;padding:.3rem;cursor:pointer;color:var(--ttd-ink)}

    /* Horizontal cards */
    .ttd-list{list-style:none;margin:0;padding:0;display:grid;gap:1rem}
    .ttd-card{display:grid;grid-template-columns:184px minmax(0,1fr) auto;gap:1.25rem;align-items:center;padding:1rem;background:#fff;border:1px solid var(--ttd-line);border-radius:16px;box-shadow:0 1px 2px rgba(17,24,39,.04);transition:box-shadow .2s,border-color .2s}
    .ttd-card:hover{border-color:#d1d5db;box-shadow:0 8px 24px rgba(17,24,39,.08)}
    .ttd-card__media{position:relative;display:block;width:184px;aspect-ratio:4/3;border-radius:12px;overflow:hidden;background:#f3f4f6;color:#cbd5e1}
    .ttd-card__media img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .3s}
    .ttd-card:hover .ttd-card__media img{transform:scale(1.04)}
    .ttd-card__ph{width:100%;height:100%;display:grid;place-items:center}
    .ttd-card__ph .ttd-i{width:48px;height:48px}
    .ttd-rank{position:absolute;inset-block-start:8px;inset-inline-start:8px;min-width:32px;height:32px;padding:0 8px;display:grid;place-items:center;border-radius:999px;background:rgba(17,24,39,.8);color:#fff;font-weight:800;font-size:.95rem;font-variant-numeric:tabular-nums}
    .ttd-card:nth-child(-n+3) .ttd-rank{background:var(--ttd-star);color:#111827}
    .ttd-badge{position:absolute;inset-block-end:8px;inset-inline-start:8px;padding:.15rem .6rem;border-radius:999px;background:var(--ttd-accent);color:#fff;font-size:.72rem;font-weight:700}
    .ttd-card__head{display:flex;flex-wrap:wrap;align-items:baseline;gap:.3rem .8rem;margin-block-end:.35rem}
    .ttd-card__title{font-size:1.2rem;line-height:1.3;font-weight:700;margin:0}
    .ttd-card__title a{text-decoration:none}
    .ttd-card__title a:hover{color:var(--ttd-accent)}
    .ttd-tag{color:var(--ttd-accent)!important;font-size:.88rem;text-decoration:none}
    .ttd-tag::before{content:"#";opacity:.6;margin-inline-end:1px}
    .ttd-tag:hover{text-decoration:underline}
    .ttd-desc{margin:0 0 .55rem;color:var(--ttd-muted);display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;line-height:1.5}
    .ttd-meta{display:flex;flex-wrap:wrap;align-items:center;gap:.35rem 1.1rem;font-size:.9rem;color:var(--ttd-muted)}
    .ttd-meta__loc{display:inline-flex;align-items:center;gap:.3rem}
    .ttd-rating{display:inline-flex;align-items:center;gap:.35rem}
    .ttd-rating strong{color:var(--ttd-ink)}
    .ttd-stars{position:relative;display:inline-block;line-height:1;letter-spacing:2px;color:#d1d5db}
    .ttd-stars::before{content:"\2605\2605\2605\2605\2605"}
    .ttd-stars::after{content:"\2605\2605\2605\2605\2605";position:absolute;inset-block-start:0;inset-inline-start:0;width:var(--ttd-fill);overflow:hidden;white-space:nowrap;color:var(--ttd-star)}
    .ttd-card__aside{display:flex;flex-direction:column;align-items:flex-end;gap:.75rem;text-align:end}
    .ttd-price small{display:block;color:var(--ttd-muted);font-size:.85rem}
    .ttd-price strong{font-size:1.2rem}

    /* Empty & pagination */
    .ttd-empty{padding:3rem 1.5rem;text-align:center;background:#fff;border:1px dashed var(--ttd-line);border-radius:14px}
    .ttd-empty h2{font-size:1.25rem;margin:0 0 .5rem}
    .ttd-empty p{color:var(--ttd-muted);margin:0 0 1.25rem}
    .ttd-pages{display:flex;flex-wrap:wrap;justify-content:center;gap:.4rem;margin-block-start:1.75rem}
    .ttd-pages a,.ttd-pages span{min-width:40px;height:40px;padding:0 .75rem;display:inline-grid;place-items:center;border:1px solid var(--ttd-line);border-radius:999px;text-decoration:none;font-weight:600;background:#fff}
    .ttd-pages span[aria-current]{background:var(--ttd-accent);border-color:var(--ttd-accent);color:#fff}

    /* Map pins */
    .ttd-pin{background:none;border:0}
    .ttd-pin span{display:grid;place-items:center;width:30px;height:30px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);background:#4338ca;border:2px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.3);transition:transform .15s}
    .ttd-pin b{transform:rotate(45deg);color:#fff;font:700 13px/1 system-ui,sans-serif}
    .ttd-pin.is-featured span{background:#f5a300}
    .ttd-pin.is-featured b{color:#111827}
    .ttd-pin.is-active span{transform:rotate(-45deg) scale(1.25)}
    .leaflet-popup-content a{font-weight:700;color:#4338ca;text-decoration:none}

    /* Responsive: based on the space the page actually has, not the screen size */
    @container ttd (max-width:1150px){
      .ttd-layout{grid-template-columns:240px minmax(0,1fr);grid-template-areas:"side map" "side main"}
      .ttd-mapwrap{position:relative;top:auto!important;height:300px!important;border-inline-start:0;border-block-end:1px solid var(--ttd-line)}
    }
    @container ttd (max-width:760px){
      .ttd-top{flex-wrap:wrap;gap:.75rem}
      .ttd-search{order:3;flex-basis:100%;max-width:none}
      .ttd-layout,.ttd--nomap .ttd-layout{grid-template-columns:minmax(0,1fr);grid-template-areas:"side" "map" "main"}
      .ttd-side{padding-block-end:0}
      .ttd-mapwrap{height:240px!important}
      .ttd-head{flex-direction:column;gap:.75rem}
    }
    @container ttdmain (max-width:640px){
      .ttd-card{grid-template-columns:120px minmax(0,1fr);gap:.9rem;align-items:start}
      .ttd-card__media{width:120px}
      .ttd-card__aside{grid-column:1/-1;flex-direction:row;justify-content:space-between;align-items:center;text-align:start}
      .ttd-card__title{font-size:1.05rem}
      .ttd-desc{-webkit-line-clamp:1}
    }
    @media (prefers-reduced-motion:reduce){.ttd *{transition:none!important}}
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
        'header'      => 'yes',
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
    ];
    if ($f['cat'] === 'all') {
        $f['cat'] = '';
    }
    $all_cats = $a['category'] !== '' ? 'all' : '';  // lets visitors leave a default category
    $page = max(1, (int) ttd_param('tt_pg', '1'));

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
    $heading    = $where !== ''
        ? sprintf(__('Top %1$d Best %2$s Near %3$s – With Real Reviews', 'topten'), $per_page, $what, $where)
        : sprintf(__('Top %1$d Best %2$s – With Real Reviews', 'topten'), $per_page, $what);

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

    $active_filters = (int) ($f['rating'] !== '') + (int) $f['featured'] + (int) $f['reviewed'] + (int) ($f['cat'] !== '');

    $points = [];
    $cards  = [];
    foreach ($shown as $i => $row) {
        $data         = ttd_listing($row['id'], $price_key);
        $data['row']  = $row;
        $data['rank'] = $offset + $i + 1;
        $cards[]      = $data;
        if (is_numeric($data['lat']) && is_numeric($data['lng'])) {
            $points[] = [
                'id'       => $row['id'],
                'n'        => $data['rank'],
                'lat'      => (float) $data['lat'],
                'lng'      => (float) $data['lng'],
                'title'    => $data['title'],
                'url'      => $data['url'],
                'featured' => $row['featured'],
            ];
        }
    }

    ttd_enqueue($with_map);

    ob_start();
    ttd_print_styles();
    ?>
    <div class="ttd<?php echo $with_map ? '' : ' ttd--nomap'; ?><?php echo $a['fullwidth'] !== 'no' ? ' ttd--bleed' : ''; ?>">

        <?php if ($a['header'] !== 'no') : ?>
            <header class="ttd-top">
                <a class="ttd-logo" href="<?php echo esc_url(home_url('/')); ?>">
                    <?php
                    $logo_id = get_theme_mod('custom_logo');
                    echo $logo_id
                        ? wp_get_attachment_image($logo_id, 'medium', false, ['alt' => get_bloginfo('name')])
                        : esc_html(get_bloginfo('name'));
                    ?>
                </a>

                <form class="ttd-search" role="search" method="get" action="<?php echo esc_url($base); ?>">
                    <label class="screen-reader-text" for="ttd-q"><?php esc_html_e('What are you looking for?', 'topten'); ?></label>
                    <input id="ttd-q" type="search" name="tt_q" value="<?php echo esc_attr($f['q']); ?>" placeholder="<?php esc_attr_e('Spas, clinics, hotels, restaurants…', 'topten'); ?>">
                    <label class="screen-reader-text" for="ttd-loc"><?php esc_html_e('Location', 'topten'); ?></label>
                    <input id="ttd-loc" class="ttd-search__loc" type="text" name="tt_loc" value="<?php echo esc_attr($f['loc']); ?>" placeholder="<?php echo esc_attr($a['city'] !== '' ? $a['city'] : __('City or area', 'topten')); ?>">
                    <?php if ($f['cat'] !== '') : ?>
                        <input type="hidden" name="tt_cat" value="<?php echo esc_attr($f['cat']); ?>">
                    <?php endif; ?>
                    <button type="submit" aria-label="<?php esc_attr_e('Search', 'topten'); ?>"><?php echo ttd_icon('search'); ?></button>
                </form>

                <nav class="ttd-account" aria-label="<?php esc_attr_e('Account', 'topten'); ?>">
                    <a class="ttd-btn" href="<?php echo esc_url(home_url('/submit-listing/')); ?>"><?php echo ttd_icon('plus'); ?><?php esc_html_e('Add a business', 'topten'); ?></a>
                    <?php if (is_user_logged_in()) : ?>
                        <a href="<?php echo esc_url(home_url('/account/')); ?>"><?php echo esc_html(wp_get_current_user()->display_name); ?></a>
                    <?php else : ?>
                        <a href="<?php echo esc_url(wp_login_url($base)); ?>"><?php esc_html_e('Log in', 'topten'); ?></a>
                        <?php if (get_option('users_can_register')) : ?>
                            <a class="ttd-btn ttd-btn--primary" href="<?php echo esc_url(wp_registration_url()); ?>"><?php esc_html_e('Sign up', 'topten'); ?></a>
                        <?php endif; ?>
                    <?php endif; ?>
                </nav>
            </header>

            <?php if ($top_terms) : ?>
                <nav class="ttd-cats" aria-label="<?php esc_attr_e('Categories', 'topten'); ?>">
                    <?php foreach (array_slice($top_terms, 0, 8) as $t) :
                        $children   = get_terms(['taxonomy' => 'hp_listing_category', 'parent' => $t->term_id, 'hide_empty' => false]);
                        $children   = is_wp_error($children) ? [] : $children;
                        $is_current = $term && ($term->term_id === $t->term_id || $term->parent === $t->term_id);
                        ?>
                        <div class="ttd-cats__item<?php echo $is_current ? ' is-current' : ''; ?>">
                            <a href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $t->slug])); ?>">
                                <?php echo esc_html($t->name); ?><?php echo $children ? ttd_icon('chevron') : ''; ?>
                            </a>
                            <?php if ($children) : ?>
                                <div class="ttd-cats__menu">
                                    <?php foreach ($children as $child) : ?>
                                        <a href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $child->slug])); ?>"><?php echo esc_html($child->name); ?></a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>

        <div class="ttd-layout">

            <aside class="ttd-side">
                <details class="ttd-filters" open>
                    <summary>
                        <span>
                            <span class="ttd-filters__title"><?php echo $active_filters ? esc_html(sprintf(_n('%d filter', '%d filters', $active_filters, 'topten'), $active_filters)) : esc_html__('Filters', 'topten'); ?></span>
                            <?php if ($term) : ?><br><span class="ttd-filters__summary"><?php echo esc_html($term->name); ?></span><?php endif; ?>
                        </span>
                        <?php if ($active_filters) : ?>
                            <a class="ttd-clear" href="<?php echo esc_url(add_query_arg(urlencode_deep(array_filter(['tt_q' => $f['q'], 'tt_loc' => $f['loc'], 'tt_cat' => $all_cats])), $base)); ?>"><?php esc_html_e('Clear all', 'topten'); ?></a>
                        <?php endif; ?>
                    </summary>

                    <div class="ttd-group">
                        <h3><?php esc_html_e('Rating', 'topten'); ?></h3>
                        <div class="ttd-seg">
                            <?php foreach (['' => __('Any', 'topten'), '3' => '3+', '4' => '4+', '4.5' => '4.5+'] as $value => $label) : ?>
                                <a class="<?php echo $f['rating'] === (string) $value ? 'is-on' : ''; ?>" href="<?php echo esc_url(ttd_url($base, ['tt_rating' => $value])); ?>"><?php echo esc_html($label); ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <form class="ttd-group" method="get" action="<?php echo esc_url($base); ?>">
                        <h3><?php esc_html_e('Suggested', 'topten'); ?></h3>
                        <?php foreach (['tt_q', 'tt_loc', 'tt_cat', 'tt_rating', 'tt_sort'] as $keep) :
                            $value = $keep === 'tt_cat' ? $f['cat'] : ttd_param($keep);
                            if ($value !== '') : ?>
                                <input type="hidden" name="<?php echo esc_attr($keep); ?>" value="<?php echo esc_attr($value); ?>">
                            <?php endif;
                        endforeach; ?>
                        <label class="ttd-check"><input class="ttd-autosubmit" type="checkbox" name="tt_reviewed" value="1" <?php checked($f['reviewed']); ?>> <?php esc_html_e('Has reviews', 'topten'); ?></label>
                        <label class="ttd-check"><input class="ttd-autosubmit" type="checkbox" name="tt_featured" value="1" <?php checked($f['featured']); ?>> <?php esc_html_e('Featured', 'topten'); ?></label>
                        <noscript><button class="ttd-btn" type="submit"><?php esc_html_e('Apply', 'topten'); ?></button></noscript>
                    </form>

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
                         data-center="<?php echo esc_attr($a['center']); ?>"></div>
                </div>
            <?php endif; ?>

            <main class="ttd-main">
                <nav class="ttd-crumbs" aria-label="<?php esc_attr_e('Breadcrumb', 'topten'); ?>">
                    <a href="<?php echo esc_url(add_query_arg(urlencode_deep(array_filter(['tt_q' => $f['q'], 'tt_loc' => $f['loc'], 'tt_cat' => $all_cats])), $base)); ?>"><?php esc_html_e('All categories', 'topten'); ?></a>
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
                        <h1 class="ttd-h1"><?php echo esc_html($heading); ?></h1>
                        <p class="ttd-count"><?php echo esc_html(sprintf(_n('%s business', '%s businesses', $total, 'topten'), number_format_i18n($total))); ?></p>
                    </div>
                    <form class="ttd-sort" method="get" action="<?php echo esc_url($base); ?>">
                        <?php foreach (TTD_PARAMS as $keep) :
                            if ($keep === 'tt_sort') {
                                continue;
                            }
                            $value = $keep === 'tt_cat' ? $f['cat'] : ttd_param($keep);
                            if ($value !== '') : ?>
                                <input type="hidden" name="<?php echo esc_attr($keep); ?>" value="<?php echo esc_attr($value); ?>">
                            <?php endif;
                        endforeach; ?>
                        <label for="ttd-sort"><?php esc_html_e('Sort:', 'topten'); ?></label>
                        <select id="ttd-sort" class="ttd-autosubmit" name="tt_sort">
                            <?php foreach ([
                                'recommended' => __('Recommended', 'topten'),
                                'rating'      => __('Highest rated', 'topten'),
                                'reviews'     => __('Most reviewed', 'topten'),
                                'newest'      => __('Newest', 'topten'),
                            ] as $value => $label) : ?>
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
                        <a class="ttd-btn ttd-btn--primary" href="<?php echo esc_url($base); ?>"><?php esc_html_e('Clear filters', 'topten'); ?></a>
                    </div>
                <?php else : ?>
                    <ol class="ttd-list">
                        <?php foreach ($cards as $c) :
                            $row = $c['row']; ?>
                            <li class="ttd-card" data-ttd-id="<?php echo (int) $row['id']; ?>">
                                <a class="ttd-card__media" href="<?php echo esc_url($c['url']); ?>" tabindex="-1" aria-hidden="true">
                                    <?php echo $c['image'] ? $c['image'] : '<span class="ttd-card__ph">' . ttd_icon('place') . '</span>'; ?>
                                    <span class="ttd-rank"><?php echo (int) $c['rank']; ?></span>
                                    <?php if ($row['featured']) : ?><span class="ttd-badge"><?php esc_html_e('Featured', 'topten'); ?></span><?php endif; ?>
                                </a>

                                <div class="ttd-card__body">
                                    <div class="ttd-card__head">
                                        <h2 class="ttd-card__title">
                                            <a href="<?php echo esc_url($c['url']); ?>"><span class="screen-reader-text"><?php echo esc_html(sprintf(__('Rank %d:', 'topten'), $c['rank'])); ?> </span><?php echo esc_html($c['title']); ?></a>
                                        </h2>
                                        <?php foreach (array_slice($c['terms'], 0, 2) as $t) : ?>
                                            <a class="ttd-tag" href="<?php echo esc_url(ttd_url($base, ['tt_cat' => $t->slug])); ?>"><?php echo esc_html($t->name); ?></a>
                                        <?php endforeach; ?>
                                    </div>

                                    <?php if ($c['desc'] !== '') : ?>
                                        <p class="ttd-desc"><?php echo esc_html($c['desc']); ?></p>
                                    <?php endif; ?>

                                    <div class="ttd-meta">
                                        <?php if ($c['vendor'] !== '') : ?>
                                            <span><?php echo esc_html(sprintf(__('By %s', 'topten'), $c['vendor'])); ?></span>
                                        <?php endif; ?>
                                        <?php if ($c['location'] !== '') : ?>
                                            <span class="ttd-meta__loc"><?php echo ttd_icon('pin'); ?><?php echo esc_html($c['location']); ?></span>
                                        <?php endif; ?>
                                        <span class="ttd-rating">
                                            <?php echo ttd_stars($row['rating'], $row['count']); ?>
                                            <strong><?php echo esc_html(number_format_i18n($row['rating'], 1)); ?></strong>
                                            <span>(<?php echo esc_html(number_format_i18n($row['count'])); ?>)</span>
                                        </span>
                                    </div>
                                </div>

                                <div class="ttd-card__aside">
                                    <?php if ($c['price'] !== '' && is_scalar($c['price'])) : ?>
                                        <div class="ttd-price">
                                            <small><?php esc_html_e('From', 'topten'); ?></small>
                                            <strong><?php echo esc_html($a['currency'] . (is_numeric($c['price']) ? number_format_i18n((float) $c['price']) : $c['price'])); ?></strong>
                                        </div>
                                    <?php endif; ?>
                                    <a class="ttd-btn ttd-btn--primary" href="<?php echo esc_url($c['url']); ?>#reviews"><?php esc_html_e('Write a review', 'topten'); ?></a>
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
    <?php
    return ob_get_clean();
});
