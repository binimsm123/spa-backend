<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta name="robots" content="noindex, nofollow">
    <title>Find a business location</title>
    <style>
        * { box-sizing: border-box; }
        html, body { width: 100%; height: 100%; margin: 0; }
        body { display: flex; flex-direction: column; font: 15px system-ui, sans-serif; background: #f4f6f4; }
        #search { position: relative; z-index: 1; padding: 8px 16px 4px; }
        #search gmp-place-autocomplete { width: 100%; color-scheme: light; }
        #feedback { margin: 0; padding: 4px 16px 8px; color: #385148; }
        #feedback:empty { display: none; }
        #map { flex: 1; }
    </style>
    <script src="{{ asset('site/kyc-location-picker.js') }}" defer></script>
</head>
<body data-maps-key="{{ config('public_site.google_maps_key') }}" data-map-id="{{ config('public_site.google_maps_id') }}">
    <div id="search"></div>
    <p id="feedback" role="status"></p>
    <div id="map" aria-label="Choose a business location on Google Maps"></div>
</body>
</html>
