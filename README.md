# AquaFeed — PHP + MySQL dashboard

This rebuild replaces the FishHub landing page and `localStorage` demo authentication with a database-backed AquaFeed dashboard. It ships with a **seven-table SQL schema** (`smart_fish_feeder_database.sql`). No destructive database migrations or sample data are needed; the feed-command table is created with `CREATE TABLE IF NOT EXISTS` on first use.

## Setup on XAMPP

1. Start **Apache** and **MySQL** in XAMPP.
2. Open **phpMyAdmin** and import `smart_fish_feeder_database.sql`. It creates `aquafeed_db` and its seven tables.
3. Copy the entire `AquaFeed` folder to `C:\xampp\htdocs\AquaFeed`.
4. In `config.php`, update database host, name, username, and password if your local MySQL setup differs from the default `127.0.0.1 / aquafeed_db / root / (empty password)`. If the database was imported with the older name `smart_fish_feeder_db`, the connection falls back to it automatically. Preferred production alternative: environment variables `AQUAFEED_DB_HOST`, `AQUAFEED_DB_PORT`, `AQUAFEED_DB_NAME`, `AQUAFEED_DB_USER`, `AQUAFEED_DB_PASS`.
5. Visit `http://localhost/AquaFeed/` and create an account; account data is inserted in `users`. Logins use `password_verify` and server-side PHP sessions.

**Requirements:** PHP 8.1+ with `mysqli`; MySQL 8+ or recent MariaDB supporting `CHECK` constraints. Internet connection to load Google Fonts, Bootstrap Icons, and Chart.js from CDNs.

## Implemented features

- **Register, log in, log out:** secure password hashes, session ID regeneration, CSRF checks, prepared SQL statements, output escaping, and a session-scoped basic login attempt limit.
- **Overview:** current device, water level, temperature, pH level, 30-entry sensor history chart, successful feeds today, active schedules, next scheduled feed, recent feedings.
- **IoT API:** authenticated sensor-reading ingestion at `api/sensor_data.php`, a command-poll endpoint at `api/command.php`, and a command-result acknowledgement endpoint at `api/ack.php`.
- **Feed commands:** queue a feed from the Devices page; the device claims it on its next poll, executes it, and acknowledges the result, which is written to feeding history.
- **Devices:** add device to the shared `devices` table, view status and last-seen timestamp.
- **Schedules:** add, edit, enable/pause, delete your own daily feeding schedules in `feeding_schedules`.
- **History:** read your `feeding_history`; manually **record an event that already occurred** (success/failed), but **no hardware command** is sent.
- **Notifications:** view your account's notifications and mark them read.
- **Responsive** sidebar, mobile navigation, modals, empty states, and dashboard charts.

## Important hardware limitations

The dashboard is PHP/MySQL; `src/Iot.cpp` is a sample ESP32 sketch that implements this API. Configure an `AQUAFEED_API_TOKEN` environment variable of at least 32 characters for API access, then restart Apache. Every API request must send it as `Authorization: Bearer <token>` over HTTPS. Do not put the token in a public repository or use an unencrypted connection.

Before flashing the sketch, set `WIFI_SSID`, `WIFI_PASSWORD`, your real `API_TOKEN`, `DEVICE_CODE` (must match a code registered on the Devices page), and the three ngrok URLs (`SENSOR_API`, `COMMAND_API`, `ACK_API`).

- `POST /api/sensor_data.php` accepts a JSON object with `device_code`, `water_level` (0–100), `temperature` (-55–125 °C), and optional `ph_level` (0–14). A successful request inserts a reading and marks that device online.
- `GET /api/command.php?device_code=<code>` returns `{"command":null}` when nothing is queued, or `{"command":"feed","command_id":...,"food_amount":"..."}` for the oldest pending command. The command is claimed atomically so repeated polls cannot feed twice.
- `POST /api/ack.php` accepts `{"device_code":"...","command_id":123,"status":"success"}` (or `"failed"`). It marks the command complete and writes the result to feeding history.
- Adding a device does not connect to an ESP32; it starts `offline` until the device posts sensor readings.
- `feeding_schedules` are still database records only; the ESP32 does not read them automatically. Use **Devices → Send feed command** to queue a real hardware feeding. Manual feeding history entries remain log-only and never move the servo.
- There is no `food_level` column. The dashboard adds `sensor_readings.ph_level` automatically when it first loads with a device.
- The schema does **not** associate individual devices with owners (`devices` lacks a `user_id` or `user_devices` join table). Registered devices and sensor readings are **shared across authenticated users**; schedules, history, and notifications are scoped to `user_id`. For a multi-user deployment where different users should control private devices, add a `user_devices` relationship and enforce authorization for each device before enabling hardware control.
- The interface assumes `feeding_schedules.food_amount` and `feeding_history.food_amount` use **grams (g)**. The sample sketch opens the servo for one second; calibrate that duration to match your hardware.
- Device `online` is considered fresh only if `last_seen` is less than 10 minutes ago. Older `online` records display **Stale** instead of a misleading live connection status.
- No fake demo sensor readings or automatic success entries are generated.

### IoT API request examples

Replace `<ngrok-host>`, `<token>`, and `<device-code>` with your HTTPS Ngrok host, configured API token, and registered device code. The ESP32 firmware must send the same JSON fields and bearer token.

```sh
curl -X POST "https://<ngrok-host>/api/sensor_data.php" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"device_code":"<device-code>","water_level":78.5,"temperature":26.4,"ph_level":7.2}'

curl "https://<ngrok-host>/api/command.php?device_code=<device-code>" \
  -H "Authorization: Bearer <token>"

# After the device executes a returned command_id:
curl -X POST "https://<ngrok-host>/api/ack.php" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"device_code":"<device-code>","command_id":123,"status":"success"}'
```

## Production considerations

Run over HTTPS, store real credentials in environment variables, add server/proxy-based rate limiting and monitoring, deploy only alongside a safe authenticated hardware ingestion API, and use per-user device ownership for multi-account private installations. Configure your real-time reporting frequency and security rules before production deployment. If an API token was ever pasted into source code, error messages, or a repository, rotate it before deployment.

## File map

- `index.php` — page views, login/register, form processing, and dashboard queries
- `bootstrap.php` — session setup, CSRF, utility functions
- `config.php` — MySQLi Object-Oriented database connection and command-table setup
- `api/sensor_data.php` — sensor ingestion endpoint
- `api/command.php` — feed-command poll endpoint
- `api/ack.php` — feed-command acknowledgement endpoint
- `src/Iot.cpp` — sample ESP32 firmware that uses all three endpoints
- `assets/style.css` — responsive UI
- `assets/app.js` — modals, responsive nav, password toggle, chart tabs
- `smart_fish_feeder_database.sql` — seven-table database schema

## Public landing page (new)

- Browse `http://localhost/AquaFeed/` (or `landing.php`) for the new marketing homepage.
- Choose **Get started free** → `index.php?auth=register`, or **Sign in** → `index.php?auth=login`.
- After logging in, your real dashboard opens at `index.php?page=overview`.
- The landing hero contains an interactive **UI preview** (Tank status / Feeding plan). The displayed example readings and feeding times are *illustrative sample values*, not live sensor data.
- The public page deliberately loads without a database connection; creating an account and opening the dashboard still require MySQL.
- Extra files: `landing.php`, `assets/landing.css`, and `assets/landing.js`. No schema alterations are required.
