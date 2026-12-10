/* Map picker (OpenStreetMap through Leaflet). Every .mapfield block: address text + pin (latitude / longitude).
   Works offline too: if the map cannot load the person can still type the address. */
(function () {
  function init(box) {
    var addr = box.querySelector('.mf-addr'), latEl = box.querySelector('.mf-lat'), lngEl = box.querySelector('.mf-lng');
    var hint = box.querySelector('.mf-hint'), div = box.querySelector('.mf-map'), q = box.querySelector('.mf-q');
    if (!window.L) {
      div.style.display = 'none'; box.querySelector('.mapbar').style.display = 'none'; box.querySelector('.mf-me').style.display = 'none';
      hint.textContent = 'The map could not load. Please type the address above.'; box.dataset.ready = '0'; return;
    }
    box.dataset.ready = '1';
    var lat0 = parseFloat(latEl.value), lng0 = parseFloat(lngEl.value), has = !isNaN(lat0) && !isNaN(lng0), marker = null;
    var map = L.map(div).setView(has ? [lat0, lng0] : [22.5, 79], has ? 15 : 5);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap contributors' }).addTo(map);
    box.__map = map;
    function shortName(j) {
      var a = j.address || {};
      var parts = [a.suburb || a.neighbourhood || a.road, a.city || a.town || a.village || a.county, a.state].filter(Boolean);
      return (parts.length ? parts.join(', ') : (j.display_name || '')).slice(0, 200);
    }
    function setPoint(lat, lng, reverse) {
      if (!marker) {
        marker = L.marker([lat, lng], { draggable: true }).addTo(map);
        marker.on('dragend', function () { var p = marker.getLatLng(); setPoint(p.lat, p.lng, true); });
      } else marker.setLatLng([lat, lng]);
      latEl.value = lat.toFixed(6); lngEl.value = lng.toFixed(6);
      addr.classList.remove('invalid');
      if (reverse) {
        hint.textContent = 'Finding the address...';
        fetch('https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&zoom=17&lat=' + lat + '&lon=' + lng)
          .then(function (r) { return r.json(); })
          .then(function (j) { if (j && (j.address || j.display_name)) addr.value = shortName(j); hint.textContent = 'Pin set. You can still edit the address text.'; })
          .catch(function () { hint.textContent = 'Pin set. Type the address above.'; });
      } else hint.textContent = 'Pin set. Drag it to adjust.';
    }
    box.__setPoint = setPoint;
    if (has) setPoint(lat0, lng0, false);
    map.on('click', function (e) { setPoint(e.latlng.lat, e.latlng.lng, true); });
    function search() {
      var t = q.value.trim() || addr.value.trim();
      if (!t) return;
      hint.textContent = 'Searching...';
      fetch('https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=1&q=' + encodeURIComponent(t))
        .then(function (r) { return r.json(); })
        .then(function (list) {
          if (!list.length) { hint.textContent = 'Place not found. Try a bigger area or tap the map.'; return; }
          var r = list[0], la = parseFloat(r.lat), lo = parseFloat(r.lon);
          map.setView([la, lo], 16); setPoint(la, lo, false); addr.value = shortName(r);
        }).catch(function () { hint.textContent = 'Search failed. Check your internet and try again.'; });
    }
    box.querySelector('.mf-go').addEventListener('click', search);
    q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search(); } });
    box.querySelector('.mf-me').addEventListener('click', function () {
      if (!navigator.geolocation) { hint.textContent = 'Your browser cannot share location.'; return; }
      hint.textContent = 'Getting your location...';
      navigator.geolocation.getCurrentPosition(function (p) { map.setView([p.coords.latitude, p.coords.longitude], 16); setPoint(p.coords.latitude, p.coords.longitude, true); },
        function () { hint.textContent = 'Location permission denied. Search or tap the map instead.'; });
    });
    window.addEventListener('ektastep', function () { setTimeout(function () { map.invalidateSize(); }, 60); });
  }
  document.querySelectorAll('.mapfield').forEach(init);
})();
