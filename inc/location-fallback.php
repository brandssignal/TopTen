<?php
/**
 * Location field without a map API key.
 *
 * The HivePress Geolocation Location field only keeps an address picked from Google Maps or
 * Mapbox suggestions: typing clears its hidden latitude/longitude, and leaving the field wipes
 * the text when they are empty. With no API key there are no suggestions, so the required
 * Location field can never be filled.
 *
 * While the selected map provider has no API key, this:
 *   - keeps whatever address is typed into Location, and
 *   - shows HivePress's own Latitude and Longitude as optional number fields, so the listing
 *     page, HivePress maps and the TopTen map all use them.
 * Once a key is added in HivePress > Settings > Integrations, the normal address search returns.
 */

if (!defined('ABSPATH')) {
    exit;
}

function topten_map_key_missing() {
    $key = get_option('hp_geolocation_provider') === 'mapbox'
        ? get_option('hp_mapbox_api_key')
        : get_option('hp_gmaps_api_key');
    return trim((string) $key) === '';
}

// Show latitude/longitude as editable number fields (the extension forces them hidden).
add_filter('hivepress/v1/models/listing/attributes', function ($attributes) {
    if (!topten_map_key_missing()) {
        return $attributes;
    }

    $coords = [
        'latitude'  => ['lat', -90, 90, __('Latitude', 'topten'), 36],
        'longitude' => ['lng', -180, 180, __('Longitude', 'topten'), 37],
    ];
    foreach ($coords as $name => list($coord, $min, $max, $label, $order)) {
        if (!isset($attributes[$name]['edit_field'])) {
            continue;
        }
        $attributes[$name]['edit_field'] = array_merge($attributes[$name]['edit_field'], [
            'type'       => 'number',
            'label'      => $label,
            'decimals'   => 6,
            'min_value'  => $min,
            'max_value'  => $max,
            'required'   => false,
            'attributes' => ['data-coordinate' => $coord],
            '_order'     => $order,
        ]);
    }

    return $attributes;
}, 20);

// Stop the Location field from clearing typed text and coordinates.
function topten_location_fallback_script() {
    if (!topten_map_key_missing()) {
        return;
    }
    // Printed only on pages that load the Geolocation script.
    wp_add_inline_script('hivepress-geolocation', <<<'JS'
jQuery(document).on('hivepress:init', function (event, container) {
  jQuery(container).find(hivepress.getSelector('location')).find('input[type=text]').off('focusout input');
});
JS
    );
}
add_action('wp_enqueue_scripts', 'topten_location_fallback_script', 20);
add_action('admin_enqueue_scripts', 'topten_location_fallback_script', 20);
