<?php
declare(strict_types=1);

/**
 * Ensures all FormLoop domain tables exist so first-run works cleanly even
 * when an existing database only has the auth tables.
 */
function ensure_formloop_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $ddl = [
        "CREATE TABLE IF NOT EXISTS participants (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            display_name VARCHAR(80) NOT NULL,
            notes VARCHAR(255) NOT NULL DEFAULT '',
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            archived TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_participants_user
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            INDEX idx_participants_user (user_id, archived)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS devices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            device_uid VARCHAR(64) NOT NULL,
            name VARCHAR(80) NOT NULL,
            is_default_ring TINYINT(1) NOT NULL DEFAULT 0,
            active_user_id INT NULL,
            api_token_hash CHAR(64) NOT NULL,
            token_prefix VARCHAR(16) NOT NULL,
            firmware_version VARCHAR(32) NOT NULL DEFAULT '1.0.0',
            last_seen_at DATETIME NULL,
            ack_routine_id INT NULL,
            ack_routine_version INT NULL,
            ack_calibration_id INT NULL,
            live_state VARCHAR(24) NOT NULL DEFAULT 'IDLE',
            live_rep INT NOT NULL DEFAULT 0,
            live_target_reps INT NOT NULL DEFAULT 0,
            live_hold_ms INT NOT NULL DEFAULT 0,
            live_target_hold_ms INT NOT NULL DEFAULT 0,
            live_fsr_raw INT NOT NULL DEFAULT 0,
            live_fsr_pct DECIMAL(5,1) NOT NULL DEFAULT 0.0,
            live_tof_mm INT NOT NULL DEFAULT 0,
            live_tof_ok TINYINT(1) NOT NULL DEFAULT 1,
            live_roll_deg DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            live_pitch_deg DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            live_tilt_deg DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            live_imu_ok TINYINT(1) NOT NULL DEFAULT 1,
            live_causes_json VARCHAR(255) NOT NULL DEFAULT '[]',
            live_cue VARCHAR(32) NOT NULL DEFAULT 'none',
            live_updated_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_devices_user
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            UNIQUE KEY uq_devices_token_hash (api_token_hash),
            UNIQUE KEY uq_devices_user_uid (user_id, device_uid),
            INDEX idx_devices_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS calibrations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            participant_id INT NOT NULL,
            device_id INT NULL,
            routine_id INT NULL,
            mounting_version VARCHAR(32) NOT NULL DEFAULT 'v1',
            fsr_rest_raw INT NOT NULL DEFAULT 10,
            fsr_comfort_raw INT NOT NULL DEFAULT 1600,
            tof_relaxed_mm INT NOT NULL DEFAULT 280,
            tof_compressed_mm INT NOT NULL DEFAULT 210,
            ref_pitch_deg DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            ref_roll_deg DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            version INT NOT NULL DEFAULT 1,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_calibrations_user
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            CONSTRAINT fk_calibrations_participant
                FOREIGN KEY (participant_id) REFERENCES participants (id) ON DELETE CASCADE,
            CONSTRAINT fk_calibrations_device
                FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE SET NULL,
            INDEX idx_calibrations_participant_routine (participant_id, routine_id, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS routines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            name VARCHAR(80) NOT NULL,
            exercise_key VARCHAR(40) NULL,
            body_zone VARCHAR(32) NOT NULL DEFAULT 'Hands',
            posture_cue VARCHAR(160) NOT NULL DEFAULT '',
            level_label VARCHAR(24) NOT NULL DEFAULT 'Beginner',
            description VARCHAR(255) NOT NULL DEFAULT '',
            reps INT NOT NULL DEFAULT 5,
            hold_seconds INT NOT NULL DEFAULT 5,
            recovery_seconds INT NOT NULL DEFAULT 4,
            fsr_min_pct INT NOT NULL DEFAULT 25,
            fsr_max_pct INT NOT NULL DEFAULT 90,
            tof_min_mm INT NOT NULL DEFAULT 160,
            tof_max_mm INT NOT NULL DEFAULT 245,
            tilt_max_deg DECIMAL(5,1) NOT NULL DEFAULT 15.0,
            version INT NOT NULL DEFAULT 1,
            archived TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_routines_user
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            INDEX idx_routines_user (user_id, archived)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS device_commands (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            device_id INT NOT NULL,
            command_type VARCHAR(32) NOT NULL,
            payload_json TEXT NOT NULL,
            routine_id INT NULL,
            routine_version INT NULL,
            calibration_id INT NULL,
            participant_id INT NULL,
            status ENUM('pending', 'acked', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
            error_message VARCHAR(255) NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            acked_at DATETIME NULL,
            CONSTRAINT fk_commands_user
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            CONSTRAINT fk_commands_device
                FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE CASCADE,
            INDEX idx_commands_device_status (device_id, status, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            client_uuid VARCHAR(64) NOT NULL,
            user_id INT NOT NULL,
            participant_id INT NULL,
            device_id INT NULL,
            routine_id INT NULL,
            participant_name_snapshot VARCHAR(80) NOT NULL DEFAULT 'Default Practice',
            routine_name_snapshot VARCHAR(80) NOT NULL,
            routine_version_snapshot INT NOT NULL DEFAULT 1,
            settings_snapshot_json TEXT NOT NULL,
            calibration_snapshot_json TEXT NOT NULL,
            status ENUM('completed', 'stopped', 'incomplete_reboot', 'fault') NOT NULL DEFAULT 'completed',
            planned_reps INT NOT NULL DEFAULT 0,
            completed_reps INT NOT NULL DEFAULT 0,
            valid_hold_ms INT NOT NULL DEFAULT 0,
            elapsed_wall_ms INT NOT NULL DEFAULT 0,
            started_at DATETIME NOT NULL,
            ended_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_sessions_user
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            CONSTRAINT fk_sessions_participant
                FOREIGN KEY (participant_id) REFERENCES participants (id) ON DELETE SET NULL,
            CONSTRAINT fk_sessions_device
                FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE SET NULL,
            CONSTRAINT fk_sessions_routine
                FOREIGN KEY (routine_id) REFERENCES routines (id) ON DELETE SET NULL,
            UNIQUE KEY uq_sessions_client_uuid (client_uuid),
            INDEX idx_sessions_user_started (user_id, started_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS session_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            client_event_id VARCHAR(64) NOT NULL,
            seq INT NOT NULL DEFAULT 0,
            rep_index INT NOT NULL DEFAULT 0,
            episode_id INT NOT NULL DEFAULT 0,
            elapsed_ms INT NOT NULL DEFAULT 0,
            valid_hold_ms INT NOT NULL DEFAULT 0,
            event_type VARCHAR(32) NOT NULL,
            causes_json VARCHAR(255) NOT NULL DEFAULT '[]',
            cue VARCHAR(32) NOT NULL DEFAULT 'none',
            fsr_pct DECIMAL(5,1) NOT NULL DEFAULT 0.0,
            tof_mm INT NOT NULL DEFAULT 0,
            tilt_deg DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_session_events_session
                FOREIGN KEY (session_id) REFERENCES sessions (id) ON DELETE CASCADE,
            UNIQUE KEY uq_session_event (session_id, client_event_id),
            INDEX idx_session_events_session (session_id, seq)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS device_health_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            device_id INT NOT NULL,
            kind VARCHAR(16) NOT NULL,
            likely VARCHAR(32) NULL,
            uptime_s INT NULL,
            rssi SMALLINT NULL,
            mem_free INT NULL,
            firmware_version VARCHAR(32) NULL,
            detail_json VARCHAR(500) NOT NULL DEFAULT '{}',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_dhe_device FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE CASCADE,
            INDEX idx_dhe_device_time (device_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS user_devices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            device_id INT NOT NULL,
            is_default TINYINT(1) NOT NULL DEFAULT 1,
            last_selected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_user_device (user_id, device_id),
            CONSTRAINT fk_ud_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            CONSTRAINT fk_ud_device FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS user_profiles (
            user_id INT NOT NULL PRIMARY KEY,
            display_name VARCHAR(40) NULL,
            avatar_file VARCHAR(48) NULL,
            avatar_updated_at DATETIME NULL,
            theme ENUM('system','light','dark') NOT NULL DEFAULT 'system',
            height_cm DECIMAL(5,1) NULL,
            weight_kg DECIMAL(5,1) NULL,
            show_in_community TINYINT(1) NOT NULL DEFAULT 0,
            community_joined_at DATETIME NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];

    foreach ($ddl as $sql) {
        $pdo->exec($sql);
    }

    $columnExists = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    };
    $indexExists = static function (PDO $pdo, string $table, string $index): bool {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
                               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?");
        $stmt->execute([$table, $index]);
        return (int) $stmt->fetchColumn() > 0;
    };

    foreach ([
        ['devices', 'is_default_ring', 'ADD COLUMN is_default_ring TINYINT(1) NOT NULL DEFAULT 0 AFTER name'],
        ['devices', 'active_user_id', 'ADD COLUMN active_user_id INT NULL AFTER is_default_ring'],
        ['routines', 'exercise_key', 'ADD COLUMN exercise_key VARCHAR(40) NULL AFTER name'],
        ['routines', 'body_zone', "ADD COLUMN body_zone VARCHAR(32) NOT NULL DEFAULT 'Hands' AFTER exercise_key"],
        ['routines', 'posture_cue', "ADD COLUMN posture_cue VARCHAR(160) NOT NULL DEFAULT '' AFTER body_zone"],
        ['calibrations', 'routine_id', 'ADD COLUMN routine_id INT NULL AFTER device_id'],
        ['devices', 'live_tof_ok', 'ADD COLUMN live_tof_ok TINYINT(1) NOT NULL DEFAULT 1 AFTER live_tof_mm'],
        ['devices', 'live_imu_ok', 'ADD COLUMN live_imu_ok TINYINT(1) NOT NULL DEFAULT 1 AFTER live_tilt_deg'],
    ] as [$table, $column, $alter]) {
        if (!$columnExists($pdo, $table, $column)) {
            $pdo->exec("ALTER TABLE {$table} {$alter}");
        }
    }

    if ($indexExists($pdo, 'devices', 'uq_devices_token_hash')) {
        $pdo->exec('ALTER TABLE devices DROP INDEX uq_devices_token_hash');
    }
    if (!$indexExists($pdo, 'calibrations', 'idx_calibrations_participant_routine')) {
        $pdo->exec('ALTER TABLE calibrations ADD INDEX idx_calibrations_participant_routine (participant_id, routine_id, is_active)');
    }
    if (!$indexExists($pdo, 'routines', 'uq_routines_user_exercise_key')) {
        $pdo->exec('ALTER TABLE routines ADD UNIQUE INDEX uq_routines_user_exercise_key (user_id, exercise_key)');
    }

    $done = true;
}
