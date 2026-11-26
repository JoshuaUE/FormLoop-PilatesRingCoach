<?php
declare(strict_types=1);

/* "Buzz ring" button: queues one vibration that the ring picks up on its next report. */
require_once __DIR__ . '/../../auth-system/includes/session.php';
require_once __DIR__ . '/../../auth-system/includes/helpers.php';
require_once __DIR__ . '/../includes/ring.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_logged_in()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Log in again to control the ring.']);
    exit;
}

if (!verify_csrf_token($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Your session token is invalid. Reload the page and try again.']);
    exit;
}

try {
    $pdo = db();
    $device = ring_device_for_user($pdo, (int) $_SESSION['user_id']);
    if ($device === null) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'No ring is paired with this account.']);
        exit;
    }

    ring_request_buzz($pdo, (int) $device['id']);
    echo json_encode(['ok' => true]);
} catch (Throwable $exception) {
    error_log('Ring buzz error: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'The buzz could not be sent. Try again.']);
}
