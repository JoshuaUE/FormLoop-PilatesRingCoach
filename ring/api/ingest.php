<?php
declare(strict_types=1);

/*
 * The ring posts its sensor readings and detected reps here over Wi-Fi.
 * POST, JSON body, header "X-Device-Key: <key from the Pair ring page>".
 * Responds with the target force, tilt limit and whether to buzz now.
 */
require_once __DIR__ . '/../includes/ring.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'Use POST.']);
}

$body = file_get_contents('php://input', false, null, 0, 65537);
if ($body === false || strlen($body) > 65536) {
    respond(413, ['ok' => false, 'error' => 'Batch too large; send at most 64 KB.']);
}

$payload = json_decode($body, true);
if (!is_array($payload)) {
    respond(400, ['ok' => false, 'error' => 'Body must be a JSON object.']);
}

try {
    $pdo = db();
    $device = ring_device_by_key($pdo, (string) ($_SERVER['HTTP_X_DEVICE_KEY'] ?? ''));
    if ($device === null) {
        respond(401, ['ok' => false, 'error' => 'Unknown device key. Pair the ring again from the dashboard.']);
    }

    respond(200, ring_record_batch($pdo, $device, $payload));
} catch (Throwable $exception) {
    error_log('Ring ingest error: ' . $exception->getMessage());
    respond(500, ['ok' => false, 'error' => 'Server error while saving readings.']);
}
