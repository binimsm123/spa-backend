const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const script = readFileSync(join(__dirname, '../public/site/kyc-location-picker.js'), 'utf8');

test('KYC Google Maps reports the selected place and ignores older pin lookups', async () => {
  const messages = [];
  const mapListeners = {};
  const searchListeners = {};
  const pinListeners = {};
  const lookups = [];
  let marker;
  const window = {
    location: { hash: '#channel=outlet-1&latitude=27.7&longitude=85.3' },
    ReactNativeWebView: { postMessage: (message) => messages.push(JSON.parse(message)) },
  };
  const elements = { search: { append() {} }, feedback: {}, map: {} };
  const document = {
    body: { dataset: { mapsKey: 'test-key', mapId: 'DEMO_MAP_ID' } },
    referrer: '',
    getElementById: (id) => elements[id],
    createElement: () => ({}),
    head: { append() {} },
  };

  const libraries = {
    maps: { Map: class {
      addListener(name, callback) { mapListeners[name] = callback; }
      setCenter() {}
      setZoom() {}
    } },
    marker: { AdvancedMarkerElement: class {
      constructor({ position }) { this.position = position; marker = this; }
      addEventListener(name, callback) { pinListeners[name] = callback; }
    } },
    places: { PlaceAutocompleteElement: class {
      addEventListener(name, callback) { searchListeners[name] = callback; }
      setAttribute() {}
    } },
    geocoding: { Geocoder: class {
      geocode() { return new Promise((resolve) => lookups.push(resolve)); }
    } },
  };
  const google = { maps: { importLibrary: async (name) => libraries[name] } };

  runInNewContext(script, { window, document, google, URLSearchParams, setTimeout, clearTimeout });
  await window.initializeCharuwayLocationPicker();
  assert.equal(marker.position.lat, 27.7);
  assert.equal(messages.length, 0);
  mapListeners.tilesloaded();
  assert.equal(messages.at(-1).type, 'ready');

  mapListeners.click({ latLng: { lat: 27.71, lng: 85.31 } });
  assert.equal(messages.at(-1).type, 'resolving');
  await searchListeners['gmp-select']({ placePrediction: { toPlace: () => ({
    location: { lat: 27.718, lng: 85.328 },
    formattedAddress: 'Durbar Marg, Kathmandu, Nepal',
    addressComponents: [{ types: ['locality'], longText: 'Kathmandu' }],
    fetchFields: async () => {},
  }) } });
  assert.deepEqual(messages.at(-1), {
    source: 'charuway-location-map', channel: 'outlet-1', type: 'select',
    point: { latitude: 27.718, longitude: 85.328 },
    address: 'Durbar Marg, Kathmandu, Nepal', city: 'Kathmandu',
  });
  lookups[0]({ results: [] });
  await new Promise(setImmediate);
  assert.equal(messages.filter((message) => message.type === 'select').length, 1);

  marker.position = { lat: 27.67, lng: 85.33 };
  pinListeners['gmp-dragend']();
  lookups[1]({ results: [{
    types: ['street_address'], formatted_address: 'Patan, Nepal',
    address_components: [{ types: ['administrative_area_level_3'], long_name: 'Lalitpur' }],
  }] });
  await new Promise(setImmediate);
  assert.equal(messages.at(-1).address, 'Patan, Nepal');
  assert.equal(messages.at(-1).city, 'Lalitpur');
});
