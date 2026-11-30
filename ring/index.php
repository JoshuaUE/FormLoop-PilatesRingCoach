<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$device = null;
$loadError = false;
try {
    $device = ring_device_for_user(db(), (int) $_SESSION['user_id']);
} catch (Throwable $exception) {
    error_log('Ring dashboard error: ' . $exception->getMessage());
    $loadError = true;
}

ring_page_header('Ring dashboard', 'dashboard');
?>
    <?php if ($loadError): ?>
        <h1>Ring dashboard</h1>
        <div class="message error" role="alert">The ring dashboard is unavailable. Check that sql/ring.sql was imported into the login database.</div>
    <?php elseif ($device === null): ?>
        <div class="ring-narrow">
            <h1>Ring dashboard</h1>
            <p class="intro">No ring is paired with your account yet. Pair it once, put the key in the firmware, and your squeezes show up here live.</p>
            <a class="button-link" href="settings.php">Pair your ring</a>
        </div>
    <?php else: ?>
        <div id="ring-dashboard" data-live-url="api/live.php" data-buzz-url="api/buzz.php" data-csrf="<?= e(csrf_token()) ?>">
            <header class="ring-header">
                <h1>Ring dashboard</h1>
                <p class="connection" id="connection" role="status">
                    <span class="connection-dot" aria-hidden="true"></span>
                    <span id="connection-text">Waiting for the ring…</span>
                </p>
            </header>

            <section class="ring-top" aria-label="Live ring">
                <figure class="gauge" aria-labelledby="gauge-caption">
                    <svg viewBox="0 0 260 260" role="img" aria-labelledby="gauge-caption" id="gauge">
                        <g id="gauge-tilt">
                            <circle class="gauge-track" cx="130" cy="130" r="96"></circle>
                            <circle class="gauge-fill" id="gauge-fill" cx="130" cy="130" r="96" pathLength="100" stroke-dasharray="0 100" transform="rotate(-90 130 130)"></circle>
                            <line class="gauge-target" id="gauge-target" x1="130" y1="22" x2="130" y2="46" transform="rotate(216 130 130)"></line>
                            <rect class="gauge-pad" x="14" y="112" width="20" height="36" rx="6"></rect>
                            <rect class="gauge-pad" x="226" y="112" width="20" height="36" rx="6"></rect>
                        </g>
                        <text class="gauge-value" id="gauge-value" x="130" y="138" text-anchor="middle">0%</text>
                        <text class="gauge-label" x="130" y="166" text-anchor="middle">squeeze</text>
                    </svg>
                    <figcaption id="gauge-caption">
                        <span id="gauge-caption-text">Squeeze 0%, target <?= (int) $device['target_force'] ?>%</span>
                    </figcaption>
                    <p class="tilt-readout" id="tilt-readout">
                        <span class="status-icon" id="tilt-icon" aria-hidden="true">✓</span>
                        <span id="tilt-text">Tilt 0°, level</span>
                    </p>
                </figure>

                <div class="session-panel">
                    <h2 id="session-heading">This session</h2>
                    <dl class="session-stats" aria-labelledby="session-heading">
                        <div><dt>Reps</dt><dd id="stat-reps">0</dd></div>
                        <div><dt>On target</dt><dd id="stat-target">0</dd></div>
                        <div><dt>Good form</dt><dd id="stat-form">–</dd></div>
                        <div><dt>Peak squeeze</dt><dd id="stat-peak">–</dd></div>
                    </dl>
                    <p class="session-note" id="session-note">A session starts with your first squeeze and ends after 2 minutes of rest.</p>
                    <div class="button-row">
                        <button type="button" id="buzz-button">Buzz ring</button>
                        <a class="button-link quiet" href="settings.php">Target <span id="target-label"><?= (int) $device['target_force'] ?></span>%, tilt limit <span id="tilt-limit-label"><?= (int) $device['tilt_limit'] ?></span>°</a>
                    </div>
                    <p class="buzz-status" id="buzz-status" role="status"></p>
                </div>
            </section>

            <section class="chart-section" aria-labelledby="chart-heading">
                <h2 id="chart-heading">Squeeze, last 30 seconds</h2>
                <div class="chart-wrap" id="chart-wrap">
                    <svg id="force-chart" class="force-chart" role="img" aria-label="Line chart of squeeze force over the last 30 seconds"></svg>
                    <div class="chart-tooltip" id="chart-tooltip" hidden></div>
                </div>
            </section>

            <div class="ring-tables">
                <section aria-labelledby="reps-heading">
                    <h2 id="reps-heading">Latest reps</h2>
                    <div class="table-scroll">
                        <table>
                            <thead>
                            <tr>
                                <th scope="col">Time</th>
                                <th scope="col" class="numeric">Peak</th>
                                <th scope="col" class="numeric">Hold</th>
                                <th scope="col" class="numeric">Tilt</th>
                                <th scope="col">Result</th>
                            </tr>
                            </thead>
                            <tbody id="reps-body">
                            <tr><td colspan="5" class="empty-cell">Squeeze the ring to log your first rep.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section aria-labelledby="history-heading">
                    <h2 id="history-heading">Sessions</h2>
                    <div class="table-scroll">
                        <table>
                            <thead>
                            <tr>
                                <th scope="col">Started</th>
                                <th scope="col" class="numeric">Reps</th>
                                <th scope="col" class="numeric">On target</th>
                                <th scope="col" class="numeric">Good form</th>
                            </tr>
                            </thead>
                            <tbody id="sessions-body">
                            <tr><td colspan="4" class="empty-cell">No sessions yet.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    <?php endif; ?>
<?php
ring_page_footer($device !== null ? ['assets/ring.js'] : []);
