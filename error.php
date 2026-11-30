<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';

http_response_code(404);

page_header('Record not found', 'app-card form-card');
?>
    <h1>Record not found</h1>
    <p class="intro">That employee doesn't exist or was already deleted.</p>
    <a class="button-link" href="index.php">Back to employees</a>
<?php
page_footer();
