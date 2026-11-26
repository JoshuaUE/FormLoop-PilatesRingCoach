-- Tables for the FormLoop ring dashboard (ring/).
-- Import these into the SAME database as the login system (auth_system by default),
-- because each ring belongs to a user account. In phpMyAdmin: select that database, then Import.

-- One paired ring per user. The ring proves who it is with a device key;
-- only a SHA-256 hash of the key is stored.
CREATE TABLE IF NOT EXISTS ring_devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    key_hash CHAR(64) NOT NULL UNIQUE,
    target_force TINYINT UNSIGNED NOT NULL DEFAULT 60,  -- squeeze % that counts as a full rep and triggers the buzz
    tilt_limit TINYINT UNSIGNED NOT NULL DEFAULT 15,    -- degrees of tilt allowed before form is flagged
    buzz_requested_at DATETIME NULL,                    -- set by the dashboard's "Buzz ring" button, cleared when the ring picks it up
    last_seen_at DATETIME(3) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ring_devices_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A session is a run of reps with no gap longer than 2 minutes.
CREATE TABLE IF NOT EXISTS ring_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id INT NOT NULL,
    started_at DATETIME(3) NOT NULL,
    last_rep_at DATETIME(3) NOT NULL,
    rep_count INT UNSIGNED NOT NULL DEFAULT 0,
    good_form_reps INT UNSIGNED NOT NULL DEFAULT 0,
    target_reps INT UNSIGNED NOT NULL DEFAULT 0,
    peak_force TINYINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT fk_ring_sessions_device FOREIGN KEY (device_id) REFERENCES ring_devices (id) ON DELETE CASCADE,
    INDEX idx_ring_sessions_device (device_id, last_rep_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per squeeze, detected on the ring. uid is made by the ring so a resent rep is never counted twice.
CREATE TABLE IF NOT EXISTS ring_reps (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    device_id INT NOT NULL,
    uid VARCHAR(32) NOT NULL,
    session_id INT NOT NULL,
    started_at DATETIME(3) NOT NULL,
    duration_ms INT UNSIGNED NOT NULL,
    peak_force TINYINT UNSIGNED NOT NULL,
    max_tilt TINYINT UNSIGNED NOT NULL,
    hit_target TINYINT(1) NOT NULL,
    good_form TINYINT(1) NOT NULL,
    CONSTRAINT fk_ring_reps_session FOREIGN KEY (session_id) REFERENCES ring_sessions (id) ON DELETE CASCADE,
    CONSTRAINT fk_ring_reps_device FOREIGN KEY (device_id) REFERENCES ring_devices (id) ON DELETE CASCADE,
    UNIQUE KEY uq_ring_reps_uid (device_id, uid),
    INDEX idx_ring_reps_session (session_id, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Raw sensor stream (about 10 rows per second while the ring is on). Old rows can be pruned freely.
CREATE TABLE IF NOT EXISTS ring_readings (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    device_id INT NOT NULL,
    recorded_at DATETIME(3) NOT NULL,
    force_pct TINYINT UNSIGNED NOT NULL,     -- 0-100, calibrated on the ring
    force_raw SMALLINT UNSIGNED NOT NULL,    -- raw ADC value from the force sensitive resistor
    pitch DECIMAL(5,1) NOT NULL,             -- degrees, from the MPU-6050
    roll DECIMAL(5,1) NOT NULL,
    CONSTRAINT fk_ring_readings_device FOREIGN KEY (device_id) REFERENCES ring_devices (id) ON DELETE CASCADE,
    INDEX idx_ring_readings_device (device_id, id),
    INDEX idx_ring_readings_time (device_id, recorded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
