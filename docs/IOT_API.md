# IoT Readings API

Devices send vibration readings to:

```text
POST /api/readings.php
```

The endpoint writes each reading into the existing `earthquakes` table, so it appears in **Vibration Records**, **History**, the public live monitor, and the admin dashboard. There is no real earthquake magnitude; `magnitude` carries derived **intensity** (Low / Medium / High).

**Trigger rule:** send one reading only when vibration is *detected* (a `0 → 1` rising edge). Do **not** send anything while idle `0`, and do not stream every `1`. Keep `1` (vibration) and `0` (no vibration) as the sensor's raw states; the device decides when a `1` follows a `0`.

## Authentication

Each sensor site has its **own device token**. Tokens are created on the
**Sensor Sites** admin page (`sites.php`) and shown **once** — copy it then.
The server stores only a bcrypt hash, so the token cannot be displayed again later.

Send the token in this header:

```http
X-Device-Token: YOUR_DEVICE_TOKEN
```

`X-API-Key: YOUR_DEVICE_TOKEN` and `Authorization: Bearer YOUR_DEVICE_TOKEN`
are also accepted.

The request body's `sensor_id` must match the **Device key** of the site that
owns the token. If the site is disabled or the token does not match, the request
is rejected.

To replace a token, open **Sensor Sites** and click **Regenerate**. The old token
stops working immediately. **Revoke** disables the current token until you
generate a new one.

## Add a device

1. Open **Sensor Sites** in the admin area and fill in the site name.
2. Leave **Device key** empty to have one generated, or enter your own
   (for example `sensor-a-01`) and use the same value for `DEVICE_KEY` in the sketch.
3. Click **Add Site**. The device token is shown once — paste it into the sketch
   as `API_TOKEN`.
4. Watch the **Last seen** column: it updates when the server accepts a reading,
   so "Never" means the device has not reached the API yet.

## Accepted JSON fields

Required:

| Field | Aliases | Notes |
|---|---|---|
| magnitude | `mag`, `value` | Number from 0 to 10. Vibration sensor sends derived intensity: `2` Low, `4` Medium, `6` High |
| sensor_id | `device_id`, `device`, `sensor` | **Required.** Must match a Sensor Sites device key. The site's token is checked against it |

Optional:

| Field | Aliases | Default |
|---|---|---|
| timestamp | `occurred_at`, `time`, `recorded_at`, `datetime` | Server receipt time. ISO date, MySQL datetime, Unix seconds, or Unix milliseconds. A missing, unparseable, too-old, too-new, or otherwise invalid value is replaced with server receipt time |
| duration_sec | `duration` | `ALARM_HOLD_SEC` (3) |
| location | `place` | the matched site's name |
| description | `notes`, `note` | auto-generated note with the device key |
| latitude | `lat` | null (retained; no map) |
| longitude | `lon`, `lng` | null (retained; no map) |
| depth_km | `depth` | `0` (retained; not shown) |

If you send latitude or longitude, send both.

## Example request

```bash
curl -X POST https://quaketrack.tech/api/readings.php \
  -H "X-Device-Token: YOUR_DEVICE_TOKEN" \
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
  "site": "Sensor Site A",
  "received_at": "2026-12-02 23:30:01",
  "time_source": "device"
}
```

`time_source` is `"device"` when your device timestamp was accepted, `"server"` when
the server stamped event time on receipt.

Failed response examples:

```json
{"ok":false,"error":"Invalid device token."}
{"ok":false,"error":"sensor_id is required."}
{"ok":false,"error":"This site is disabled."}
{"ok":false,"error":"Magnitude must be between 0 and 10."}
{"ok":false,"error":"Send both latitude and longitude, or neither."}
{"ok":false,"error":"Too many requests. Try again in a minute."}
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
API_TOKEN      // copy from Sensor Sites when the site is created/regenerated
DEVICE_KEY     // must match the site's device key, e.g. sensor-a-01
VIBRATION_PIN  // digital output from your vibration sensor
BUZZER_PIN     // optional sound output
```

At boot the sketch prints the **Device key**, a **token hint** (for example
`777ce2...193d`) and the API URL. Compare the hint with the **Token** column in
Sensor Sites to confirm the right token was pasted. If `API_TOKEN` is still the
placeholder, the sketch warns and skips sending. Rejected requests print a plain
reason (`401` → regenerate token / check `DEVICE_KEY`; `403` → site disabled;
`429` → rate limited).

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
- Rate limit: 600 requests per minute per IP, 120 per minute per device key.
  Over the limit returns HTTP `429` with `Retry-After: 60`

The endpoint does not accept arbitrary sensor values such as temperature or humidity. For a binary vibration sensor, `magnitude` carries derived intensity in a magnitude-like field because events are stored in the existing `earthquakes` table; it is **not** a calibrated earthquake magnitude.
