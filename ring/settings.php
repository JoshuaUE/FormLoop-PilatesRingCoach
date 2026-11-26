<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$userId = (int) $_SESSION['user_id'];
$errors = [];
$device = null;

try {
    $pdo = db();
    $device = ring_device_for_user($pdo, $userId);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
            $errors[] = 'Your session token is invalid. Please try again.';
        } elseif (($_POST['action'] ?? '') === 'pair') {
            // Shown once on the next page load, then forgotten.
            $_SESSION['ring_new_key'] = ring_pair($pdo, $userId);
            redirect('settings.php');
        } elseif (($_POST['action'] ?? '') === 'save' && $device !== null) {
            $target = filter_var($_POST['target_force'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 10, 'max_range' => 100]]);
            $tilt = filter_var($_POST['tilt_limit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 5, 'max_range' => 45]]);
            if ($target === false) {
                $errors[] = 'Target squeeze must be a whole number from 10 to 100.';
            }
            if ($tilt === false) {
                $errors[] = 'Tilt limit must be a whole number from 5 to 45.';
            }
            if ($errors === []) {
                ring_update_settings($pdo, (int) $device['id'], $target, $tilt);
                set_flash('success', 'Settings saved. The ring picks them up within a second.');
                redirect('settings.php');
            }
        }
    }
} catch (Throwable $exception) {
    error_log('Ring settings error: ' . $exception->getMessage());
    $errors[] = 'Ring settings are unavailable. Check that sql/ring.sql was imported into the login database.';
}

$newKey = $_SESSION['ring_new_key'] ?? null;
unset($_SESSION['ring_new_key']);
$flash = get_flash();
$ingestPath = dirname($_SERVER['SCRIPT_NAME']) . '/api/ingest.php';

ring_page_header('Ring settings', 'settings');
?>
    <div class="ring-narrow">
        <h1>Ring settings</h1>

        <?php if ($flash !== null): ?>
            <div class="message <?= e($flash['type'] ?? 'success') ?>" role="status"><?= e($flash['message'] ?? '') ?></div>
        <?php endif; ?>
        <?php foreach ($errors as $error): ?>
            <div class="message error" role="alert"><?= e($error) ?></div>
        <?php endforeach; ?>

        <?php if ($newKey !== null): ?>
            <section class="key-panel" aria-labelledby="key-heading">
                <h2 id="key-heading">Your ring's device key</h2>
                <p>Copy this into <code>config.h</code> in the ring firmware. It is shown only once; if you lose it, pair again to get a new one.</p>
                <pre class="key-value"><code>#define DEVICE_KEY "<?= e($newKey) ?>"</code></pre>
                <p>Set the server address in the same file. Use your laptop's Wi-Fi IP address (run <code>ipconfig</code> and look for IPv4 Address), not <code>localhost</code>:</p>
                <pre class="key-value"><code>#define SERVER_URL "http://192.168.x.x<?= e($ingestPath) ?>"</code></pre>
            </section>
        <?php endif; ?>

        <?php if ($device === null && $newKey === null): ?>
            <p class="intro">Pair your ring to start sending squeeze, tilt and rep data to your dashboard.</p>
            <form method="post" action="settings.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="pair">
                <button type="submit">Pair ring</button>
            </form>
        <?php elseif ($device !== null): ?>
            <section aria-labelledby="coaching-heading">
                <h2 id="coaching-heading">Coaching</h2>
                <form method="post" action="settings.php" class="settings-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="save">

                    <label for="target_force">Target squeeze (%)</label>
                    <input id="target_force" name="target_force" type="number" min="10" max="100" step="1" value="<?= (int) $device['target_force'] ?>" required>
                    <p class="hint">The ring buzzes when a squeeze reaches this level, and the rep counts as on target.</p>

                    <label for="tilt_limit">Tilt limit (degrees)</label>
                    <input id="tilt_limit" name="tilt_limit" type="number" min="5" max="45" step="1" value="<?= (int) $device['tilt_limit'] ?>" required>
                    <p class="hint">A rep where the ring tilts more than this is flagged for form.</p>

                    <button type="submit">Save settings</button>
                </form>
            </section>

            <section class="repair" aria-labelledby="pair-heading">
                <h2 id="pair-heading">Device key</h2>
                <p>Lost the key, or setting up a new ring? Pairing again makes a new key and the old one stops working.</p>
                <form method="post" action="settings.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="pair">
                    <button type="submit" class="secondary">Pair again</button>
                </form>
            </section>
        <?php endif; ?>
    </div>
<?php
ring_page_footer();
