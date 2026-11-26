<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';

$id = request_id($_GET);
if ($id === null) {
    not_found();
}

try {
    $employee = find_employee($mysqli, $id);
} catch (mysqli_sql_exception $exception) {
    error_log('Employee read error: ' . $exception->getMessage());
    $employee = null;
}

if ($employee === null) {
    not_found();
}

page_header($employee['name'], 'app-card form-card');
?>
    <h1><?= e($employee['name']) ?></h1>

    <dl class="detail-list">
        <dt>Address</dt>
        <dd><?= nl2br(e($employee['address'])) ?></dd>
        <dt>Salary</dt>
        <dd><?= e(number_format((int) $employee['salary'])) ?></dd>
    </dl>

    <div class="button-row">
        <a class="button-link" href="update.php?id=<?= (int) $employee['id'] ?>">Edit</a>
        <a class="button-link quiet" href="index.php">Back to employees</a>
    </div>
<?php
page_footer();
