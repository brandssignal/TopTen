<?php
/**
 * Top 10 ranking for HivePress listings.
 *
 * Usage:
 *   [top_ten category="spas"]
 *   [top_ten category="clinics" limit="10" min_reviews="5" title="Top 10 Clinics"]
 *
 * category    Category slug (or several, comma-separated). Empty = all categories.
 * limit       How many businesses to show (default 10, max 50).
 * min_reviews Weight "m" in the formula. Higher = businesses need more reviews
 *             before they can outrank well-established ones (default 5).
 * min_count   Minimum reviews a business needs to appear (default 0 = show all;
 *             listings without reviews are listed after reviewed ones).
 * title       Optional heading above the list.
 * price_field HivePress attribute name holding the price (default "price").
 *             Shown only if the listing has a value.
 * currency    Symbol shown before the price (default "$").
 *
 * Ranking uses a weighted (Bayesian) rating:
 *   score = (v / (v + m)) * R + (m / (v + m)) * C
 *   R = business average rating, v = its review count,
 *   m = min_reviews, C = average rating across the category.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------- Cache: results are cached, and refreshed whenever reviews or listings change ---------- */

function topten_cache_version() {
    return (int) get_option('topten_cache_version', 1);
}

function topten_flush_cache() {
    update_option('topten_cache_version', topten_cache_version() + 1, false);
}

function topten_maybe_flush_on_meta($meta_id, $object_id, $meta_key) {
    if (in_array($meta_key, ['hp_rating', 'hp_rating_count'], true)) {
        topten_flush_cache();
    }
}
add_action('added_post_meta', 'topten_maybe_flush_on_meta', 10, 3);
add_action('updated_post_meta', 'topten_maybe_flush_on_meta', 10, 3);
add_action('deleted_post_meta', 'topten_maybe_flush_on_meta', 10, 3);

add_action('transition_post_status', function ($new_status, $old_status, $post) {
    if ($post->post_type === 'hp_listing' && $new_status !== $old_status) {
        topten_flush_cache();
    }
}, 10, 3);

// Any review added, approved, edited or deleted refreshes the ranking.
add_action('wp_insert_comment', 'topten_flush_cache');
add_action('edit_comment', 'topten_flush_cache');
add_action('deleted_comment', 'topten_flush_cache');
add_action('transition_comment_status', 'topten_flush_cache');

/* ---------- Review data ---------- */

/**
 * Reads ratings straight from approved HivePress reviews
 * (comment type "hp_review", star value in comment meta "hp_rating"),
 * and falls back to the listing's own hp_rating / hp_rating_count fields.
 * Returns [listing_id => ['rating' => float, 'count' => int]].
 */
function topten_collect_ratings($listing_ids) {
    global $wpdb;

    $data = [];
    if (!$listing_ids) {
        return $data;
    }

    $ids_sql = implode(',', array_map('intval', $listing_ids));

    $results = $wpdb->get_results(
        "SELECT c.comment_post_ID AS id,
                COUNT(*) AS cnt,
                AVG(CAST(cm.meta_value AS DECIMAL(4,2))) AS avg_rating
         FROM {$wpdb->comments} c
         INNER JOIN {$wpdb->commentmeta} cm
                 ON cm.comment_id = c.comment_ID AND cm.meta_key = 'hp_rating'
         WHERE c.comment_type = 'hp_review'
           AND c.comment_approved = '1'
           AND c.comment_post_ID IN ($ids_sql)
         GROUP BY c.comment_post_ID"
    );

    foreach ((array) $results as $r) {
        if ((int) $r->cnt > 0 && (float) $r->avg_rating > 0) {
            $data[(int) $r->id] = ['rating' => round((float) $r->avg_rating, 2), 'count' => (int) $r->cnt];
        }
    }

    update_meta_cache('post', $listing_ids);
    foreach ($listing_ids as $id) {
        if (isset($data[$id])) {
            continue;
        }
        $rating = (float) get_post_meta($id, 'hp_rating', true);
        $count  = (int) get_post_meta($id, 'hp_rating_count', true);
        if ($rating > 0 && $count > 0) {
            $data[$id] = ['rating' => $rating, 'count' => $count];
        }
    }

    return $data;
}

function topten_listing_ids($category) {
    $args = [
        'post_type'      => 'hp_listing',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ];

    if ($category !== '') {
        $args['tax_query'] = [[
            'taxonomy' => 'hp_listing_category',
            'field'    => 'slug',
            'terms'    => array_filter(array_map('trim', explode(',', $category))),
        ]];
    }

    return get_posts($args);
}

/* ---------- Ranking ---------- */

function topten_get_ranked($category, $limit, $min_reviews, $min_count, $use_cache = true) {
    $cache_key = 'topten_' . md5(implode('|', [
        'v3', $category, $limit, $min_reviews, $min_count, topten_cache_version(),
    ]));

    if ($use_cache) {
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }
    }

    $ids           = topten_listing_ids($category);
    $ratings       = topten_collect_ratings($ids);
    $rows          = [];
    $rating_sum    = 0;
    $reviews_total = 0;

    foreach ($ids as $id) {
        $r = isset($ratings[$id]) ? $ratings[$id] : ['rating' => 0, 'count' => 0];
        if ($r['count'] < $min_count) {
            continue;
        }
        $rows[] = [
            'id'       => $id,
            'rating'   => $r['rating'],
            'count'    => $r['count'],
            'featured' => (bool) get_post_meta($id, 'hp_featured', true),
            'date'     => get_post_time('U', true, $id),
        ];
        if ($r['count'] > 0) {
            $rating_sum    += $r['rating'] * $r['count'];
            $reviews_total += $r['count'];
        }
    }

    $category_avg = $reviews_total ? $rating_sum / $reviews_total : 0;
    $m            = max(0, $min_reviews);

    foreach ($rows as &$row) {
        $v = $row['count'];
        // Reviewed listings get the weighted score; listings without reviews go below them.
        $row['score'] = $v > 0
            ? ($v / ($v + $m)) * $row['rating'] + ($m / ($v + $m)) * $category_avg
            : -1;
    }
    unset($row);

    // Order: score, then featured first, then more reviews, then newest.
    usort($rows, function ($a, $b) {
        return [$b['score'], (int) $b['featured'], $b['count'], $b['date']]
           <=> [$a['score'], (int) $a['featured'], $a['count'], $a['date']];
    });

    $rows = array_slice($rows, 0, $limit);

    if ($use_cache) {
        set_transient($cache_key, $rows, HOUR_IN_SECONDS);
    }

    return $rows;
}

/* ---------- Bubble rating (shared with the directory page) ---------- */

/** Five rating bubbles, filled to the nearest half. */
function topten_bubbles($rating, $count = 1) {
    $rating = max(0, min(5, round((float) $rating * 2) / 2));
    $label  = $count > 0 ? sprintf(__('Rated %s out of 5', 'topten'), number_format_i18n($rating, 1)) : __('No reviews yet', 'topten');
    $out    = '<span class="tt-bubbles" role="img" aria-label="' . esc_attr($label) . '">';
    for ($i = 0; $i < 5; $i++) {
        $out .= '<span style="--f:' . (int) (max(0, min(1, $rating - $i)) * 100) . '%"></span>';
    }
    return $out . '</span>';
}

/* ---------- Debug report (admins only): [top_ten debug="1"] ---------- */

function topten_debug_report($category) {
    global $wpdb;

    $lines   = [];
    $lines[] = 'TopTen debug  |  category filter: ' . ($category === '' ? '(all)' : $category);
    $lines[] = '';

    $all = get_posts([
        'post_type'      => 'hp_listing',
        'post_status'    => 'any',
        'posts_per_page' => 50,
    ]);

    if (!$all) {
        $lines[] = 'No hp_listing posts found at all.';
    }

    foreach ($all as $p) {
        $terms = wp_get_post_terms($p->ID, 'hp_listing_category', ['fields' => 'slugs']);

        $counts = $wpdb->get_results($wpdb->prepare(
            "SELECT comment_type, comment_approved, COUNT(*) AS n
             FROM {$wpdb->comments} WHERE comment_post_ID = %d
             GROUP BY comment_type, comment_approved",
            $p->ID
        ));
        $comment_summary = [];
        foreach ((array) $counts as $c) {
            $type  = $c->comment_type === '' ? 'comment' : $c->comment_type;
            $state = $c->comment_approved === '1' ? 'approved' : ($c->comment_approved === '0' ? 'pending' : $c->comment_approved);
            $comment_summary[] = $type . '/' . $state . ': ' . $c->n;
        }

        $lines[] = sprintf('#%d  "%s"', $p->ID, $p->post_title);
        $lines[] = '   status: ' . $p->post_status
            . '   categories: ' . (is_wp_error($terms) || !$terms ? '(none)' : implode(', ', $terms));
        $lines[] = '   meta hp_rating: ' . var_export(get_post_meta($p->ID, 'hp_rating', true), true)
            . '   hp_rating_count: ' . var_export(get_post_meta($p->ID, 'hp_rating_count', true), true);
        $lines[] = '   comments: ' . ($comment_summary ? implode(' | ', $comment_summary) : '(none)');
        $lines[] = '';
    }

    $lines[] = 'Ranked result (no cache): ' . count(topten_get_ranked($category, 50, 5, 0, false)) . ' listing(s)';

    return '<pre dir="ltr" style="white-space:pre-wrap;text-align:left;font-size:12px;line-height:1.5;background:#f6f7f9;padding:1rem;border-radius:8px">'
        . esc_html(implode("\n", $lines)) . '</pre>';
}

/* ---------- Styles (printed once per page) ---------- */

function topten_print_styles() {
    static $printed = false;
    if ($printed) {
        return;
    }
    $printed = true;
    ?>
    <style>
    .topten{--tt-ink:#1a1a1a;--tt-muted:#5c5c5c;--tt-line:#e0e0e0;--tt-mint:#34e0a1;--tt-green:#00aa6c;margin-block:2rem;color:var(--tt-ink)}
    .topten__title{font-size:clamp(1.5rem,2.5vw,2rem);font-weight:800;letter-spacing:-.02em;margin-block-end:1.25rem}
    .topten__list{list-style:none;margin:0;padding:0;display:grid;gap:1rem}
    .topten__card{display:grid;grid-template-columns:200px minmax(0,1fr) auto;gap:1.5rem;align-items:center;padding:.85rem;background:#fff;border:1px solid var(--tt-line);border-radius:14px;transition:box-shadow .2s,border-color .2s}
    .topten__card:hover{border-color:transparent;box-shadow:0 4px 20px rgba(0,0,0,.12)}
    .topten__media{position:relative;display:block;width:200px;aspect-ratio:4/3;border-radius:10px;overflow:hidden;background:#f2f2f2}
    .topten__media img{display:block;width:100%;height:100%;object-fit:cover;transition:transform .35s}
    .topten__card:hover .topten__media img{transform:scale(1.05)}
    .topten__rank{position:absolute;inset-block-start:10px;inset-inline-start:10px;min-width:32px;height:32px;padding:0 8px;display:grid;place-items:center;border-radius:999px;background:var(--tt-ink);color:#fff;font-weight:800;font-size:.95rem;font-variant-numeric:tabular-nums;box-shadow:0 2px 6px rgba(0,0,0,.2)}
    .topten__card:nth-child(-n+3) .topten__rank{background:var(--tt-mint);color:var(--tt-ink)}
    .topten__featured{position:absolute;inset-block-end:10px;inset-inline-start:10px;padding:3px 10px;border-radius:999px;background:#fff;color:var(--tt-ink);font-size:.75rem;font-weight:700;box-shadow:0 1px 4px rgba(0,0,0,.15)}
    .topten__head{display:flex;flex-wrap:wrap;align-items:baseline;gap:.35rem .9rem;margin-block-end:.4rem}
    .topten__name{font-size:1.2rem;line-height:1.3;font-weight:800;margin:0}
    .topten__name a{color:inherit;text-decoration:none}
    .topten__name a:hover,.topten__name a:focus-visible{text-decoration:underline}
    .topten__cat{display:inline-flex;align-items:center;gap:.3rem;color:var(--tt-muted);font-size:.9rem;text-decoration:none}
    .topten__cat:hover{color:var(--tt-ink);text-decoration:underline}
    .topten__cat svg{width:14px;height:14px}
    .topten__desc{margin:0 0 .6rem;color:var(--tt-muted);display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden}
    .topten__meta{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem 1.2rem;font-size:.9rem;color:var(--tt-muted)}
    .topten__meta a{color:inherit;text-decoration:none}
    .topten__meta a:hover{text-decoration:underline}
    .topten__loc{display:inline-flex;align-items:center;gap:.3rem}
    .topten__loc svg{width:14px;height:14px}
    .topten__rating{display:inline-flex;align-items:center;gap:.4rem}
    .topten__score{font-weight:800;color:var(--tt-ink)}
    .topten__price{text-align:end;white-space:nowrap}
    .topten__price small{display:block;color:var(--tt-muted);font-size:.85rem}
    .topten__price strong{font-size:1.25rem;color:var(--tt-ink)}
    .topten__empty{color:var(--tt-muted)}
    .tt-bubbles{display:inline-flex;gap:3px;vertical-align:middle}
    .tt-bubbles span{width:14px;height:14px;border-radius:50%;border:1.5px solid #00aa6c;background:linear-gradient(to right,#00aa6c var(--f),transparent 0)}
    .rtl .tt-bubbles span,[dir="rtl"] .tt-bubbles span{background:linear-gradient(to left,#00aa6c var(--f),transparent 0)}
    @media (max-width:720px){
      .topten__card{grid-template-columns:1fr;gap:1rem}
      .topten__media{width:100%;aspect-ratio:16/9}
      .topten__price{text-align:start}
      .topten__desc{-webkit-line-clamp:2}
    }
    @media (prefers-reduced-motion:reduce){.topten *{transition:none!important}}
    </style>
    <?php
}

/* ---------- Shortcode ---------- */

add_shortcode('top_ten', function ($atts) {
    $a = shortcode_atts([
        'category'    => '',
        'limit'       => 10,
        'min_reviews' => 5,
        'min_count'   => 0,
        'title'       => '',
        'price_field' => 'price',
        'currency'    => '$',
        'debug'       => '',
    ], $atts, 'top_ten');

    if ($a['debug'] !== '' && current_user_can('manage_options')) {
        return topten_debug_report(sanitize_text_field($a['category']));
    }

    $rows = topten_get_ranked(
        sanitize_text_field($a['category']),
        max(1, min(50, (int) $a['limit'])),
        max(0, (int) $a['min_reviews']),
        max(0, (int) $a['min_count'])
    );

    $price_key = 'hp_' . sanitize_key($a['price_field']);
    $tag_icon  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>';
    $pin_icon  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/></svg>';

    ob_start();
    topten_print_styles();
    ?>
    <section class="topten">
        <?php if ($a['title'] !== '') : ?>
            <h2 class="topten__title"><?php echo esc_html($a['title']); ?></h2>
        <?php endif; ?>

        <?php if (!$rows) : ?>
            <p class="topten__empty"><?php esc_html_e('No businesses in this category yet. Add a listing to start the ranking.', 'topten'); ?></p>
        <?php else : ?>
            <ol class="topten__list">
                <?php foreach ($rows as $i => $row) :
                    $id       = $row['id'];
                    $url      = get_permalink($id);
                    $featured = (bool) get_post_meta($id, 'hp_featured', true);
                    $location = get_post_meta($id, 'hp_location', true);
                    $price    = get_post_meta($id, $price_key, true);
                    $desc     = wp_trim_words(wp_strip_all_tags(strip_shortcodes(topten_listing_text($id, 'description', get_post_field('post_content', $id)))), 24, '…');

                    $terms = wp_get_post_terms($id, 'hp_listing_category');
                    $term  = (!is_wp_error($terms) && $terms) ? $terms[0] : null;

                    $vendor_id = (int) wp_get_post_parent_id($id);
                    $vendor    = ($vendor_id && get_post_type($vendor_id) === 'hp_vendor') ? $vendor_id : 0;
                    ?>
                    <li class="topten__card">
                        <a class="topten__media" href="<?php echo esc_url($url); ?>" tabindex="-1" aria-hidden="true">
                            <?php
                            if (has_post_thumbnail($id)) {
                                echo get_the_post_thumbnail($id, 'medium', ['loading' => 'lazy', 'alt' => '']);
                            }
                            ?>
                            <span class="topten__rank"><?php echo (int) ($i + 1); ?></span>
                            <?php if ($featured) : ?>
                                <span class="topten__featured"><?php esc_html_e('Featured', 'topten'); ?></span>
                            <?php endif; ?>
                        </a>

                        <div class="topten__body">
                            <div class="topten__head">
                                <h3 class="topten__name">
                                    <a href="<?php echo esc_url($url); ?>">
                                        <span class="screen-reader-text"><?php echo esc_html(sprintf(__('Rank %d:', 'topten'), $i + 1)) . ' '; ?></span><?php echo esc_html(get_the_title($id)); ?>
                                    </a>
                                </h3>
                                <?php if ($term) : ?>
                                    <a class="topten__cat" href="<?php echo esc_url(get_term_link($term)); ?>"><?php echo $tag_icon; ?><?php echo esc_html($term->name); ?></a>
                                <?php endif; ?>
                            </div>

                            <?php if ($desc) : ?>
                                <p class="topten__desc"><?php echo esc_html($desc); ?></p>
                            <?php endif; ?>

                            <div class="topten__meta">
                                <?php if ($vendor) : ?>
                                    <span><?php printf(esc_html__('By %s', 'topten'), '<a href="' . esc_url(get_permalink($vendor)) . '">' . esc_html(get_the_title($vendor)) . '</a>'); ?></span>
                                <?php endif; ?>

                                <?php if (!empty($location) && is_string($location)) : ?>
                                    <span class="topten__loc"><?php echo $pin_icon; ?><?php echo esc_html($location); ?></span>
                                <?php endif; ?>

                                <span class="topten__rating">
                                    <?php echo topten_bubbles($row['rating'], $row['count']); ?>
                                    <span class="topten__score"><?php echo esc_html(number_format_i18n($row['rating'], 1)); ?></span>
                                    <span><?php echo esc_html(sprintf(_n('%s review', '%s reviews', $row['count'], 'topten'), number_format_i18n($row['count']))); ?></span>
                                </span>
                            </div>
                        </div>

                        <?php if ($price !== '' && $price !== null && is_scalar($price)) : ?>
                            <div class="topten__price">
                                <small><?php esc_html_e('From', 'topten'); ?></small>
                                <strong><?php echo esc_html($a['currency'] . (is_numeric($price) ? number_format_i18n((float) $price, 0) : $price)); ?></strong>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
});
