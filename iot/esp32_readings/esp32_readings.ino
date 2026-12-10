/*
  QuakeTrack ESP32 - Binary Vibration Sensor sender

  Sends vibration events to:
    POST /api/readings.php   (https://quaketrack.tech/api/readings.php)

  Hardware:
    - Vibration sensor output  -> VIBRATION_PIN
    - Buzzer output            -> BUZZER_PIN    (optional; stays on 3 s after last vibration)
    - Sensor polarity          -> VIBRATION_ACTIVE_LOW (true if sensor outputs LOW when vibration)

  Required edits:
    1. WIFI_SSID and WIFI_PASSWORD
    2. SERVER_URL
    3. DEVICE_KEY    (Sensor Sites -> Device key, e.g. sensor-a-01)
    4. API_TOKEN     (Sensor Sites -> Generate token; 48 characters, shown once)
    5. VIBRATION_PIN / BUZZER_PIN for your wiring

  Behavior:
    - A reading is sent ONLY on a 0 -> 1 rising edge (a newly detected vibration).
    - Quiet 0 readings are NOT sent.
    - A vibration event = one detection burst; the alarm holds for HOLD_MS (3 s)
      after the last vibration. Sound + web alarm stay on during the hold.
    - Intensity (sent in `magnitude` as 2 Low / 4 Medium / 6 High) is derived
      from how many rising-edge triggers happened in INTENSITY_WINDOW_MS.
    - `duration_sec` reports the alarm hold time (3 s).

  Local testing (plain HTTP on your LAN instead of quaketrack.tech):
    C:\xampp\php\php.exe -S 0.0.0.0:8000 -t public
    SERVER_URL = "http://192.168.1.10:8000/api/readings.php"
    and change `http.begin(client, SERVER_URL);` to use a plain WiFiClient:
      WiFiClient client; http.begin(client, SERVER_URL);
*/

#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <time.h>

const char* WIFI_SSID     = "YOUR_WIFI_NAME";
const char* WIFI_PASSWORD = "YOUR_WIFI_PASSWORD";

// Production (quaketrack.tech domain, HTTPS):
const char* SERVER_URL = "https://quaketrack.tech/api/readings.php";

// --- Device identity (copy both from Sensor Sites) --------------------------
const char* DEVICE_KEY = "sensor-a-01";                 // Sensor Sites -> Device key
const char* API_TOKEN  = "PASTE_DEVICE_TOKEN_HERE";     // 48-char token, shown only once

const int VIBRATION_PIN = 26;             // digital vibration sensor output
const int BUZZER_PIN    = 14;             // buzzer / sound output (optional)

// Sensor polarity: true if output is LOW when vibration / idle HIGH (e.g. SW-420);
// false if output is HIGH when vibration / idle LOW.
const bool VIBRATION_ACTIVE_LOW = true;

// Buzzer polarity: true if buzzer sounds when input is LOW; false if it sounds when input is HIGH.
const bool BUZZER_ACTIVE_LOW = false;

const unsigned long HOLD_MS           = 3000;   // keep sound on 3 s after last vibration
const unsigned long INTENSITY_WINDOW_MS = 2000; // window used to derive intensity
const unsigned long POLL_MS           = 20;     // how often we read the sensor

const float MAG_LOW    = 2.0;   // Low    - one trigger in a short window
const float MAG_MEDIUM = 4.0;   // Medium - a few triggers in a short window
const float MAG_HIGH   = 6.0;   // High   - several triggers in a short window

unsigned long lastVibrationAt = 0;   // millis() of the most recent detected vibration
bool vibrationSeen = false;
bool wasVibrating  = false;          // sensor level on the previous poll
bool soundOn       = false;

// Recent rising-edge times (millis) for intensity classification.
unsigned long triggerTimes[8];
int triggerCount = 0;

// True once a real token has been pasted from Sensor Sites.
bool tokenConfigured() {
  return strlen(API_TOKEN) >= 12 && String(API_TOKEN) != "PASTE_DEVICE_TOKEN_HERE";
}

// Short label that matches the Token column in Sensor Sites, e.g. "777ce2...193d".
String tokenHint() {
  String token = String(API_TOKEN);
  if (token.length() < 12) return "(not set)";
  return token.substring(0, 6) + "..." + token.substring(token.length() - 4);
}

// Drive an active-high or active-low buzzer correctly.
void setBuzzer(bool on) {
  bool outputHigh = BUZZER_ACTIVE_LOW ? !on : on;
  digitalWrite(BUZZER_PIN, outputHigh ? HIGH : LOW);
}

void setup() {
  Serial.begin(115200);
  delay(1000);

  // Pull-up helps active-low sensors read idle HIGH if a wire is disconnected.
  pinMode(VIBRATION_PIN, VIBRATION_ACTIVE_LOW ? INPUT_PULLUP : INPUT);
  pinMode(BUZZER_PIN, OUTPUT);
  setBuzzer(false);

  Serial.println();
  Serial.print("Connecting to Wi-Fi");
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
  }

  Serial.println();
  Serial.print("Connected. ESP32 IP: ");
  Serial.println(WiFi.localIP());
  Serial.print("Gateway: "); Serial.println(WiFi.gatewayIP());
  Serial.print("DNS[0]: "); Serial.println(WiFi.dnsIP(0));
  Serial.print("DNS[1]: "); Serial.println(WiFi.dnsIP(1));
  printHostLookup("DNS lookup", "pool.ntp.org");
  String api = apiHost();
  printHostLookup("DNS lookup", api.c_str());

  Serial.println();
  Serial.println("--- QuakeTrack device setup ---");
  Serial.print("Device key: "); Serial.println(DEVICE_KEY);
  Serial.print("Token hint: "); Serial.println(tokenHint());
  Serial.print("API:        "); Serial.println(SERVER_URL);
  if (!tokenConfigured()) {
    Serial.println("[!] API_TOKEN is not set.");
    Serial.println("    Open Sensor Sites, click Generate token, and paste it into API_TOKEN.");
  }
  Serial.println("-------------------------------");

  syncClock();
}

void loop() {
  unsigned long now = millis();

  bool vibration = readVibration();      // 1 = vibration detected, 0 = none
  bool risingEdge = vibration && !wasVibrating;   // 0 -> 1 rising edge only

  if (vibration) {
    lastVibrationAt = now;               // remember when the last vibration happened
    vibrationSeen = true;
  }

  // Keep sound ON while vibration is happening and for HOLD_MS after the last vibration.
  bool holdActive = vibrationSeen && (now - lastVibrationAt) < HOLD_MS;
  bool shouldSound = vibration || holdActive;
  if (shouldSound != soundOn) {
    soundOn = shouldSound;
    setBuzzer(soundOn);                  // sound BEFORE any blocking HTTPS send
  }

  if (risingEdge) {
    float intensity = readIntensity(now);
    Serial.println("Vibration event detected! Sending...");
    sendReading(intensity);              // can block; buzzer hold keeps sounding
  }

  wasVibrating = vibration;
  delay(POLL_MS);
}

bool readVibration() {
  // Polarity handling for active-low (vibration pulls output LOW) vs active-high sensors.
  int level = digitalRead(VIBRATION_PIN);

  // Serial diagnostic: print whenever the raw pin changes; idle vs tapped tells you polarity.
  static int lastRawLevel = -1;
  if (level != lastRawLevel) {
    Serial.print("Vibration pin raw level: ");
    Serial.println(level == LOW ? "LOW" : "HIGH");
    lastRawLevel = level;
  }

  return VIBRATION_ACTIVE_LOW ? (level == LOW) : (level == HIGH);
}

float readIntensity(unsigned long now) {
  // Drop triggers older than INTENSITY_WINDOW_MS, then add this one.
  int writeIndex = 0;
  for (int i = 0; i < triggerCount; i++) {
    if (now - triggerTimes[i] <= INTENSITY_WINDOW_MS) {
      triggerTimes[writeIndex++] = triggerTimes[i];
    }
  }
  triggerCount = writeIndex;
  if (triggerCount < 8) triggerTimes[triggerCount++] = now;

  if (triggerCount >= 3) return MAG_HIGH;    // sustained shaking
  if (triggerCount >= 2) return MAG_MEDIUM;  // several knocks in a row
  return MAG_LOW;                            // single knock / bump
}

// Print router + DNS info and whether a hostname can actually be resolved.
void printHostLookup(const char* label, const char* host) {
  IPAddress ip;
  Serial.print(label); Serial.print(" "); Serial.print(host); Serial.print(": ");
  if (WiFi.hostByName(host, ip)) Serial.println(ip); else Serial.println("FAILED");
}

// Extract just the hostname from SERVER_URL for a DNS diagnostic.
String apiHost() {
  String url = SERVER_URL;
  int scheme = url.indexOf("://");
  if (scheme >= 0) url = url.substring(scheme + 3);
  int slash = url.indexOf('/');
  if (slash >= 0) url = url.substring(0, slash);
  int colon = url.indexOf(':');
  if (colon >= 0) url = url.substring(0, colon);
  return url;
}

// One NTP attempt stage. Re-arms SNTP every 15 s; returns true once the clock is valid.
bool tryClockStage(const char* server1, const char* server2, const char* server3,
                   unsigned long budgetMs, const char* label) {
  Serial.println(label);
  configTime(8 * 3600, 0, server1, server2, server3);
  unsigned long start = millis();
  unsigned long lastRearm = millis();
  time_t now = time(nullptr);

  while (now < 100000 && (millis() - start) < budgetMs) {
    delay(1000);
    Serial.print(".");
    if (millis() - lastRearm >= 15000) {
      Serial.println();
      Serial.println("Re-arming NTP...");
      configTime(8 * 3600, 0, server1, server2, server3);
      lastRearm = millis();
    }
    now = time(nullptr);
  }
  return now > 100000;
}

bool syncClock() {
  // UTC+8 for Philippine time. time(nullptr) still returns a UTC epoch value.
  Serial.println("Waiting for NTP time...");

  bool ready = tryClockStage("pool.ntp.org", "time.nist.gov", "time.google.com",
                             45000, "Stage 1: NTP by name");

  if (!ready) {
    // Stage 2: NTP servers by IP - still NTP, but does not depend on DNS.
    ready = tryClockStage("162.159.200.123", "162.159.200.1", "129.6.15.28",
                          30000, "Stage 2: NTP by IP (DNS-independent)");
  }

  Serial.println();
  Serial.print("Unix time: ");
  Serial.println((unsigned long)time(nullptr));
  Serial.print("Clock ready: ");
  Serial.println(ready ? "yes" : "NO - server will timestamp events");
  return ready;
}

void sendReading(float intensity) {
  if (!tokenConfigured()) {
    Serial.println("Not sending: API_TOKEN is not set (Sensor Sites -> Generate token).");
    return;
  }

  unsigned long timestamp = (unsigned long)time(nullptr);
  unsigned long durationSec = HOLD_MS / 1000UL;
  bool clockValid = timestamp >= 100000UL;

  // Timestamp is optional. With a valid NTP clock we send device time;
  // otherwise the server stamps event time on receipt. The event is never dropped.
  String payload = "{";
  payload += "\"sensor_id\":\"" + String(DEVICE_KEY) + "\",";
  if (clockValid) payload += "\"timestamp\":" + String(timestamp) + ",";
  payload += "\"magnitude\":" + String(intensity, 1) + ",";
  payload += "\"duration_sec\":" + String(durationSec) + ",";
  payload += "\"notes\":\"Vibration detected from ESP32 sensor " + String(DEVICE_KEY) + "\"";
  payload += "}";

  Serial.println("Sending:");
  Serial.println(payload);
  Serial.print("Timestamp: ");
  Serial.println(clockValid ? "device" : "server-assigned");

  WiFiClientSecure client;
  client.setInsecure();   // demo only. For production use client.setCACert(ROOT_CA) for your cert.

  HTTPClient http;
  Serial.print("POST to: ");
  Serial.println(SERVER_URL);
  Serial.print("WiFi connected: ");
  Serial.println(WiFi.status() == WL_CONNECTED ? "yes" : "no");
  Serial.print("WiFi RSSI: ");
  Serial.println(WiFi.RSSI());

  bool httpBeginOk = http.begin(client, SERVER_URL);
  Serial.print("HTTP begin: ");
  Serial.println(httpBeginOk ? "ok" : "FAILED");
  if (!httpBeginOk) {
    http.end();
    return;
  }

  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-Device-Token", API_TOKEN);
  http.setTimeout(15000);

  int status = http.POST(payload);
  String response = http.getString();

  Serial.print("HTTP status: ");
  Serial.println(status);
  if (status < 0) {
    Serial.print("HTTP error: ");
    Serial.println(http.errorToString(status));
  }
  Serial.print("Response: ");
  Serial.println(response);

  if (status == 201) {
    Serial.println("Reading accepted.");
  } else if (status == 401) {
    Serial.println("Token rejected. Open Sensor Sites, regenerate the token,");
    Serial.println("paste it into API_TOKEN, and check DEVICE_KEY matches the site.");
  } else if (status == 403) {
    Serial.println("This site is disabled in Sensor Sites. Enable it, then retry.");
  } else if (status == 429) {
    Serial.print("Rate limited. Retry-After: ");
    Serial.println(http.header("Retry-After"));
  } else if (status == 422) {
    Serial.println("The server rejected the payload (see response above).");
  } else if (status >= 500) {
    Serial.println("Server error. The reading will be retried on the next vibration.");
  }

  if (status < 0) {
    // Can this device resolve the API hostname at all?
    String host = apiHost();
    printHostLookup("DNS recheck", host.c_str());

    char tlsError[128];
    tlsError[0] = '\0';
    int tlsCode = client.lastError(tlsError, sizeof(tlsError));
    Serial.print("TLS last error: ");
    Serial.print(tlsCode);
    Serial.print(" ");
    Serial.println(tlsError);
  }

  http.end();
}
