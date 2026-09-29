<?php
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('listinghive-parent', get_template_directory_uri() . '/style.css');
    wp_enqueue_style('listinghive-child', get_stylesheet_uri(), ['listinghive-parent']);
});

// Top 10 ranking shortcode: [top_ten category="spas"]
require_once get_stylesheet_directory() . '/inc/top-ten.php';

// TEMPORARY diagnostic: remove when done
require_once get_stylesheet_directory() . '/inc/topten-debug.php';
