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
 * min_count   Minimum reviews a business needs to appear at all (default 1).
 * title       Optional heading above the list.
 *
 * Ranking uses a weighted (Bayesian) rating:
 *   score = (v / (v + m)) * R + (m / (v + m)) * C
 *   R = business average rating, v = its review count,
 *   m = min_reviews, C = average rating across the category.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------- Cache: results are cached, and refreshed whenever ratings change ---------- */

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

/* ---------- Ranking ---------- */

function topten_get_ranked($category, $limit, $min_reviews, $min_count) {
    $cache_key = 'topten_' . md5(implode('|', [
        $category, $limit, $min_reviews, $min_count, topten_cache_version(),
    ]));

    $cached = get_transient($cache_key);
    if ($cached !== false) {
        return $cached;
    }

    $args = [
        'post_type'      => 'hp_listing',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'meta_query'     => [[
            'key'     => 'hp_rating_count',
            'value'   => $min_count,
            'compare' => '>=',
            'type'    => 'NUMERIC',
        ]],
    ];

    if ($category !== '') {
        $args['tax_query'] = [[
            'taxonomy' => 'hp_listing_category',
            'field'    => 'slug',
            'terms'    => array_filter(array_map('trim', explode(',', $category))),
        ]];
    }

    $ids = get_posts($args);
    if (!$ids) {
        set_transient($cache_key, [], HOUR_IN_SECONDS);
        return [];
    }

    update_meta_cache('post', $ids);

    $rows          = [];
    $rating_sum    = 0;
    $reviews_total = 0;

    foreach ($ids as $id) {
        $rating = (float) get_post_meta($id, 'hp_rating', true);
        $count  = (int) get_post_meta($id, 'hp_rating_count', true);

        if ($count < 1 || $rating <= 0) {
            continue;
        }

        $rows[]         = ['id' => $id, 'rating' => $rating, 'count' => $count];
        $rating_sum    += $rating * $count;
        $reviews_total += $count;
    }

    $category_avg = $reviews_total ? $rating_sum / $reviews_total : 0;
    $m            = max(0, $min_reviews);

    foreach ($rows as &$row) {
        $v            = $row['count'];
        $row['score'] = ($v / ($v + $m)) * $row['rating'] + ($m / ($v + $m)) * $category_avg;
    }
    unset($row);

    usort($rows, function ($a, $b) {
        if ($a['score'] === $b['score']) {
            return $b['count'] <=> $a['count'];
        }
        return $b['score'] <=> $a['score'];
    });

    $rows = array_slice($rows, 0, $limit);
    set_transient($cache_key, $rows, HOUR_IN_SECONDS);

    return $rows;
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
    .topten{margin-block:2rem}
    .topten__title{margin-block-end:1.25rem}
    .topten__list{list-style:none;margin:0;padding:0}
    .topten__item{display:grid;grid-template-columns:3rem 72px 1fr;gap:1rem;align-items:center;padding-block:1rem;border-block-end:1px solid rgba(127,127,127,.2)}
    .topten__item:last-child{border-block-end:0}
    .topten__rank{font-size:2rem;font-weight:800;line-height:1;text-align:center;font-variant-numeric:tabular-nums;opacity:.35}
    .topten__item:nth-child(-n+3) .topten__rank{opacity:1;color:#e0a100}
    .topten__thumb img,.topten__thumb-empty{display:block;width:72px;height:72px;object-fit:cover;border-radius:10px;background:rgba(127,127,127,.15)}
    .topten__name{font-size:1.1rem;line-height:1.3;margin:0 0 .3rem}
    .topten__name a{color:inherit;text-decoration:none}
    .topten__name a:hover,.topten__name a:focus-visible{text-decoration:underline}
    .topten__rating{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;font-size:.9rem}
    .topten__stars{position:relative;display:inline-block;line-height:1;letter-spacing:2px;color:rgba(127,127,127,.35)}
    .topten__stars::before{content:"\2605\2605\2605\2605\2605"}
    .topten__stars::after{content:"\2605\2605\2605\2605\2605";position:absolute;inset-block-start:0;inset-inline-start:0;width:var(--topten-fill);overflow:hidden;white-space:nowrap;color:#f5b301}
    .topten__score{font-weight:700}
    .topten__count,.topten__location{opacity:.7}
    .topten__location{margin:.3rem 0 0;font-size:.9rem}
    .topten__empty{opacity:.75}
    @media (max-width:480px){
      .topten__item{grid-template-columns:2.25rem 56px 1fr;gap:.75rem}
      .topten__thumb img,.topten__thumb-empty{width:56px;height:56px}
      .topten__rank{font-size:1.5rem}
    }
    </style>
    <?php
}

/* ---------- Shortcode ---------- */

add_shortcode('top_ten', function ($atts) {
    $a = shortcode_atts([
        'category'    => '',
        'limit'       => 10,
        'min_reviews' => 5,
        'min_count'   => 1,
        'title'       => '',
    ], $atts, 'top_ten');

    $rows = topten_get_ranked(
        sanitize_text_field($a['category']),
        max(1, min(50, (int) $a['limit'])),
        max(0, (int) $a['min_reviews']),
        max(1, (int) $a['min_count'])
    );

    ob_start();
    topten_print_styles();
    ?>
    <section class="topten">
        <?php if ($a['title'] !== '') : ?>
            <h2 class="topten__title"><?php echo esc_html($a['title']); ?></h2>
        <?php endif; ?>

        <?php if (!$rows) : ?>
            <p class="topten__empty">No rated businesses here yet. The ranking appears as soon as listings in this category receive reviews.</p>
        <?php else : ?>
            <ol class="topten__list">
                <?php foreach ($rows as $i => $row) :
                    $id       = $row['id'];
                    $url      = get_permalink($id);
                    $fill     = round($row['rating'] / 5 * 100, 1);
                    $location = get_post_meta($id, 'hp_location', true);
                    ?>
                    <li class="topten__item">
                        <span class="topten__rank"><?php echo (int) ($i + 1); ?></span>

                        <a class="topten__thumb" href="<?php echo esc_url($url); ?>" tabindex="-1" aria-hidden="true">
                            <?php
                            if (has_post_thumbnail($id)) {
                                echo get_the_post_thumbnail($id, 'thumbnail', ['loading' => 'lazy', 'alt' => '']);
                            } else {
                                echo '<span class="topten__thumb-empty"></span>';
                            }
                            ?>
                        </a>

                        <div class="topten__body">
                            <h3 class="topten__name">
                                <a href="<?php echo esc_url($url); ?>"><?php echo esc_html(get_the_title($id)); ?></a>
                            </h3>

                            <div class="topten__rating">
                                <span class="topten__stars"
                                      style="--topten-fill: <?php echo esc_attr($fill); ?>%"
                                      role="img"
                                      aria-label="<?php echo esc_attr(sprintf('Rated %s out of 5', number_format_i18n($row['rating'], 1))); ?>"></span>
                                <span class="topten__score"><?php echo esc_html(number_format_i18n($row['rating'], 1)); ?></span>
                                <span class="topten__count">
                                    <?php
                                    echo esc_html(sprintf(
                                        _n('%s review', '%s reviews', $row['count'], 'listinghive-child'),
                                        number_format_i18n($row['count'])
                                    ));
                                    ?>
                                </span>
                            </div>

                            <?php if (!empty($location) && is_string($location)) : ?>
                                <p class="topten__location"><?php echo esc_html($location); ?></p>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
});
