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
    if ((int) $rStmt->fetchColumn() === 0) {
        $insR = $pdo->prepare(
            'INSERT INTO routines (user_id, name, level_label, description, reps, hold_seconds, recovery_seconds, fsr_min_pct, fsr_max_pct, tof_min_mm, tof_max_mm, tilt_max_deg, version)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $insR->execute([
            $userId,
            'Beginner Gentle Hold',
            'Beginner',
            'Balanced squeeze and steady alignment with unhurried recovery.',
            5, 5, 4, 25, 85, 165, 245, 15.0,
        ]);
        $insR->execute([
            $userId,
            'Steady Core Hold',
            'Intermediate',
            'Longer isometric hold window with tighter tilt tolerance.',
            6, 8, 5, 35, 90, 150, 225, 10.0,
        ]);
    }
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
    if ($mounting === '' || mb_strlen($mounting) > 32) {
        $mounting = 'v1';
    }
    if ($fsrRest < 0 || $fsrRest > 4095 || $fsrComfort < 0 || $fsrComfort > 4095) {
        $errors['fsr'] = 'FSR counts must be within 0–4095.';
    } elseif (($fsrComfort - $fsrRest) < 120) {
        $errors['fsr'] = 'Squeeze span is too small (need at least +120 counts above rest). Press firmer during Step 2.';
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
 * Compute connection freshness badge without relying on color alone.
 */
function fl_device_freshness(?array $device): array
{
    if ($device === null || empty($device['last_seen_at'])) {
        return ['status' => 'offline', 'label' => 'Not paired / waiting', 'age_s' => null];
    }

    $age = isset($device['seen_age_seconds']) ? (int) $device['seen_age_seconds'] : 9999;
    if ($age <= 12) {
        $ago = $age <= 1 ? 'just now' : $age . 's ago';
        return ['status' => 'online', 'label' => 'Wi-Fi Online · ' . $ago, 'age_s' => $age];
    }
    if ($age <= 60) {
        return ['status' => 'stale', 'label' => 'Stale · ' . $age . 's ago', 'age_s' => $age];
    }

    $mins = (int) floor($age / 60);
    $agoText = $mins < 60 ? $mins . 'm ago' : floor($mins / 60) . 'h ago';
    return ['status' => 'offline', 'label' => 'Offline · ' . $agoText, 'age_s' => $age];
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
        'SELECT *, TIMESTAMPDIFF(SECOND, last_seen_at, NOW()) AS seen_age_seconds
         FROM devices
         WHERE user_id = ?
         ORDER BY last_seen_at DESC, id ASC'
    );
    $dStmt->execute([$userId]);
    $devices = $dStmt->fetchAll();

    foreach ($devices as &$dev) {
        $dev['freshness'] = fl_device_freshness($dev);
        $dev['live_causes'] = json_decode((string) ($dev['live_causes_json'] ?? '[]'), true) ?: [];
        unset($dev['api_token_hash']);
    }
    unset($dev);

    $primaryDevice = $devices[0] ?? null;

    // Routines
    $rStmt = $pdo->prepare(
        'SELECT id, name, level_label, description, reps, hold_seconds, recovery_seconds,
                fsr_min_pct, fsr_max_pct, tof_min_mm, tof_max_mm, tilt_max_deg, version, updated_at
         FROM routines
         WHERE user_id = ? AND archived = 0
         ORDER BY id ASC'
    );
    $rStmt->execute([$userId]);
    $routines = $rStmt->fetchAll();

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

    // Overview KPIs + 84-day heatmap (optionally filtered by participant)
    $pidFilterSql = '';
    $kpiParams = [$userId];
    if ($activeParticipant !== null && !empty($filters['filter_by_participant'])) {
        $pidFilterSql = ' AND participant_id = ?';
        $kpiParams[] = (int) $activeParticipant['id'];
    }

    $kpiStmt = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_sessions,
            COUNT(DISTINCT CASE WHEN status IN ('completed', 'stopped') THEN DATE(started_at) END) AS active_days,
            COALESCE(SUM(valid_hold_ms), 0) AS total_valid_ms,
            COALESCE(SUM(completed_reps), 0) AS total_reps
         FROM sessions
         WHERE user_id = ?{$pidFilterSql}"
    );
    $kpiStmt->execute($kpiParams);
    $kpiRow = $kpiStmt->fetch() ?: [];

    // Daily counts for last 84 days
    $heatStmt = $pdo->prepare(
        "SELECT DATE(started_at) AS day_date, COUNT(*) AS session_count, COALESCE(SUM(completed_reps), 0) AS reps_count
         FROM sessions
         WHERE user_id = ? AND started_at >= DATE_SUB(CURDATE(), INTERVAL 84 DAY){$pidFilterSql}
         GROUP BY DATE(started_at)"
    );
    $heatStmt->execute($kpiParams);
    $heatmap = [];
    foreach ($heatStmt->fetchAll() as $row) {
        $heatmap[(string) $row['day_date']] = [
            'sessions' => (int) $row['session_count'],
            'reps' => (int) $row['reps_count'],
        ];
    }

    // Recent sessions list
    $sStmt = $pdo->prepare(
        "SELECT id, client_uuid, participant_id, participant_name_snapshot, routine_id,
                routine_name_snapshot, routine_version_snapshot, status, planned_reps,
                completed_reps, valid_hold_ms, elapsed_wall_ms, started_at, ended_at
         FROM sessions
         WHERE user_id = ?{$pidFilterSql}
         ORDER BY started_at DESC, id DESC
         LIMIT 30"
    );
    $sStmt->execute($kpiParams);
    $sessions = $sStmt->fetchAll();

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
            'completed_sessions' => (int) ($kpiRow['completed_sessions'] ?? 0),
            'active_days' => (int) ($kpiRow['active_days'] ?? 0),
            'valid_hold_minutes' => (int) round(((int) ($kpiRow['total_valid_ms'] ?? 0)) / 60000),
            'completed_reps' => (int) ($kpiRow['total_reps'] ?? 0),
        ],
        'heatmap' => $heatmap,
        'sessions' => $sessions,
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
