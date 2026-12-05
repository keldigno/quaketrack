# QuakeTrack

Batangas earthquake map and admin records system. The public page shows live USGS earthquakes inside Batangas plus records saved in MySQL. Admin pages handle records, history, password changes, and dashboard statistics.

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
   ├─ index.php           Public live map
   ├─ login.php
   ├─ dashboard.php
   ├─ records.php
   ├─ record_form.php
   ├─ history.php
   ├─ settings.php
   ├─ api_stats.php
   ├─ sync.php
   ├─ api/
   │  └─ readings.php     IoT readings endpoint
   ├─ includes/
   └─ assets/
```

## Local setup with XAMPP

Requirements: XAMPP with Apache/PHP 8+ and MySQL, plus internet access for the map and USGS data.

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

## Live USGS sync

The public map and admin dashboard call `sync.php` in the background. It adds new Batangas earthquakes with magnitude 2.5 or higher, at most once every 5 minutes from normal page traffic.

On cPanel, you can add an optional cron job every 5 minutes:

```text
/usr/local/bin/php /home/YOURUSER/public_html/sync.php
```

Without cron, the sync still runs when someone opens the map or dashboard.

Adjust these values at the top of `app/config.php`:

```php
SYNC_EVERY
SYNC_MIN_MAG
```

## IoT device readings

Devices can send readings to:

```text
POST /api/readings.php
```

The endpoint requires a device token and converts the payload into an `earthquakes` record. See `docs/IOT_API.md` for the request format, authentication, and examples.

## Notes

- `style.css` is in `public/assets/`.
- `header.php` and `footer.php` are in `public/includes/`.
- `.htaccess` stays inside `public/`.
- Sample earthquake rows in `database.sql` are fictional.
- Live quake data comes from USGS. Official warnings should come from PHIVOLCS.
