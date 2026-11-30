<?php
declare(strict_types=1);

/**
 * Seed a default participant and two starter routines for new accounts
 * (Law of Defaults). Safe to call repeatedly.
 */
function fl_ensure_defaults(PDO $pdo, int $userId): void
{
    $pStmt = $pdo->prepare('SELECT COUNT(*) FROM participants WHERE user_id = ? AND archived = 0');
    $pStmt->execute([$userId]);
    if ((int) $pStmt->fetchColumn() === 0) {
        $insP = $pdo->prepare(
            'INSERT INTO participants (user_id, display_name, notes, is_active) VALUES (?, ?, ?, 1)'
        );
        $insP->execute([$userId, 'My Practice', 'Default ring participant']);
    }

    $rStmt = $pdo->prepare('SELECT COUNT(*) FROM routines WHERE user_id = ? AND archived = 0');
    $rStmt->execute([$userId]);
    $hasAnyRoutine = (int) $rStmt->fetchColumn() > 0;

    $insR = $pdo->prepare(
        'INSERT IGNORE INTO routines
         (user_id, name, exercise_key, body_zone, posture_cue, level_label, description, reps, hold_seconds,
          recovery_seconds, fsr_min_pct, fsr_max_pct, tof_min_mm, tof_max_mm, tilt_max_deg, version)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );

    if (!$hasAnyRoutine) {
        $insR->execute([
            $userId, 'Beginner Gentle Hold', null, 'Hands', '',
            'Beginner', 'Balanced squeeze and steady alignment with unhurried recovery.',
            5, 5, 4, 25, 85, 165, 245, 15.0,
        ]);
        $insR->execute([
            $userId, 'Steady Core Hold', null, 'Hands', '',
            'Intermediate', 'Longer isometric hold window with tighter tilt tolerance.',
            6, 8, 5, 35, 90, 150, 225, 10.0,
        ]);
    }

    $standing = [
        ['hands_chest_press', 'Chest-Level Palm Press', 'Hands',
         'Stand upright, hold ring between both palms at chest height, squeeze inward.',
         'Beginner', 5, 4, 3, 25, 85, 165, 245, 15.0],
        ['arms_overhead_press', 'Overhead Arm Squeeze', 'Arms',
         'Stand tall, raise ring overhead with soft elbows, press inward evenly.',
         'Beginner', 5, 4, 4, 25, 85, 165, 245, 12.0],
        ['arms_forearm_press', 'Forearm Isometric Press', 'Arms',
         'Stand with elbows bent 90° at sides, squeeze ring between forearms.',
         'Beginner', 5, 5, 4, 30, 90, 150, 245, 15.0],
        ['thighs_standing_squeeze', 'Standing Inner-Thigh Squeeze', 'Thighs',
         'Stand feet hip-width apart with ring placed between upper thighs, squeeze gently.',
         'Beginner', 5, 5, 4, 20, 85, 150, 245, 15.0],
        ['hands_side_hip_press', 'Single-Arm Side Press', 'Hands',
         'Stand upright, press ring between one palm and outer hip/thigh.',
         'Beginner', 5, 4, 3, 25, 85, 165, 245, 18.0],
    ];
    foreach ($standing as $r) {
        $insR->execute([
            $userId, $r[1], $r[0], $r[2], $r[3], $r[4],
            $r[3], $r[5], $r[6], $r[7], $r[8], $r[9], $r[10], $r[11], $r[12],
        ]);
    }

    fl_attach_default_ring($pdo, $userId);
}

function fl_attach_default_ring(PDO $pdo, int $userId): void
{
    $stmt = $pdo->prepare(
        'SELECT id FROM devices
         WHERE is_default_ring = 1
         ORDER BY id ASC LIMIT 1'
    );
    $stmt->execute();
    $deviceId = (int) ($stmt->fetchColumn() ?: 0);

    if ($deviceId === 0) {
        $uidStmt = $pdo->prepare(
            "SELECT id FROM devices WHERE device_uid = 'esp32-cam-01' ORDER BY id ASC LIMIT 1"
        );
        $uidStmt->execute();
        $deviceId = (int) ($uidStmt->fetchColumn() ?: 0);
    }
    if ($deviceId === 0) {
        $first = $pdo->query('SELECT id FROM devices ORDER BY id ASC LIMIT 1');
        $deviceId = (int) ($first !== false ? ($first->fetchColumn() ?: 0) : 0);
    }
    if ($deviceId === 0) {
        return;
    }

    $pdo->prepare('UPDATE devices SET is_default_ring = 1 WHERE id = ?')->execute([$deviceId]);
    $pdo->prepare(
        'INSERT IGNORE INTO user_devices (user_id, device_id, is_default) VALUES (?, ?, 1)'
    )->execute([$userId, $deviceId]);
}

/**
 * Validate and normalize routine form inputs.
 * Returns ['errors' => array<string,string>, 'data' => array<string,mixed>].
 */
function fl_validate_routine(array $input): array
{
    $errors = [];
    $name = trim((string) ($input['name'] ?? ''));
    $level = trim((string) ($input['level_label'] ?? 'Beginner'));
    $description = trim((string) ($input['description'] ?? ''));

    $reps = (int) ($input['reps'] ?? 0);
    $hold = (int) ($input['hold_seconds'] ?? 0);
    $recovery = (int) ($input['recovery_seconds'] ?? 0);
    $fsrMin = (int) ($input['fsr_min_pct'] ?? -1);
    $fsrMax = (int) ($input['fsr_max_pct'] ?? -1);
    $tofMin = (int) ($input['tof_min_mm'] ?? 0);
    $tofMax = (int) ($input['tof_max_mm'] ?? 0);
    $tiltMax = (float) ($input['tilt_max_deg'] ?? 0);

    if ($name === '' || mb_strlen($name) > 80) {
        $errors['name'] = 'Enter a routine name (1–80 characters).';
    }
    if (!in_array($level, ['Beginner', 'Intermediate', 'Focused'], true)) {
        $level = 'Beginner';
    }
    if (mb_strlen($description) > 255) {
        $errors['description'] = 'Description must be 255 characters or less.';
    }
    if ($reps < 1 || $reps > 30) {
        $errors['reps'] = 'Repetitions must be between 1 and 30.';
    }
    if ($hold < 2 || $hold > 60) {
        $errors['hold_seconds'] = 'Hold duration must be between 2 and 60 seconds.';
    }
    if ($recovery < 2 || $recovery > 60) {
        $errors['recovery_seconds'] = 'Recovery duration must be between 2 and 60 seconds.';
    }
    if ($fsrMin < 5 || $fsrMax > 100 || $fsrMin >= $fsrMax) {
        $errors['fsr_range'] = 'Squeeze range must satisfy 5% <= min < max <= 100%.';
    }
    if ($tofMin < 30 || $tofMax > 600 || $tofMin >= $tofMax) {
        $errors['tof_range'] = 'Compression distance must satisfy 30 mm <= min < max <= 600 mm.';
    }
    if ($tiltMax < 3.0 || $tiltMax > 45.0) {
        $errors['tilt_max_deg'] = 'Tilt tolerance must be between 3° and 45°.';
    }

    return [
        'errors' => $errors,
        'data' => [
            'name' => $name,
            'level_label' => $level,
            'description' => $description,
            'reps' => $reps,
            'hold_seconds' => $hold,
            'recovery_seconds' => $recovery,
            'fsr_min_pct' => $fsrMin,
            'fsr_max_pct' => $fsrMax,
            'tof_min_mm' => $tofMin,
            'tof_max_mm' => $tofMax,
            'tilt_max_deg' => round($tiltMax, 1),
        ],
    ];
}

/**
 * Validate calibration span so degenerate/unpressed profiles are rejected.
 */
function fl_validate_calibration(array $input): array
{
    $errors = [];
    $participantId = (int) ($input['participant_id'] ?? 0);
    $routineId = (int) ($input['routine_id'] ?? 0);
    $deviceId = isset($input['device_id']) && $input['device_id'] !== '' ? (int) $input['device_id'] : null;
    $mounting = trim((string) ($input['mounting_version'] ?? 'v1'));
    $fsrRest = (int) ($input['fsr_rest_raw'] ?? -1);
    $fsrComfort = (int) ($input['fsr_comfort_raw'] ?? -1);
    $tofRelaxed = (int) ($input['tof_relaxed_mm'] ?? 0);
    $tofCompressed = (int) ($input['tof_compressed_mm'] ?? 0);
    $refPitch = (float) ($input['ref_pitch_deg'] ?? 0.0);
    $refRoll = (float) ($input['ref_roll_deg'] ?? 0.0);

    if ($participantId <= 0) {
        $errors['participant_id'] = 'Select a participant first.';
    }
    if ($routineId <= 0) {
        $errors['routine_id'] = 'Select an exercise first.';
    }
    if ($mounting === '' || mb_strlen($mounting) > 32) {
        $mounting = 'v1';
    }
    if ($fsrRest < 0 || $fsrRest > 4095 || $fsrComfort < 0 || $fsrComfort > 4095) {
        $errors['fsr'] = 'FSR counts must be within 0–4095.';
    } elseif (($fsrComfort - $fsrRest) < 120) {
        $errors['fsr'] = 'No touch detected in Step 2. Keep your hand on the touch sensor while capturing, and make sure it reads 0 at rest in Step 1.';
    }
    if ($tofRelaxed < 30 || $tofRelaxed > 1200 || $tofCompressed < 30 || $tofCompressed > 1200) {
        $errors['tof'] = 'Ultrasonic distances must be within 30–1200 mm.';
    } elseif (($tofRelaxed - $tofCompressed) < 15) {
        $errors['tof'] = 'Compression span is too small (need at least 15 mm ring compression between Step 1 and Step 2).';
    }

    return [
        'errors' => $errors,
        'data' => [
            'participant_id' => $participantId,
            'routine_id' => $routineId,
            'device_id' => $deviceId,
            'mounting_version' => $mounting,
            'fsr_rest_raw' => $fsrRest,
            'fsr_comfort_raw' => $fsrComfort,
            'tof_relaxed_mm' => $tofRelaxed,
            'tof_compressed_mm' => $tofCompressed,
            'ref_pitch_deg' => round($refPitch, 2),
            'ref_roll_deg' => round($refRoll, 2),
        ],
    ];
}

/**
 * One definition of a session that "counts" toward stats, used by every widget:
 * finished or stopped with at least one rep. Reboots and faults never count.
 */
const FL_COUNTED_SQL = "(status IN ('completed','stopped') AND completed_reps > 0)";
/** A full set: every planned rep done. */
const FL_FULL_SET_SQL = "(status = 'completed' AND planned_reps > 0 AND completed_reps >= planned_reps)";

/** First day (Monday) of the 12-week activity window, in Manila time. */
function fl_window_start(): DateTimeImmutable
{
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
    return $today->modify('monday this week')->modify('-11 weeks');
}

/**
 * Compute connection freshness badge without relying on color alone.
 */
function fl_device_freshness(?array $device): array
{
    if ($device === null || empty($device['last_seen_at'])) {
        return ['status' => 'offline', 'label' => 'Ring not connected yet', 'age_s' => null];
    }

    $age = isset($device['seen_age_seconds']) ? (int) $device['seen_age_seconds'] : 9999;
    if ($age <= 12) {
        return ['status' => 'online', 'label' => 'Ring online', 'age_s' => $age];
    }
    if ($age <= 60) {
        return ['status' => 'stale', 'label' => 'Ring quiet for ' . $age . 's', 'age_s' => $age];
    }

    $mins = (int) floor($age / 60);
    $agoText = $mins < 60 ? $mins . 'm ago' : floor($mins / 60) . 'h ago';
    return ['status' => 'offline', 'label' => 'Ring offline, last seen ' . $agoText, 'age_s' => $age];
}

/**
 * Fetch complete dashboard state for SSR and live AJAX polling.
 */
function fl_fetch_dashboard_state(PDO $pdo, int $userId, array $filters = []): array
{
    fl_ensure_defaults($pdo, $userId);

    // Participants
    $pStmt = $pdo->prepare(
        'SELECT id, display_name, notes, is_active, created_at
         FROM participants
         WHERE user_id = ? AND archived = 0
         ORDER BY is_active DESC, id ASC'
    );
    $pStmt->execute([$userId]);
    $participants = $pStmt->fetchAll();

    $activeParticipant = null;
    $requestedPid = isset($filters['participant_id']) ? (int) $filters['participant_id'] : 0;
    foreach ($participants as $p) {
        if ($requestedPid > 0 && (int) $p['id'] === $requestedPid) {
            $activeParticipant = $p;
            break;
        }
        if ((int) $p['is_active'] === 1 && $activeParticipant === null) {
            $activeParticipant = $p;
        }
    }
    if ($activeParticipant === null && $participants !== []) {
        $activeParticipant = $participants[0];
    }

    // Devices
    $dStmt = $pdo->prepare(
        'SELECT d.*, TIMESTAMPDIFF(SECOND, d.last_seen_at, NOW()) AS seen_age_seconds
         FROM devices d
         LEFT JOIN user_devices ud ON ud.device_id = d.id AND ud.user_id = ?
         WHERE d.user_id = ? OR ud.user_id = ?
         GROUP BY d.id
         ORDER BY d.last_seen_at DESC, d.id ASC'
    );
    $dStmt->execute([$userId, $userId, $userId]);
    $devices = $dStmt->fetchAll();

    foreach ($devices as &$dev) {
        $dev['freshness'] = fl_device_freshness($dev);
        $dev['live_causes'] = json_decode((string) ($dev['live_causes_json'] ?? '[]'), true) ?: [];
        unset($dev['api_token_hash']);
    }
    unset($dev);

    $primaryDevice = null;
    foreach ($devices as $dev) {
        if ((int) ($dev['active_user_id'] ?? 0) === $userId) {
            $primaryDevice = $dev;
            break;
        }
    }
    if ($primaryDevice === null) {
        $primaryDevice = $devices[0] ?? null;
    }

    // Routines
    $rStmt = $pdo->prepare(
        'SELECT id, name, exercise_key, body_zone, posture_cue, level_label, description, reps, hold_seconds, recovery_seconds,
                fsr_min_pct, fsr_max_pct, tof_min_mm, tof_max_mm, tilt_max_deg, version, updated_at
         FROM routines
         WHERE user_id = ? AND archived = 0
         ORDER BY id ASC'
    );
    $rStmt->execute([$userId]);
    $routines = $rStmt->fetchAll();

    $calibratedRoutineIds = [];
    if ($activeParticipant !== null) {
        $crStmt = $pdo->prepare(
            'SELECT DISTINCT routine_id FROM calibrations
             WHERE user_id = ? AND participant_id = ? AND routine_id IS NOT NULL AND is_active = 1'
        );
        $crStmt->execute([$userId, (int) $activeParticipant['id']]);
        foreach ($crStmt->fetchAll() as $row) {
            $calibratedRoutineIds[(int) $row['routine_id']] = true;
        }
    }
    foreach ($routines as &$routine) {
        $routineId = (int) $routine['id'];
        $routine['is_calibrated'] = isset($calibratedRoutineIds[$routineId]);
        $routine['calibrated_count'] = count($calibratedRoutineIds);
    }
    unset($routine);

    // Active calibrations per participant
    $cStmt = $pdo->prepare(
        'SELECT c.*, p.display_name AS participant_name
         FROM calibrations c
         JOIN participants p ON p.id = c.participant_id
         WHERE c.user_id = ? AND c.is_active = 1
         ORDER BY c.id DESC'
    );
    $cStmt->execute([$userId]);
    $calibrations = $cStmt->fetchAll();

    $activeCalibration = null;
    if ($activeParticipant !== null) {
        foreach ($calibrations as $cal) {
            if ((int) $cal['participant_id'] === (int) $activeParticipant['id']) {
                $activeCalibration = $cal;
                break;
            }
        }
    }

    // Pending / recent command for primary device
    $latestCommand = null;
    if ($primaryDevice !== null) {
        $cmdStmt = $pdo->prepare(
            'SELECT id, command_type, routine_id, routine_version, status, error_message, created_at, acked_at
             FROM device_commands
             WHERE device_id = ?
             ORDER BY id DESC
             LIMIT 1'
        );
        $cmdStmt->execute([(int) $primaryDevice['id']]);
        $latestCommand = $cmdStmt->fetch() ?: null;
    }

    // Overview KPIs + heatmap. Every widget uses the same definition of a
    // counted session (FL_COUNTED_SQL) and the same Manila 12-week window.
    $pidFilterSql = '';
    $pidParams = [];
    if ($activeParticipant !== null && !empty($filters['filter_by_participant'])) {
        $pidFilterSql = ' AND participant_id = ?';
        $pidParams[] = (int) $activeParticipant['id'];
    }
    $windowStart = fl_window_start()->format('Y-m-d 00:00:00');
    $counted = FL_COUNTED_SQL;
    $fullSet = FL_FULL_SET_SQL;

    $kpiStmt = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN {$counted} THEN 1 ELSE 0 END) AS sessions,
            SUM(CASE WHEN {$fullSet} THEN 1 ELSE 0 END) AS full_sets,
            COUNT(DISTINCT CASE WHEN {$counted} AND started_at >= ? THEN DATE(started_at) END) AS active_days,
            COALESCE(SUM(CASE WHEN {$counted} THEN valid_hold_ms ELSE 0 END), 0) AS total_valid_ms,
            COALESCE(SUM(CASE WHEN {$counted} THEN completed_reps ELSE 0 END), 0) AS total_reps
         FROM sessions
         WHERE user_id = ?{$pidFilterSql}"
    );
    $kpiStmt->execute(array_merge([$windowStart, $userId], $pidParams));
    $kpiRow = $kpiStmt->fetch() ?: [];

    $heatStmt = $pdo->prepare(
        "SELECT DATE(started_at) AS day_date, COUNT(*) AS session_count, COALESCE(SUM(completed_reps), 0) AS reps_count
         FROM sessions
         WHERE user_id = ? AND started_at >= ? AND {$counted}{$pidFilterSql}
         GROUP BY DATE(started_at)"
    );
    $heatStmt->execute(array_merge([$userId, $windowStart], $pidParams));
    $heatmap = [];
    foreach ($heatStmt->fetchAll() as $row) {
        $heatmap[(string) $row['day_date']] = [
            'sessions' => (int) $row['session_count'],
            'reps' => (int) $row['reps_count'],
        ];
    }

    // History lists every status (interrupted ones are labelled in the UI)
    $sStmt = $pdo->prepare(
        "SELECT id, client_uuid, participant_id, participant_name_snapshot, routine_id,
                routine_name_snapshot, routine_version_snapshot, status, planned_reps,
                completed_reps, valid_hold_ms, elapsed_wall_ms, started_at, ended_at,
                ({$counted}) AS is_counted
         FROM sessions
         WHERE user_id = ?{$pidFilterSql}
         ORDER BY started_at DESC, id DESC
         LIMIT 30"
    );
    $sStmt->execute(array_merge([$userId], $pidParams));
    $sessions = $sStmt->fetchAll();
    $latestCounted = null;
    foreach ($sessions as $row) {
        if ((int) $row['is_counted'] === 1) {
            $latestCounted = $row;
            break;
        }
    }

    return [
        'participants' => $participants,
        'active_participant' => $activeParticipant,
        'devices' => $devices,
        'primary_device' => $primaryDevice,
        'routines' => $routines,
        'calibrations' => $calibrations,
        'active_calibration' => $activeCalibration,
        'latest_command' => $latestCommand,
        'kpis' => [
            'sessions' => (int) ($kpiRow['sessions'] ?? 0),
            'full_sets' => (int) ($kpiRow['full_sets'] ?? 0),
            'active_days' => (int) ($kpiRow['active_days'] ?? 0),
            'valid_hold_minutes' => (int) round(((int) ($kpiRow['total_valid_ms'] ?? 0)) / 60000),
            'completed_reps' => (int) ($kpiRow['total_reps'] ?? 0),
        ],
        'heatmap' => $heatmap,
        'sessions' => $sessions,
        'latest_counted_session' => $latestCounted,
    ];
}

/**
 * Compute interruption analytics and ordered repetition timeline for one session.
 */
function fl_fetch_session_detail(PDO $pdo, int $userId, int $sessionId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM sessions WHERE id = ? AND user_id = ?');
    $stmt->execute([$sessionId, $userId]);
    $session = $stmt->fetch();
    if (!$session) {
        return null;
    }

    $eStmt = $pdo->prepare(
        'SELECT seq, rep_index, episode_id, elapsed_ms, valid_hold_ms, event_type, causes_json, cue, fsr_pct, tof_mm, tilt_deg
         FROM session_events
         WHERE session_id = ?
         ORDER BY seq ASC, id ASC'
    );
    $eStmt->execute([$sessionId]);
    $events = $eStmt->fetchAll();

    $causeCounts = ['squeeze' => 0, 'compression' => 0, 'tilt' => 0, 'sensor_fault' => 0];
    $episodes = [];
    $motorSettlingCount = 0;

    foreach ($events as &$ev) {
        $causes = json_decode((string) ($ev['causes_json'] ?? '[]'), true) ?: [];
        $ev['causes'] = $causes;
        $epId = (int) $ev['episode_id'];
        if ($ev['event_type'] === 'motor_settling') {
            $motorSettlingCount++;
        }
        if ($epId > 0 && in_array($ev['event_type'], ['episode_start', 'cause_change'], true)) {
            if (!isset($episodes[$epId])) {
                $episodes[$epId] = ['causes' => []];
            }
            foreach ($causes as $c) {
                if (isset($causeCounts[$c]) && empty($episodes[$epId]['causes'][$c])) {
                    $episodes[$epId]['causes'][$c] = true;
                    $causeCounts[$c]++;
                }
            }
        }
    }
    unset($ev);

    $session['settings_snapshot'] = json_decode((string) $session['settings_snapshot_json'], true) ?: [];
    $session['calibration_snapshot'] = json_decode((string) $session['calibration_snapshot_json'], true) ?: [];
    $session['episode_count'] = count($episodes);
    $session['cause_episode_counts'] = $causeCounts;
    $session['motor_settling_count'] = $motorSettlingCount;
    $session['events'] = $events;

    return $session;
}
