# IoT Readings API

Devices send earthquake-style readings to:

```text
POST /api/readings.php
```

The endpoint writes the reading into the existing `earthquakes` table, so it appears in **Earthquake Records** immediately and on the public map when latitude and longitude are included.

## Authentication

Send the device token in either header:

```http
Authorization: Bearer YOUR_DEVICE_TOKEN
```

or:

```http
X-API-Key: YOUR_DEVICE_TOKEN
```

The token itself is not stored in the database. `app/config.php` stores only its SHA-256 hash in `IOT_API_KEY_HASH`.

To change the token, generate a new one and replace the hash:

```bat
C:\xampp\php\php.exe -r "echo hash('sha256', 'YOUR_NEW_TOKEN');"
```

Then update `IOT_API_KEY_HASH` in `app/config.php`.

## Accepted JSON fields

Required:

| Field | Aliases | Notes |
|---|---|---|
| timestamp | `occurred_at`, `time`, `recorded_at`, `datetime` | ISO date, MySQL datetime, Unix seconds, or Unix milliseconds |
| magnitude | `mag`, `value` | Number from 0 to 10 |

Optional:

| Field | Aliases | Default |
|---|---|---|
| sensor_id | `device_id`, `device`, `sensor` | none |
| latitude | `lat` | null |
| longitude | `lon`, `lng` | null |
| depth_km | `depth` | `0` |
| location | `place` | `IoT sensor: <sensor_id>` |
| description | `notes`, `note` | auto-generated note |

Latitude and longitude must be sent together.

## Example request

```bash
curl -X POST http://localhost:8000/api/readings.php \
  -H "Authorization: Bearer YOUR_DEVICE_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "sensor_id": "sensor-01",
    "timestamp": "2026-12-02T23:30:00+08:00",
    "magnitude": 3.2,
    "depth_km": 5,
    "latitude": 13.7563,
    "longitude": 121.0583,
    "notes": "Vibration threshold exceeded"
  }'
```

Successful response:

```json
{
  "ok": true,
  "id": 123,
  "received_at": "2026-12-02 23:30:01"
}
```

Failed response examples:

```json
{"ok":false,"error":"Invalid API key."}
{"ok":false,"error":"Magnitude must be between 0 and 10."}
{"ok":false,"error":"Send both latitude and longitude, or neither."}
```

## ESP32 example

A complete sketch is included at:

```text
iot/esp32_readings/esp32_readings.ino
```

Before uploading it, edit:

```cpp
WIFI_SSID
WIFI_PASSWORD
SERVER_URL
API_TOKEN
SENSOR_ID
SENSOR_LOCATION
LATITUDE
LONGITUDE
```

Also replace `readMagnitude()` with the formula for your actual sensor.

For local testing, run:

```bat
C:\xampp\php\php.exe -S 0.0.0.0:8000 -t public
```

Use your PC's LAN IP in the sketch, for example:

```cpp
const char* SERVER_URL = "http://192.168.1.10:8000/api/readings.php";
```

Do not use `localhost` or `127.0.0.1` in the ESP32 sketch. On the ESP32, those refer to the ESP32 itself.

For HTTPS, use `WiFiClientSecure`:

```cpp
#include <WiFiClientSecure.h>

WiFiClientSecure client;
client.setInsecure(); // local/demo only; use a real CA certificate online

HTTPClient http;
http.begin(client, SERVER_URL);
```

For an online deployment, prefer a valid host certificate and `client.setCACert(...)` instead of `setInsecure()`.

## Limits

- Request body limit: 16 KB
- Timestamp must not be more than 5 minutes in the future
- Timestamp must not be older than 30 days
- Magnitude: 0 to 10
- Depth: 0 to 700 km

The endpoint does not accept arbitrary sensor values such as temperature or humidity. It expects a magnitude-like reading because it inserts into the earthquake records table.
