<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/formloop_service.php';

$formErrors = [];
$fieldErrors = [];
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['confirm_password'] ?? '');

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formErrors[] = 'Your session token is invalid. Please try again.';
    } else {
        if ($username === '') {
            $fieldErrors['username'] = 'Choose a username.';
        } elseif (!preg_match('/^[A-Za-z0-9_]{3,50}$/', $username)) {
            $fieldErrors['username'] = 'Use 3–50 letters, numbers, or underscores.';
        }

        if ($password === '') {
            $fieldErrors['password'] = 'Choose a password.';
        } elseif (strlen($password) < 8) {
            $fieldErrors['password'] = 'Use at least 8 characters.';
        }

        if ($confirmation === '') {
            $fieldErrors['confirm_password'] = 'Re-enter your password.';
        } elseif ($confirmation !== $password) {
            $fieldErrors['confirm_password'] = 'Passwords do not match.';
        }

        if ($fieldErrors === []) {
            try {
                $pdo = db();
                $check = $pdo->prepare('SELECT id FROM users WHERE username = ?');
                $check->execute([$username]);

                if ($check->fetch()) {
                    $fieldErrors['username'] = 'That username is already registered.';
                } else {
                    $insert = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
                    $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
                    $newUserId = (int) $pdo->lastInsertId();
                    ensure_formloop_schema($pdo);
                    fl_ensure_defaults($pdo, $newUserId);
                    set_flash('success', 'Registration successful. You can now log in.');
                    redirect('login.php');
                }
            } catch (PDOException $exception) {
                error_log('Registration database error: ' . $exception->getMessage());
                if ($exception->getCode() === '23000') {
                    $fieldErrors['username'] = 'That username is already registered.';
                } else {
                    $formErrors[] = 'Registration is temporarily unavailable. Please try again.';
                }
            }
        }
    }
}

auth_start(
    'Create account',
    'Create your account',
    'Choose a username and a secure password to begin.',
    'A calmer way<br>to practise.',
    'Keep your routines, calibration, and session history in one considered place.'
);
?>
        <?php auth_error_summary($formErrors, $fieldErrors); ?>

        <form class="auth-form" method="post" action="register.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="field">
                <label for="username">Username</label>
                <input id="username" name="username" type="text" value="<?= e($username) ?>" required
                       minlength="3" maxlength="50" pattern="[A-Za-z0-9_]+"
                       autocomplete="username" spellcheck="false"
                       data-required-message="Choose a username."
                       data-pattern-message="Use 3–50 letters, numbers, or underscores."
                       <?= isset($fieldErrors['username']) ? 'aria-invalid="true" aria-describedby="username-error"' : '' ?>>
                <?php if (isset($fieldErrors['username'])): ?>
                    <p class="field-error" id="username-error"><?= icon('alert', 'icon-sm') ?> <?= e($fieldErrors['username']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field has-toggle">
                <label for="password">Password</label>
                <div class="field-input">
                    <input id="password" name="password" type="password" minlength="8"
                           autocomplete="new-password" required
                           data-required-message="Choose a password."
                           <?= isset($fieldErrors['password']) ? 'aria-invalid="true" aria-describedby="password-error"' : '' ?>>
                    <button class="password-toggle" type="button" data-password-toggle
                            data-target="password" aria-controls="password"
                            aria-label="Show password" aria-pressed="false">
                        <span data-eye-show><?= icon('eye', 'icon-sm') ?></span>
                        <span data-eye-hide hidden><?= icon('eye-off', 'icon-sm') ?></span>
                    </button>
                </div>
                <?php if (isset($fieldErrors['password'])): ?>
                    <p class="field-error" id="password-error"><?= icon('alert', 'icon-sm') ?> <?= e($fieldErrors['password']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field has-toggle">
                <label for="confirm_password">Confirm password</label>
                <div class="field-input">
                    <input id="confirm_password" name="confirm_password" type="password" minlength="8"
                           autocomplete="new-password" required
                           data-required-message="Re-enter your password."
                           data-match="password" data-match-message="Passwords do not match."
                           <?= isset($fieldErrors['confirm_password']) ? 'aria-invalid="true" aria-describedby="confirm_password-error"' : '' ?>>
                    <button class="password-toggle" type="button" data-password-toggle
                            data-target="confirm_password" aria-controls="confirm_password"
                            aria-label="Show password confirmation" aria-pressed="false">
                        <span data-eye-show><?= icon('eye', 'icon-sm') ?></span>
                        <span data-eye-hide hidden><?= icon('eye-off', 'icon-sm') ?></span>
                    </button>
                </div>
                <?php if (isset($fieldErrors['confirm_password'])): ?>
                    <p class="field-error" id="confirm_password-error"><?= icon('alert', 'icon-sm') ?> <?= e($fieldErrors['confirm_password']) ?></p>
                <?php endif; ?>
            </div>

            <button class="btn btn-primary auth-submit" type="submit">Create account</button>
        </form>

        <p class="auth-alt">Already registered? <a href="login.php">Log in</a></p>
<?php
auth_end();
