# FormLoop Website (`project-formloop-website`)

PHP 8 + MariaDB web application and device JSON API for the FormLoop smart Pilates ring (XIAO ESP32-C3 + FSR402 + VL53L0X ToF + GY-521 MPU-6500 IMU + vibration motor). No framework or Composer dependencies.

The paired hardware and MicroPython firmware are maintained separately and are not included in this repository. In the original development workspace, the firmware directory is `../project-formloop/firmware/`.

---

## Architecture & Layout

```
project-formloop-website/
├── index.php                        redirects to auth-system/login.php
├── README.md                        this guide
└── auth-system/
    ├── login.php / register.php / logout.php / forgot_password.php / reset_password.php
    ├── dashboard.php                authenticated 7-screen shell (zero-scroll 100dvh)
    ├── api/
    │   ├── app.php                  browser AJAX API (session + CSRF protected)
    │   └── device.php               ESP32-C3 Wi-Fi API (X-Device-Token auth)
    ├── config/
    │   ├── db.example.php           PDO MariaDB template (127.0.0.1:3306 / auth_system)
    │   └── db.php                   local DB credentials (excluded from git & rsync)
    ├── includes/
    │   ├── app.php                  auth guard, page routing, initial SSR state load
    │   ├── schema.php               idempotent auto-migration (ensure_formloop_schema)
    │   ├── formloop_service.php     validation, defaults seeding, KPI/session analytics
    │   ├── layout.php               responsive sidebar + topbar + mobile bottom nav/sheet
    │   ├── overview.php             Overview KPIs, 12-week heatmap, live ring summary
    │   ├── pages.php                Workout, Routines, Calibration, Sessions, Participants, Device
    │   ├── icons.php                inline SVG icon helpers
    │   ├── auth.php / helpers.php / session.php
    ├── assets/
    │   ├── theme.css                FormLoop design tokens, typography, button/form primitives
    │   ├── dashboard.css            zero-scroll 100dvh layout, HUD gauge, stepper, mobile rules
    │   ├── dashboard.js             live polling, modal CRUD, calibration wizard, config.py copy
    │   ├── style.css / auth.js      authentication screen styles & validation
    ├── sql/
    │   └── schema.sql               full MariaDB schema (10 tables)
    └── storage/
        └── simulated_inbox.log      local password-reset code log (protected by .htaccess)
```

---

## Setup on a New Computer

### 1. Install the runtime

Install PHP 8 with the `pdo_mysql` and `mbstring` extensions, MariaDB, and a web server such as Apache. Confirm the PHP extensions are enabled:

```bash
php -m | grep -E 'PDO|pdo_mysql|mbstring'
```

### 2. Create and configure the database

Create the application database and tables:

```bash
mysql -u root -p < auth-system/sql/schema.sql
```

For local development, create a MariaDB account for the app instead of using the root account:

```sql
CREATE USER 'formloop'@'127.0.0.1' IDENTIFIED BY 'choose-a-long-local-password';
GRANT ALL PRIVILEGES ON auth_system.* TO 'formloop'@'127.0.0.1';
```

Copy the database configuration template and set `DB_USER` and `DB_PASS` to that account's credentials:

```bash
cp auth-system/config/db.example.php auth-system/config/db.php
```

`db.php` is intentionally ignored by Git; do not commit database credentials. The app also runs its idempotent schema migration when it first loads.

### 3. Serve the website

For local development from the repository root, start PHP's built-in development server:

```bash
php -S 0.0.0.0:8000 -t .
```

Open `http://127.0.0.1:8000/` on the host computer and register an account. Binding to `0.0.0.0` lets a ring on the same trusted LAN reach the development server; use the computer's LAN IP in the ring's `SERVER_URL`, and allow the port through the host firewall if needed. The built-in server is for development only, not production. For Apache, point a site or virtual host at this repository's root and allow PHP to execute; open the root URL so `index.php` routes to the login page. Don't serve `auth-system/` as the document root because application paths and assets are relative to the repository root.

### 4. Pair the physical ring once

1. Sign in, open **Your ring**, and choose **Pair Ring**. Use `esp32-cam-01` as the device ID for the current ring.
2. Copy the generated firmware configuration immediately. The device token is shown only once; keep it private and do not commit it.
3. In the separate MicroPython firmware project, put the generated settings in `firmware/config.py` and deploy the firmware to the ESP32. That firmware project is not downloaded with this website repository.
4. Ensure the ESP32 can reach the website's server URL over Wi-Fi. `127.0.0.1` or `localhost` in firmware settings refers to the ESP32 itself, not the computer hosting the website; use the host's reachable LAN address or hostname.
5. Wait for the ring to appear online in **Your ring**. Then calibrate each exercise for the active participant before starting that exercise.

Pairing creates the canonical ring record. Once the app sees it, it marks that ring as the default and future accounts are linked to it automatically. Routines, calibrations, and workout history remain separate for each account. If using a database that already contains a ring, the first app load migrates the schema and links the ring as the default.

---

## Database Schema (`auth_system`)

Defined in `auth-system/sql/schema.sql`; missing/updated domain tables and columns are created or migrated by `ensure_formloop_schema()` in `auth-system/includes/schema.php`:

1. `users` — accounts, password hashes, 3-attempt / 5-minute lockout state.
2. `password_resets` — hashed one-time reset tokens with expiry.
3. `participants` — named profiles sharing a ring (`is_active`, `archived`).
4. `devices` — paired rings, their canonical device token, default-ring marker, current active account, and live telemetry.
5. `user_devices` — links accounts to the shared physical ring without duplicating its token.
6. `calibrations` — versioned sensor baselines scoped to both participant and exercise.
7. `routines` — exercise targets, standing posture cues, and `Hands` / `Arms` / `Thighs` zones.
8. `device_commands` — queued commands with `pending → acked/failed/cancelled` tracking.
9. `sessions` — workout history with frozen settings/calibration snapshots.
10. `session_events` — ordered repetition/interruption events, deduplicated by `(session_id, client_event_id)`.

New accounts receive a default participant, the five standing exercises, and a link to the default ring (when one has been paired). New accounts without any existing routines also receive the two legacy starter routines. Each exercise must be calibrated once per participant before its workout can start; calibrating one exercise does not unlock the others.

---

## UI Design & UX Principles Applied

- **Zero-scroll viewport (`100dvh`)** on both desktop (`1440×900` / `1280×720`) and mobile (`390×844` / `375×667`), with `min-width: 0` grid/flex containment and no horizontal overflow.
- **Dropdown-first minimalism (Hick’s & Miller’s Law):** Participant, Routine, and Session pickers live in top `<select class="select-pill">` controls; create/edit/pair forms open in centered `<dialog>` modals.
- **Fitts’s Law & Accessibility:** Mobile interactive controls (`.btn-sm`, `.page-cta`, `.icon-btn`, `.select-pill`, `.avatar-btn`, `.ring-status-chip`, bottom nav tabs) are `>= 44px`; pinch-to-zoom remains enabled; `[hidden] { display: none !important; }` prevents overlapping hidden states.
- **Never color alone:** Ring freshness (`Wi-Fi Online`, `Stale`, `Offline`) and live sensor states (`OK`, `Adjust`, `Tilt!`, `Fault`) combine color, icon, and text.
- **Typography:** `Manrope` (headings/KPIs), `DM Sans` (UI copy), `JetBrains Mono` with `tabular-nums` (live sensor values, timers, tokens).
- **Cache-busting:** `layout.php` and `auth.php` append `?v=filemtime(...)` to all local CSS/JS assets so synced deployments never serve stale stylesheets.

---

## API Reference

### Browser API (`auth-system/api/app.php`)
Requires logged-in PHP session; all `POST` actions validate `csrf_token` / `X-CSRF-Token`.
- `GET ?action=state` — polled every `750 ms` on `workout` / `calibration` / `device` (`3000 ms` on other pages).
- `GET ?action=session_detail&id=<id>` — returns session snapshots, non-overlapping episode counts per cause, and ordered event timeline.
- `POST` actions: `create_routine`, `update_routine`, `delete_routine` (hard-deletes if unused, archives if referenced by sessions), `create_participant`, `select_participant`, `archive_participant`, `register_device`, `rotate_device_token`, `delete_device`, `save_calibration` (requires `+120` FSR counts and `>= 15 mm` ToF compression), `queue_command`.

### Device API (`auth-system/api/device.php`)
Requires `POST` JSON body and `X-Device-Token` header (hashed with SHA-256 against `devices.api_token_hash`).
- `POST ?action=heartbeat` — updates live telemetry & `last_seen_at`; returns pending commands.
- `POST ?action=ack` — marks a command `acked` or `failed` and updates acknowledged routine/calibration on the device row.
- `POST ?action=upload_session` — idempotently saves a finished/interrupted session and its events.

---

## Local Apache & MariaDB Workflow

On this machine, Apache (`httpd.service`) serves **`/srv/http`** on port `80` (so the live URL is `http://localhost/formloop/` or `http://<PC-IP>/formloop/`), while active development happens in this project directory.

### 1. Start services (if stopped)
```bash
sudo systemctl start mariadb httpd
```

### 2. Sync edits to Apache (`/srv/http/formloop/`)
Run this after editing any file here so Apache serves the latest build with `http`-readable permissions while preserving `/srv/http/formloop/auth-system/config/db.php` and `storage/simulated_inbox.log`:

```bash
rsync -rt --delete \
  --exclude='.git/' \
  --exclude='.agents/' \
  --exclude='.aws/' \
  --exclude='.codex/' \
  --exclude='auth-system/config/db.php' \
  --exclude='auth-system/storage/simulated_inbox.log' \
  --chmod=Du=rwx,Dgo=rx,Fu=rw,Fgo=r \
  ~/Documents/Projects/project-formloop-website/ /srv/http/formloop/
```

### 3. Syntax check
```bash
find ~/Documents/Projects/project-formloop-website/auth-system -name '*.php' -print0 | xargs -0 -n1 php -l
```

### Things to remember
- **Open `/formloop/`, not `/auth-system/`:** `/srv/http/auth-system/` is an unrelated older Nov 2 copy. FormLoop lives at `http://localhost/formloop/`.
- **Avoid hardcoded LAN IPs when pairing:** Open the website using the IP the XIAO ESP32-C3 will reach (e.g., `http://192.168.50.1/formloop/` on the `DIRECT-xiao` P2P hotspot, or your current LAN IP) before clicking **Your ring → Pair Ring**, or edit `SERVER_URL` in `../project-formloop/firmware/config.py`.
- **Database migrations:** Running `auth-system/sql/schema.sql` directly or loading `dashboard.php` once ensures all 10 tables exist; `device.php` also checks `live_tof_ok` / `live_imu_ok` columns via `schema.php` on fresh installs.
