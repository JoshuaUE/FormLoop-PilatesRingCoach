<?php
declare(strict_types=1);

/**
 * Serves profile pictures from storage/avatars (which is not web-accessible).
 * You can see your own avatar, or another member's only when both of you
 * have opted in to Community.
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/profile.php';

function avatar_not_found(): never
{
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
    http_response_code(401);
    exit;
}
$viewer = (int) $_SESSION['user_id'];
$target = filter_input(INPUT_GET, 'u', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$target) {
    avatar_not_found();
}

$pdo = db();
ensure_formloop_schema($pdo);
$stmt = $pdo->prepare('SELECT user_id, avatar_file, show_in_community FROM user_profiles WHERE user_id IN (?, ?)');
$stmt->execute([$target, $viewer]);
$rows = [];
foreach ($stmt->fetchAll() as $r) {
    $rows[(int) $r['user_id']] = $r;
}

$row = $rows[$target] ?? null;
if ($row === null || empty($row['avatar_file'])) {
    avatar_not_found();
}
if ($target !== $viewer) {
    $bothOptedIn = (int) $row['show_in_community'] === 1 && (int) ($rows[$viewer]['show_in_community'] ?? 0) === 1;
    if (!$bothOptedIn) {
        avatar_not_found();
    }
}

$file = (string) $row['avatar_file'];
if (!preg_match(FL_AVATAR_NAME_RE, $file, $m)) {
    avatar_not_found();
}
$path = FL_AVATAR_DIR . '/' . $file;
if (!is_file($path)) {
    avatar_not_found();
}

$types = ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg'];
$etag = '"' . substr($file, 0, 32) . '"';
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: default-src \'none\'');
header('Cache-Control: private, max-age=86400');
header('ETag: ' . $etag);
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Type: ' . $types[$m[1]]);
header('Content-Length: ' . (string) filesize($path));
readfile($path);
