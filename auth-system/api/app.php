<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/schema.php';
require_once __DIR__ . '/../includes/formloop_service.php';
require_once __DIR__ . '/../includes/profile.php';
require_once __DIR__ . '/../includes/insights.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function app_json_out(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user_id'], $_SESSION['username']) || !is_int($_SESSION['user_id'])) {
    app_json_out(401, ['ok' => false, 'error' => 'Authentication required']);
}

$userId = (int) $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

$body = [];
if ($method === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($contentType, 'application/json')) {
        $decoded = json_decode(file_get_contents('php://input') ?: '{}', true);
        $body = is_array($decoded) ? $decoded : [];
    } else {
        $body = $_POST;
    }

    $csrf = (string) ($body['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!verify_csrf_token($csrf)) {
        app_json_out(403, ['ok' => false, 'error' => 'Invalid CSRF token']);
    }
}

$action = (string) ($_GET['action'] ?? ($body['action'] ?? 'state'));

try {
    $pdo = db();
    ensure_formloop_schema($pdo);
    fl_ensure_defaults($pdo, $userId);

    if ($method === 'GET') {
        if ($action === 'state') {
            $filters = [
                'participant_id' => isset($_GET['participant_id']) ? (int) $_GET['participant_id'] : 0,
                'filter_by_participant' => !empty($_GET['filter_by_participant']),
            ];
            $ringStmt = $pdo->prepare(
                'SELECT d.id, d.live_state FROM devices d
                 LEFT JOIN user_devices ud ON ud.device_id = d.id AND ud.user_id = ?
                 WHERE d.user_id = ? OR ud.user_id = ?
                 ORDER BY d.last_seen_at DESC, d.id ASC LIMIT 1'
            );
            $ringStmt->execute([$userId, $userId, $userId]);
            $ring = $ringStmt->fetch();
            if ($ring) {
                $liveState = (string) ($ring['live_state'] ?? 'IDLE');
                if (!in_array($liveState, ['READY', 'HOLDING', 'CORRECTING', 'RECOVERY'], true)) {
                    $pdo->prepare('UPDATE devices SET active_user_id = ? WHERE id = ?')
                        ->execute([$userId, (int) $ring['id']]);
                }
            }
            app_json_out(200, ['ok' => true, 'data' => fl_fetch_dashboard_state($pdo, $userId, $filters)]);
        }

        if ($action === 'session_detail') {
            $sid = (int) ($_GET['id'] ?? 0);
            $detail = $sid > 0 ? fl_fetch_session_detail($pdo, $userId, $sid) : null;
            if ($detail === null) {
                app_json_out(404, ['ok' => false, 'error' => 'Session not found']);
            }
            app_json_out(200, ['ok' => true, 'session' => $detail]);
        }

        if ($action === 'community') {
            $community = fl_fetch_community($pdo, $userId);
            if (!$community['opted_in']) {
                app_json_out(200, ['ok' => true, 'opt_in_required' => true, 'members' => []]);
            }
            app_json_out(200, ['ok' => true, 'opt_in_required' => false, 'members' => $community['members']]);
        }

        app_json_out(400, ['ok' => false, 'error' => 'Unknown GET action']);
    }

    if ($method !== 'POST') {
        app_json_out(405, ['ok' => false, 'error' => 'Method not allowed']);
    }

    // Routines CRUD
    if ($action === 'create_routine' || $action === 'update_routine') {
        $val = fl_validate_routine($body);
        if ($val['errors'] !== []) {
            app_json_out(422, ['ok' => false, 'error' => reset($val['errors']), 'field_errors' => $val['errors']]);
        }
        $d = $val['data'];

        if ($action === 'create_routine') {
            $stmt = $pdo->prepare(
                'INSERT INTO routines (user_id, name, level_label, description, reps, hold_seconds, recovery_seconds, fsr_min_pct, fsr_max_pct, tof_min_mm, tof_max_mm, tilt_max_deg, version)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            );
            $stmt->execute([
                $userId, $d['name'], $d['level_label'], $d['description'],
                $d['reps'], $d['hold_seconds'], $d['recovery_seconds'],
                $d['fsr_min_pct'], $d['fsr_max_pct'], $d['tof_min_mm'], $d['tof_max_mm'], $d['tilt_max_deg'],
            ]);
            app_json_out(200, ['ok' => true, 'routine_id' => (int) $pdo->lastInsertId(), 'message' => 'Routine created.']);
        }

        $rid = (int) ($body['id'] ?? 0);
        $chk = $pdo->prepare('SELECT id FROM routines WHERE id = ? AND user_id = ? AND archived = 0');
        $chk->execute([$rid, $userId]);
        if (!$chk->fetch()) {
            app_json_out(404, ['ok' => false, 'error' => 'Routine not found']);
        }

        $upd = $pdo->prepare(
            'UPDATE routines SET
                name = ?, level_label = ?, description = ?, reps = ?, hold_seconds = ?,
                recovery_seconds = ?, fsr_min_pct = ?, fsr_max_pct = ?, tof_min_mm = ?,
                tof_max_mm = ?, tilt_max_deg = ?, version = version + 1
             WHERE id = ? AND user_id = ?'
        );
        $upd->execute([
            $d['name'], $d['level_label'], $d['description'],
            $d['reps'], $d['hold_seconds'], $d['recovery_seconds'],
            $d['fsr_min_pct'], $d['fsr_max_pct'], $d['tof_min_mm'], $d['tof_max_mm'], $d['tilt_max_deg'],
            $rid, $userId,
        ]);
        app_json_out(200, ['ok' => true, 'routine_id' => $rid, 'message' => 'Routine updated.']);
    }

    if ($action === 'delete_routine') {
        $rid = (int) ($body['id'] ?? 0);
        $chk = $pdo->prepare('SELECT id FROM routines WHERE id = ? AND user_id = ?');
        $chk->execute([$rid, $userId]);
        if (!$chk->fetch()) {
            app_json_out(404, ['ok' => false, 'error' => 'Routine not found']);
        }

        // Preserve historical snapshots: archive if referenced by sessions, hard-delete if unused.
        $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM sessions WHERE routine_id = ? AND user_id = ?');
        $usedStmt->execute([$rid, $userId]);
        if ((int) $usedStmt->fetchColumn() > 0) {
            $pdo->prepare('UPDATE routines SET archived = 1 WHERE id = ? AND user_id = ?')->execute([$rid, $userId]);
            app_json_out(200, ['ok' => true, 'archived' => true, 'message' => 'Routine archived (session history preserved).']);
        }

        $pdo->prepare('DELETE FROM routines WHERE id = ? AND user_id = ?')->execute([$rid, $userId]);
        app_json_out(200, ['ok' => true, 'archived' => false, 'message' => 'Routine deleted.']);
    }

    // Participants CRUD
    if ($action === 'create_participant') {
        $name = trim((string) ($body['display_name'] ?? ''));
        $notes = trim((string) ($body['notes'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            app_json_out(422, ['ok' => false, 'error' => 'Enter a participant name (1–80 characters).']);
        }
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE participants SET is_active = 0 WHERE user_id = ?')->execute([$userId]);
        $ins = $pdo->prepare('INSERT INTO participants (user_id, display_name, notes, is_active) VALUES (?, ?, ?, 1)');
        $ins->execute([$userId, $name, substr($notes, 0, 255)]);
        $pid = (int) $pdo->lastInsertId();
        $pdo->commit();
        app_json_out(200, ['ok' => true, 'participant_id' => $pid, 'message' => 'Participant added and selected.']);
    }

    if ($action === 'select_participant') {
        $pid = (int) ($body['id'] ?? 0);
        $chk = $pdo->prepare('SELECT id FROM participants WHERE id = ? AND user_id = ? AND archived = 0');
        $chk->execute([$pid, $userId]);
        if (!$chk->fetch()) {
            app_json_out(404, ['ok' => false, 'error' => 'Participant not found']);
        }
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE participants SET is_active = 0 WHERE user_id = ?')->execute([$userId]);
        $pdo->prepare('UPDATE participants SET is_active = 1 WHERE id = ? AND user_id = ?')->execute([$pid, $userId]);
        $pdo->commit();
        app_json_out(200, ['ok' => true, 'participant_id' => $pid, 'message' => 'Active participant updated.']);
    }

    if ($action === 'archive_participant') {
        $pid = (int) ($body['id'] ?? 0);
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM participants WHERE user_id = ? AND archived = 0');
        $cntStmt->execute([$userId]);
        if ((int) $cntStmt->fetchColumn() <= 1) {
            app_json_out(422, ['ok' => false, 'error' => 'Keep at least one active participant profile.']);
        }
        $pdo->prepare('UPDATE participants SET archived = 1, is_active = 0 WHERE id = ? AND user_id = ?')->execute([$pid, $userId]);
        $pdo->prepare('UPDATE participants SET is_active = 1 WHERE user_id = ? AND archived = 0 ORDER BY id ASC LIMIT 1')->execute([$userId]);
        app_json_out(200, ['ok' => true, 'message' => 'Participant archived.']);
    }

    // Device pairing & token rotation
    if ($action === 'register_device' || $action === 'rotate_device_token') {
        $rawToken = 'fl_' . bin2hex(random_bytes(16));
        $tokenHash = hash('sha256', $rawToken);
        $prefix = substr($rawToken, 0, 10) . '...';

        if ($action === 'register_device') {
            $name = trim((string) ($body['name'] ?? 'FormLoop Ring #1'));
            $uid = trim((string) ($body['device_uid'] ?? 'esp32-cam-01'));
            if ($name === '' || mb_strlen($name) > 80) {
                $name = 'FormLoop Ring #1';
            }
            if ($uid === '' || !preg_match('/^[a-zA-Z0-9_-]{3,64}$/', $uid)) {
                app_json_out(422, ['ok' => false, 'error' => 'Device ID must be 3–64 letters, numbers, dashes, or underscores.']);
            }

            $exist = $pdo->prepare('SELECT id FROM devices WHERE user_id = ? AND device_uid = ?');
            $exist->execute([$userId, $uid]);
            $existingId = $exist->fetchColumn();
            if ($existingId !== false) {
                $pdo->prepare('UPDATE devices SET name = ?, api_token_hash = ?, token_prefix = ? WHERE id = ?')
                    ->execute([$name, $tokenHash, $prefix, (int) $existingId]);
                $did = (int) $existingId;
            } else {
                $ins = $pdo->prepare('INSERT INTO devices (user_id, device_uid, name, api_token_hash, token_prefix) VALUES (?, ?, ?, ?, ?)');
                $ins->execute([$userId, $uid, $name, $tokenHash, $prefix]);
                $did = (int) $pdo->lastInsertId();
            }
            app_json_out(200, [
                'ok' => true,
                'device_id' => $did,
                'device_uid' => $uid,
                'plain_token' => $rawToken,
                'message' => 'Ring paired. Copy your device token below—it is shown only once.',
            ]);
        }

        $did = (int) ($body['id'] ?? 0);
        $chk = $pdo->prepare('SELECT id, device_uid FROM devices WHERE id = ? AND user_id = ?');
        $chk->execute([$did, $userId]);
        $devRow = $chk->fetch();
        if (!$devRow) {
            app_json_out(404, ['ok' => false, 'error' => 'Device not found']);
        }
        $pdo->prepare('UPDATE devices SET api_token_hash = ?, token_prefix = ? WHERE id = ? AND user_id = ?')
            ->execute([$tokenHash, $prefix, $did, $userId]);
        app_json_out(200, [
            'ok' => true,
            'device_id' => $did,
            'device_uid' => $devRow['device_uid'],
            'plain_token' => $rawToken,
            'message' => 'Token rotated. Update config.py on your ESP32-CAM.',
        ]);
    }

    if ($action === 'delete_device') {
        $did = (int) ($body['id'] ?? 0);
        $pdo->prepare('DELETE FROM devices WHERE id = ? AND user_id = ?')->execute([$did, $userId]);
        app_json_out(200, ['ok' => true, 'message' => 'Device removed.']);
    }

    // Calibration save
    if ($action === 'save_calibration') {
        $val = fl_validate_calibration($body);
        if ($val['errors'] !== []) {
            app_json_out(422, ['ok' => false, 'error' => reset($val['errors']), 'field_errors' => $val['errors']]);
        }
        $d = $val['data'];

        $pChk = $pdo->prepare('SELECT id FROM participants WHERE id = ? AND user_id = ? AND archived = 0');
        $pChk->execute([$d['participant_id'], $userId]);
        if (!$pChk->fetch()) {
            app_json_out(404, ['ok' => false, 'error' => 'Participant not found']);
        }

        $rChk = $pdo->prepare('SELECT * FROM routines WHERE id = ? AND user_id = ? AND archived = 0');
        $rChk->execute([$d['routine_id'], $userId]);
        $calibrationRoutine = $rChk->fetch();
        if (!$calibrationRoutine) {
            app_json_out(404, ['ok' => false, 'error' => 'Exercise not found']);
        }

        $pdo->beginTransaction();
        $vStmt = $pdo->prepare(
            'SELECT COALESCE(MAX(version), 0) FROM calibrations
             WHERE participant_id = ? AND routine_id = ? AND user_id = ?'
        );
        $vStmt->execute([$d['participant_id'], $d['routine_id'], $userId]);
        $nextVer = ((int) $vStmt->fetchColumn()) + 1;

        $pdo->prepare(
            'UPDATE calibrations SET is_active = 0
             WHERE participant_id = ? AND routine_id = ? AND user_id = ?'
        )->execute([$d['participant_id'], $d['routine_id'], $userId]);

        $ins = $pdo->prepare(
            'INSERT INTO calibrations (
                user_id, participant_id, device_id, routine_id, mounting_version,
                fsr_rest_raw, fsr_comfort_raw, tof_relaxed_mm, tof_compressed_mm,
                ref_pitch_deg, ref_roll_deg, version, is_active
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $ins->execute([
            $userId,
            $d['participant_id'],
            $d['device_id'],
            $d['routine_id'],
            $d['mounting_version'],
            $d['fsr_rest_raw'],
            $d['fsr_comfort_raw'],
            $d['tof_relaxed_mm'],
            $d['tof_compressed_mm'],
            $d['ref_pitch_deg'],
            $d['ref_roll_deg'],
            $nextVer,
        ]);
        $cid = (int) $pdo->lastInsertId();
        $pdo->commit();

        $tofMin = max(30, $d['tof_compressed_mm'] - 25);
        $tofMax = min($d['tof_relaxed_mm'] - 10, $d['tof_compressed_mm'] + 25);
        if ($tofMax > $tofMin) {
            $pdo->prepare('UPDATE routines SET tof_min_mm = ?, tof_max_mm = ?, updated_at = NOW() WHERE id = ? AND user_id = ?')
                ->execute([$tofMin, $tofMax, $d['routine_id'], $userId]);
        }

        app_json_out(200, ['ok' => true, 'calibration_id' => $cid, 'version' => $nextVer, 'message' => "Calibration v{$nextVer} saved."]);
    }

    // Queue device command
    if ($action === 'queue_command') {
        $allowedCmds = ['apply_routine', 'start_workout', 'stop_workout', 'test_motor', 'motor_probe'];
        $cmdType = (string) ($body['command_type'] ?? '');
        if (!in_array($cmdType, $allowedCmds, true)) {
            app_json_out(422, ['ok' => false, 'error' => 'Unsupported command type']);
        }

        $did = (int) ($body['device_id'] ?? 0);
        if ($did <= 0) {
            $dFirst = $pdo->prepare(
                'SELECT d.id FROM devices d
                 LEFT JOIN user_devices ud ON ud.device_id = d.id AND ud.user_id = ?
                 WHERE d.user_id = ? OR ud.user_id = ?
                 ORDER BY (d.active_user_id = ?) DESC, d.last_seen_at DESC, d.id ASC LIMIT 1'
            );
            $dFirst->execute([$userId, $userId, $userId, $userId]);
            $did = (int) ($dFirst->fetchColumn() ?: 0);
        } else {
            $dChk = $pdo->prepare(
                'SELECT d.id FROM devices d
                 LEFT JOIN user_devices ud ON ud.device_id = d.id AND ud.user_id = ?
                 WHERE d.id = ? AND (d.user_id = ? OR ud.user_id = ?)'
            );
            $dChk->execute([$userId, $did, $userId, $userId]);
            if (!$dChk->fetch()) {
                $did = 0;
            }
        }
        if ($did <= 0) {
            app_json_out(422, ['ok' => false, 'error' => 'Pair your ESP32-CAM ring in "Your ring" first.']);
        }
        $activeCheck = $pdo->prepare('SELECT live_state FROM devices WHERE id = ?');
        $activeCheck->execute([$did]);
        $liveState = (string) ($activeCheck->fetchColumn() ?: 'IDLE');
        if (!in_array($liveState, ['READY', 'HOLDING', 'CORRECTING', 'RECOVERY'], true)) {
            $pdo->prepare('UPDATE devices SET active_user_id = ? WHERE id = ?')->execute([$userId, $did]);
        }

        $routineId = null;
        $routineVersion = null;
        $participantId = isset($body['participant_id']) ? (int) $body['participant_id'] : null;
        $calibrationId = null;
        $payload = [];

        if ($cmdType === 'apply_routine' || $cmdType === 'start_workout') {
            $rid = (int) ($body['routine_id'] ?? 0);
            $rStmt = $pdo->prepare('SELECT * FROM routines WHERE id = ? AND user_id = ? AND archived = 0');
            $rStmt->execute([$rid, $userId]);
            $routine = $rStmt->fetch();
            if (!$routine) {
                app_json_out(404, ['ok' => false, 'error' => 'Select a valid routine first.']);
            }
            $routineId = (int) $routine['id'];
            $routineVersion = (int) $routine['version'];

            if ($participantId !== null && $participantId > 0) {
                $pStmt = $pdo->prepare('SELECT id, display_name FROM participants WHERE id = ? AND user_id = ? AND archived = 0');
                $pStmt->execute([$participantId, $userId]);
                $participant = $pStmt->fetch();
                if (!$participant) {
                    $participantId = null;
                }
            } else {
                $participant = null;
            }

            $calData = [
                'id' => null,
                'version' => 0,
                'fsr_rest_raw' => 10,
                'fsr_comfort_raw' => 1800,
                'tof_relaxed_mm' => 280,
                'tof_compressed_mm' => 205,
                'ref_pitch_deg' => 0.0,
                'ref_roll_deg' => 0.0,
            ];
            if ($participantId !== null) {
                $cStmt = $pdo->prepare(
                    'SELECT * FROM calibrations
                     WHERE participant_id = ? AND routine_id = ? AND user_id = ? AND is_active = 1
                     ORDER BY id DESC LIMIT 1'
                );
                $cStmt->execute([$participantId, $routineId, $userId]);
                $cal = $cStmt->fetch();
                if ($cal) {
                    $calibrationId = (int) $cal['id'];
                    $calData = [
                        'id' => $calibrationId,
                        'version' => (int) $cal['version'],
                        'fsr_rest_raw' => (int) $cal['fsr_rest_raw'],
                        'fsr_comfort_raw' => (int) $cal['fsr_comfort_raw'],
                        'tof_relaxed_mm' => (int) $cal['tof_relaxed_mm'],
                        'tof_compressed_mm' => (int) $cal['tof_compressed_mm'],
                        'ref_pitch_deg' => (float) $cal['ref_pitch_deg'],
                        'ref_roll_deg' => (float) $cal['ref_roll_deg'],
                    ];
                }
            }

            if ($cmdType === 'start_workout' && $calibrationId === null) {
                app_json_out(422, [
                    'ok' => false,
                    'error' => "Calibrate '{$routine['name']}' before starting a workout.",
                ]);
            }

            $payload = [
                'participant_id' => $participantId,
                'participant_name' => $participant['display_name'] ?? 'My Practice',
                'routine' => [
                    'id' => $routineId,
                    'name' => $routine['name'],
                    'version' => $routineVersion,
                    'reps' => (int) $routine['reps'],
                    'hold_seconds' => (int) $routine['hold_seconds'],
                    'recovery_seconds' => (int) $routine['recovery_seconds'],
                    'fsr_min_pct' => (int) $routine['fsr_min_pct'],
                    'fsr_max_pct' => (int) $routine['fsr_max_pct'],
                    'tof_min_mm' => (int) $routine['tof_min_mm'],
                    'tof_max_mm' => (int) $routine['tof_max_mm'],
                    'tilt_max_deg' => (float) $routine['tilt_max_deg'],
                ],
                'calibration' => $calData,
            ];
        } elseif ($cmdType === 'test_motor') {
            $payload = ['pattern' => (string) ($body['pattern'] ?? 'test_all')];
        } elseif ($cmdType === 'motor_probe') {
            $payload = ['pattern' => 'probe'];
        }

        // Supersede older pending commands of the same kind so queue stays clean
        $pdo->prepare("UPDATE device_commands SET status = 'cancelled' WHERE device_id = ? AND status = 'pending' AND command_type = ?")
            ->execute([$did, $cmdType]);

        $ins = $pdo->prepare(
            'INSERT INTO device_commands (user_id, device_id, command_type, payload_json, routine_id, routine_version, calibration_id, participant_id, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $userId,
            $did,
            $cmdType,
            json_encode($payload, JSON_UNESCAPED_SLASHES),
            $routineId,
            $routineVersion,
            $calibrationId,
            $participantId,
            'pending',
        ]);
        $cmdId = (int) $pdo->lastInsertId();

        app_json_out(200, [
            'ok' => true,
            'command_id' => $cmdId,
            'command_type' => $cmdType,
            'message' => match ($cmdType) {
                'start_workout' => 'Workout command queued for your ring.',
                'stop_workout' => 'Stop command sent to your ring.',
                'apply_routine' => 'Routine queued for ring sync.',
                'test_motor' => 'Motor test pulse queued.',
                'motor_probe' => 'Steady 1 s motor probe queued.',
            },
        ]);
    }

    // Profile & settings ------------------------------------------------
    if ($action === 'update_profile') {
        $name = trim((string) ($body['display_name'] ?? ''));
        if ($name !== '' && !preg_match("/^[\p{L}\p{N} .'\-_]{1,40}$/u", $name)) {
            app_json_out(422, ['ok' => false, 'error' => 'Use 1–40 letters, numbers, spaces, or . \' - _ in your display name.']);
        }
        fl_ensure_profile_row($pdo, $userId);
        $pdo->prepare('UPDATE user_profiles SET display_name = ? WHERE user_id = ?')
            ->execute([$name === '' ? null : $name, $userId]);
        app_json_out(200, ['ok' => true, 'message' => 'Profile saved.', 'name' => fl_get_profile($pdo, $userId)['name']]);
    }

    if ($action === 'save_body_metrics') {
        $h = trim((string) ($body['height_cm'] ?? ''));
        $w = trim((string) ($body['weight_kg'] ?? ''));
        if ($h === '' && $w === '') {
            $height = null;
            $weight = null;
        } else {
            $height = is_numeric($h) ? round((float) $h, 1) : -1;
            $weight = is_numeric($w) ? round((float) $w, 1) : -1;
            if ($height < 100 || $height > 250) {
                app_json_out(422, ['ok' => false, 'error' => 'Enter a height between 100 and 250 cm.']);
            }
            if ($weight < 25 || $weight > 300) {
                app_json_out(422, ['ok' => false, 'error' => 'Enter a weight between 25 and 300 kg.']);
            }
        }
        fl_ensure_profile_row($pdo, $userId);
        $pdo->prepare('UPDATE user_profiles SET height_cm = ?, weight_kg = ? WHERE user_id = ?')
            ->execute([$height, $weight, $userId]);
        app_json_out(200, [
            'ok' => true,
            'message' => $height === null ? 'Body details cleared.' : 'Body details saved.',
            'bmi' => fl_bmi($height, $weight),
        ]);
    }

    if ($action === 'set_theme') {
        $theme = (string) ($body['theme'] ?? '');
        if (!in_array($theme, FL_THEMES, true)) {
            app_json_out(422, ['ok' => false, 'error' => 'Choose system, light or dark.']);
        }
        fl_ensure_profile_row($pdo, $userId);
        $pdo->prepare('UPDATE user_profiles SET theme = ? WHERE user_id = ?')->execute([$theme, $userId]);
        app_json_out(200, ['ok' => true, 'message' => 'Theme saved.']);
    }

    if ($action === 'set_community_visibility') {
        $show = !empty($body['show']) && $body['show'] !== '0' && $body['show'] !== 'false';
        fl_ensure_profile_row($pdo, $userId);
        $pdo->prepare(
            'UPDATE user_profiles SET show_in_community = ?,
                community_joined_at = IF(? = 1, COALESCE(community_joined_at, NOW()), NULL)
             WHERE user_id = ?'
        )->execute([$show ? 1 : 0, $show ? 1 : 0, $userId]);
        app_json_out(200, ['ok' => true, 'message' => $show ? 'You now appear in Community.' : 'You no longer appear in Community.']);
    }

    if ($action === 'upload_avatar') {
        $file = $_FILES['avatar'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            app_json_out(422, ['ok' => false, 'error' => 'Choose an image to upload.']);
        }
        $maxBytes = extension_loaded('gd') ? 2 * 1024 * 1024 : 300 * 1024;
        if ((int) $file['size'] <= 0 || (int) $file['size'] > $maxBytes) {
            app_json_out(422, ['ok' => false, 'error' => 'That image is too large. Try a smaller photo.']);
        }
        $tmp = (string) $file['tmp_name'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        $extByMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extByMime[$mime])) {
            app_json_out(422, ['ok' => false, 'error' => 'Use a JPG, PNG or WebP image.']);
        }
        $info = @getimagesize($tmp);
        if ($info === false || $info[0] < 32 || $info[1] < 32 || $info[0] > 4096 || $info[1] > 4096 || $info[0] * $info[1] > 16000000) {
            app_json_out(422, ['ok' => false, 'error' => 'That image could not be read, or its size is out of range.']);
        }
        if (!is_dir(FL_AVATAR_DIR) && !mkdir(FL_AVATAR_DIR, 0750, true) && !is_dir(FL_AVATAR_DIR)) {
            throw new RuntimeException('Avatar directory unavailable');
        }
        $base = bin2hex(random_bytes(16));
        if (extension_loaded('gd')) {
            // Re-encode on the server: decode, centre-crop, resample to 256x256.
            $src = match ($mime) {
                'image/jpeg' => @imagecreatefromjpeg($tmp),
                'image/png' => @imagecreatefrompng($tmp),
                'image/webp' => @imagecreatefromwebp($tmp),
            };
            if (!$src) {
                app_json_out(422, ['ok' => false, 'error' => 'That image could not be read.']);
            }
            $side = min(imagesx($src), imagesy($src));
            $dst = imagecreatetruecolor(256, 256);
            imagecopyresampled($dst, $src, (int) ((imagesx($src) - $side) / 2), (int) ((imagesy($src) - $side) / 2), 0, 0, 256, 256, $side, $side);
            $ext = function_exists('imagewebp') ? 'webp' : 'png';
            $target = FL_AVATAR_DIR . "/{$base}.{$ext}";
            $ok = $ext === 'webp' ? imagewebp($dst, $target, 85) : imagepng($dst, $target, 6);
            if (!$ok) {
                throw new RuntimeException('Avatar encode failed');
            }
        } else {
            // No GD: the browser already resized to 256x256; accept only that exact shape.
            if ($info[0] !== 256 || $info[1] !== 256) {
                app_json_out(422, ['ok' => false, 'error' => 'Image must be resized to 256×256 before upload. Reload the page and try again.']);
            }
            $ext = $extByMime[$mime];
            $target = FL_AVATAR_DIR . "/{$base}.{$ext}";
            if (!move_uploaded_file($tmp, $target)) {
                throw new RuntimeException('Avatar move failed');
            }
        }
        @chmod($target, 0640);

        fl_ensure_profile_row($pdo, $userId);
        $old = $pdo->prepare('SELECT avatar_file FROM user_profiles WHERE user_id = ?');
        $old->execute([$userId]);
        $oldFile = (string) ($old->fetchColumn() ?: '');
        $pdo->prepare('UPDATE user_profiles SET avatar_file = ?, avatar_updated_at = NOW() WHERE user_id = ?')
            ->execute(["{$base}.{$ext}", $userId]);
        if ($oldFile !== '' && preg_match(FL_AVATAR_NAME_RE, $oldFile)) {
            @unlink(FL_AVATAR_DIR . '/' . $oldFile);
        }
        app_json_out(200, ['ok' => true, 'message' => 'Profile picture updated.', 'avatar_url' => fl_get_profile($pdo, $userId)['avatar_url']]);
    }

    if ($action === 'delete_avatar') {
        $old = $pdo->prepare('SELECT avatar_file FROM user_profiles WHERE user_id = ?');
        $old->execute([$userId]);
        $oldFile = (string) ($old->fetchColumn() ?: '');
        $pdo->prepare('UPDATE user_profiles SET avatar_file = NULL, avatar_updated_at = NULL WHERE user_id = ?')->execute([$userId]);
        if ($oldFile !== '' && preg_match(FL_AVATAR_NAME_RE, $oldFile)) {
            @unlink(FL_AVATAR_DIR . '/' . $oldFile);
        }
        app_json_out(200, ['ok' => true, 'message' => 'Profile picture removed.']);
    }

    app_json_out(400, ['ok' => false, 'error' => 'Unknown POST action']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('App API error: ' . $e->getMessage());
    app_json_out(500, ['ok' => false, 'error' => 'Server error occurred.']);
}
