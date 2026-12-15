(() => {
  const settings = new URLSearchParams(window.location.hash.slice(1));
  const channel = settings.get('channel');
  const latitude = settings.get('latitude');
  const longitude = settings.get('longitude');
  const initial = latitude && longitude &&
    Math.abs(Number(latitude)) <= 90 && Math.abs(Number(longitude)) <= 180
    ? { lat: Number(latitude), lng: Number(longitude) }
    : null;
  const parentOrigin = document.referrer ? new URL(document.referrer).origin : null;
  const feedback = document.getElementById('feedback');

  function send(type, fields = {}) {
    const message = { source: 'charuway-location-map', channel, type, ...fields };
    if (window.ReactNativeWebView) {
      window.ReactNativeWebView.postMessage(JSON.stringify(message));
    } else if (parentOrigin) {
      window.parent.postMessage(message, parentOrigin);
    }
  }

  function showError(message) {
    feedback.textContent = message;
    send('error', { message });
  }

  function cityFrom(components) {
    for (const type of ['locality', 'postal_town', 'administrative_area_level_3', 'sublocality_level_1']) {
      const component = components.find((item) => item.types.includes(type));
      const city = component?.longText ?? component?.long_name;
      if (city) return city;
    }
    return '';
  }

  async function lookupWithTimeout(lookup) {
    let timer;
    try {
      return await Promise.race([lookup, new Promise((_, reject) => {
        timer = setTimeout(() => reject(new Error('Address lookup timed out.')), 8000);
      })]);
    } finally {
      clearTimeout(timer);
    }
  }

  let authorizationFailed = false;
  window.gm_authFailure = () => {
    authorizationFailed = true;
    showError('Google Maps could not authorize this app.');
  };

  window.initializeCharuwayLocationPicker = async () => {
    delete window.initializeCharuwayLocationPicker;
    try {
      const [{ Map }, { AdvancedMarkerElement }, { PlaceAutocompleteElement }, { Geocoder }] = await Promise.all([
        google.maps.importLibrary('maps'),
        google.maps.importLibrary('marker'),
        google.maps.importLibrary('places'),
        google.maps.importLibrary('geocoding'),
      ]);
      if (authorizationFailed) return;

      const map = new Map(document.getElementById('map'), {
        center: initial ?? { lat: 27.7172, lng: 85.324 },
        zoom: initial ? 16 : 13,
        mapId: document.body.dataset.mapId?.trim() || 'DEMO_MAP_ID',
        streetViewControl: false,
        mapTypeControl: false,
        fullscreenControl: false,
        gestureHandling: 'greedy',
      });
      const geocoder = new Geocoder();
      const search = new PlaceAutocompleteElement({ requestedRegion: 'np' });
      search.placeholder = 'Search for an address or business';
      search.setAttribute('aria-label', 'Search for an address or business');
      document.getElementById('search').append(search);

      let marker;
      let latestRequest = 0;
      function placePin(position) {
        if (marker) {
          marker.position = position;
          return;
        }
        marker = new AdvancedMarkerElement({ map, position, gmpDraggable: true, title: 'Selected business location' });
        marker.addEventListener('gmp-dragend', () => void resolvePin(marker.position));
      }
      function beginLookup(message) {
        feedback.textContent = message;
        send('resolving');
        return ++latestRequest;
      }
      function reportSelection(position, address, city) {
        const latitude = typeof position.lat === 'function' ? position.lat() : position.lat;
        const longitude = typeof position.lng === 'function' ? position.lng() : position.lng;
        feedback.textContent = address && city ? '' : 'Fill in any missing address details in the form.';
        send('select', { point: { latitude, longitude }, address, city });
      }
      async function resolvePin(position) {
        if (!position) return;
        placePin(position);
        const request = beginLookup('Finding the pin’s address…');
        let address = '';
        let city = '';
        try {
          const { results } = await lookupWithTimeout(geocoder.geocode({ location: position, fulfillOnZeroResults: true }));
          const match = results.find((result) => !result.types.includes('plus_code')) ?? results[0];
          address = match?.formatted_address ?? '';
          city = cityFrom(match?.address_components ?? []) ||
            results.map((result) => cityFrom(result.address_components)).find(Boolean) || '';
        } catch {
          // The chosen coordinates are still usable with manually entered address details.
        }
        if (request === latestRequest) reportSelection(position, address, city);
      }

      if (initial) placePin(initial);
      map.addListener('tilesloaded', () => {
        if (!authorizationFailed) send('ready');
      });
      map.addListener('click', (event) => void resolvePin(event.latLng));
      search.addEventListener('gmp-select', async ({ placePrediction }) => {
        const request = beginLookup('Finding the selected place…');
        try {
          const place = placePrediction.toPlace();
          await lookupWithTimeout(place.fetchFields({ fields: ['location', 'formattedAddress', 'addressComponents'] }));
          if (request !== latestRequest) return;
          if (!place.location) throw new Error('The selected place has no coordinates.');
          placePin(place.location);
          map.setCenter(place.location);
          map.setZoom(17);
          reportSelection(place.location, place.formattedAddress ?? '', cityFrom(place.addressComponents ?? []));
        } catch {
          if (request !== latestRequest) return;
          feedback.textContent = 'Could not find that place. Try another result or tap the map.';
          send('lookup-error');
        }
      });
      search.addEventListener('gmp-error', () => {
        feedback.textContent = 'Place search is unavailable. You can still tap the map.';
      });
    } catch {
      showError('Google Maps could not load. Please try again.');
    }
  };

  const key = document.body.dataset.mapsKey?.trim();
  if (!key) {
    showError('Google Maps is not configured for this app.');
    return;
  }
  const script = document.createElement('script');
  const query = new URLSearchParams({ key, loading: 'async', v: 'weekly', region: 'NP', callback: 'initializeCharuwayLocationPicker' });
  script.src = `https://maps.googleapis.com/maps/api/js?${query}`;
  script.async = true;
  script.onerror = () => showError('Google Maps could not load. Check your connection and try again.');
  document.head.append(script);
})();
