# FormLoop Website (`project-formloop-website`)

PHP 8 + MariaDB web application and device JSON API for the FormLoop smart Pilates ring (XIAO ESP32-C3 + FSR402 + VL53L0X ToF + GY-521 MPU-6500 IMU + vibration motor). No framework or Composer dependencies.

Paired hardware & MicroPython firmware live in [`../project-formloop`](../project-formloop/README.md).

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
    │   └── schema.sql               full MariaDB schema (9 tables)
    └── storage/
        └── simulated_inbox.log      local password-reset code log (protected by .htaccess)
```

---

## Database Schema (`auth_system`)

Defined in `auth-system/sql/schema.sql` and auto-created if missing by `ensure_formloop_schema()` in `auth-system/includes/schema.php`:

1. `users` — accounts, password hashes, 3-attempt / 5-minute lockout state.
2. `password_resets` — hashed one-time reset tokens with expiry.
3. `participants` — named profiles sharing a ring (`is_active`, `archived`).
4. `devices` — paired XIAO ESP32-C3 rings, SHA-256 `api_token_hash`, masked `token_prefix`, `last_seen_at`, acknowledged routine/calibration IDs, and latest live telemetry (`live_state`, `live_fsr_raw`, `live_fsr_pct`, `live_tof_mm`, `live_tof_ok`, `live_pitch_deg`, `live_roll_deg`, `live_tilt_deg`, `live_imu_ok`, `live_causes_json`, `live_cue`).
5. `calibrations` — per-participant, per-mounting baselines (`fsr_rest_raw`, `fsr_comfort_raw`, `tof_relaxed_mm`, `tof_compressed_mm`, `ref_pitch_deg`, `ref_roll_deg`, auto-incremented `version`).
6. `routines` — exercise targets (`reps`, `hold_seconds`, `recovery_seconds`, `fsr_min_pct`–`fsr_max_pct`, `tof_min_mm`–`tof_max_mm`, `tilt_max_deg`, `version`, `archived`).
7. `device_commands` — queued commands (`apply_routine`, `start_workout`, `stop_workout`, `test_motor`, `motor_probe`) with `pending → acked/failed/cancelled` tracking.
8. `sessions` — completed/stopped/faulted/reboot-interrupted workouts with frozen `settings_snapshot_json` and `calibration_snapshot_json`, deduplicated by `client_uuid`.
9. `session_events` — ordered repetition/interruption/settling events (`state_change`, `episode_start`, `cause_change`, `episode_end`, `rep_complete`, `motor_settling`), deduplicated by `(session_id, client_event_id)`.

New accounts automatically receive a default participant (`My Practice`) and two starter routines (`Beginner Gentle Hold`, `Steady Core Hold`) via `fl_ensure_defaults()`.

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
- **Database migrations:** Running `auth-system/sql/schema.sql` directly or loading `dashboard.php` once ensures all 9 tables exist; `device.php` also checks `live_tof_ok` / `live_imu_ok` columns via `schema.php` on fresh installs.
