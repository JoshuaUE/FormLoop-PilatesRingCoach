<?php
declare(strict_types=1);

require_once __DIR__ . '/icons.php';

function auth_start(
    string $docTitle,
    string $heading,
    string $intro,
    string $asideTitle = 'Find your rhythm.<br>One hold at a time.',
    string $asideText = 'Guided ring practice, thoughtful feedback, and a clearer picture of your progress.'
): void {
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#f4f6ef" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#121b17" media="(prefers-color-scheme: dark)">
<title><?= e($docTitle) ?> · FormLoop</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible+Mono:wght@400;600&family=Atkinson+Hyperlegible+Next:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/theme.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/theme.css') ?>">
<link rel="stylesheet" href="assets/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/style.css') ?>">
</head>
<body class="auth-body">
<main class="auth-shell">
    <aside class="auth-aside" aria-label="FormLoop">
        <a class="auth-brand" href="login.php">
            <?= brand_mark('brand-mark') ?>
            <span>formloop<span class="brand-dot">.</span></span>
        </a>

        <div class="auth-aside-copy">
            <h2><?= $asideTitle ?></h2>
            <p><?= e($asideText) ?></p>
        </div>

        <div class="auth-ring-art" aria-hidden="true">
            <span class="auth-ring"></span>
            <span class="auth-ring-tag">Squeeze, hold, release.</span>
        </div>
    </aside>

    <section class="auth-card" aria-labelledby="auth-title">
        <a class="auth-brand auth-brand-mobile" href="login.php">
            <?= brand_mark('brand-mark') ?>
            <span>formloop<span class="brand-dot">.</span></span>
        </a>

        <h1 id="auth-title"><?= e($heading) ?></h1>
        <p class="auth-intro"><?= e($intro) ?></p>
<?php
}

function auth_error_summary(array $formErrors = [], array $fieldErrors = []): void
{
    if ($formErrors === [] && $fieldErrors === []) {
        return;
    }
    ?>
        <div class="error-summary" id="error-summary" role="alert" tabindex="-1" aria-labelledby="error-summary-title">
            <h2 id="error-summary-title">There is a problem</h2>
            <ul>
                <?php foreach ($formErrors as $message): ?>
                    <li><?= e($message) ?></li>
                <?php endforeach; ?>
                <?php foreach ($fieldErrors as $field => $message): ?>
                    <li><a href="#<?= e($field) ?>"><?= e($message) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
<?php
}

function auth_end(): void
{
    ?>
    </section>
</main>
<script src="assets/auth.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/auth.js') ?>" defer></script>
</body>
</html>
<?php
}
