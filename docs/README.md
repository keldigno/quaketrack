# QuakeTrack

Vibration detection & event tracking system. A binary vibration sensor (ESP32) posts each detected shake; the public page shows a live vibration monitor, and admin pages handle the event log, history, sensor sites, password changes, and dashboard statistics. No real earthquake magnitudes; "intensity" (Low / Medium / High) is derived from trigger frequency.

This is a school project. It is not an official warning system.

## Project structure

```text
QuakeTrack/
├─ app/
│  └─ config.php          Database settings and shared helpers
├─ database/
│  └─ database.sql        Tables and sample records
├─ docs/
│  ├─ README.md           This guide
│  └─ IOT_API.md          Device API guide
├─ iot/
│  └─ esp32_readings/     ESP32 sender sketch
└─ public/                Web root
   ├─ index.php           Public live vibration monitor
   ├─ login.php
   ├─ dashboard.php
   ├─ records.php
   ├─ sites.php           Admin: manage sensor sites
   ├─ history.php
   ├─ settings.php
   ├─ api_stats.php       Admin dashboard JSON
   ├─ live_status.php     Public live monitor JSON
   ├─ api/
   │  └─ readings.php     IoT readings endpoint
   ├─ includes/
   └─ assets/
```

## Local setup with XAMPP

Requirements: XAMPP with Apache/PHP 8+ and MySQL.

1. Open the XAMPP Control Panel and start **MySQL**.

2. Open CMD from this project folder and import the database:

   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS quake_finals CHARACTER SET utf8mb4"
   C:\xampp\mysql\bin\mysql.exe -u root quake_finals < database\database.sql
   ```

3. Start PHP's built-in server from this project folder:

   ```bat
   C:\xampp\php\php.exe -S localhost:8000 -t public
   ```

4. Open:

   ```text
   http://localhost:8000
   ```

5. Click **Admin Login**:

   ```text
   username: admin
   password: Quake2026
   ```

Change the password in **Settings** after logging in.

Keep the CMD window open while using the site. Press `Ctrl+C` to stop the server.

## Online setup

1. Create a MySQL database and user in your hosting panel. Give that user all privileges on the database.

2. Import `database/database.sql` through phpMyAdmin.

3. Edit `app/config.php` and set:

   ```php
   DB_HOST
   DB_NAME
   DB_USER
   DB_PASS
   ```

   Use the full database and user names given by your host.

4. Upload only the contents of `public/` into `public_html/`.

5. Upload `app/config.php` outside `public_html/`, beside it if possible. The public pages expect this layout:

   ```text
   /home/youruser/
   ├─ app/
   │  └─ config.php
   └─ public_html/
      ├─ index.php
      └─ ...
   ```

   Do not upload `database/` or `docs/` to `public_html/`.

6. Open your domain and log in with the default account, then change the password immediately.

## Vibration sensor events

Events come from the vibration sensor (ESP32), not USGS. The sensor posts one event per detected vibration (`0 → 1`); the server stores each event and the public monitor, admin dashboard, records, and history read from MySQL.

Only `0 → 1` rising-edge vibration triggers are sent; idle `0` readings are not posted. The device holds the sound/alarm on for **3 seconds** after the last vibration, matching `ALARM_HOLD_SEC = 3`.

### Managing sensor sites

Open **Sensor Sites** in the admin area (`sites.php`) to add/edit/delete sites. A site has a **name** plus a **device key**; set the ESP32's `DEVICE_KEY` to that device key so events are labeled with the right site name. Each site also gets its own **device token**, shown once when the site is created (use **Generate/Regenerate token** for existing sites) — copy it into the ESP32 sketch as `API_TOKEN`. The list shows **Last seen**, which updates whenever the server accepts a reading. On an existing database, `ensure_schema()` adds the `sites`, token, and rate-limit pieces automatically; fresh imports get them from `database/database.sql`.

### Reviewing old earthquake rows

If your database already contains old USGS/fictional earthquake records, you can clear them (back up first!):

```sql
DELETE FROM earthquakes WHERE usgs_id IS NOT NULL;   -- old auto-imported USGS rows
```

## IoT device readings

Devices can send readings to:

```text
POST /api/readings.php
```

The endpoint requires a device token and converts the payload into a vibration-event record. See `docs/IOT_API.md` for the request format, authentication, and examples.

## Notes

- `style.css` is in `public/assets/`.
- `header.php` and `footer.php` are in `public/includes/`.
- `.htaccess` stays inside `public/`.
- Sample vibration rows in `database.sql` are fictional.
- Official earthquake warnings should come from PHIVOLCS or another official warning system.
