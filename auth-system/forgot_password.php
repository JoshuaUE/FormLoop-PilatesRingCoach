<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$formErrors = [];
$fieldErrors = [];
$message = null;
$username = '';
$genericMessage = 'If that username is registered, a reset code has been sent to the simulated inbox.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formErrors[] = 'Your session token is invalid. Please try again.';
    } elseif ($username === '') {
        $fieldErrors['username'] = 'Enter your username.';
    } else {
        $pdo = null;
        try {
            $pdo = db();
            $findUser = $pdo->prepare('SELECT id FROM users WHERE username = ?');
            $findUser->execute([$username]);
            $user = $findUser->fetch();

            if ($user) {
                $code = strtoupper(bin2hex(random_bytes(4)));
                $pdo->beginTransaction();

                $invalidate = $pdo->prepare('UPDATE password_resets SET used = 1 WHERE user_id = ? AND used = 0');
                $invalidate->execute([(int) $user['id']]);

                $insert = $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))');
                $insert->execute([(int) $user['id'], password_hash($code, PASSWORD_DEFAULT)]);

                $delivery = json_encode([
                    'username' => $username,
                    'code' => $code,
                    'created_at' => date(DATE_ATOM),
                ], JSON_UNESCAPED_SLASHES);
                $written = $delivery !== false
                    && file_put_contents(__DIR__ . '/storage/simulated_inbox.log', $delivery . PHP_EOL, FILE_APPEND | LOCK_EX) !== false;

                if (!$written) {
                    throw new RuntimeException('Could not write to the simulated inbox.');
                }

                $pdo->commit();
            }

            $message = $genericMessage;
        } catch (Throwable $exception) {
            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset request error: ' . $exception->getMessage());
            $message = $genericMessage;
        }
    }
}

auth_start(
    'Forgot password',
    'Reset your password',
    'Enter your username to request a one-time code.',
    'Small steps<br>lead back.',
    'A one-time code keeps your practice and your account in safe hands.'
);
?>
        <?php if ($message !== null): ?>
            <div class="auth-note" role="status">
                <?= icon('check', 'icon-sm') ?>
                <span><?= e($message) ?></span>
            </div>
        <?php endif; ?>

        <?php auth_error_summary($formErrors, $fieldErrors); ?>

        <form class="auth-form" method="post" action="forgot_password.php" novalidate>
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

            <button class="btn btn-primary auth-submit" type="submit">Send reset code</button>
        </form>

        <div class="auth-links">
            <a href="simulated_inbox.php">Open simulated inbox</a>
            <a href="reset_password.php">I have a reset code</a>
            <a href="login.php">Back to log in</a>
        </div>
<?php
auth_end();
