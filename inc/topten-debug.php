<?php
/**
 * TEMPORARY diagnostic. Shows where listing data is stored.
 * Usage (admins only): [topten_debug] or [topten_debug title="part of a listing title"]
 * Remove this file and its require line when done.
 */
if (!defined('ABSPATH')) {
    exit;
}

add_shortcode('topten_debug', function ($atts) {
    if (!current_user_can('manage_options')) {
        return '';
    }

    $a   = shortcode_atts(['title' => 'Omnis ex distinctio'], $atts);
    $out = [];

    $out[] = '== Active plugins ==';
    foreach ((array) get_option('active_plugins', []) as $plugin) {
        $out[] = $plugin;
    }

    $types = array_values(get_post_types(['_builtin' => false], 'names'));

    $out[] = '';
    $out[] = '== Custom post types (published) ==';
    foreach ($types as $type) {
        $count = wp_count_posts($type);
        $out[] = $type . ': ' . (isset($count->publish) ? (int) $count->publish : 0);
    }

    $out[] = '';
    $out[] = '== Posts matching "' . $a['title'] . '" ==';
    $posts = get_posts([
        's'              => $a['title'],
        'post_type'      => array_merge(['post', 'page'], $types),
        'post_status'    => 'any',
        'posts_per_page' => 3,
    ]);

    if (!$posts) {
        $out[] = '(none found)';
    }

    foreach ($posts as $p) {
        $out[] = sprintf('#%d  type=%s  status=%s  title=%s', $p->ID, $p->post_type, $p->post_status, $p->post_title);

        foreach (get_object_taxonomies($p->post_type) as $tax) {
            $terms = wp_get_post_terms($p->ID, $tax, ['fields' => 'slugs']);
            if ($terms && !is_wp_error($terms)) {
                $out[] = '  tax  ' . $tax . ': ' . implode(', ', $terms);
            }
        }

        foreach (get_post_meta($p->ID) as $key => $values) {
            $value = is_array($values) ? (string) $values[0] : (string) $values;
            $out[] = '  meta ' . $key . ' = ' . substr($value, 0, 80);
        }
        $out[] = '';
    }

    return '<pre dir="ltr" style="white-space:pre-wrap;text-align:left;font-size:12px;line-height:1.5">'
        . esc_html(implode("\n", $out)) . '</pre>';
});
