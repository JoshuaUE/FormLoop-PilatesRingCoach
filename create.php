<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';

$values = ['name' => '', 'address' => '', 'salary' => ''];
$errors = [];
$formError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formError = 'Your session token is invalid. Please try again.';
    } else {
        [$values, $errors] = validate_employee($_POST);

        if ($errors === []) {
            try {
                $statement = $mysqli->prepare('INSERT INTO employees (name, address, salary) VALUES (?, ?, ?)');
                $salary = (int) $values['salary'];
                $statement->bind_param('ssi', $values['name'], $values['address'], $salary);
                $statement->execute();
                $statement->close();

                set_flash('success', $values['name'] . ' was added.');
                redirect('index.php');
            } catch (mysqli_sql_exception $exception) {
                error_log('Employee create error: ' . $exception->getMessage());
                $formError = 'The employee could not be saved. Please try again.';
            }
        }
    }
}

page_header('Add employee', 'app-card form-card');
?>
    <h1>Add employee</h1>
    <p class="intro">Fill in the employee's details.</p>

    <?php if ($formError !== null): ?>
        <div class="message error" role="alert"><?= e($formError) ?></div>
    <?php endif; ?>

    <form method="post" action="create.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php employee_fields($values, $errors); ?>
        <div class="button-row">
            <button type="submit">Add employee</button>
            <a class="button-link quiet" href="index.php">Cancel</a>
        </div>
    </form>
<?php
page_footer();
