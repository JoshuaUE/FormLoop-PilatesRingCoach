<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/schema.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function device_json_out(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function device_read_token(): string
{
    $token = $_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '';
    if ($token === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp((string) $k, 'X-Device-Token') === 0) {
                $token = (string) $v;
                break;
            }
        }
    }
    if ($token === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
        if (preg_match('/^Bearer\s+(.+)$/i', (string) $_SERVER['HTTP_AUTHORIZATION'], $m)) {
            $token = trim($m[1]);
        }
    }
    return trim($token);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    device_json_out(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$rawBody = file_get_contents('php://input');
$input = json_decode($rawBody ?: '{}', true);
if (!is_array($input)) {
    device_json_out(400, ['ok' => false, 'error' => 'Invalid JSON body']);
}

$token = device_read_token();
if ($token === '') {
    device_json_out(401, ['ok' => false, 'error' => 'Missing X-Device-Token']);
}

$action = (string) ($_GET['action'] ?? ($input['action'] ?? 'heartbeat'));

try {
    $pdo = db();
    ensure_formloop_schema($pdo);

    $tokenHash = hash('sha256', $token);
    $devStmt = $pdo->prepare('SELECT * FROM devices WHERE api_token_hash = ? LIMIT 1');
    $devStmt->execute([$tokenHash]);
    $device = $devStmt->fetch();

    if (!$device) {
        device_json_out(401, ['ok' => false, 'error' => 'Invalid device token']);
    }

    $deviceId = (int) $device['id'];
    $targetUserId = (int) ($device['active_user_id'] ?: $device['user_id']);
    $userId = $targetUserId;

    if ($action === 'heartbeat') {
        $allowedStates = ['IDLE', 'READY', 'HOLDING', 'CORRECTING', 'RECOVERY', 'COMPLETE', 'STOPPED', 'FAULT'];
        $state = strtoupper(trim((string) ($input['state'] ?? 'IDLE')));
        if (!in_array($state, $allowedStates, true)) {
            $state = 'IDLE';
        }

        $causes = is_array($input['causes'] ?? null) ? array_values($input['causes']) : [];
        $causesJson = json_encode(array_slice($causes, 0, 6), JSON_UNESCAPED_SLASHES);
        $tofOk = array_key_exists('tof_ok', $input)
            ? (!empty($input['tof_ok']) ? 1 : 0)
            : (in_array('tof_missing', $causes, true) ? 0 : 1);
        $imuOk = array_key_exists('imu_ok', $input)
            ? (!empty($input['imu_ok']) ? 1 : 0)
            : (in_array('imu_missing', $causes, true) ? 0 : 1);

        $upd = $pdo->prepare(
            'UPDATE devices SET
                firmware_version = ?,
                last_seen_at = NOW(),
                ack_routine_id = COALESCE(?, ack_routine_id),
                ack_routine_version = COALESCE(?, ack_routine_version),
                ack_calibration_id = COALESCE(?, ack_calibration_id),
                live_state = ?,
                live_rep = ?,
                live_target_reps = ?,
                live_hold_ms = ?,
                live_target_hold_ms = ?,
                live_fsr_raw = ?,
                live_fsr_pct = ?,
                live_tof_mm = ?,
                live_tof_ok = ?,
                live_roll_deg = ?,
                live_pitch_deg = ?,
                live_tilt_deg = ?,
                live_imu_ok = ?,
                live_causes_json = ?,
                live_cue = ?,
                live_updated_at = NOW()
             WHERE id = ?'
        );

        $ackRid = isset($input['ack_routine_id']) && $input['ack_routine_id'] !== null ? (int) $input['ack_routine_id'] : null;
        $ackRver = isset($input['ack_routine_version']) && $input['ack_routine_version'] !== null ? (int) $input['ack_routine_version'] : null;
        $ackCid = isset($input['ack_calibration_id']) && $input['ack_calibration_id'] !== null ? (int) $input['ack_calibration_id'] : null;

        $upd->execute([
            substr((string) ($input['firmware_version'] ?? $device['firmware_version']), 0, 32),
            $ackRid,
            $ackRver,
            $ackCid,
            $state,
            max(0, (int) ($input['rep'] ?? 0)),
            max(0, (int) ($input['target_reps'] ?? 0)),
            max(0, (int) ($input['hold_ms'] ?? 0)),
            max(0, (int) ($input['target_hold_ms'] ?? 0)),
            max(0, min(4095, (int) ($input['fsr_raw'] ?? 0))),
            max(0.0, min(100.0, (float) ($input['fsr_pct'] ?? 0.0))),
            max(0, min(8191, (int) ($input['tof_mm'] ?? 0))),
            $tofOk,
            round((float) ($input['roll_deg'] ?? 0.0), 2),
            round((float) ($input['pitch_deg'] ?? 0.0), 2),
            round(abs((float) ($input['tilt_deg'] ?? 0.0)), 2),
            $imuOk,
            $causesJson ?: '[]',
            substr((string) ($input['cue'] ?? 'none'), 0, 32),
            $deviceId,
        ]);

        // Ring health telemetry (boots / reset causes, Wi-Fi drops, server failovers).
        // Best effort: a problem here must never fail the heartbeat itself.
        $health = is_array($input['health'] ?? null) ? array_slice(array_values($input['health']), 0, 8) : [];
        if ($health) {
            try {
                $hIns = $pdo->prepare(
                    'INSERT INTO device_health_events
                        (device_id, kind, likely, uptime_s, rssi, mem_free, firmware_version, detail_json)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                foreach ($health as $ev) {
                    if (!is_array($ev)) {
                        continue;
                    }
                    $kind = preg_replace('/[^a-z_]/', '', strtolower((string) ($ev['k'] ?? 'unknown'))) ?: 'unknown';
                    $detail = json_encode($ev, JSON_UNESCAPED_SLASHES) ?: '{}';
                    $hIns->execute([
                        $deviceId,
                        substr($kind, 0, 16),
                        isset($ev['likely']) ? substr((string) $ev['likely'], 0, 32) : null,
                        isset($ev['up_s']) ? max(0, (int) $ev['up_s']) : (isset($input['up_s']) ? max(0, (int) $input['up_s']) : null),
                        isset($ev['rssi']) ? (int) $ev['rssi'] : (isset($input['rssi']) ? (int) $input['rssi'] : null),
                        isset($input['mem']) ? max(0, (int) $input['mem']) : null,
                        substr((string) ($input['firmware_version'] ?? ''), 0, 32),
                        substr($detail, 0, 500),
                    ]);
                }
            } catch (Throwable $e) {
                error_log('FormLoop device_health_events: ' . $e->getMessage());
            }
        }

        // Fetch pending commands
        $cmdStmt = $pdo->prepare(
            "SELECT id, command_type, payload_json, routine_id, routine_version, calibration_id, participant_id
             FROM device_commands
             WHERE device_id = ? AND user_id = ? AND status = 'pending'
             ORDER BY id ASC
             LIMIT 5"
        );
        $cmdStmt->execute([$deviceId, $targetUserId]);
        $commands = [];
        foreach ($cmdStmt->fetchAll() as $row) {
            $commands[] = [
                'id' => (int) $row['id'],
                'command_type' => $row['command_type'],
                'payload' => json_decode((string) $row['payload_json'], true) ?: new stdClass(),
                'routine_id' => $row['routine_id'] !== null ? (int) $row['routine_id'] : null,
                'routine_version' => $row['routine_version'] !== null ? (int) $row['routine_version'] : null,
                'calibration_id' => $row['calibration_id'] !== null ? (int) $row['calibration_id'] : null,
                'participant_id' => $row['participant_id'] !== null ? (int) $row['participant_id'] : null,
            ];
        }

        device_json_out(200, [
            'ok' => true,
            'server_time' => gmdate('Y-m-d\TH:i:s\Z'),
            'commands' => $commands,
        ]);
    }

    if ($action === 'ack') {
        $cmdId = (int) ($input['command_id'] ?? 0);
        $status = ($input['status'] ?? 'acked') === 'failed' ? 'failed' : 'acked';
        $errMsg = substr((string) ($input['error_message'] ?? ''), 0, 255);

        if ($cmdId <= 0) {
            device_json_out(400, ['ok' => false, 'error' => 'Missing command_id']);
        }

        $cmdCheck = $pdo->prepare('SELECT * FROM device_commands WHERE id = ? AND device_id = ? AND user_id = ?');
        $cmdCheck->execute([$cmdId, $deviceId, $targetUserId]);
        $cmd = $cmdCheck->fetch();
        if (!$cmd) {
            device_json_out(404, ['ok' => false, 'error' => 'Command not found']);
        }

        $upd = $pdo->prepare('UPDATE device_commands SET status = ?, error_message = ?, acked_at = NOW() WHERE id = ?');
        $upd->execute([$status, $errMsg, $cmdId]);

        if ($status === 'acked' && $cmd['routine_id'] !== null) {
            $devAck = $pdo->prepare(
                'UPDATE devices SET ack_routine_id = ?, ack_routine_version = ?, ack_calibration_id = COALESCE(?, ack_calibration_id), last_seen_at = NOW() WHERE id = ?'
            );
            $devAck->execute([
                (int) $cmd['routine_id'],
                (int) ($cmd['routine_version'] ?? 1),
                $cmd['calibration_id'] !== null ? (int) $cmd['calibration_id'] : null,
                $deviceId,
            ]);
        }

        device_json_out(200, ['ok' => true, 'command_id' => $cmdId, 'status' => $status]);
    }

    if ($action === 'upload_session') {
        $clientUuid = trim((string) ($input['client_uuid'] ?? ''));
        if ($clientUuid === '' || mb_strlen($clientUuid) > 64) {
            device_json_out(400, ['ok' => false, 'error' => 'Missing or invalid client_uuid']);
        }

        $allowedSessionStatus = ['completed', 'stopped', 'incomplete_reboot', 'fault'];
        $sessStatus = (string) ($input['status'] ?? 'completed');
        if (!in_array($sessStatus, $allowedSessionStatus, true)) {
            $sessStatus = 'completed';
        }

        $routineId = isset($input['routine_id']) && $input['routine_id'] !== null ? (int) $input['routine_id'] : null;
        $participantId = isset($input['participant_id']) && $input['participant_id'] !== null ? (int) $input['participant_id'] : null;

        $participantName = trim((string) ($input['participant_name'] ?? 'Default Practice'));
        if ($participantId !== null) {
            $pLook = $pdo->prepare('SELECT display_name FROM participants WHERE id = ? AND user_id = ?');
            $pLook->execute([$participantId, $userId]);
            $pFound = $pLook->fetchColumn();
            if ($pFound !== false) {
                $participantName = (string) $pFound;
            } else {
                $participantId = null;
            }
        }

        if ($routineId !== null) {
            $rLook = $pdo->prepare('SELECT id FROM routines WHERE id = ? AND user_id = ?');
            $rLook->execute([$routineId, $userId]);
            if ($rLook->fetchColumn() === false) {
                $routineId = null;
            }
        }

        $pdo->beginTransaction();

        // Idempotent check by client_uuid
        $existStmt = $pdo->prepare('SELECT id FROM sessions WHERE client_uuid = ? LIMIT 1');
        $existStmt->execute([$clientUuid]);
        $existingId = $existStmt->fetchColumn();

        if ($existingId !== false) {
            $sessionId = (int) $existingId;
        } else {
            $elapsedWallMs = max(0, (int) ($input['elapsed_wall_ms'] ?? 0));
            $elapsedSec = max(0, (int) round($elapsedWallMs / 1000));
            $insSess = $pdo->prepare(
                'INSERT INTO sessions (
                    client_uuid, user_id, participant_id, device_id, routine_id,
                    participant_name_snapshot, routine_name_snapshot, routine_version_snapshot,
                    settings_snapshot_json, calibration_snapshot_json,
                    status, planned_reps, completed_reps, valid_hold_ms, elapsed_wall_ms,
                    started_at, ended_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? SECOND), NOW())'
            );
            $insSess->execute([
                $clientUuid,
                $userId,
                $participantId,
                $deviceId,
                $routineId,
                substr($participantName, 0, 80),
                substr((string) ($input['routine_name'] ?? 'Ring Routine'), 0, 80),
                max(1, (int) ($input['routine_version'] ?? 1)),
                json_encode($input['settings_snapshot'] ?? new stdClass(), JSON_UNESCAPED_SLASHES),
                json_encode($input['calibration_snapshot'] ?? new stdClass(), JSON_UNESCAPED_SLASHES),
                $sessStatus,
                max(0, (int) ($input['planned_reps'] ?? 0)),
                max(0, (int) ($input['completed_reps'] ?? 0)),
                max(0, (int) ($input['valid_hold_ms'] ?? 0)),
                $elapsedWallMs,
                $elapsedSec,
            ]);
            $sessionId = (int) $pdo->lastInsertId();
        }

        $events = is_array($input['events'] ?? null) ? $input['events'] : [];
        if ($events !== []) {
            $insEv = $pdo->prepare(
                'INSERT IGNORE INTO session_events (
                    session_id, client_event_id, seq, rep_index, episode_id,
                    elapsed_ms, valid_hold_ms, event_type, causes_json, cue,
                    fsr_pct, tof_mm, tilt_deg
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($events as $idx => $ev) {
                if (!is_array($ev)) {
                    continue;
                }
                $evId = trim((string) ($ev['client_event_id'] ?? ('ev_' . $idx)));
                $causes = is_array($ev['causes'] ?? null) ? array_values($ev['causes']) : [];
                $insEv->execute([
                    $sessionId,
                    substr($evId, 0, 64),
                    (int) ($ev['seq'] ?? $idx),
                    max(0, (int) ($ev['rep_index'] ?? 0)),
                    max(0, (int) ($ev['episode_id'] ?? 0)),
                    max(0, (int) ($ev['elapsed_ms'] ?? 0)),
                    max(0, (int) ($ev['valid_hold_ms'] ?? 0)),
                    substr((string) ($ev['event_type'] ?? 'state_change'), 0, 32),
                    json_encode($causes, JSON_UNESCAPED_SLASHES) ?: '[]',
                    substr((string) ($ev['cue'] ?? 'none'), 0, 32),
                    round((float) ($ev['fsr_pct'] ?? 0.0), 1),
                    max(0, (int) ($ev['tof_mm'] ?? 0)),
                    round((float) ($ev['tilt_deg'] ?? 0.0), 2),
                ]);
            }
        }

        $pdo->commit();
        device_json_out(200, ['ok' => true, 'session_id' => $sessionId, 'client_uuid' => $clientUuid]);
    }

    device_json_out(400, ['ok' => false, 'error' => 'Unknown action']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Device API error: ' . $e->getMessage());
    device_json_out(500, ['ok' => false, 'error' => 'Server error']);
}
