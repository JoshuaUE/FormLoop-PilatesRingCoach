<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';

$employees = [];
$loadError = false;

try {
    $result = $mysqli->query('SELECT id, name, address, salary FROM employees ORDER BY name, id');
    $employees = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
} catch (mysqli_sql_exception $exception) {
    error_log('Employee list error: ' . $exception->getMessage());
    $loadError = true;
}

$flash = get_flash();

page_header('Employees');
?>
    <div class="page-heading">
        <h1>Employees</h1>
        <a class="button-link" href="create.php">Add employee</a>
    </div>

    <?php if ($flash !== null): ?>
        <div class="message <?= e($flash['type'] ?? 'success') ?>" role="status"><?= e($flash['message'] ?? '') ?></div>
    <?php endif; ?>

    <?php if ($loadError): ?>
        <div class="message error" role="alert">Employee records could not be loaded. Check the database connection in config.php.</div>
    <?php elseif ($employees === []): ?>
        <div class="message neutral" role="status">No employees yet. Use Add employee to create the first record.</div>
    <?php else: ?>
        <div class="table-scroll">
            <table>
                <caption class="visually-hidden">Employee records</caption>
                <thead>
                <tr>
                    <th scope="col">Name</th>
                    <th scope="col">Address</th>
                    <th scope="col" class="numeric">Salary</th>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($employees as $employee): ?>
                    <tr>
                        <td><?= e($employee['name']) ?></td>
                        <td><?= e($employee['address']) ?></td>
                        <td class="numeric"><?= e(number_format((int) $employee['salary'])) ?></td>
                        <td>
                            <div class="row-actions">
                            <a href="read.php?id=<?= (int) $employee['id'] ?>">View<span class="visually-hidden"> <?= e($employee['name']) ?></span></a>
                            <a href="update.php?id=<?= (int) $employee['id'] ?>">Edit<span class="visually-hidden"> <?= e($employee['name']) ?></span></a>
                            <a class="danger-link" href="delete.php?id=<?= (int) $employee['id'] ?>">Delete<span class="visually-hidden"> <?= e($employee['name']) ?></span></a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php
page_footer();
