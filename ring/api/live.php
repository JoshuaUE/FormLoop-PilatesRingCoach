<?php
declare(strict_types=1);

/* The dashboard polls this about twice a second. GET ?after=<last reading id the page has>. */
require_once __DIR__ . '/../../auth-system/includes/session.php';
require_once __DIR__ . '/../../auth-system/includes/helpers.php';
require_once __DIR__ . '/../includes/ring.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Log in again to keep watching the ring.']);
    exit;
}

// The page only reads here, so release the session lock right away and let other requests through.
$userId = (int) $_SESSION['user_id'];
session_write_close();

try {
    $pdo = db();
    $device = ring_device_for_user($pdo, $userId);
    if ($device === null) {
        http_response_code(404);
        echo json_encode(['error' => 'No ring is paired with this account.']);
        exit;
    }

    $afterId = max(0, (int) ($_GET['after'] ?? 0));
    echo json_encode(ring_live_data($pdo, $device, $afterId));
} catch (Throwable $exception) {
    error_log('Ring live error: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Live data is unavailable right now.']);
}
