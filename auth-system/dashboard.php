<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';

app_start($page, $pages, $nav, $navGroups, $flState, $flDbError, $profile);

match ($page) {
    'overview' => require __DIR__ . '/includes/overview.php',
    'progress' => require __DIR__ . '/includes/page_progress.php',
    'settings' => require __DIR__ . '/includes/page_settings.php',
    default => require __DIR__ . '/includes/pages.php',
};

app_end($page, $nav, $bottomNav, $moreNav, $flState, $profile);
