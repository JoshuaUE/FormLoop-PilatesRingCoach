<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$formErrors = [];
$fieldErrors = [];
$username = trim((string) ($_GET['username'] ?? ''));
$code = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['confirm_password'] ?? '');

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formErrors[] = 'Your session token is invalid. Please try again.';
    } else {
        if ($username === '') {
            $fieldErrors['username'] = 'Enter your username.';
        }

        if ($code === '') {
            $fieldErrors['code'] = 'Enter the reset code.';
        } elseif (strlen($code) !== 8) {
            $fieldErrors['code'] = 'The reset code is 8 characters long.';
        }

        if ($password === '') {
            $fieldErrors['password'] = 'Choose a new password.';
        } elseif (strlen($password) < 8) {
            $fieldErrors['password'] = 'Use at least 8 characters.';
        }

        if ($confirmation === '') {
            $fieldErrors['confirm_password'] = 'Re-enter your new password.';
        } elseif ($confirmation !== $password) {
            $fieldErrors['confirm_password'] = 'Passwords do not match.';
        }

        if ($fieldErrors === []) {
            $pdo = null;
            try {
                $pdo = db();
                $pdo->beginTransaction();

                $statement = $pdo->prepare('SELECT pr.id, pr.token_hash, pr.used, (pr.expires_at > NOW()) AS not_expired, u.id AS user_id FROM users u INNER JOIN password_resets pr ON pr.user_id = u.id WHERE u.username = ? ORDER BY pr.created_at DESC, pr.id DESC LIMIT 1 FOR UPDATE');
                $statement->execute([$username]);
                $reset = $statement->fetch();

                $validReset = $reset
                    && (int) $reset['used'] === 0
                    && (int) $reset['not_expired'] === 1
                    && password_verify($code, (string) $reset['token_hash']);

                if (!$validReset) {
                    $pdo->commit();
                    $fieldErrors['code'] = 'The reset code is invalid, expired, or has already been used.';
                } else {
                    $updateUser = $pdo->prepare(
                        'UPDATE users SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?'
                    );
                    $updateUser->execute([password_hash($password, PASSWORD_DEFAULT), (int) $reset['user_id']]);

                    $useCode = $pdo->prepare('UPDATE password_resets SET used = 1 WHERE id = ?');
                    $useCode->execute([(int) $reset['id']]);
                    $pdo->commit();

                    set_flash('success', 'Password reset successful. You can now log in.');
                    redirect('login.php');
                }
            } catch (Throwable $exception) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Password reset error: ' . $exception->getMessage());
                $formErrors[] = 'Password reset is temporarily unavailable. Please try again.';
            }
        }
    }
}

auth_start(
    'Enter reset code',
    'Choose a new password',
    'Use the latest code from the simulated inbox.',
    'Return to<br>your practice.',
    'A fresh password, and your routines right where you left them.'
);
?>
        <?php auth_error_summary($formErrors, $fieldErrors); ?>

        <form class="auth-form" method="post" action="reset_password.php" novalidate>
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

            <div class="field">
                <label for="code">Reset code</label>
                <input id="code" name="code" type="text" value="<?= e($code) ?>" required
                       minlength="8" maxlength="8" autocomplete="one-time-code"
                       inputmode="text" autocapitalize="characters" spellcheck="false"
                       data-required-message="Enter the reset code."
                       data-length-message="The reset code is 8 characters long."
                       <?= isset($fieldErrors['code']) ? 'aria-invalid="true" aria-describedby="code-error"' : '' ?>>
                <?php if (isset($fieldErrors['code'])): ?>
                    <p class="field-error" id="code-error"><?= icon('alert', 'icon-sm') ?> <?= e($fieldErrors['code']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field has-toggle">
                <label for="password">New password</label>
                <div class="field-input">
                    <input id="password" name="password" type="password" minlength="8"
                           autocomplete="new-password" required
                           data-required-message="Choose a new password."
                           <?= isset($fieldErrors['password']) ? 'aria-invalid="true" aria-describedby="password-error"' : '' ?>>
                    <button class="password-toggle" type="button" data-password-toggle
                            data-target="password" aria-controls="password"
                            aria-label="Show new password" aria-pressed="false">
                        <span data-eye-show><?= icon('eye', 'icon-sm') ?></span>
                        <span data-eye-hide hidden><?= icon('eye-off', 'icon-sm') ?></span>
                    </button>
                </div>
                <?php if (isset($fieldErrors['password'])): ?>
                    <p class="field-error" id="password-error"><?= icon('alert', 'icon-sm') ?> <?= e($fieldErrors['password']) ?></p>
                <?php endif; ?>
            </div>

            <div class="field has-toggle">
                <label for="confirm_password">Confirm new password</label>
                <div class="field-input">
                    <input id="confirm_password" name="confirm_password" type="password" minlength="8"
                           autocomplete="new-password" required
                           data-required-message="Re-enter your new password."
                           data-match="password" data-match-message="Passwords do not match."
                           <?= isset($fieldErrors['confirm_password']) ? 'aria-invalid="true" aria-describedby="confirm_password-error"' : '' ?>>
                    <button class="password-toggle" type="button" data-password-toggle
                            data-target="confirm_password" aria-controls="confirm_password"
                            aria-label="Show new password confirmation" aria-pressed="false">
                        <span data-eye-show><?= icon('eye', 'icon-sm') ?></span>
                        <span data-eye-hide hidden><?= icon('eye-off', 'icon-sm') ?></span>
                    </button>
                </div>
                <?php if (isset($fieldErrors['confirm_password'])): ?>
                    <p class="field-error" id="confirm_password-error"><?= icon('alert', 'icon-sm') ?> <?= e($fieldErrors['confirm_password']) ?></p>
                <?php endif; ?>
            </div>

            <button class="btn btn-primary auth-submit" type="submit">Reset password</button>
        </form>

        <p class="auth-alt"><a href="login.php">Back to log in</a></p>
<?php
auth_end();
