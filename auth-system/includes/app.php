<?php
declare(strict_types=1);
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/formloop_service.php';
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/insights.php';
require_once __DIR__ . '/formguide.php';

require_login();
header('Cache-Control: no-store');

$pages = [
    'overview' => ['Overview', 'Start a set, check your ring, and see this week at a glance.'],
    'workout' => ['Workout', 'Live hold guidance and sensor checks.'],
    'routines' => ['Routines', 'What to do next, your library, and how to hold each pose.'],
    'progress' => ['Progress', 'Your stats, past sets, and the community.'],
    'calibration' => ['Calibration', 'Set your comfortable starting point for each routine.'],
    'device' => ['Your ring', 'Connection, sensor check, and pairing.'],
    'participants' => ['Participants', 'People who practise on this account.'],
    'settings' => ['Settings', 'Profile, appearance, body details, and privacy.'],
];

$nav = [
    'overview' => ['icon' => 'overview', 'label' => 'Overview'],
    'workout' => ['icon' => 'workout', 'label' => 'Workout'],
    'routines' => ['icon' => 'routines', 'label' => 'Routines'],
    'progress' => ['icon' => 'sessions', 'label' => 'Progress'],
    'calibration' => ['icon' => 'calibration', 'label' => 'Calibration'],
    'device' => ['icon' => 'device', 'label' => 'Your ring'],
    'participants' => ['icon' => 'participants', 'label' => 'Participants'],
    'settings' => ['icon' => 'sliders', 'label' => 'Settings'],
];

$navGroups = [
    'Practice' => ['overview', 'workout', 'routines', 'progress'],
    'Setup' => ['calibration', 'device', 'participants', 'settings'],
];
$bottomNav = $navGroups['Practice'];
$moreNav = $navGroups['Setup'];

$page = $_GET['page'] ?? 'overview';
if ($page === 'sessions') {
    // Session history now lives in Progress
    header('Location: dashboard.php?page=progress&tab=history', true, 301);
    exit;
}
if (!is_string($page) || !isset($pages[$page])) {
    http_response_code(404);
    $page = 'overview';
}
$tab = isset($_GET['tab']) && is_string($_GET['tab']) ? preg_replace('/[^a-z_]/', '', $_GET['tab']) : '';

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
        'sessions' => 0,
        'full_sets' => 0,
        'active_days' => 0,
        'valid_hold_minutes' => 0,
        'completed_reps' => 0,
    ],
    'heatmap' => [],
    'sessions' => [],
    'latest_counted_session' => null,
];
$profile = ['name' => (string) $_SESSION['username'], 'initial' => strtoupper(substr((string) $_SESSION['username'], 0, 1)),
    'avatar_url' => null, 'theme' => 'system', 'display_name' => null, 'height_cm' => null, 'weight_kg' => null,
    'show_in_community' => 0, 'username' => (string) $_SESSION['username']];
$insights = null;

try {
    $pdo = db();
    ensure_formloop_schema($pdo);
    $flState = fl_fetch_dashboard_state($pdo, $userId, [
        'participant_id' => isset($_GET['participant_id']) ? (int) $_GET['participant_id'] : 0,
    ]);
    $profile = fl_get_profile($pdo, $userId);
    if (in_array($page, ['overview', 'routines', 'progress'], true)) {
        $insights = fl_fetch_insights($pdo, $userId, $flState);
    }
} catch (Throwable $e) {
    error_log('Dashboard load error: ' . $e->getMessage());
    $flDbError = 'Database is currently offline. Start MariaDB to sync live routines, ring telemetry, and sessions.';
}
