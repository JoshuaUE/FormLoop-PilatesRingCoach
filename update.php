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
    error_log('Employee update lookup error: ' . $exception->getMessage());
    $employee = null;
}

if ($employee === null) {
    not_found();
}

$values = ['name' => $employee['name'], 'address' => $employee['address'], 'salary' => (string) $employee['salary']];
$errors = [];
$formError = null;

if ($isPost) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formError = 'Your session token is invalid. Please try again.';
    } else {
        [$values, $errors] = validate_employee($_POST);

        if ($errors === []) {
            try {
                $statement = $mysqli->prepare('UPDATE employees SET name = ?, address = ?, salary = ? WHERE id = ?');
                $salary = (int) $values['salary'];
                $statement->bind_param('ssii', $values['name'], $values['address'], $salary, $id);
                $statement->execute();
                $statement->close();

                set_flash('success', 'Changes to ' . $values['name'] . ' were saved.');
                redirect('index.php');
            } catch (mysqli_sql_exception $exception) {
                error_log('Employee update error: ' . $exception->getMessage());
                $formError = 'The changes could not be saved. Please try again.';
            }
        }
    }
}

page_header('Edit ' . $employee['name'], 'app-card form-card');
?>
    <h1>Edit employee</h1>
    <p class="intro">Update the details and save your changes.</p>

    <?php if ($formError !== null): ?>
        <div class="message error" role="alert"><?= e($formError) ?></div>
    <?php endif; ?>

    <form method="post" action="update.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <?php employee_fields($values, $errors); ?>
        <div class="button-row">
            <button type="submit">Save changes</button>
            <a class="button-link quiet" href="index.php">Cancel</a>
        </div>
    </form>
<?php
page_footer();
