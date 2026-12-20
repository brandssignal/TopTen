<?php
/**
 * [topten_pricing] — the pricing page.
 *
 * Plan cards built from the HivePress Paid Listings packages (name, description, WooCommerce price,
 * listing limit, days live, featured, recommended, category limits), the visitor's plan status,
 * what every plan includes, how it works, FAQ and a closing call to action.
 *
 * Attributes: title, subtitle, includes="yes|no", steps="yes|no", faq="yes|no".
 */

if (!defined('ABSPATH')) {
    exit;
}

function topten_pricing_icon($name) {
    $icons = [
        'check'  => '<path d="M20 6 9 17l-5-5"/>',
        'x'      => '<path d="M18 6 6 18M6 6l12 12"/>',
        'shield' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6l-8-3z"/><path d="m9 12 2 2 4-4"/>',
        'card'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/>',
        'bolt'   => '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/>',
        'trophy' => '<path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4zM17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/>',
        'pin'    => '<path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
        'star'   => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3z"/>',
        'globe'  => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'image'  => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        'edit'   => '<path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="m13 7 4 4"/>',
        'chart'  => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'plus'   => '<path d="M12 5v14M5 12h14"/>',
    ];
    return '<svg class="ttpr-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . (isset($icons[$name]) ? $icons[$name] : '') . '</svg>';
}

/** Published packages in their sort order, as plain arrays ready to display. */
function topten_pricing_plans() {
    if (!function_exists('topten_paid_listings_active') || !topten_paid_listings_active()) {
        return [];
    }
    $plans = [];
    $query = \HivePress\Models\Listing_Package::query()->filter(['status' => 'publish'])->order(['sort_order' => 'asc'])->get();
    foreach ($query as $package) {
        $price_html = esc_html__('Free', 'topten');
        $price      = 0.0;
        $product_id = (int) $package->get_product__id();
        if ($product_id && function_exists('wc_get_product') && ($product = wc_get_product($product_id))) {
            $price_html = $product->get_price_html();
            $price      = (float) $product->get_price();
        }
        $categories = [];
        foreach ((array) $package->get_categories__id() as $term_id) {
            $term = get_term((int) $term_id, 'hp_listing_category');
            if ($term instanceof WP_Term) {
                $categories[] = $term->name;
            }
        }
        // Arabic pages show the package's Arabic name and description, when filled in.
        $name = $package->get_name();
        $desc = (string) $package->get_description();
        if (function_exists('topten_listing_ar_active') && topten_listing_ar_active()) {
            $name_ar = trim((string) get_post_meta($package->get_id(), '_topten_name_ar', true));
            $desc_ar = trim((string) get_post_meta($package->get_id(), '_topten_description_ar', true));
            $name    = $name_ar !== '' ? $name_ar : $name;
            $desc    = $desc_ar !== '' ? $desc_ar : $desc;
        }
        $plans[] = [
            'id'          => $package->get_id(),
            'name'        => $name,
            'description' => wp_trim_words(wp_strip_all_tags($desc), 26, '…'),
            'limit'       => max(1, (int) $package->get_submit_limit()),
            'days'        => (int) $package->get_expire_period(),
            'featured'    => (bool) $package->is_featured(),
            'recommended' => (bool) $package->is_primary(),
            'categories'  => $categories,
            'price_html'  => $price_html,
            'price'       => $price,
            'url'         => hivepress()->router->get_url('listing_package_select_page', ['listing_package_id' => $package->get_id()]),
        ];
    }
    return $plans;
}

add_shortcode('topten_pricing', function ($atts) {
    $a = shortcode_atts([
        'title'    => __('Get your business in front of more customers', 'topten'),
        'subtitle' => __('Choose a plan, pay securely with PayPal and publish your listing today. One-time payment, no subscription.', 'topten'),
        'includes' => 'yes',
        'steps'    => 'yes',
        'faq'      => 'yes',
    ], $atts, 'topten_pricing');

    if (!function_exists('topten_paid_listings_active') || !topten_paid_listings_active()) {
        return current_user_can('manage_options')
            ? '<p><strong>' . esc_html__('Pricing: install HivePress Paid Listings and publish at least one listing package.', 'topten') . '</strong></p>'
            : '';
    }

    $plans      = topten_pricing_plans();
    $user_id    = get_current_user_id();
    $left       = topten_listings_left($user_id);
    $required   = isset($_GET['plan']) && $_GET['plan'] === 'required';
    $submit_url = hivepress()->router->get_url('listing_submit_page');
    $moderated  = (bool) get_option('hp_listing_enable_moderation');
    $expires    = (bool) array_filter(array_column($plans, 'days'));

    ob_start();
    ?>
    <style>
    .ttpr{--ink:#1a1a1a;--muted:#5c5c5c;--line:#e4e4e4;--soft:#f5f5f5;--mint:#34e0a1;--mint-soft:#e1f8ee;--green:#00aa6c;
          color:var(--ink);max-width:1200px;margin:0 auto;padding:clamp(2rem,5vw,4rem) 1rem;line-height:1.55}
    .ttpr *{box-sizing:border-box}
    .ttpr .ttpr-i{width:1.15em;height:1.15em;flex:none}
    .rtl .ttpr *,[dir="rtl"] .ttpr *{letter-spacing:normal!important}
    .ttpr-hero{text-align:center;max-width:760px;margin:0 auto 2.25rem}
    .ttpr-eyebrow{display:inline-block;padding:.3rem .8rem;border-radius:999px;background:var(--mint-soft);color:#0a6b47;font-weight:700;font-size:.85rem;margin-block-end:1rem}
    .ttpr-hero h2{font-size:clamp(1.9rem,4.5vw,3rem);line-height:1.12;font-weight:800;letter-spacing:-.03em;margin:0 0 .8rem}
    .ttpr-hero p{color:var(--muted);font-size:clamp(1rem,1.6vw,1.15rem);margin:0}
    .ttpr-trust{display:flex;flex-wrap:wrap;justify-content:center;gap:.5rem 1.4rem;margin-block-start:1.4rem;color:var(--muted);font-size:.92rem;font-weight:600}
    .ttpr-trust span{display:inline-flex;align-items:center;gap:.4rem}
    .ttpr-trust .ttpr-i{color:var(--green)}
    .ttpr-note{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;max-width:820px;margin:0 auto 2rem;padding:1rem 1.25rem;border-radius:14px;background:var(--mint-soft);font-weight:600}
    .ttpr-note--warn{background:#fff4e0}
    .ttpr-btn{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;padding:.8rem 1.4rem;border-radius:999px;border:2px solid var(--ink);background:#fff;color:var(--ink)!important;font-weight:800;text-decoration:none!important;transition:background .15s,transform .15s;white-space:nowrap}
    .ttpr-btn:hover{background:var(--soft)}
    .ttpr-btn--dark{background:var(--ink);color:#fff!important}
    .ttpr-btn--dark:hover{background:#333}
    .ttpr-btn--mint{background:var(--mint);border-color:var(--mint)}
    .ttpr-btn--mint:hover{filter:brightness(.95);background:var(--mint)}
    .ttpr-plans{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1.25rem;align-items:stretch;scroll-margin-top:2rem}
    .ttpr-plans--1{max-width:420px;margin-inline:auto}
    .ttpr-plans--2{max-width:860px;margin-inline:auto}
    .ttpr-plan{position:relative;display:flex;flex-direction:column;padding:1.6rem 1.5rem 1.5rem;border:1px solid var(--line);border-radius:20px;background:#fff;transition:box-shadow .2s,transform .2s}
    .ttpr-plan:hover{box-shadow:0 10px 30px rgba(0,0,0,.08);transform:translateY(-2px)}
    .ttpr-plan.is-recommended{border:2px solid var(--ink);box-shadow:0 12px 34px rgba(0,0,0,.12)}
    .ttpr-badge{position:absolute;inset-block-start:-.85rem;inset-inline-start:50%;transform:translateX(-50%);padding:.3rem .9rem;border-radius:999px;background:var(--mint);font-size:.8rem;font-weight:800;white-space:nowrap}
    .rtl .ttpr-badge,[dir="rtl"] .ttpr-badge{transform:translateX(50%)}
    .ttpr-plan h3{font-size:1.25rem;font-weight:800;margin:0 0 .35rem}
    .ttpr-desc{color:var(--muted);font-size:.93rem;margin:0 0 1rem;min-height:2.9em}
    .ttpr-price{display:flex;align-items:baseline;flex-wrap:wrap;gap:.25rem .5rem;margin-block-end:.25rem}
    .ttpr-price strong{font-size:2.3rem;line-height:1;font-weight:800;letter-spacing:-.02em}
    .ttpr-price strong del{font-size:1.1rem;color:var(--muted);font-weight:600;margin-inline-end:.3rem}
    .ttpr-price strong ins{text-decoration:none}
    .ttpr-price small{color:var(--muted);font-weight:600}
    .ttpr-per{color:var(--green);font-weight:700;font-size:.88rem;min-height:1.4em;margin:0 0 1.1rem}
    .ttpr-features{list-style:none;margin:0 0 1.5rem;padding:1.1rem 0 0;border-block-start:1px solid var(--line);display:grid;gap:.65rem;flex:1}
    .ttpr-features li{display:flex;align-items:flex-start;gap:.6rem;font-size:.95rem}
    .ttpr-features .ttpr-i{margin-block-start:.15rem;color:var(--green)}
    .ttpr-features li.is-off{color:#9a9a9a}
    .ttpr-features li.is-off .ttpr-i{color:#c4c4c4}
    .ttpr-plan .ttpr-btn{width:100%}
    .ttpr-section{margin-block-start:clamp(3rem,7vw,5rem)}
    .ttpr-section > h2{text-align:center;font-size:clamp(1.5rem,3vw,2.1rem);font-weight:800;letter-spacing:-.02em;margin:0 0 .5rem}
    .ttpr-section > p{text-align:center;color:var(--muted);margin:0 auto 2rem;max-width:620px}
    .ttpr-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem}
    @media (max-width:900px){.ttpr-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
    @media (max-width:560px){.ttpr-grid{grid-template-columns:1fr}}
    .ttpr-tile{padding:1.3rem;border-radius:16px;background:var(--soft)}
    .ttpr-tile b{display:block;font-size:1.02rem;margin:.75rem 0 .25rem}
    .ttpr-tile span{color:var(--muted);font-size:.92rem}
    .ttpr-ico{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;background:var(--mint)}
    .ttpr-ico .ttpr-i{width:22px;height:22px}
    .ttpr-steps{counter-reset:step;display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:1rem}
    .ttpr-step{position:relative;padding:1.4rem 1.3rem;border:1px solid var(--line);border-radius:16px}
    .ttpr-step::before{counter-increment:step;content:counter(step);display:grid;place-items:center;width:36px;height:36px;border-radius:50%;background:var(--ink);color:#fff;font-weight:800;margin-block-end:.8rem}
    .ttpr-step b{display:block;margin-block-end:.25rem}
    .ttpr-step span{color:var(--muted);font-size:.93rem}
    .ttpr-faq{max-width:820px;margin:0 auto;display:grid;gap:.75rem}
    .ttpr-faq details{border:1px solid var(--line);border-radius:14px;padding:0 1.2rem;background:#fff}
    .ttpr-faq summary{list-style:none;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:1.05rem 0;font-weight:700}
    .ttpr-faq summary::-webkit-details-marker{display:none}
    .ttpr-faq summary::after{content:"+";font-size:1.4rem;line-height:1;color:var(--muted);transition:transform .2s}
    .ttpr-faq details[open] summary::after{transform:rotate(45deg)}
    .ttpr-faq details p{margin:0 0 1.1rem;color:var(--muted)}
    .ttpr-cta{display:flex;align-items:center;justify-content:space-between;gap:1.5rem;flex-wrap:wrap;padding:clamp(1.6rem,4vw,2.6rem);border-radius:22px;background:var(--ink);color:#fff}
    .ttpr-cta h2{color:#fff;font-size:clamp(1.4rem,3vw,2rem);font-weight:800;margin:0 0 .3rem}
    .ttpr-cta p{color:#cfcfcf;margin:0}
    .ttpr-empty{text-align:center;padding:2.5rem 1rem;border:1px dashed var(--line);border-radius:16px;color:var(--muted)}
    @media (prefers-reduced-motion:reduce){.ttpr *{transition:none!important}}
    </style>

    <section class="ttpr">
        <header class="ttpr-hero">
            <span class="ttpr-eyebrow"><?php esc_html_e('Pricing', 'topten'); ?></span>
            <h2><?php echo esc_html($a['title']); ?></h2>
            <p><?php echo esc_html($a['subtitle']); ?></p>
            <div class="ttpr-trust">
                <span><?php echo topten_pricing_icon('shield'); ?><?php esc_html_e('Secure checkout with PayPal', 'topten'); ?></span>
                <span><?php echo topten_pricing_icon('card'); ?><?php esc_html_e('One-time payment, no subscription', 'topten'); ?></span>
                <span><?php echo topten_pricing_icon('bolt'); ?><?php echo esc_html($moderated ? __('Reviewed quickly after payment', 'topten') : __('Live as soon as you pay', 'topten')); ?></span>
            </div>
        </header>

        <?php if ($left > 0) : ?>
            <div class="ttpr-note">
                <span><?php echo esc_html(sprintf(_n('You can add %d more listing with your plan.', 'You can add %d more listings with your plan.', $left, 'topten'), $left)); ?></span>
                <a class="ttpr-btn ttpr-btn--dark" href="<?php echo esc_url($submit_url); ?>"><?php echo topten_pricing_icon('plus'); ?><?php esc_html_e('Add a listing', 'topten'); ?></a>
            </div>
        <?php elseif ($required) : ?>
            <div class="ttpr-note ttpr-note--warn"><span><?php esc_html_e('You need an active plan before you can add a listing.', 'topten'); ?></span></div>
        <?php elseif (!is_user_logged_in()) : ?>
            <div class="ttpr-note">
                <span><?php esc_html_e('Sign in or create an account, then choose a plan.', 'topten'); ?></span>
                <a class="ttpr-btn" href="<?php echo esc_url(wp_login_url(get_permalink())); ?>"><?php esc_html_e('Sign in', 'topten'); ?></a>
            </div>
        <?php endif; ?>

        <?php if (!$plans) : ?>
            <p class="ttpr-empty"><?php esc_html_e('Plans will be available soon.', 'topten'); ?></p>
        <?php else : ?>
            <div class="ttpr-plans ttpr-plans--<?php echo min(3, count($plans)); ?>" id="plans">
                <?php foreach ($plans as $plan) : ?>
                    <article class="ttpr-plan<?php echo $plan['recommended'] ? ' is-recommended' : ''; ?>">
                        <?php if ($plan['recommended']) : ?><span class="ttpr-badge"><?php esc_html_e('Most popular', 'topten'); ?></span><?php endif; ?>
                        <h3><?php echo esc_html($plan['name']); ?></h3>
                        <p class="ttpr-desc"><?php echo esc_html($plan['description']); ?></p>
                        <div class="ttpr-price">
                            <strong><?php echo wp_kses_post($plan['price_html']); ?></strong>
                            <?php if ($plan['price'] > 0) : ?><small><?php esc_html_e('one-time', 'topten'); ?></small><?php endif; ?>
                        </div>
                        <p class="ttpr-per">
                            <?php if ($plan['price'] > 0 && $plan['limit'] > 1 && function_exists('wc_price')) {
                                echo wp_kses_post(sprintf(__('About %s per listing', 'topten'), wc_price($plan['price'] / $plan['limit'])));
                            } ?>
                        </p>
                        <ul class="ttpr-features">
                            <li><?php echo topten_pricing_icon('check'); ?><span><?php echo esc_html(sprintf(_n('%d business listing', '%d business listings', $plan['limit'], 'topten'), $plan['limit'])); ?></span></li>
                            <li><?php echo topten_pricing_icon('check'); ?><span><?php echo esc_html($plan['days'] ? sprintf(_n('Live for %d day', 'Live for %d days', $plan['days'], 'topten'), $plan['days']) : __('Stays live with no expiry date', 'topten')); ?></span></li>
                            <li class="<?php echo $plan['featured'] ? '' : 'is-off'; ?>"><?php echo topten_pricing_icon($plan['featured'] ? 'check' : 'x'); ?><span><?php esc_html_e('Featured badge and top placement', 'topten'); ?></span></li>
                            <li><?php echo topten_pricing_icon('check'); ?><span><?php esc_html_e('Eligible for the Top 10 rankings', 'topten'); ?></span></li>
                            <li><?php echo topten_pricing_icon('check'); ?><span><?php esc_html_e('Map pin and "Near me" search', 'topten'); ?></span></li>
                            <?php if ($plan['categories']) : ?>
                                <li><?php echo topten_pricing_icon('check'); ?><span><?php echo esc_html(sprintf(__('For: %s', 'topten'), implode(wp_get_list_item_separator(), $plan['categories']))); ?></span></li>
                            <?php endif; ?>
                        </ul>
                        <a class="ttpr-btn <?php echo $plan['recommended'] ? 'ttpr-btn--mint' : 'ttpr-btn--dark'; ?>" href="<?php echo esc_url($plan['url']); ?>">
                            <?php echo esc_html(sprintf(__('Choose %s', 'topten'), $plan['name'])); ?>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($a['includes'] !== 'no') : ?>
            <section class="ttpr-section">
                <h2><?php esc_html_e('Every plan includes', 'topten'); ?></h2>
                <p><?php esc_html_e('Everything your business needs to be found and chosen.', 'topten'); ?></p>
                <div class="ttpr-grid">
                    <?php foreach ([
                        ['trophy', __('Top 10 rankings', 'topten'), __('Rank among the best in your category based on real customer reviews.', 'topten')],
                        ['star', __('Customer reviews', 'topten'), __('Collect ratings and reviews that build trust with new customers.', 'topten')],
                        ['pin', __('Map and "Near me"', 'topten'), __('Show up on the map and in searches for businesses nearby.', 'topten')],
                        ['globe', __('Arabic and English', 'topten'), __('Add your name, description and location in both languages.', 'topten')],
                        ['image', __('Photos and details', 'topten'), __('Showcase your business with photos, a description and your location.', 'topten')],
                        ['edit', __('Edit anytime', 'topten'), __('Update your listing from your account whenever you need.', 'topten')],
                    ] as $tile) : ?>
                        <div class="ttpr-tile">
                            <span class="ttpr-ico"><?php echo topten_pricing_icon($tile[0]); ?></span>
                            <b><?php echo esc_html($tile[1]); ?></b>
                            <span><?php echo esc_html($tile[2]); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($a['steps'] !== 'no') : ?>
            <section class="ttpr-section">
                <h2><?php esc_html_e('How it works', 'topten'); ?></h2>
                <p><?php esc_html_e('Get listed in three simple steps.', 'topten'); ?></p>
                <div class="ttpr-steps">
                    <div class="ttpr-step"><b><?php esc_html_e('Choose a plan', 'topten'); ?></b><span><?php esc_html_e('Pick the plan that fits how many businesses you want to list.', 'topten'); ?></span></div>
                    <div class="ttpr-step"><b><?php esc_html_e('Pay securely', 'topten'); ?></b><span><?php esc_html_e('Check out with PayPal. Your plan is added to your account right away.', 'topten'); ?></span></div>
                    <div class="ttpr-step"><b><?php esc_html_e('Add your listing', 'topten'); ?></b><span><?php echo esc_html($moderated ? __('Fill in your details and photos. We review it and it goes live.', 'topten') : __('Fill in your details and photos. It goes live immediately.', 'topten')); ?></span></div>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($a['faq'] !== 'no') :
            $faq = [
                [__('Is this a subscription?', 'topten'), __('No. You pay once for a plan. Nothing renews automatically and you will never be charged again unless you buy another plan.', 'topten')],
                [__('How do I pay?', 'topten'), __('Payments are processed securely by PayPal. You can pay with your PayPal account or the other options PayPal offers at checkout.', 'topten')],
                [__('When does my listing appear?', 'topten'), $moderated ? __('Right after payment you can add your listing. Once our team has reviewed it, it appears on the site.', 'topten') : __('Right after payment you can add your listing, and it appears on the site as soon as you publish it.', 'topten')],
                [__('Can I edit my listing later?', 'topten'), __('Yes. Go to My Account, open your listings and edit the details, photos or location at any time.', 'topten')],
                [__('How are the Top 10 rankings decided?', 'topten'), __('Rankings are based only on real customer reviews. We weigh the average rating by the number of reviews, so a few lucky ratings can\'t top the list.', 'topten')],
            ];
            if ($expires) {
                $faq[] = [__('What happens when my plan ends?', 'topten'), __('When your plan\'s period ends, your listing is hidden. Choose a new plan to renew it and it comes back.', 'topten')];
            }
            ?>
            <section class="ttpr-section">
                <h2><?php esc_html_e('Frequently asked questions', 'topten'); ?></h2>
                <p><?php esc_html_e('Everything you need to know before you start.', 'topten'); ?></p>
                <div class="ttpr-faq">
                    <?php foreach ($faq as $i => $qa) : ?>
                        <details<?php echo $i === 0 ? ' open' : ''; ?>>
                            <summary><?php echo esc_html($qa[0]); ?></summary>
                            <p><?php echo esc_html($qa[1]); ?></p>
                        </details>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($plans) : ?>
            <section class="ttpr-section">
                <div class="ttpr-cta">
                    <div>
                        <h2><?php esc_html_e('Ready to grow your business?', 'topten'); ?></h2>
                        <p><?php esc_html_e('Join the businesses customers find and trust every day.', 'topten'); ?></p>
                    </div>
                    <a class="ttpr-btn ttpr-btn--mint" href="#plans"><?php esc_html_e('See plans', 'topten'); ?></a>
                </div>
            </section>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
});
