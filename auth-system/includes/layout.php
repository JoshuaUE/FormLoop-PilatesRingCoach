<?php
declare(strict_types=1);

require_once __DIR__ . '/icons.php';

/** Header action per page: [page, long label, short label, icon]. Null = no header action. */
function app_page_cta(string $page): ?array
{
    return match ($page) {
        'overview', 'progress' => null, // primary action lives in the page body
        'workout' => ['routines', 'Choose a routine', 'Routines', 'routines'],
        'routines' => ['workout', 'Open workout', 'Workout', 'play'],
        'calibration' => ['workout', 'Go to workout', 'Workout', 'play'],
        'participants', 'device' => ['calibration', 'Calibrate', 'Calibrate', 'calibration'],
        default => null,
    };
}

/** Avatar: uploaded picture, or the first letter of the name. */
function app_avatar(array $profile, string $class = 'avatar'): string
{
    if (!empty($profile['avatar_url'])) {
        return '<img class="' . e($class) . '" src="' . e($profile['avatar_url']) . '" alt="" width="40" height="40">';
    }
    return '<span class="' . e($class) . ' avatar-initial" aria-hidden="true">' . e($profile['initial'] ?? '?') . '</span>';
}

/** Theme bootstrap: runs before CSS so a saved dark/light choice never flashes. */
function app_theme_head(string $serverTheme): void
{
    $attr = in_array($serverTheme, ['light', 'dark'], true) ? $serverTheme : '';
    ?>
<script>
(function () {
    var server = <?= json_encode($serverTheme) ?>;
    var root = document.documentElement;
    try {
        if (server !== 'system') { localStorage.setItem('fl-theme', server); }
        else { localStorage.removeItem('fl-theme'); }
    } catch (e) {}
    if (server === 'light' || server === 'dark') { root.dataset.theme = server; }
})();
</script>
<?php
}

function app_start(
    string $page,
    array $pages,
    array $nav,
    array $navGroups,
    array $flState,
    ?string $dbError,
    array $profile
): void {
    $title = $pages[$page][0];
    $cta = app_page_cta($page);
    $dev = $flState['primary_device'] ?? null;
    $freshness = $dev['freshness'] ?? ['status' => 'offline', 'label' => 'Ring not connected yet'];
    $theme = (string) ($profile['theme'] ?? 'system');
    $themeAttr = in_array($theme, ['light', 'dark'], true) ? ' data-theme="' . $theme . '"' : '';
    ?>
<!doctype html>
<html lang="en"<?= $themeAttr ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#f4f6ef" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#121b17" media="(prefers-color-scheme: dark)">
<title><?= e($title) ?> – FormLoop</title>
<?php app_theme_head($theme); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible+Mono:wght@400;600&family=Atkinson+Hyperlegible+Next:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/theme.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/theme.css') ?>">
<link rel="stylesheet" href="assets/dashboard.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/dashboard.css') ?>">
<link rel="stylesheet" href="assets/app-v2.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/app-v2.css') ?>">
</head>
<body class="app-body" data-page="<?= e($page) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<div class="shell">
    <aside class="sidebar">
        <a class="brand" href="dashboard.php?page=overview" aria-label="FormLoop home">
            <?= brand_mark('brand-mark') ?>
            <span>formloop<span class="brand-dot">.</span></span>
        </a>

        <?php foreach ($navGroups as $groupLabel => $keys): ?>
            <p class="nav-label"><?= e($groupLabel) ?></p>
            <nav class="side-nav" aria-label="<?= e($groupLabel) ?>">
                <?php foreach ($keys as $key): ?>
                    <a class="nav-item<?= $page === $key ? ' is-active' : '' ?>"
                       href="dashboard.php?page=<?= e($key) ?>"
                       <?= $page === $key ? 'aria-current="page"' : '' ?>>
                        <?= icon($nav[$key]['icon'], 'nav-icon') ?>
                        <span><?= e($nav[$key]['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endforeach; ?>

        <div class="sidebar-foot">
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
                </a>
                <span class="topbar-page"><?= e($title) ?></span>
            </div>
            <div class="topbar-right">
                <a class="ring-status-chip is-<?= e($freshness['status']) ?>" id="topbar-ring-chip"
                   href="dashboard.php?page=device" title="Ring connection">
                    <span class="status-dot" aria-hidden="true"></span>
                    <span id="topbar-ring-label"><?= e($freshness['label']) ?></span>
                </a>
                <div class="account-menu">
                    <button class="avatar-btn" id="account-trigger" type="button"
                            aria-expanded="false" aria-controls="account-popover"
                            aria-label="Open account menu">
                        <?= app_avatar($profile, 'avatar avatar-sm') ?>
                    </button>
                    <div class="account-popover" id="account-popover" hidden>
                        <div class="account-meta">
                            <strong data-profile-name><?= e($profile['name']) ?></strong>
                            <small>@<?= e($profile['username'] ?? '') ?></small>
                        </div>
                        <a class="menu-link" href="dashboard.php?page=settings"><?= icon('sliders', 'icon-sm') ?> Settings</a>
                        <a class="menu-link" href="dashboard.php?page=device"><?= icon('wifi', 'icon-sm') ?> Your ring</a>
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
                    <h1><?php if ($page === 'overview'): ?>Welcome back, <span data-profile-name><?= e($profile['name']) ?></span><?php else: ?><?= e($title) ?><?php endif; ?></h1>
                    <p class="subtitle"><?= e($pages[$page][1]) ?></p>
                </div>
                <?php if ($cta !== null): [$ctaPage, $ctaLong, $ctaShort, $ctaIcon] = $cta; ?>
                    <a class="btn btn-outline page-cta" href="dashboard.php?page=<?= e($ctaPage) ?>">
                        <?= icon($ctaIcon, 'icon-sm') ?>
                        <span class="cta-long"><?= e($ctaLong) ?></span>
                        <span class="cta-short"><?= e($ctaShort) ?></span>
                    </a>
                <?php endif; ?>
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
    array $flState,
    array $profile
): void {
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
                <span><?= e($nav[$key]['label']) ?></span>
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
        <?= app_avatar($profile, 'avatar sheet-avatar') ?>
        <div class="sheet-account-copy">
            <strong data-profile-name><?= e($profile['name']) ?></strong>
            <small>@<?= e($profile['username'] ?? '') ?></small>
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
