<?php
declare(strict_types=1);

require_once __DIR__ . '/icons.php';

function app_page_cta(string $page): array
{
    return match ($page) {
        'overview' => ['workout', 'Start workout', 'Workout', 'play'],
        'workout' => ['routines', 'Edit routines', 'Routines', 'routines'],
        'routines' => ['workout', 'Practice now', 'Workout', 'play'],
        'sessions' => ['workout', 'New session', 'Workout', 'play'],
        'calibration' => ['workout', 'Go to workout', 'Workout', 'play'],
        'participants' => ['calibration', 'Calibrate ring', 'Calibrate', 'calibration'],
        'device' => ['calibration', 'Calibrate ring', 'Calibrate', 'calibration'],
        default => ['overview', 'Overview', 'Overview', 'overview'],
    };
}

function app_start(
    string $page,
    array $pages,
    array $nav,
    array $bottomNav,
    array $moreNav,
    array $flState = [],
    ?string $dbError = null
): void {
    $title = $pages[$page][0];
    $username = (string) ($_SESSION['username'] ?? 'User');
    $initial = strtoupper(substr($username, 0, 1));
    [$ctaPage, $ctaLong, $ctaShort, $ctaIcon] = app_page_cta($page);

    $dev = $flState['primary_device'] ?? null;
    $freshness = $dev['freshness'] ?? ['status' => 'offline', 'label' => 'Not paired'];
    $activePart = $flState['active_participant']['display_name'] ?? 'My Practice';
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#f4f6ef">
<title><?= e($title) ?> · FormLoop</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/theme.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/theme.css') ?>">
<link rel="stylesheet" href="assets/dashboard.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/dashboard.css') ?>">
</head>
<body class="app-body" data-page="<?= e($page) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<div class="shell">
    <aside class="sidebar">
        <a class="brand" href="dashboard.php?page=overview" aria-label="FormLoop home">
            <?= brand_mark('brand-mark') ?>
            <span>formloop<span class="brand-dot">.</span></span>
        </a>

        <div class="workspace-card">
            <span class="workspace-avatar" aria-hidden="true"><?= e(strtoupper(substr((string) $activePart, 0, 1))) ?></span>
            <div class="workspace-copy">
                <strong id="sidebar-participant-name"><?= e($activePart) ?></strong>
                <small>Active practice</small>
            </div>
        </div>

        <p class="nav-label">Your practice</p>
        <nav class="side-nav" aria-label="Primary">
            <?php foreach ($nav as $key => $item): ?>
                <a class="nav-item<?= $page === $key ? ' is-active' : '' ?>"
                   href="dashboard.php?page=<?= e($key) ?>"
                   <?= $page === $key ? 'aria-current="page"' : '' ?>>
                    <?= icon($item['icon'], 'nav-icon') ?>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <div class="tip-card" aria-hidden="true">
                <span class="tip-kicker">Cue priority</span>
                <p>1 short squeeze · 2 short compression · 1 long tilt.</p>
                <span class="tip-ring"></span>
            </div>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button class="logout-link" type="submit"><?= icon('logout', 'icon-sm') ?> Log out</button>
            </form>
        </div>
    </aside>

    <div class="app">
        <header class="topbar">
            <div class="topbar-left">
                <a class="topbar-brand" href="dashboard.php?page=overview" aria-label="FormLoop home">
                    <?= brand_mark('brand-mark') ?>
                    <span>formloop<span class="brand-dot">.</span></span>
                </a>
                <span class="topbar-page"><?= e($title) ?></span>
            </div>
            <div class="topbar-right">
                <a class="ring-status-chip is-<?= e($freshness['status']) ?>" id="topbar-ring-chip"
                   href="dashboard.php?page=device" title="Ring Wi-Fi connection status">
                    <span class="status-dot" aria-hidden="true"></span>
                    <span id="topbar-ring-label"><?= e($freshness['label']) ?></span>
                </a>
                <div class="account-menu">
                    <button class="avatar-btn" id="account-trigger" type="button"
                            aria-expanded="false" aria-controls="account-popover"
                            aria-label="Open account menu">
                        <span aria-hidden="true"><?= e($initial) ?></span>
                    </button>
                    <div class="account-popover" id="account-popover" hidden>
                        <div class="account-meta">
                            <strong><?= e($username) ?></strong>
                            <small>Active: <?= e($activePart) ?></small>
                        </div>
                        <a class="menu-link" href="dashboard.php?page=overview"><?= icon('overview', 'icon-sm') ?> Workspace overview</a>
                        <a class="menu-link" href="dashboard.php?page=device"><?= icon('wifi', 'icon-sm') ?> Ring connection</a>
                        <form method="post" action="logout.php">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button class="menu-link" type="submit"><?= icon('logout', 'icon-sm') ?> Log out</button>
                        </form>
                    </div>
                </div>
                <noscript>
                    <form class="noscript-logout" method="post" action="logout.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <button type="submit">Log out</button>
                    </form>
                </noscript>
            </div>
        </header>

        <main class="main" id="main">
            <?php if ($dbError !== null): ?>
                <div class="inline-alert is-danger" role="alert">
                    <?= icon('alert', 'icon-sm') ?>
                    <span><?= e($dbError) ?></span>
                </div>
            <?php endif; ?>

            <header class="page-head">
                <div class="page-head-copy">
                    <p class="eyebrow">FormLoop / <?= e(strtoupper($title)) ?></p>
                    <h1><?php if ($page === 'overview'): ?>Welcome back<span class="greet-name">, <?= e($username) ?></span>.<?php else: ?><?= e($title) ?><?php endif; ?></h1>
                    <p class="subtitle"><?= e($pages[$page][1]) ?></p>
                </div>
                <a class="btn btn-primary page-cta" href="dashboard.php?page=<?= e($ctaPage) ?>">
                    <?= icon($ctaIcon, 'icon-sm') ?>
                    <span class="cta-long"><?= e($ctaLong) ?></span>
                    <span class="cta-short"><?= e($ctaShort) ?></span>
                </a>
            </header>

            <div class="toast-region" id="toast-region" role="status" aria-live="polite" hidden></div>

            <div class="screen">
<?php
}

function app_end(
    string $page,
    array $nav,
    array $bottomNav,
    array $moreNav,
    array $flState = []
): void {
    $username = (string) ($_SESSION['username'] ?? 'User');
    $initial = strtoupper(substr($username, 0, 1));
    $moreActive = in_array($page, $moreNav, true);

    $rawHost = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $hostOnly = $rawHost;
    $portPart = '';
    if (str_starts_with($rawHost, '[')) {
        $endBracket = strpos($rawHost, ']');
        if ($endBracket !== false) {
            $hostOnly = substr($rawHost, 0, $endBracket + 1);
            $portPart = substr($rawHost, $endBracket + 1);
        }
    } elseif (str_contains($rawHost, ':')) {
        [$hostOnly, $portNum] = explode(':', $rawHost, 2);
        $portPart = ':' . $portNum;
    }

    $lanHost = $rawHost;
    if (in_array(strtolower($hostOnly), ['localhost', '127.0.0.1', '[::1]'], true)) {
        $detectedIp = '';
        $serverAddr = (string) ($_SERVER['SERVER_ADDR'] ?? '');
        if ($serverAddr !== '' && !in_array($serverAddr, ['127.0.0.1', '::1', '0.0.0.0'], true)) {
            $detectedIp = $serverAddr;
        }
        if ($detectedIp === '') {
            $byName = gethostbyname((string) gethostname());
            if ($byName !== '' && !str_starts_with($byName, '127.') && filter_var($byName, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $detectedIp = $byName;
            }
        }
        if ($detectedIp === '' && function_exists('shell_exec')) {
            $out = @shell_exec("ip -4 -o addr show scope global 2>/dev/null | awk '{print \$4}' | cut -d/ -f1 | head -n1");
            $cand = is_string($out) ? trim($out) : '';
            if ($cand !== '' && filter_var($cand, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $detectedIp = $cand;
            }
        }
        if ($detectedIp !== '') {
            $lanHost = $detectedIp . $portPart;
        }
    }

    $bootstrap = [
        'page' => $page,
        'csrfToken' => csrf_token(),
        'apiUrl' => 'api/app.php',
        'lanHost' => $lanHost,
        'state' => $flState,
    ];
    ?>
            </div>
        </main>
    </div>

    <nav class="bottom-nav" aria-label="Primary">
        <?php foreach ($bottomNav as $key): ?>
            <a class="bottom-tab<?= $page === $key ? ' is-active' : '' ?>"
               href="dashboard.php?page=<?= e($key) ?>"
               <?= $page === $key ? 'aria-current="page"' : '' ?>>
                <?= icon($nav[$key]['icon'], 'bottom-icon', 22) ?>
                <span><?= e($nav[$key]['label'] === 'Session history' ? 'Sessions' : $nav[$key]['label']) ?></span>
            </a>
        <?php endforeach; ?>
        <button class="bottom-tab<?= $moreActive ? ' is-active' : '' ?>" type="button"
                data-open-sheet aria-haspopup="dialog" aria-controls="more-sheet">
            <?= icon('more', 'bottom-icon', 22) ?>
            <span>More</span>
        </button>
    </nav>
</div>

<dialog class="sheet" id="more-sheet" aria-labelledby="more-title">
    <div class="sheet-head">
        <span class="sheet-grip" aria-hidden="true"></span>
        <h2 id="more-title">More</h2>
        <button class="icon-btn" type="button" data-close-sheet aria-label="Close menu"><?= icon('x', 'icon-sm') ?></button>
    </div>
    <nav class="sheet-nav" aria-label="More pages">
        <?php foreach ($moreNav as $key): ?>
            <a class="sheet-link" href="dashboard.php?page=<?= e($key) ?>" <?= $page === $key ? 'aria-current="page"' : '' ?>>
                <span class="sheet-link-icon"><?= icon($nav[$key]['icon']) ?></span>
                <span><?= e($nav[$key]['label']) ?></span>
                <?= icon('chevron-right', 'icon-sm sheet-chevron') ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="sheet-account">
        <span class="sheet-avatar" aria-hidden="true"><?= e($initial) ?></span>
        <div class="sheet-account-copy">
            <strong><?= e($username) ?></strong>
            <small>Personal workspace</small>
        </div>
        <form method="post" action="logout.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button class="btn btn-ghost" type="submit"><?= icon('logout', 'icon-sm') ?> Log out</button>
        </form>
    </div>
</dialog>

<script id="fl-bootstrap" type="application/json"><?= json_encode($bootstrap, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="assets/dashboard.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/dashboard.js') ?>" defer></script>
</body>
</html>
<?php
}
