<?php
declare(strict_types=1);

$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
$start = $today->modify('monday this week')->modify('-11 weeks');
$kpis = $flState['kpis'] ?? [
    'completed_sessions' => 0,
    'active_days' => 0,
    'valid_hold_minutes' => 0,
    'completed_reps' => 0,
];
$heatmap = $flState['heatmap'] ?? [];
$dev = $flState['primary_device'] ?? null;
$freshness = $dev['freshness'] ?? ['status' => 'offline', 'label' => 'Not paired'];
$sessions = $flState['sessions'] ?? [];
$latestSession = $sessions[0] ?? null;
$participants = $flState['participants'] ?? [];
$activeParticipant = $flState['active_participant'] ?? null;

$stats = [
    ['Completed sessions', (string) $kpis['completed_sessions'], '', 'ov-kpi-sessions', 'All saved finishes'],
    ['Active days', (string) $kpis['active_days'], '', 'ov-kpi-days', 'Last 12 weeks'],
    ['Valid hold time', (string) $kpis['valid_hold_minutes'], 'min', 'ov-kpi-hold', 'In-range hold total'],
    ['Completed reps', (string) $kpis['completed_reps'], '', 'ov-kpi-reps', 'Validated releases'],
];
?>
<div class="overview">
    <div class="toolbar-strip">
        <div class="toolbar-left">
            <label class="sr-only" for="ov-participant-select">Participant</label>
            <select class="select-pill" id="ov-participant-select" data-participant-switch>
                <?php foreach ($participants as $p): ?>
                    <option value="<?= (int) $p['id'] ?>" <?= ($activeParticipant && (int) $activeParticipant['id'] === (int) $p['id']) ? 'selected' : '' ?>>
                        <?= e($p['display_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="toolbar-right">
            <a class="btn btn-outline btn-sm" href="dashboard.php?page=calibration">
                <?= icon('calibration', 'icon-sm') ?> Calibrate
            </a>
        </div>
    </div>

    <section class="stats" aria-label="Practice summary">
        <?php foreach ($stats as [$label, $value, $unit, $id, $note]): ?>
            <article class="stat">
                <span class="stat-label"><?= e($label) ?></span>
                <strong class="stat-value mono-num"><span id="<?= e($id) ?>"><?= e($value) ?></span><?php if ($unit !== ''): ?> <small><?= e($unit) ?></small><?php endif; ?></strong>
                <small class="stat-note"><?= e($note) ?></small>
            </article>
        <?php endforeach; ?>
    </section>

    <div class="overview-grid" id="overview-deck" role="group" aria-roledescription="carousel"
         aria-label="Overview cards" tabindex="0">
        <section class="panel calendar-panel" aria-labelledby="practice-title">
            <div class="panel-head">
                <div>
                    <h2 id="practice-title">Your practice</h2>
                    <p>Daily session consistency across the last 12 weeks.</p>
                </div>
                <span class="badge">Last 12 weeks</span>
            </div>

            <div class="calendar-wrap">
                <div class="calendar" role="grid" aria-label="Activity calendar for the last 12 weeks">
                    <?php for ($i = 0; $i < 84; $i++):
                        $day = $start->modify('+' . $i . ' days');
                        $iso = $day->format('Y-m-d');
                        $future = $day > $today;
                        $isToday = $iso === $today->format('Y-m-d');
                        $label = $day->format('j F Y');
                        $dayInfo = $heatmap[$iso] ?? null;
                        $cnt = $dayInfo ? (int) $dayInfo['sessions'] : 0;
                        $reps = $dayInfo ? (int) $dayInfo['reps'] : 0;
                        $levelClass = $cnt >= 2 ? ' is-full' : ($cnt === 1 ? ' is-some' : '');
                        $stateText = $future ? 'upcoming day' : ($cnt > 0 ? "{$cnt} session(s), {$reps} reps" : 'no sessions recorded');
                        ?>
                        <button class="day<?= $future ? ' is-future' : '' ?><?= $isToday ? ' is-today' : '' ?><?= $levelClass ?>"
                                type="button"
                                <?= $future ? 'disabled' : '' ?>
                                tabindex="<?= $isToday ? '0' : '-1' ?>"
                                role="gridcell"
                                aria-label="<?= e($label) ?>: <?= e($stateText) ?>"
                                data-date="<?= e($day->format('F j, Y')) ?>"
                                data-sessions="<?= $cnt ?>"
                                data-reps="<?= $reps ?>"
                                data-state="<?= $isToday ? 'today' : ($future ? 'future' : ($cnt > 0 ? 'active' : 'empty')) ?>"></button>
                    <?php endfor; ?>
                </div>
                <div class="calendar-footer">
                    <span id="day-detail" role="status" aria-live="polite">
                        <?= (int) $kpis['active_days'] ?> active day<?= ((int) $kpis['active_days']) === 1 ? '' : 's' ?> · Select any day to inspect.
                    </span>
                    <span class="legend" aria-label="Activity scale">
                        <span class="legend-label">Less</span>
                        <i class="legend-swatch is-empty" aria-hidden="true"></i>
                        <i class="legend-swatch is-some" aria-hidden="true"></i>
                        <i class="legend-swatch is-full" aria-hidden="true"></i>
                        <span class="legend-label">More</span>
                    </span>
                </div>
            </div>
        </section>

        <section class="panel ring-panel" aria-labelledby="ring-title">
            <div class="panel-head">
                <div>
                    <h2 id="ring-title">Ring telemetry</h2>
                    <p><?= $dev ? e($dev['name']) . ' · ESP32-CAM' : 'Pair your ESP32-CAM over Wi-Fi' ?></p>
                </div>
                <span class="badge is-<?= e($freshness['status']) ?>" id="ov-ring-status-pill"><?= e($freshness['status'] === 'online' ? 'Live' : ($freshness['status'] === 'stale' ? 'Stale' : 'Offline')) ?></span>
            </div>

            <?php if ($dev !== null):
                $ovTofOk = ((int) ($dev['live_tof_ok'] ?? 1)) === 1 && !in_array('tof_missing', $dev['live_causes'] ?? [], true);
                $ovImuOk = ((int) ($dev['live_imu_ok'] ?? 1)) === 1 && !in_array('imu_missing', $dev['live_causes'] ?? [], true);
                ?>
                <div class="mini-sensor-grid" id="ov-sensor-grid">
                    <div class="mini-sensor">
                        <span class="mini-sensor-lbl">Squeeze</span>
                        <strong class="mono-num" id="ov-fsr"><?= e(number_format((float) $dev['live_fsr_pct'], 0)) ?>%</strong>
                        <small>FSR402</small>
                    </div>
                    <div class="mini-sensor">
                        <span class="mini-sensor-lbl">Compress</span>
                        <strong class="mono-num" id="ov-tof"><?= $ovTofOk ? ((int) $dev['live_tof_mm'] . ' mm') : '—' ?></strong>
                        <small>HC-SR04</small>
                    </div>
                    <div class="mini-sensor">
                        <span class="mini-sensor-lbl">Tilt</span>
                        <strong class="mono-num" id="ov-tilt"><?= $ovImuOk ? e(number_format((float) $dev['live_tilt_deg'], 1)) . '°' : '—' ?></strong>
                        <small>MPU-6050</small>
                    </div>
                </div>
                <div class="ring-foot-link">
                    <span class="mono-num muted-xs">State: <strong id="ov-live-state"><?= e($dev['live_state']) ?></strong></span>
                    <a class="text-link" href="dashboard.php?page=device">Manage ring <?= icon('arrow-up-right', 'icon-sm') ?></a>
                </div>
            <?php else: ?>
                <div class="ring-body">
                    <div class="ring-visual" aria-hidden="true"><span></span></div>
                    <h3>Connect your ESP32-CAM</h3>
                    <p>Generate a Wi-Fi device token so your ring streams sensors and saves sessions.</p>
                    <a class="text-link" href="dashboard.php?page=device">Pair ring now <?= icon('arrow-up-right', 'icon-sm') ?></a>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel recent-panel" aria-labelledby="recent-title">
            <div class="panel-head">
                <div>
                    <h2 id="recent-title">Latest session</h2>
                    <p>Most recent completed or interrupted hold set.</p>
                </div>
                <a class="text-link" href="dashboard.php?page=sessions">All history</a>
            </div>
            <?php if ($latestSession !== null): ?>
                <div class="recent-session-card">
                    <div class="recent-session-main">
                        <strong><?= e($latestSession['routine_name_snapshot']) ?></strong>
                        <small class="mono-num">
                            <?= e(substr((string) $latestSession['started_at'], 0, 16)) ?> ·
                            <?= (int) $latestSession['completed_reps'] ?>/<?= (int) $latestSession['planned_reps'] ?> reps ·
                            <?= e(number_format(((int) $latestSession['valid_hold_ms']) / 1000, 1)) ?>s valid
                        </small>
                    </div>
                    <span class="badge is-<?= $latestSession['status'] === 'completed' ? 'online' : 'stale' ?>">
                        <?= e(ucfirst(str_replace('_', ' ', (string) $latestSession['status']))) ?>
                    </span>
                </div>
            <?php else: ?>
                <div class="recent-empty">
                    <span class="recent-icon" aria-hidden="true"><?= icon('clock', '', 24) ?></span>
                    <div>
                        <h3>Your story starts with one session</h3>
                        <p>Completed and interrupted workouts will appear here.</p>
                    </div>
                    <a class="btn btn-outline btn-sm" href="dashboard.php?page=workout">Start</a>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="deck-controls">
        <button class="deck-arrow" type="button" data-deck-prev aria-label="Previous overview card"><?= icon('chevron-left', 'icon-sm') ?></button>
        <div class="deck-dots" aria-label="Choose overview card">
            <button class="deck-dot is-active" type="button" data-deck-dot="0" aria-label="Show practice card" aria-pressed="true"></button>
            <button class="deck-dot" type="button" data-deck-dot="1" aria-label="Show ring card" aria-pressed="false"></button>
            <button class="deck-dot" type="button" data-deck-dot="2" aria-label="Show recent sessions card" aria-pressed="false"></button>
        </div>
        <button class="deck-arrow" type="button" data-deck-next aria-label="Next overview card"><?= icon('chevron-right', 'icon-sm') ?></button>
    </div>
</div>
