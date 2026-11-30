<?php
declare(strict_types=1);

/*
 * Data layer for the FormLoop ring: pairing, storing what the ring sends, and reading it back for the dashboard.
 * Uses the login system's database connection (auth-system/config/db.php).
 */
require_once __DIR__ . '/../../auth-system/config/db.php';

const RING_SESSION_GAP_SECONDS = 120;  // reps further apart than this start a new session
const RING_CONNECTED_SECONDS = 5;      // the ring counts as connected if it reported within this time
const RING_MAX_SAMPLES_PER_BATCH = 200;
const RING_MAX_REPS_PER_BATCH = 50;
const RING_MAX_AGE_MS = 600000;        // ignore readings the ring says are older than 10 minutes
const RING_CHART_SECONDS = 30;         // how much history the live chart shows

function ring_device_for_user(PDO $pdo, int $userId): ?array
{
    $statement = $pdo->prepare('SELECT * FROM ring_devices WHERE user_id = ?');
    $statement->execute([$userId]);

    return $statement->fetch() ?: null;
}

function ring_device_by_key(PDO $pdo, string $key): ?array
{
    if (!preg_match('/^[a-f0-9]{40}$/', $key)) {
        return null;
    }
    $statement = $pdo->prepare('SELECT * FROM ring_devices WHERE key_hash = ?');
    $statement->execute([hash('sha256', $key)]);

    return $statement->fetch() ?: null;
}

/*
 * Creates the user's ring, or replaces its key if it already exists (the old key stops working).
 * Returns the new key; it is shown once and only its hash is stored.
 */
function ring_pair(PDO $pdo, int $userId): string
{
    $key = bin2hex(random_bytes(20));
    $statement = $pdo->prepare(
        'INSERT INTO ring_devices (user_id, key_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE key_hash = VALUES(key_hash)'
    );
    $statement->execute([$userId, hash('sha256', $key)]);

    return $key;
}

function ring_update_settings(PDO $pdo, int $deviceId, int $targetForce, int $tiltLimit): void
{
    $statement = $pdo->prepare('UPDATE ring_devices SET target_force = ?, tilt_limit = ? WHERE id = ?');
    $statement->execute([$targetForce, $tiltLimit, $deviceId]);
}

function ring_request_buzz(PDO $pdo, int $deviceId): void
{
    $pdo->prepare('UPDATE ring_devices SET buzz_requested_at = NOW() WHERE id = ?')->execute([$deviceId]);
}

function clamp_int(mixed $value, int $min, int $max): int
{
    return max($min, min($max, (int) round((float) $value)));
}

function clamp_float(mixed $value, float $min, float $max): float
{
    return max($min, min($max, round((float) $value, 1)));
}

/*
 * Stores one batch from the ring and returns the settings the ring should use next.
 *
 * Expected JSON (times are the ring's millis() clock; the server turns them into real times):
 * {
 *   "now": 123456,
 *   "samples": [{"t": 123300, "raw": 2210, "f": 54, "p": -2.5, "r": 4.0}, ...],
 *   "reps":    [{"id": "a1b2c3d4-17", "t": 121000, "dur": 1800, "peak": 72, "tilt": 6}, ...]
 * }
 */
function ring_record_batch(PDO $pdo, array $device, array $payload): array
{
    $now = (int) ($payload['now'] ?? 0);
    $samples = array_slice(is_array($payload['samples'] ?? null) ? $payload['samples'] : [], 0, RING_MAX_SAMPLES_PER_BATCH);
    $reps = array_slice(is_array($payload['reps'] ?? null) ? $payload['reps'] : [], 0, RING_MAX_REPS_PER_BATCH);
    $deviceId = (int) $device['id'];

    $pdo->beginTransaction();
    try {
        // Lock the device row so two batches never create overlapping sessions.
        // A "Buzz ring" press older than 10 seconds is dropped so the ring never buzzes long after the click.
        $lock = $pdo->prepare(
            'SELECT target_force, tilt_limit, COALESCE(buzz_requested_at >= DATE_SUB(NOW(), INTERVAL 10 SECOND), 0) AS buzz_fresh
             FROM ring_devices WHERE id = ? FOR UPDATE'
        );
        $lock->execute([$deviceId]);
        $settings = $lock->fetch();

        $rows = [];
        $params = [];
        foreach ($samples as $sample) {
            if (!is_array($sample)) {
                continue;
            }
            $ageMs = clamp_int($now - (int) ($sample['t'] ?? $now), 0, RING_MAX_AGE_MS);
            $rows[] = '(?, DATE_SUB(NOW(3), INTERVAL ? MICROSECOND), ?, ?, ?, ?)';
            array_push(
                $params,
                $deviceId,
                $ageMs * 1000,
                clamp_int($sample['f'] ?? 0, 0, 100),
                clamp_int($sample['raw'] ?? 0, 0, 65535),
                clamp_float($sample['p'] ?? 0, -180, 180),
                clamp_float($sample['r'] ?? 0, -180, 180)
            );
        }
        if ($rows !== []) {
            $pdo->prepare('INSERT INTO ring_readings (device_id, recorded_at, force_pct, force_raw, pitch, roll) VALUES ' . implode(', ', $rows))
                ->execute($params);
        }

        foreach ($reps as $rep) {
            if (is_array($rep)) {
                ring_record_rep($pdo, $deviceId, $settings, $now, $rep);
            }
        }

        // Hand over a pending "Buzz ring" request exactly once.
        $shouldBuzz = (int) $settings['buzz_fresh'] === 1;
        $pdo->prepare('UPDATE ring_devices SET buzz_requested_at = NULL, last_seen_at = NOW(3) WHERE id = ?')->execute([$deviceId]);

        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    return [
        'ok' => true,
        'target' => (int) $settings['target_force'],
        'tilt_limit' => (int) $settings['tilt_limit'],
        'buzz' => $shouldBuzz,
    ];
}

function ring_record_rep(PDO $pdo, int $deviceId, array $settings, int $now, array $rep): void
{
    $uid = (string) ($rep['id'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/', $uid)) {
        return;
    }

    $exists = $pdo->prepare('SELECT 1 FROM ring_reps WHERE device_id = ? AND uid = ?');
    $exists->execute([$deviceId, $uid]);
    if ($exists->fetchColumn()) {
        return; // already stored from an earlier attempt
    }

    $ageMs = clamp_int($now - (int) ($rep['t'] ?? $now), 0, RING_MAX_AGE_MS);
    $time = $pdo->prepare('SELECT DATE_SUB(NOW(3), INTERVAL ? MICROSECOND)');
    $time->execute([$ageMs * 1000]);
    $startedAt = (string) $time->fetchColumn();

    $peak = clamp_int($rep['peak'] ?? 0, 0, 100);
    $tilt = clamp_int($rep['tilt'] ?? 0, 0, 180);
    $hitTarget = $peak >= (int) $settings['target_force'] ? 1 : 0;
    $goodForm = $tilt <= (int) $settings['tilt_limit'] ? 1 : 0;

    $find = $pdo->prepare(
        'SELECT id FROM ring_sessions WHERE device_id = ? AND last_rep_at >= DATE_SUB(?, INTERVAL ' . RING_SESSION_GAP_SECONDS . ' SECOND) ORDER BY last_rep_at DESC LIMIT 1'
    );
    $find->execute([$deviceId, $startedAt]);
    $sessionId = $find->fetchColumn();

    if ($sessionId === false) {
        $pdo->prepare('INSERT INTO ring_sessions (device_id, started_at, last_rep_at) VALUES (?, ?, ?)')
            ->execute([$deviceId, $startedAt, $startedAt]);
        $sessionId = (int) $pdo->lastInsertId();
    }

    $pdo->prepare('INSERT INTO ring_reps (device_id, uid, session_id, started_at, duration_ms, peak_force, max_tilt, hit_target, good_form) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$deviceId, $uid, (int) $sessionId, $startedAt, clamp_int($rep['dur'] ?? 0, 0, 600000), $peak, $tilt, $hitTarget, $goodForm]);

    $pdo->prepare(
        'UPDATE ring_sessions SET rep_count = rep_count + 1, good_form_reps = good_form_reps + ?, target_reps = target_reps + ?,
         peak_force = GREATEST(peak_force, ?), last_rep_at = GREATEST(last_rep_at, ?) WHERE id = ?'
    )->execute([$goodForm, $hitTarget, $peak, $startedAt, (int) $sessionId]);
}

/* Everything the dashboard needs in one call. $afterId lets the page fetch only readings it hasn't seen. */
function ring_live_data(PDO $pdo, array $device, int $afterId): array
{
    $deviceId = (int) $device['id'];

    $status = $pdo->prepare('SELECT TIMESTAMPDIFF(MICROSECOND, last_seen_at, NOW(3)) / 1000000 AS seconds_ago, NOW(3) AS server_now FROM ring_devices WHERE id = ?');
    $status->execute([$deviceId]);
    $statusRow = $status->fetch();
    $secondsAgo = $statusRow['seconds_ago'] === null ? null : (float) $statusRow['seconds_ago'];

    // Readings from the chart window only, so a page left open for hours never downloads the whole table.
    $readings = $pdo->prepare(
        'SELECT id, UNIX_TIMESTAMP(recorded_at) * 1000 AS ms, force_pct AS f, pitch AS p, roll AS r
         FROM ring_readings
         WHERE device_id = ? AND id > ? AND recorded_at >= DATE_SUB(NOW(3), INTERVAL ' . RING_CHART_SECONDS . ' SECOND)
         ORDER BY id LIMIT 600'
    );
    $readings->execute([$deviceId, $afterId]);
    $readingRows = array_map(static fn (array $row): array => [
        'id' => (int) $row['id'],
        'ms' => (int) round((float) $row['ms']),
        'f' => (int) $row['f'],
        'p' => (float) $row['p'],
        'r' => (float) $row['r'],
    ], $readings->fetchAll());

    $sessions = $pdo->prepare(
        'SELECT id, started_at, last_rep_at, rep_count, good_form_reps, target_reps, peak_force,
                TIMESTAMPDIFF(SECOND, last_rep_at, NOW(3)) < ' . RING_SESSION_GAP_SECONDS . ' AS active
         FROM ring_sessions WHERE device_id = ? ORDER BY started_at DESC LIMIT 8'
    );
    $sessions->execute([$deviceId]);
    $sessionRows = array_map(static fn (array $row): array => [
        'id' => (int) $row['id'],
        'started_at' => $row['started_at'],
        'last_rep_at' => $row['last_rep_at'],
        'reps' => (int) $row['rep_count'],
        'good_form' => (int) $row['good_form_reps'],
        'on_target' => (int) $row['target_reps'],
        'peak' => (int) $row['peak_force'],
        'active' => (bool) $row['active'],
    ], $sessions->fetchAll());

    $repRows = [];
    if ($sessionRows !== []) {
        $reps = $pdo->prepare(
            'SELECT started_at, duration_ms, peak_force, max_tilt, hit_target, good_form FROM ring_reps WHERE session_id = ? ORDER BY started_at DESC LIMIT 10'
        );
        $reps->execute([$sessionRows[0]['id']]);
        $repRows = array_map(static fn (array $row): array => [
            'at' => $row['started_at'],
            'duration_ms' => (int) $row['duration_ms'],
            'peak' => (int) $row['peak_force'],
            'tilt' => (int) $row['max_tilt'],
            'on_target' => (bool) $row['hit_target'],
            'good_form' => (bool) $row['good_form'],
        ], $reps->fetchAll());
    }

    return [
        'server_ms' => (int) round(microtime(true) * 1000),
        'connected' => $secondsAgo !== null && $secondsAgo <= RING_CONNECTED_SECONDS,
        'seconds_since_seen' => $secondsAgo,
        'target' => (int) $device['target_force'],
        'tilt_limit' => (int) $device['tilt_limit'],
        'readings' => $readingRows,
        'sessions' => $sessionRows,
        'latest_reps' => $repRows,
        'chart_seconds' => RING_CHART_SECONDS,
    ];
}
