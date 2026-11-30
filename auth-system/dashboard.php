<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';

app_start($page, $pages, $nav, $bottomNav, $moreNav, $flState, $flDbError);

if ($page === 'overview') {
    require __DIR__ . '/includes/overview.php';
} else {
    require __DIR__ . '/includes/pages.php';
}

app_end($page, $nav, $bottomNav, $moreNav, $flState);
