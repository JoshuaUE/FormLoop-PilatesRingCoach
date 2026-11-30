<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$username = trim((string) ($_GET['username'] ?? ''));
$latestMessage = null;

if ($username !== '') {
    $inboxPath = __DIR__ . '/storage/simulated_inbox.log';
    if (is_readable($inboxPath)) {
        $lines = file($inboxPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines !== false) {
            foreach (array_reverse($lines) as $line) {
                $message = json_decode($line, true);
                if (is_array($message) && isset($message['username']) && hash_equals((string) $message['username'], $username)) {
                    $latestMessage = $message;
                    break;
                }
            }
        }
    }
}

auth_start(
    'Simulated inbox',
    'Reset-code delivery',
    'This lab page stands in for the account owner’s email inbox.',
    'A peek<br>behind the scenes.',
    'A simulated inbox stands in for email while you explore the password reset flow.'
);
?>
        <form class="auth-form" method="get" action="simulated_inbox.php" novalidate>
            <div class="field">
                <label for="username">Username</label>
                <input id="username" name="username" type="text" value="<?= e($username) ?>" required
                       maxlength="50" autocomplete="username" spellcheck="false"
                       data-required-message="Enter the username to check.">
            </div>

            <button class="btn btn-primary auth-submit" type="submit">Check inbox</button>
        </form>

        <?php if ($username !== '' && $latestMessage === null): ?>
            <div class="auth-note is-neutral" role="status">
                <?= icon('alert', 'icon-sm') ?>
                <span>No reset message was found for that username.</span>
            </div>
        <?php elseif ($latestMessage !== null): ?>
            <section class="inbox-message" aria-label="Latest reset message">
                <p><strong>To:</strong> <?= e($latestMessage['username'] ?? '') ?></p>
                <p>Your password reset code is:</p>
                <div class="reset-code"><?= e($latestMessage['code'] ?? '') ?></div>
                <p class="fine-print">This code expires 10 minutes after it was requested and can be used once.</p>
                <a class="btn btn-outline" href="reset_password.php?username=<?= e(rawurlencode($username)) ?>">Use this code</a>
            </section>
        <?php endif; ?>

        <div class="auth-links">
            <a href="forgot_password.php">Request another code</a>
            <a href="login.php">Back to log in</a>
        </div>
<?php
auth_end();
