<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$id = request_id($isPost ? $_POST : $_GET);
if ($id === null) {
    not_found();
}

try {
    $employee = find_employee($mysqli, $id);
} catch (mysqli_sql_exception $exception) {
    error_log('Employee delete lookup error: ' . $exception->getMessage());
    $employee = null;
}

if ($employee === null) {
    not_found();
}

$formError = null;

if ($isPost) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formError = 'Your session token is invalid. Please try again.';
    } else {
        try {
            $statement = $mysqli->prepare('DELETE FROM employees WHERE id = ?');
            $statement->bind_param('i', $id);
            $statement->execute();
            $statement->close();

            set_flash('success', $employee['name'] . ' was deleted.');
            redirect('index.php');
        } catch (mysqli_sql_exception $exception) {
            error_log('Employee delete error: ' . $exception->getMessage());
            $formError = 'The employee could not be deleted. Please try again.';
        }
    }
}

page_header('Delete ' . $employee['name'], 'app-card form-card');
?>
    <h1>Delete employee</h1>

    <?php if ($formError !== null): ?>
        <div class="message error" role="alert"><?= e($formError) ?></div>
    <?php endif; ?>

    <div class="message error">
        Delete <strong><?= e($employee['name']) ?></strong>? This removes the record permanently.
    </div>

    <form method="post" action="delete.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="button-row">
            <button type="submit" class="danger">Delete employee</button>
            <a class="button-link quiet" href="index.php">Keep employee</a>
        </div>
    </form>
<?php
page_footer();
