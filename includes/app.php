<?php
declare(strict_types=1);

/*
 * Shared setup for the employee pages: only logged-in users may view or change records.
 * Login, sessions, CSRF tokens and the e() escaping helper come from auth-system.
 */
require_once __DIR__ . '/../auth-system/includes/session.php';
require_once __DIR__ . '/../auth-system/includes/helpers.php';

require_login('auth-system/login.php');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/employees.php';

function page_header(string $title, string $cardClass = 'app-card'): void
{
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | Auth System</title>
    <link rel="stylesheet" href="auth-system/assets/style.css">
</head>
<body>
<main class="auth-card <?= e($cardClass) ?>">
    <nav class="app-nav" aria-label="Main">
        <a href="index.php">Employees</a>
        <a href="auth-system/dashboard.php">Account (<?= e($_SESSION['username']) ?>)</a>
    </nav>
<?php
}

function page_footer(): void
{
    ?>
</main>
</body>
</html>
<?php
}

/* Reads a positive whole-number id from GET or POST, or returns null. */
function request_id(array $source): ?int
{
    $id = filter_var($source['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return $id === false || $id === null ? null : $id;
}

function not_found(): never
{
    redirect('error.php');
}
