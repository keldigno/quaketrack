-- Quake Finals database. Safe to import more than once (it never deletes data).
-- LOCAL: import this from the project folder with the MySQL command line.
-- ONLINE: create an empty database in your host's control panel, open phpMyAdmin,
--         select that database, click Import, and choose this file.
-- Sample earthquake records are FICTIONAL (not real PHIVOLCS data).

-- Table 1: admin accounts
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(80) NULL,               -- optional full name shown in the settings page
  password VARCHAR(255) NOT NULL       -- stored as a hash, never plain text
);

-- Table 2: earthquake records (latitude/longitude are used by the map)
CREATE TABLE IF NOT EXISTS earthquakes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  location VARCHAR(150) NOT NULL,
  occurred_at DATETIME NOT NULL,
  magnitude DECIMAL(3,1) NOT NULL,
  depth_km DECIMAL(5,1) NOT NULL,
  description VARCHAR(300),
  latitude DECIMAL(9,6) NULL,
  longitude DECIMAL(9,6) NULL,
  usgs_id VARCHAR(40) NULL UNIQUE      -- filled for earthquakes added automatically from USGS (prevents duplicates)
);

-- Table 3: failed login attempts (used to block password guessing)
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (ip)
);

-- Table 4: small settings store (remembers when USGS was last checked)
CREATE TABLE IF NOT EXISTS app_state (
  k VARCHAR(40) PRIMARY KEY,
  v VARCHAR(255) NOT NULL
);

-- Default login: admin / Quake2026   (CHANGE IT after the first login!)
INSERT IGNORE INTO users (username, password) VALUES ('admin', '$2y$10$Da5jDQudOOhA14GlpuUt7uECyojaLs13nbrt4dUD7mu0gkIWqSd8u');

-- Sample records, only added when the table is empty.
INSERT INTO earthquakes (location, occurred_at, magnitude, depth_km, description, latitude, longitude)
SELECT * FROM (
  SELECT 'Batangas, Philippines' AS location, '2026-10-21 08:35:00' AS occurred_at, 5.2 AS magnitude, 15.0 AS depth_km, 'Fictional demo event' AS description, 13.756300 AS latitude, 121.058300 AS longitude
  UNION ALL SELECT 'Quezon, Philippines',          '2026-10-18 14:12:00', 4.1, 22.5, 'Fictional demo event', 13.941400, 121.623400
  UNION ALL SELECT 'Davao Oriental, Philippines',  '2026-10-09 03:48:00', 6.3, 31.0, 'Fictional demo event',  7.300000, 126.500000
  UNION ALL SELECT 'Ilocos Norte, Philippines',    '2026-09-26 19:20:00', 3.6, 12.0, 'Fictional demo event', 18.196000, 120.592000
  UNION ALL SELECT 'Mindoro, Philippines',         '2026-09-11 11:07:00', 4.8, 28.2, 'Fictional demo event', 13.000000, 121.100000
  UNION ALL SELECT 'Bohol, Philippines',           '2026-08-29 06:51:00', 5.7, 17.4, 'Fictional demo event',  9.850000, 124.140000
  UNION ALL SELECT 'Leyte, Philippines',           '2025-07-14 16:44:00', 2.9, 10.8, 'Fictional demo event', 10.720000, 124.800000
  UNION ALL SELECT 'Surigao del Norte, Philippines','2025-06-04 22:30:00', 6.1, 35.0, 'Fictional demo event',  9.800000, 125.500000
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM earthquakes);
