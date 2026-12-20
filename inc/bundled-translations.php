<?php
/**
 * Arabic translations for HivePress, its Geolocation and Paid Listings extensions and the
 * ListingHive theme, shipped with this theme (languages/plugins, languages/themes).
 *
 * Their official Arabic translations are 0% complete, so WordPress has no language pack for them.
 * HivePress translates much of its text while plugins load, before any theme code runs, so the
 * files must be where WordPress itself looks: wp-content/languages/plugins and .../themes. This
 * copies them there (again whenever the bundled files change), and WordPress then loads them on
 * every Arabic request exactly like an official language pack.
 */

if (!defined('ABSPATH')) {
    exit;
}

const TOPTEN_BUNDLED_L10N = [
    'plugins/hivepress',
    'plugins/hivepress-geolocation',
    'plugins/hivepress-paid-listings',
    'themes/listinghive',
];

/** Arabic locales to install for: "ar" plus any other Arabic locale installed on the site. */
function topten_arabic_locales() {
    $locales = ['ar'];
    foreach (get_available_languages() as $locale) {
        if (strpos($locale, 'ar') === 0) {
            $locales[] = $locale;
        }
    }
    return array_unique($locales);
}

function topten_bundled_l10n_signature() {
    $parts = [];
    foreach (TOPTEN_BUNDLED_L10N as $file) {
        $path    = get_stylesheet_directory() . '/languages/' . $file . '-ar.mo';
        $parts[] = is_readable($path) ? filesize($path) . ':' . filemtime($path) : 'missing';
    }
    return md5(implode('|', $parts) . '|' . implode(',', topten_arabic_locales()));
}

/** Copies the bundled files into wp-content/languages when they changed. $force re-checks every file. */
function topten_sync_bundled_l10n($force = false) {
    $signature = topten_bundled_l10n_signature();
    if (!$force && get_option('topten_l10n_signature') === $signature) {
        return;
    }

    $failed = [];
    foreach (TOPTEN_BUNDLED_L10N as $file) {
        list($type, $domain) = explode('/', $file);
        $dir = trailingslashit(WP_LANG_DIR) . $type;
        if (!wp_mkdir_p($dir)) {
            $failed[] = $dir;
            continue;
        }
        foreach (topten_arabic_locales() as $locale) {
            foreach (['mo', 'po'] as $ext) {
                $from = get_stylesheet_directory() . "/languages/{$file}-ar.{$ext}";
                $to   = "{$dir}/{$domain}-{$locale}.{$ext}";
                if (!is_readable($from)) {
                    continue;
                }
                if (is_readable($to) && md5_file($to) === md5_file($from)) {
                    continue;
                }
                if (!@copy($from, $to)) {
                    $failed[] = $to;
                }
            }
        }
    }

    if ($failed) {
        update_option('topten_l10n_failed', $failed, false);
        delete_option('topten_l10n_signature');
    } else {
        delete_option('topten_l10n_failed');
        update_option('topten_l10n_signature', $signature, false);
    }
}

// Cheap check on every request (file sizes and dates); a full check on each admin page load.
add_action('init', function () {
    topten_sync_bundled_l10n(false);
}, 1);
add_action('admin_init', function () {
    topten_sync_bundled_l10n(true);
});

add_action('admin_notices', function () {
    $failed = get_option('topten_l10n_failed');
    if (!$failed || !current_user_can('manage_options')) {
        return;
    }
    echo '<div class="notice notice-warning"><p>'
        . esc_html__('TopTen could not install the Arabic translations for HivePress and the theme, because WordPress cannot write to these files:', 'topten')
        . ' <code>' . esc_html(implode(', ', array_slice((array) $failed, 0, 3))) . '</code></p></div>';
});
