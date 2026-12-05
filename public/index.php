<?php
// index.php - PUBLIC home page: live earthquake map locked to Batangas. No login needed.
require __DIR__ . '/../app/config.php';

// Our own saved records that have map coordinates.
// Records added automatically from USGS (usgs_id is filled) are already on the live layer, so skip them here.
try {
    $saved = $pdo->query('SELECT location, occurred_at, magnitude, depth_km, description, latitude, longitude
                          FROM earthquakes WHERE latitude IS NOT NULL AND longitude IS NOT NULL AND usgs_id IS NULL
                          ORDER BY occurred_at DESC')->fetchAll();
} catch (PDOException $e) {      // old database without the usgs_id column
    $saved = $pdo->query('SELECT location, occurred_at, magnitude, depth_km, description, latitude, longitude
                          FROM earthquakes WHERE latitude IS NOT NULL AND longitude IS NOT NULL
                          ORDER BY occurred_at DESC')->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Batangas Live Earthquake Map | QuakeTrack</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <div class="pubbar">
    <div class="brand" style="margin:0">Quake<span>Track</span> <small>Batangas Earthquake Map</small></div>
    <div class="pubright">
      <?php if (isset($_SESSION['username'])): ?>
        <a href="dashboard.php" class="btn">Go to Dashboard</a>
      <?php else: ?>
        <a href="login.php" class="btn">Admin Login</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="pubmain">
    <div class="box">
      <div class="filters">
        <label style="margin:0">Show live earthquakes with magnitude at least</label>
        <select id="minmag" style="max-width:120px">
          <option value="2.5">2.5</option>
          <option value="3">3.0</option>
          <option value="4">4.0</option>
          <option value="5">5.0</option>
        </select>
      </div>
      <p class="small" id="status">Loading live data...</p>

      <div id="map"></div>

      <div class="legend">
        <span><i style="background:#2a9d8f"></i> Below 3.0</span>
        <span><i style="background:#f77f00"></i> 3.0 - 4.9</span>
        <span><i style="background:#d62828"></i> 5.0 and above</span>
        <span><i class="ring"></i> Thick dark border = our saved record</span>
      </div>
    </div>

    <div class="box">
      <h3>Latest live earthquakes (Batangas only)</h3>
      <table>
        <tr><th>Time</th><th>Magnitude</th><th>Place</th><th>Depth</th></tr>
        <tbody id="latest"><tr><td colspan="4">Loading...</td></tr></tbody>
      </table>
    </div>

    <p class="footer">Live data: USGS Earthquake Hazards Program (updates every 5 minutes). Map: OpenStreetMap.
      This is a school project, <b>not</b> an official warning system. For official information visit PHIVOLCS (phivolcs.dost.gov.ph).
      Only earthquakes inside Batangas are shown. Records added by hand are fictional samples; new Batangas earthquakes are saved automatically from USGS.</p>
  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
  <script>
    // Saved records from our database (sent by PHP).
    var saved = <?= json_encode($saved, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    // 0. BATANGAS AREA. The outline lives in config.php (BATANGAS_AREA), so the map and the auto-import always agree.
    var BATANGAS = <?= json_encode(BATANGAS_AREA) ?>;
    var BATANGAS_BOX = L.latLngBounds(BATANGAS);   // smallest rectangle around the outline

    // Is this point inside the Batangas outline? (ray-casting test)
    function inBatangas(lat, lon) {
      var inside = false;
      for (var i = 0, j = BATANGAS.length - 1; i < BATANGAS.length; j = i++) {
        var yi = BATANGAS[i][0], xi = BATANGAS[i][1], yj = BATANGAS[j][0], xj = BATANGAS[j][1];
        if (((yi > lat) !== (yj > lat)) && (lon < (xj - xi) * (lat - yi) / (yj - yi) + xi)) inside = !inside;
      }
      return inside;
    }

    // 1. Create the map and LOCK it to Batangas (cannot be dragged or zoomed out past it).
    var map = L.map('map', {
      maxBounds: BATANGAS_BOX.pad(0.1),
      maxBoundsViscosity: 1.0
    });
    map.fitBounds(BATANGAS_BOX);
    map.setMinZoom(map.getZoom());   // zooming out further than "all of Batangas" is not allowed
    L.polygon(BATANGAS, {color: '#4e342e', weight: 2, dashArray: '6 6', fill: false, interactive: false}).addTo(map);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    // 2. Two layers the visitor can switch on and off.
    var liveLayer = L.layerGroup().addTo(map);
    var savedLayer = L.layerGroup().addTo(map);
    L.control.layers(null, {
      'Live earthquakes (USGS)': liveLayer,
      'Our saved records': savedLayer
    }, {collapsed: false}).addTo(map);

    // Helpers
    function color(mag) { return mag >= 5 ? '#d62828' : (mag >= 3 ? '#f77f00' : '#2a9d8f'); }
    function esc(text) { var d = document.createElement('div'); d.textContent = text; return d.innerHTML; }
    function circle(lat, lon, mag, border, weight) {
      return L.circleMarker([lat, lon], {
        radius: 4 + mag * 2, color: border, weight: weight,
        fillColor: color(mag), fillOpacity: 0.7
      });
    }

    // 3. Draw our saved records.
    saved.forEach(function (r) {
      if (!inBatangas(Number(r.latitude), Number(r.longitude))) return;   // Batangas only
      var mag = Number(r.magnitude);
      circle(Number(r.latitude), Number(r.longitude), mag, '#4e342e', 3)
        .bindPopup('<b>' + esc(r.location) + '</b><br>Magnitude ' + mag.toFixed(1) +
                   '<br>Depth ' + Number(r.depth_km).toFixed(1) + ' km<br>' + esc(r.occurred_at) +
                   '<br>' + esc(r.description || '') + '<br><i>Saved record</i>')
        .addTo(savedLayer);
    });

    // 4. Load LIVE earthquakes from USGS (last 30 days, Batangas area only).
    function loadLive() {
      var minMag = document.getElementById('minmag').value;
      var start = new Date(Date.now() - 30 * 24 * 3600 * 1000).toISOString().slice(0, 10);
      var url = 'https://earthquake.usgs.gov/fdsnws/event/1/query?format=geojson&orderby=time&limit=500' +
                '&minlatitude=' + BATANGAS_BOX.getSouth() + '&maxlatitude=' + BATANGAS_BOX.getNorth() +
                '&minlongitude=' + BATANGAS_BOX.getWest() + '&maxlongitude=' + BATANGAS_BOX.getEast() +
                '&minmagnitude=' + minMag + '&starttime=' + start;

      fetch(url)
        .then(function (res) { if (!res.ok) throw new Error('bad response'); return res.json(); })
        .then(function (data) {
          liveLayer.clearLayers();
          var rows = '', count = 0, strongest = 0;

          data.features.forEach(function (f) {
            var p = f.properties, c = f.geometry.coordinates;      // c = [longitude, latitude, depth]
            if (p.mag === null) return;
            if (!inBatangas(c[1], c[0])) return;                    // inside the box but outside Batangas (Cavite, Mindoro...)
            count++;
            if (p.mag > strongest) strongest = p.mag;
            var when = new Date(p.time).toLocaleString('en-PH');

            circle(c[1], c[0], p.mag, '#ffffff', 1)
              .bindPopup('<b>' + esc(p.place) + '</b><br>Magnitude ' + p.mag.toFixed(1) +
                         '<br>Depth ' + c[2].toFixed(1) + ' km<br>' + esc(when))
              .addTo(liveLayer);

            if (count <= 10) {
              rows += '<tr><td>' + esc(when) + '</td><td>' + p.mag.toFixed(1) + '</td><td>' +
                      esc(p.place) + '</td><td>' + c[2].toFixed(1) + ' km</td></tr>';
            }
          });

          fetch('sync.php').catch(function () {});   // quietly auto-add new earthquakes to the database (server limits it to once per 5 min)
          document.getElementById('latest').innerHTML = rows || '<tr><td colspan="4">No earthquakes found in Batangas.</td></tr>';
          document.getElementById('status').textContent = count + ' live earthquakes in Batangas in the last 30 days' +
            (count ? ' | Strongest: M ' + strongest.toFixed(1) : '') +
            ' | Updated ' + new Date().toLocaleTimeString('en-PH');
        })
        .catch(function () {
          document.getElementById('status').textContent = 'Could not load live data. Please check your internet connection.';
        });
    }

    loadLive();                                              // load now
    setInterval(loadLive, 5 * 60 * 1000);                    // and again every 5 minutes
    document.getElementById('minmag').onchange = loadLive;   // reload when the filter changes
  </script>
</body>
</html>
