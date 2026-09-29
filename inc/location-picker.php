<?php
/**
 * "Pick on map" button for the HivePress Location field.
 *
 * Opens a map (Leaflet + OpenStreetMap) where the owner searches for a place, uses their
 * current position, or clicks / drags a pin. "Use this location" fills the Location field
 * with the pin's address (OpenStreetMap Nominatim) and the latitude / longitude fields with
 * its exact coordinates. Works with or without a Google Maps / Mapbox key, and needs none.
 *
 * Default map view when the listing has no coordinates yet:
 *   add_filter('topten_picker_center', fn () => [25.2048, 55.2708, 10]);  // lat, lng, zoom
 */

if (!defined('ABSPATH')) {
    exit;
}

function topten_location_picker_script() {
    $center = apply_filters('topten_picker_center', [25.2048, 55.2708, 10]);
    $config = [
        'center' => [(float) $center[0], (float) $center[1]],
        'zoom'   => isset($center[2]) ? (int) $center[2] : 10,
        'lang'   => str_replace('_', '-', get_locale()),
        'rtl'    => is_rtl(),
        'text'   => [
            'button'   => __('Pick on map', 'topten'),
            'title'    => __('Choose the location', 'topten'),
            'search'   => __('Search for a place or address', 'topten'),
            'go'       => __('Search', 'topten'),
            'me'       => __('My location', 'topten'),
            'hint'     => __('Click the map to drop a pin, then drag it to the exact spot.', 'topten'),
            'finding'  => __('Finding the address…', 'topten'),
            'noAddr'   => __('No address found here. The exact coordinates will still be saved.', 'topten'),
            'noResult' => __('No places found. Try another search.', 'topten'),
            'noGeo'    => __('Your location is not available.', 'topten'),
            'mapError' => __('The map could not load. Check your connection and try again.', 'topten'),
            'use'      => __('Use this location', 'topten'),
            'cancel'   => __('Cancel', 'topten'),
            'close'    => __('Close', 'topten'),
        ],
    ];

    // Printed only on pages that load the Geolocation script (listing forms, admin listing editor).
    wp_add_inline_script('hivepress-geolocation', 'window.TOPTEN_PICKER = ' . wp_json_encode($config) . ';' . <<<'JS'

(function ($) {
  'use strict';

  var T = window.TOPTEN_PICKER, t = T.text;
  var LEAFLET = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/';
  var CSS = [
    '.ttp-btn{display:inline-flex;align-items:center;gap:.4rem;margin-block-start:.6rem;padding:.55rem 1rem;border:1.5px solid #1a1a1a;border-radius:999px;background:#fff;color:#1a1a1a;font:inherit;font-weight:700;font-size:.92rem;line-height:1.2;cursor:pointer}',
    '.ttp-btn:hover{background:#f2f2f2}',
    '.ttp-btn svg,.ttp svg{width:1.1em;height:1.1em;flex:none}',
    '.ttp-open{overflow:hidden}',
    '.ttp{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:1rem;background:rgba(0,0,0,.55)}',
    '.ttp[hidden]{display:none}',
    '.ttp *{box-sizing:border-box}',
    '.ttp__box{display:flex;flex-direction:column;width:100%;max-width:820px;max-height:100%;background:#fff;color:#1a1a1a;border-radius:16px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.3);font-size:15px;line-height:1.45}',
    '.ttp__head{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:1rem 1.25rem .75rem}',
    '.ttp__head h3{margin:0;font-size:1.2rem;font-weight:800}',
    '.ttp__x{width:36px;height:36px;border:0;border-radius:50%;background:#f2f2f2;color:#1a1a1a;font-size:1.4rem;line-height:1;cursor:pointer}',
    '.ttp__search{display:flex;gap:.5rem;padding:0 1.25rem .75rem;margin:0;position:relative}',
    '.ttp__search input{flex:1;min-width:0;margin:0;padding:.6rem .9rem;border:1px solid #d0d0d0;border-radius:999px;font:inherit}',
    '.ttp__search button{display:inline-flex;align-items:center;gap:.35rem;padding:.55rem 1rem;border:1.5px solid #1a1a1a;border-radius:999px;background:#fff;color:#1a1a1a;font:inherit;font-weight:700;cursor:pointer;white-space:nowrap}',
    '.ttp__search .ttp__go{background:#34e0a1;border-color:#34e0a1}',
    '.ttp__results{position:absolute;z-index:1001;inset-inline:1.25rem;top:100%;margin:-.4rem 0 0;padding:.35rem;list-style:none;background:#fff;border:1px solid #e0e0e0;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,.15);max-height:240px;overflow:auto}',
    '.ttp__results button{display:block;width:100%;padding:.55rem .7rem;border:0;border-radius:8px;background:none;color:inherit;font:inherit;text-align:start;cursor:pointer}',
    '.ttp__results button:hover,.ttp__results button:focus{background:#f2f2f2}',
    '.ttp__map{height:min(58vh,480px);min-height:260px;background:#eef1f4}',
    '.ttp__foot{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;padding:.9rem 1.25rem 1.1rem;border-top:1px solid #e0e0e0}',
    '.ttp__info{flex:1;min-width:220px}',
    '.ttp__addr{font-weight:700}',
    '.ttp__coords{color:#5c5c5c;font-size:.85rem;direction:ltr;unicode-bidi:isolate}',
    '.ttp__acts{display:flex;gap:.5rem}',
    '.ttp__acts button{padding:.6rem 1.2rem;border:1.5px solid #1a1a1a;border-radius:999px;background:#fff;color:#1a1a1a;font:inherit;font-weight:700;cursor:pointer}',
    '.ttp__acts .ttp__use{background:#1a1a1a;color:#fff}',
    '.ttp__acts .ttp__use:disabled{opacity:.4;cursor:default}',
    '.ttp-pin{background:none;border:0}',
    '.ttp-pin span{display:block;width:30px;height:30px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);background:#1a1a1a;border:3px solid #34e0a1;box-shadow:0 2px 8px rgba(0,0,0,.35)}',
    '@media (max-width:600px){.ttp{padding:0}.ttp__box{border-radius:0;height:100%}.ttp__map{flex:1;height:auto}.ttp__search .ttp__label{display:none}.ttp__acts{width:100%}.ttp__acts button{flex:1}}'
  ].join('');
  var ICON_MAP = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15M15 6v15"/></svg>';
  var ICON_ME = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>';

  var modal, map, marker, target, point = null, address = '', seq = 0, timer, loading;

  function esc(s) { return $('<div>').text(s).html(); }

  function loadLeaflet() {
    if (window.L && window.L.map) { return $.Deferred().resolve().promise(); }
    if (loading) { return loading; }
    var d = $.Deferred();
    $('<link rel="stylesheet">').attr('href', LEAFLET + 'leaflet.min.css').appendTo('head');
    var s = document.createElement('script');
    s.src = LEAFLET + 'leaflet.min.js';
    s.onload = function () { d.resolve(); };
    s.onerror = function () { loading = null; d.reject(); };
    document.head.appendChild(s);
    loading = d.promise();
    return loading;
  }

  function nominatim(path, params) {
    params.format = 'jsonv2';
    params.addressdetails = 1;
    params['accept-language'] = T.lang;
    return $.ajax({ url: 'https://nominatim.openstreetmap.org/' + path, data: params, dataType: 'json', timeout: 10000 });
  }

  // "Building, 12 Street, Area, City, Region, Country" without repeats.
  function formatAddress(r) {
    var a = r.address || {}, parts = [];
    var street = [a.house_number, a.road].filter(Boolean).join(' ');
    [r.name, street, a.neighbourhood || a.suburb || a.quarter || a.city_district,
      a.city || a.town || a.village || a.hamlet || a.municipality, a.state, a.country].forEach(function (p) {
      if (p && parts.indexOf(p) < 0) { parts.push(p); }
    });
    return parts.length ? parts.join(', ') : (r.display_name || '');
  }

  function build() {
    if (modal) { return; }
    modal = $(
      '<div class="ttp" hidden role="dialog" aria-modal="true" aria-labelledby="ttp-title"' + (T.rtl ? ' dir="rtl"' : '') + '>' +
        '<div class="ttp__box">' +
          '<div class="ttp__head"><h3 id="ttp-title">' + esc(t.title) + '</h3>' +
            '<button type="button" class="ttp__x" aria-label="' + esc(t.close) + '">&times;</button></div>' +
          '<form class="ttp__search" role="search">' +
            '<input type="search" placeholder="' + esc(t.search) + '" aria-label="' + esc(t.search) + '">' +
            '<button type="submit" class="ttp__go">' + esc(t.go) + '</button>' +
            '<button type="button" class="ttp__me">' + ICON_ME + '<span class="ttp__label">' + esc(t.me) + '</span></button>' +
            '<ul class="ttp__results" hidden></ul>' +
          '</form>' +
          '<div class="ttp__map"></div>' +
          '<div class="ttp__foot">' +
            '<div class="ttp__info" aria-live="polite"><div class="ttp__addr"></div><div class="ttp__coords"></div></div>' +
            '<div class="ttp__acts"><button type="button" class="ttp__cancel">' + esc(t.cancel) + '</button>' +
              '<button type="button" class="ttp__use" disabled>' + esc(t.use) + '</button></div>' +
          '</div>' +
        '</div>' +
      '</div>'
    ).appendTo('body');

    modal.on('click', function (e) { if (e.target === modal[0]) { close(); } });
    modal.find('.ttp__x, .ttp__cancel').on('click', close);
    modal.find('.ttp__use').on('click', use);
    modal.find('.ttp__search').on('submit', function (e) {
      e.preventDefault();
      search(modal.find('.ttp__search input').val(), false);
    });
    modal.find('.ttp__me').on('click', locateMe);
    modal.find('.ttp__results').on('click', 'button', function () {
      var r = $(this).data('place');
      modal.find('.ttp__results').prop('hidden', true).empty();
      goTo(r);
    });
    $(document).on('keydown', function (e) {
      if (e.key === 'Escape' && modal && !modal.prop('hidden')) { close(); }
    });
  }

  function status(addr, muted) {
    modal.find('.ttp__addr').text(addr).css('font-weight', muted ? 400 : 700);
  }

  function setPoint(latlng, knownAddress) {
    point = { lat: latlng.lat, lng: latlng.lng };
    if (!marker) {
      marker = L.marker(latlng, {
        draggable: true,
        icon: L.divIcon({ className: 'ttp-pin', html: '<span></span>', iconSize: [30, 30], iconAnchor: [15, 36] })
      }).addTo(map);
      marker.on('dragend', function () { setPoint(marker.getLatLng()); });
    } else {
      marker.setLatLng(latlng);
    }
    modal.find('.ttp__coords').text(point.lat.toFixed(6) + ', ' + point.lng.toFixed(6));
    modal.find('.ttp__use').prop('disabled', false);

    clearTimeout(timer);
    var req = ++seq;
    if (knownAddress) {
      address = knownAddress;
      status(address);
      return;
    }
    address = '';
    status(t.finding, true);
    timer = setTimeout(function () {
      nominatim('reverse', { lat: point.lat, lon: point.lng, zoom: 18 }).done(function (r) {
        if (req !== seq) { return; }
        address = r && !r.error ? formatAddress(r) : '';
        status(address || t.noAddr, !address);
      }).fail(function () {
        if (req === seq) { status(t.noAddr, true); }
      });
    }, 350);
  }

  function goTo(r) {
    var latlng = L.latLng(parseFloat(r.lat), parseFloat(r.lon));
    map.setView(latlng, 17);
    setPoint(latlng, formatAddress(r));
  }

  function search(q, quiet) {
    q = $.trim(q || '');
    var list = modal.find('.ttp__results').prop('hidden', true).empty();
    if (!q) { return; }
    nominatim('search', { q: q, limit: 6 }).done(function (results) {
      if (!results || !results.length) {
        if (!quiet) { status(t.noResult, true); }
        return;
      }
      if (quiet || results.length === 1) {
        if (quiet) { map.setView([parseFloat(results[0].lat), parseFloat(results[0].lon)], 15); } else { goTo(results[0]); }
        return;
      }
      results.forEach(function (r) {
        $('<li>').append($('<button type="button">').text(r.display_name).data('place', r)).appendTo(list);
      });
      list.prop('hidden', false);
    }).fail(function () { if (!quiet) { status(t.noResult, true); } });
  }

  function locateMe() {
    if (!navigator.geolocation) { status(t.noGeo, true); return; }
    navigator.geolocation.getCurrentPosition(function (pos) {
      var latlng = L.latLng(pos.coords.latitude, pos.coords.longitude);
      map.setView(latlng, 17);
      setPoint(latlng);
    }, function () { status(t.noGeo, true); }, { enableHighAccuracy: true, timeout: 10000 });
  }

  function open(container) {
    var form = container.closest('form');
    target = {
      text: container.find('input[type=text]').first(),
      lat: form.find('input[data-coordinate=lat]'),
      lng: form.find('input[data-coordinate=lng]')
    };
    build();
    modal.prop('hidden', false);
    $('body').addClass('ttp-open');
    modal.find('.ttp__results').prop('hidden', true).empty();
    modal.find('.ttp__search input').val('');
    modal.find('.ttp__coords').text('');
    modal.find('.ttp__use').prop('disabled', true);
    status(t.hint, true);

    loadLeaflet().done(function () {
      if (!map) {
        map = L.map(modal.find('.ttp__map')[0]);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
          maxZoom: 19,
          attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(map);
        map.on('click', function (e) { setPoint(e.latlng); });
      }
      if (marker) { map.removeLayer(marker); marker = null; }
      point = null;
      address = '';

      var lat = parseFloat(target.lat.val()), lng = parseFloat(target.lng.val()), text = $.trim(target.text.val());
      setTimeout(function () {
        map.invalidateSize();
        if (!isNaN(lat) && !isNaN(lng)) {
          map.setView([lat, lng], 17);
          setPoint(L.latLng(lat, lng), text);
        } else {
          map.setView(T.center, T.zoom);
          if (text) {
            modal.find('.ttp__search input').val(text);
            search(text, true);
          }
        }
      }, 0);
    }).fail(function () { status(t.mapError, true); });
  }

  function close() {
    clearTimeout(timer);
    seq++;
    modal.prop('hidden', true);
    $('body').removeClass('ttp-open');
    if (target && target.button) { target.button.trigger('focus'); }
  }

  function use() {
    if (!point) { return; }
    var lat = point.lat.toFixed(6), lng = point.lng.toFixed(6);
    target.text.val(address || (lat + ', ' + lng)).trigger('change');
    target.lat.val(lat).trigger('change');
    target.lng.val(lng).trigger('change');
    close();
  }

  $(document).on('hivepress:init', function (event, container) {
    $(container).find(hivepress.getSelector('location')).each(function () {
      var field = $(this), form = field.closest('form');
      // Listing forms only: skip search, filter and sort forms.
      if (field.data('ttpReady') || form.is('[class*="search"], [class*="filter"], [class*="sort"]')) { return; }
      field.data('ttpReady', true);
      if (!$('#ttp-css').length) { $('<style id="ttp-css">').text(CSS).appendTo('head'); }
      var button = $('<button type="button" class="ttp-btn">' + ICON_MAP + '<span>' + esc(t.button) + '</span></button>');
      button.on('click', function () {
        open(field);
        target.button = button;
      });
      field.after(button);
    });
  });
})(jQuery);
JS
    );
}
add_action('wp_enqueue_scripts', 'topten_location_picker_script', 20);
add_action('admin_enqueue_scripts', 'topten_location_picker_script', 20);
