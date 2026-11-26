<?php
declare(strict_types=1);

const EMPLOYEE_NAME_MAX = 100;
const EMPLOYEE_ADDRESS_MAX = 255;
const EMPLOYEE_SALARY_MAX = 2147483647; // largest value an INT column can hold

/*
 * Checks the submitted form fields.
 * Returns [$values, $errors]: $values holds the trimmed input to show back in the form,
 * and $errors maps a field name to its error message (empty when everything is valid).
 */
function validate_employee(array $input): array
{
    $values = [
        'name' => trim((string) ($input['name'] ?? '')),
        'address' => trim((string) ($input['address'] ?? '')),
        'salary' => trim((string) ($input['salary'] ?? '')),
    ];
    $errors = [];

    // Letters from any language, spaces, apostrophes, hyphens and periods (O'Brien, Mary-Jane, José Jr.).
    if ($values['name'] === '') {
        $errors['name'] = 'Enter a name.';
    } elseif (mb_strlen($values['name']) > EMPLOYEE_NAME_MAX) {
        $errors['name'] = 'Name must be at most ' . EMPLOYEE_NAME_MAX . ' characters.';
    } elseif (!preg_match("/^[\\p{L}][\\p{L}\\s.'-]*$/u", $values['name'])) {
        $errors['name'] = 'Name can only contain letters, spaces, apostrophes, hyphens and periods.';
    }

    if ($values['address'] === '') {
        $errors['address'] = 'Enter an address.';
    } elseif (mb_strlen($values['address']) > EMPLOYEE_ADDRESS_MAX) {
        $errors['address'] = 'Address must be at most ' . EMPLOYEE_ADDRESS_MAX . ' characters.';
    }

    if ($values['salary'] === '') {
        $errors['salary'] = 'Enter the salary amount.';
    } elseif (!ctype_digit($values['salary'])
        || strlen(ltrim($values['salary'], '0')) > 10
        || (int) $values['salary'] > EMPLOYEE_SALARY_MAX) {
        $errors['salary'] = 'Salary must be a whole number from 0 to ' . number_format(EMPLOYEE_SALARY_MAX) . '.';
    }

    return [$values, $errors];
}

function find_employee(mysqli $mysqli, int $id): ?array
{
    $statement = $mysqli->prepare('SELECT id, name, address, salary FROM employees WHERE id = ?');
    $statement->bind_param('i', $id);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();

    return $row ?: null;
}

/* Prints the name/address/salary fields shared by the create and update forms. */
function employee_fields(array $values, array $errors): void
{
    $fields = [
        'name' => ['Name', 'input', EMPLOYEE_NAME_MAX, 'name'],
        'address' => ['Address', 'textarea', EMPLOYEE_ADDRESS_MAX, 'street-address'],
        'salary' => ['Salary', 'input', 10, 'off'],
    ];

    foreach ($fields as $field => [$label, $tag, $maxLength, $autocomplete]) {
        $hasError = isset($errors[$field]);
        $describedBy = $hasError ? ' aria-describedby="' . $field . '-error" aria-invalid="true"' : '';
        echo '<label for="' . $field . '">' . e($label) . '</label>';

        if ($tag === 'textarea') {
            echo '<textarea id="' . $field . '" name="' . $field . '" rows="3" maxlength="' . $maxLength . '" autocomplete="' . $autocomplete . '" required' . $describedBy . '>'
                . e($values[$field] ?? '') . '</textarea>';
        } else {
            $extra = $field === 'salary' ? ' inputmode="numeric" pattern="[0-9]+"' : '';
            echo '<input id="' . $field . '" name="' . $field . '" type="text" value="' . e($values[$field] ?? '') . '" maxlength="' . $maxLength . '" autocomplete="' . $autocomplete . '" required' . $extra . $describedBy . '>';
        }

        if ($hasError) {
            echo '<p class="field-error" id="' . $field . '-error">' . e($errors[$field]) . '</p>';
        }
    }
}
