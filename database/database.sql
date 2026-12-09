-- Quake Finals database. Safe to import more than once (it never deletes data).
-- LOCAL: import this from the project folder with the MySQL command line.
-- ONLINE: create an empty database in your host's control panel, open phpMyAdmin,
--         select that database, click Import, and choose this file.
-- Sample vibration records are FICTIONAL (for demos only).

-- Table 1: admin accounts
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(80) NULL,               -- optional full name shown in the settings page
  password VARCHAR(255) NOT NULL       -- stored as a hash, never plain text
);

-- Table 2: vibration sensor sites (admin-managed; device_key matches the ESP32's sensor_id)
CREATE TABLE IF NOT EXISTS sites (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  device_key VARCHAR(60) NULL UNIQUE,
  notes VARCHAR(300) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Table 3: vibration event records (latitude/longitude kept for future use)
CREATE TABLE IF NOT EXISTS earthquakes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  location VARCHAR(150) NOT NULL,
  occurred_at DATETIME NOT NULL,
  magnitude DECIMAL(3,1) NOT NULL,        -- derived intensity (2 Low / 4 Medium / 6 High)
  depth_km DECIMAL(5,1) NOT NULL,
  description VARCHAR(300),
  latitude DECIMAL(9,6) NULL,
  longitude DECIMAL(9,6) NULL,
  duration_sec INT NULL,                  -- how long the alarm ran (seconds)
  site_id INT NULL,                       -- links to sites.id
  usgs_id VARCHAR(40) NULL UNIQUE         -- legacy column, no longer populated
);

-- Table 4: failed login attempts (used to block password guessing)
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (ip)
);

-- Table 5: small settings store (app key/value settings)
CREATE TABLE IF NOT EXISTS app_state (
  k VARCHAR(40) PRIMARY KEY,
  v VARCHAR(255) NOT NULL
);

-- Default login: admin / Quake2026   (CHANGE IT after the first login!)
INSERT IGNORE INTO users (username, password) VALUES ('admin', '$2y$10$Da5jDQudOOhA14GlpuUt7uECyojaLs13nbrt4dUD7mu0gkIWqSd8u');

-- Seed one demo site (device_key should match the ESP32's SENSOR_ID).
INSERT IGNORE INTO sites (name, device_key, notes) VALUES ('Sensor Site A', 'sensor-a-01', 'Main vibration sensor');

-- Sample vibration events, only added when the table is empty.
INSERT INTO earthquakes (location, occurred_at, magnitude, depth_km, description, duration_sec, site_id)
SELECT * FROM (
  SELECT 'Sensor Site A' AS location, '2025-12-09 10:15:00' AS occurred_at, 6 AS magnitude, 0 AS depth_km, 'Vibration detected, lasted 3s' AS description, 3 AS duration_sec, 1 AS site_id
  UNION ALL SELECT 'Sensor Site A',          '2026-12-08 14:02:00', 4, 0, 'Vibration detected, lasted 3s', 3, 1
  UNION ALL SELECT 'Sensor Site A',          '2026-12-07 09:30:00', 2, 0, 'Vibration detected, lasted 3s', 3, 1
  UNION ALL SELECT 'Sensor Site A',          '2026-12-05 16:45:00', 6, 0, 'Vibration detected, lasted 3s', 3, 1
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM earthquakes);
