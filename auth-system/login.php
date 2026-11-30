<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (isset($_SESSION['user_id'], $_SESSION['username'])) {
    redirect('dashboard.php');
}

$formErrors = [];
$fieldErrors = [];
$username = '';
$flash = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formErrors[] = 'Your session token is invalid. Please try again.';
    } else {
        if ($username === '') {
            $fieldErrors['username'] = 'Enter your username.';
        }
        if ($password === '') {
            $fieldErrors['password'] = 'Enter your password.';
        }

        if ($fieldErrors === []) {
            $pdo = null;
            try {
                $pdo = db();
                $pdo->beginTransaction();

                $statement = $pdo->prepare('SELECT id, username, password_hash, failed_attempts, locked_until, TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS lock_seconds FROM users WHERE username = ? FOR UPDATE');
                $statement->execute([$username]);
                $user = $statement->fetch();

                if (!$user) {
                    $pdo->commit();
                    $formErrors[] = 'Invalid username or password (attempt 1 of 3).';
                } elseif ($user['locked_until'] !== null && (int) $user['lock_seconds'] > 0) {
                    $remainingSeconds = (int) $user['lock_seconds'];
                    $minutes = intdiv($remainingSeconds, 60);
                    $seconds = $remainingSeconds % 60;
                    $pdo->commit();
                    $formErrors[] = sprintf(
                        'Account is locked. Try again in %d minute%s and %d second%s.',
                        $minutes,
                        $minutes === 1 ? '' : 's',
                        $seconds,
                        $seconds === 1 ? '' : 's'
                    );
                } else {
                    $failedAttempts = $user['locked_until'] !== null ? 0 : (int) $user['failed_attempts'];

                    if (password_verify($password, $user['password_hash'])) {
                        $update = $pdo->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?');
                        $update->execute([(int) $user['id']]);
                        $pdo->commit();

                        session_regenerate_id(true);
                        $_SESSION['user_id'] = (int) $user['id'];
                        $_SESSION['username'] = (string) $user['username'];
                        redirect('dashboard.php');
                    }

                    $failedAttempts++;
                    if ($failedAttempts >= 3) {
                        $update = $pdo->prepare(
                            'UPDATE users SET failed_attempts = 3, locked_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE) WHERE id = ?'
                        );
                        $update->execute([(int) $user['id']]);
                        $formErrors[] = 'Invalid username or password (attempt 3 of 3). Account locked for 5 minutes.';
                    } else {
                        $update = $pdo->prepare('UPDATE users SET failed_attempts = ?, locked_until = NULL WHERE id = ?');
                        $update->execute([$failedAttempts, (int) $user['id']]);
                        $formErrors[] = "Invalid username or password (attempt {$failedAttempts} of 3).";
                    }
                    $pdo->commit();
                }
            } catch (Throwable $exception) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Login error: ' . $exception->getMessage());
                $formErrors[] = 'Login is temporarily unavailable. Please try again.';
            }
        }
    }
}

auth_start('Log in', 'Welcome back', 'Enter your account details to continue.');
?>
        <?php if ($flash !== null): ?>
            <div class="auth-note" role="status">
                <?= icon('check', 'icon-sm') ?>
                <span><?= e($flash['message'] ?? '') ?></span>
            </div>
        <?php endif; ?>

        <?php auth_error_summary($formErrors, $fieldErrors); ?>

        <form class="auth-form" method="post" action="login.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="field">
                <label for="username">Username</label>
                <input id="username" name="username" type="text" value="<?= e($username) ?>" required
                       maxlength="50" autocomplete="username" spellcheck="false"
                       data-required-message="Enter your username."
                       <?= isset($fieldErrors['username']) ? 'aria-invalid="true" aria-describedby="username-error"' : '' ?>>
                <?php if (isset($fieldErrors['username'])): ?>
                    <p class="field-error" id="username-error"><?= icon('alert', 'icon-sm') ?> <?= e($fieldErrors['username']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field has-toggle">
                <label for="password">Password</label>
                <div class="field-input">
                    <input id="password" name="password" type="password" autocomplete="current-password" required
                           data-required-message="Enter your password."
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

            <div class="form-options">
                <a href="forgot_password.php">Forgot password?</a>
            </div>

            <button class="btn btn-primary auth-submit" type="submit">Log in</button>
        </form>

        <p class="auth-alt">Need an account? <a href="register.php">Create one</a></p>
<?php
auth_end();
