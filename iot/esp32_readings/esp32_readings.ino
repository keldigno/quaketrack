/*
  QuakeTrack ESP32 IoT sender

  Sends earthquake-style readings to:
    POST /api/readings.php

  Required edits:
    1. WIFI_SSID and WIFI_PASSWORD
    2. SERVER_URL
    3. API_TOKEN
    4. SENSOR_ID, SENSOR_LOCATION, LATITUDE, LONGITUDE
    5. readMagnitude() so it matches your actual sensor

  For local testing, run the app with:
    C:\xampp\php\php.exe -S 0.0.0.0:8000 -t public

  Then use your PC's LAN IP in SERVER_URL, for example:
    http://192.168.1.10:8000/api/readings.php

  The ESP32 cannot use "localhost" or "127.0.0.1" because those mean
  the ESP32 itself, not your computer.
*/

#include <WiFi.h>
#include <HTTPClient.h>
#include <time.h>

const char* WIFI_SSID     = "YOUR_WIFI_NAME";
const char* WIFI_PASSWORD = "YOUR_WIFI_PASSWORD";

// Local PHP built-in server example:
const char* SERVER_URL = "http://192.168.1.10:8000/api/readings.php";

// For online HTTPS, change SERVER_URL to https://yourdomain.com/api/readings.php
// and use WiFiClientSecure as described in the notes below.

const char* API_TOKEN = "PASTE_DEVICE_TOKEN_HERE";

const char* SENSOR_ID       = "esp32-01";
const char* SENSOR_LOCATION = "Batangas City";
const float LATITUDE        = 13.7563;
const float LONGITUDE       = 121.0583;
const float DEPTH_KM        = 0.0;

const unsigned long SEND_INTERVAL_MS = 10000; // 10 seconds
unsigned long lastSendAt = 0;

void setup() {
  Serial.begin(115200);
  delay(1000);

  analogReadResolution(12); // 0-4095 on ESP32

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

  syncClock();
}

void loop() {
  if (millis() - lastSendAt >= SEND_INTERVAL_MS) {
    lastSendAt = millis();

    if (WiFi.status() != WL_CONNECTED) {
      Serial.println("Wi-Fi disconnected. Reconnecting...");
      WiFi.reconnect();
      delay(2000);
      return;
    }

    sendReading();
  }
}

void syncClock() {
  // UTC+8 for Philippine time. time(nullptr) still returns a UTC epoch value.
  configTime(8 * 3600, 0, "pool.ntp.org", "time.nist.gov");

  Serial.print("Waiting for NTP time");
  time_t now = time(nullptr);
  int tries = 0;

  while (now < 100000 && tries < 30) {
    delay(1000);
    Serial.print(".");
    now = time(nullptr);
    tries++;
  }

  Serial.println();
  Serial.print("Unix time: ");
  Serial.println((unsigned long)now);
}

float readMagnitude() {
  // Replace this with your actual sensor calculation.
  // This example maps an analog vibration sensor on GPIO 34 to 0-10.
  // It is only a placeholder, not a calibrated earthquake magnitude.
  int raw = analogRead(34);
  float value = (raw / 4095.0) * 10.0;
  return value;
}

void sendReading() {
  float magnitude = readMagnitude();
  unsigned long timestamp = (unsigned long)time(nullptr);

  String payload = "{";
  payload += "\"sensor_id\":\"" + String(SENSOR_ID) + "\",";
  payload += "\"timestamp\":" + String(timestamp) + ",";
  payload += "\"magnitude\":" + String(magnitude, 2) + ",";
  payload += "\"depth_km\":" + String(DEPTH_KM, 1) + ",";
  payload += "\"latitude\":" + String(LATITUDE, 6) + ",";
  payload += "\"longitude\":" + String(LONGITUDE, 6) + ",";
  payload += "\"location\":\"" + String(SENSOR_LOCATION) + "\",";
  payload += "\"notes\":\"ESP32 IoT reading\"";
  payload += "}";

  Serial.println();
  Serial.print("Sending: ");
  Serial.println(payload);

  HTTPClient http;
  http.begin(SERVER_URL);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Authorization", String("Bearer ") + API_TOKEN);
  http.setTimeout(15000);

  int status = http.POST(payload);
  String response = http.getString();

  Serial.print("HTTP status: ");
  Serial.println(status);
  Serial.print("Response: ");
  Serial.println(response);

  http.end();
}
