<?php
declare(strict_types=1);
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/formloop_service.php';

require_login();
header('Cache-Control: no-store');

$pages = [
    'overview' => ['Overview', 'A little practice. A stronger connection.'],
    'workout' => ['Workout', 'Live hold guidance and real-time sensor checks.'],
    'routines' => ['Routines', 'Build a practice that feels right.'],
    'sessions' => ['Session history', 'Look back. Move forward.'],
    'calibration' => ['Calibration', 'Find your comfortable starting point.'],
    'participants' => ['Participants', 'Every practice starts with a person.'],
    'device' => ['Your ring', 'One ring. Three sensors over Wi-Fi.'],
];

$nav = [
    'overview' => ['icon' => 'overview', 'label' => 'Overview'],
    'workout' => ['icon' => 'workout', 'label' => 'Workout'],
    'routines' => ['icon' => 'routines', 'label' => 'Routines'],
    'sessions' => ['icon' => 'sessions', 'label' => 'Session history'],
    'calibration' => ['icon' => 'calibration', 'label' => 'Calibration'],
    'participants' => ['icon' => 'participants', 'label' => 'Participants'],
    'device' => ['icon' => 'device', 'label' => 'Your ring'],
];

$bottomNav = ['overview', 'workout', 'routines', 'sessions'];
$moreNav = ['calibration', 'participants', 'device'];

$page = $_GET['page'] ?? 'overview';
if (!is_string($page) || !isset($pages[$page])) {
    http_response_code(404);
    $page = 'overview';
}

$userId = (int) $_SESSION['user_id'];
$flDbError = null;
$flState = [
    'participants' => [],
    'active_participant' => null,
    'devices' => [],
    'primary_device' => null,
    'routines' => [],
    'calibrations' => [],
    'active_calibration' => null,
    'latest_command' => null,
    'kpis' => [
        'completed_sessions' => 0,
        'active_days' => 0,
        'valid_hold_minutes' => 0,
        'completed_reps' => 0,
    ],
    'heatmap' => [],
    'sessions' => [],
];

try {
    $pdo = db();
    ensure_formloop_schema($pdo);
    $flState = fl_fetch_dashboard_state($pdo, $userId, [
        'participant_id' => isset($_GET['participant_id']) ? (int) $_GET['participant_id'] : 0,
    ]);
} catch (Throwable $e) {
    error_log('Dashboard load error: ' . $e->getMessage());
    $flDbError = 'Database is currently offline. Start MariaDB to sync live routines, ring telemetry, and sessions.';
}
