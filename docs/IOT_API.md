# IoT Readings API

Devices send vibration readings to:

```text
POST /api/readings.php
```

The endpoint writes each reading into the existing `earthquakes` table, so it appears in **Vibration Records**, **History**, the public live monitor, and the admin dashboard. There is no real earthquake magnitude; `magnitude` carries derived **intensity** (Low / Medium / High).

**Trigger rule:** send one reading only when vibration is *detected* (a `0 → 1` rising edge). Do **not** send anything while idle `0`, and do not stream every `1`. Keep `1` (vibration) and `0` (no vibration) as the sensor's raw states; the device decides when a `1` follows a `0`.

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
| magnitude | `mag`, `value` | Number from 0 to 10. Vibration sensor sends derived intensity: `2` Low, `4` Medium, `6` High |

Optional:

| Field | Aliases | Default |
|---|---|---|
| timestamp | `occurred_at`, `time`, `recorded_at`, `datetime` | Server receipt time. ISO date, MySQL datetime, Unix seconds, or Unix milliseconds. A missing, unparseable, too-old, too-new, or otherwise invalid value is replaced with server receipt time |
| sensor_id | `device_id`, `device`, `sensor` | none. If it matches a **Sensor Sites** device key, the event uses that site name |
| duration_sec | `duration` | `ALARM_HOLD_SEC` (3) |
| location | `place` | matching site name, or `IoT reading` |
| description | `notes`, `note` | auto-generated note |
| latitude | `lat` | null (retained; no map) |
| longitude | `lon`, `lng` | null (retained; no map) |
| depth_km | `depth` | `0` (retained; not shown) |

If you send latitude or longitude, send both.

## Example request

```bash
curl -X POST https://quaketrack.tech/api/readings.php \
  -H "Authorization: Bearer YOUR_DEVICE_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "sensor_id": "sensor-a-01",
    "timestamp": "2026-12-02T23:30:00+08:00",
    "magnitude": 4,
    "duration_sec": 3,
    "notes": "Vibration detected, lasted 3s"
  }'
```

Successful response:

```json
{
  "ok": true,
  "id": 123,
  "received_at": "2026-12-02 23:30:01",
  "time_source": "device"
}
```

`time_source` is `"device"` when your device timestamp was accepted, `"server"` when
the server stamped event time on receipt.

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
SENSOR_ID      // match Sensor Sites -> device_key, e.g. sensor-a-01
VIBRATION_PIN  // digital output from your vibration sensor
BUZZER_PIN     // optional sound output
```

**Production** (`quaketrack.tech`, HTTPS) is already set in `SERVER_URL`:

```cpp
const char* SERVER_URL = "https://quaketrack.tech/api/readings.php";
```

**Clock:** the sketch syncs time via NTP (`syncClock()`); it retries in stages
(name servers, then NTP by IP) and prints DNS / router diagnostics. Timestamps are
**optional**: with a valid clock the event sends device time; otherwise it sends
no timestamp and the server stamps event time on receipt. The response's
`time_source` shows which happened. Events are no longer dropped for a clock problem.

**Sound hold:** `HOLD_MS = 3000`. Sound (`BUZZER_PIN`) and the web alarm stay on
for **3 seconds after the last vibration**. `ALARM_HOLD_SEC` in
`app/config.php` is set to `3` to match.

**Events:** `sendReading()` runs only on a `0 → 1` rising edge. `magnitude`
carries derived intensity (`2` Low / `4` Medium / `6` High); `duration_sec`
is `3`. No coordinates or depth are needed.

For local testing with plain HTTP on your LAN, run:

```bat
C:\xampp\php\php.exe -S 0.0.0.0:8000 -t public
```

Set `SERVER_URL` to your PC's LAN IP, e.g.:

```cpp
const char* SERVER_URL = "http://192.168.1.10:8000/api/readings.php";
```

and replace `http.begin(client, SERVER_URL);` with:

```cpp
WiFiClient client;          // plain HTTP instead of WiFiClientSecure
http.begin(client, SERVER_URL);
```

Do not use `localhost` or `127.0.0.1`. On the ESP32, those refer to the ESP32 itself.

For real HTTPS deployment, replace `client.setInsecure();` with a valid root CA:

```cpp
client.setCACert(ROOT_CA);   // instead of setInsecure()
```

## Limits

- Request body limit: 16 KB
- Timestamp, when supplied, must not be more than 5 minutes in the future
- Timestamp, when supplied, must not be older than 30 days
  (values outside the accepted window are replaced with server receipt time, not rejected)
- Magnitude: 0 to 10 (vibration sensor uses `2`, `4`, `6`)
- `duration_sec`: 0 to 86400
- Depth (if sent): 0 to 700 km

The endpoint does not accept arbitrary sensor values such as temperature or humidity. For a binary vibration sensor, `magnitude` carries derived intensity in a magnitude-like field because events are stored in the existing `earthquakes` table; it is **not** a calibrated earthquake magnitude.
