<?php
declare(strict_types=1);

/* Shared setup and page frame for the ring pages. Visitors must be logged in. */
require_once __DIR__ . '/../../auth-system/includes/session.php';
require_once __DIR__ . '/../../auth-system/includes/helpers.php';
require_once __DIR__ . '/ring.php';

require_login('../auth-system/login.php');

function ring_page_header(string $title, string $current): void
{
    $links = [
        'dashboard' => ['index.php', 'Ring dashboard'],
        'settings' => ['settings.php', 'Ring settings'],
        'employees' => ['../index.php', 'Employees'],
    ];
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | FormLoop</title>
    <link rel="stylesheet" href="../auth-system/assets/style.css">
    <link rel="stylesheet" href="assets/ring.css">
</head>
<body class="ring-body">
<main class="ring-page">
    <nav class="app-nav ring-nav" aria-label="Main">
        <div class="ring-nav-links">
            <?php foreach ($links as $key => [$href, $label]): ?>
                <a href="<?= e($href) ?>"<?= $key === $current ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <a href="../auth-system/dashboard.php">Account (<?= e($_SESSION['username']) ?>)</a>
    </nav>
<?php
}

function ring_page_footer(array $scripts = []): void
{
    foreach ($scripts as $script) {
        echo '<script src="' . e($script) . '"></script>' . "\n";
    }
    ?>
</main>
</body>
</html>
<?php
}
