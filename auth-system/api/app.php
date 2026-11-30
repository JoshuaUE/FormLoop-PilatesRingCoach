<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/schema.php';
require_once __DIR__ . '/../includes/formloop_service.php';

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

    app_json_out(400, ['ok' => false, 'error' => 'Unknown POST action']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('App API error: ' . $e->getMessage());
    app_json_out(500, ['ok' => false, 'error' => 'Server error occurred.']);
}
