<?php
declare(strict_types=1);

$today = fl_manila_today();
$start = fl_window_start();
$kpis = $flState['kpis'];
$heatmap = $flState['heatmap'] ?? [];
$dev = $flState['primary_device'] ?? null;
$freshness = $dev['freshness'] ?? ['status' => 'offline', 'label' => 'Ring not connected yet'];
$latest = $flState['latest_counted_session'] ?? null;
$participants = $flState['participants'] ?? [];
$activeParticipant = $flState['active_participant'] ?? null;
$stats = $insights['stats'] ?? ['streak' => 0, 'active_days_28' => 0];
$rec = $insights['recommendation'] ?? ['routine' => null, 'reasons' => [], 'gate' => null, 'tip' => ''];
$recRoutine = $rec['routine'];
$hasActivity = $heatmap !== [];
$weekStart = $today->modify('monday this week');

$kpiTiles = [
    ['Sets', (string) $kpis['sessions'], '', 'With at least one rep'],
    ['Full sets', (string) $kpis['full_sets'], '', 'Every planned rep'],
    ['Reps', (string) $kpis['completed_reps'], '', 'Across all sets'],
    ['Hold time', (string) $kpis['valid_hold_minutes'], 'min', 'In good form'],
];
?>
<div class="page-grid overview-v2">
    <section class="panel quickstart" aria-labelledby="qs-title">
        <p class="panel-kicker">Recommended for you</p>
        <?php if ($recRoutine !== null): ?>
            <h2 id="qs-title"><?= e($recRoutine['name']) ?></h2>
            <p class="qs-meta">
                <span><?= (int) $recRoutine['reps'] ?> reps, <?= (int) $recRoutine['hold_seconds'] ?> s hold</span>
                <span class="badge <?= !empty($recRoutine['is_calibrated']) ? 'is-online' : 'is-stale' ?>">
                    <?= !empty($recRoutine['is_calibrated']) ? 'Calibrated' : 'Needs calibration' ?>
                </span>
            </p>
            <p class="qs-reason"><?= e($rec['reasons'][0] ?? '') ?></p>
            <div class="btn-row">
                <?php if ($rec['gate'] === 'pair'): ?>
                    <a class="btn btn-primary" href="dashboard.php?page=device"><?= icon('wifi', 'icon-sm') ?> <span class="lbl-long">Pair your ring</span><span class="lbl-short">Pair ring</span></a>
                <?php elseif ($rec['gate'] === 'calibrate'): ?>
                    <a class="btn btn-primary" href="dashboard.php?page=calibration&routine_id=<?= (int) $recRoutine['id'] ?>"><?= icon('calibration', 'icon-sm') ?> <span class="lbl-long">Calibrate this routine</span><span class="lbl-short">Calibrate</span></a>
                <?php else: ?>
                    <a class="btn btn-primary" href="dashboard.php?page=workout&routine_id=<?= (int) $recRoutine['id'] ?>"><?= icon('play', 'icon-sm') ?> <span class="lbl-long">Start workout</span><span class="lbl-short">Start</span></a>
                <?php endif; ?>
                <a class="btn btn-ghost" href="dashboard.php?page=routines&tab=for_you">Why this?</a>
            </div>
        <?php else: ?>
            <h2 id="qs-title">Create your first routine</h2>
            <p class="qs-reason">Routines set your reps, hold time, and form limits.</p>
            <div class="btn-row"><a class="btn btn-primary" href="dashboard.php?page=routines&tab=library"><?= icon('plus', 'icon-sm') ?> Add a routine</a></div>
        <?php endif; ?>
    </section>

    <section class="panel telemetry" aria-labelledby="tele-title">
        <div class="panel-head">
            <h2 id="tele-title">Your ring</h2>
            <span class="badge is-<?= e($freshness['status']) ?>" id="ov-ring-status-pill"><?= e($freshness['status'] === 'online' ? 'Live' : ($freshness['status'] === 'stale' ? 'Quiet' : 'Offline')) ?></span>
        </div>
        <?php if ($dev !== null):
            $ovTofOk = ((int) ($dev['live_tof_ok'] ?? 1)) === 1 && !in_array('tof_missing', $dev['live_causes'] ?? [], true);
            $ovImuOk = ((int) ($dev['live_imu_ok'] ?? 1)) === 1 && !in_array('imu_missing', $dev['live_causes'] ?? [], true);
            ?>
            <div class="mini-sensor-grid" id="ov-sensor-grid">
                <div class="mini-sensor">
                    <span class="mini-sensor-lbl">Touch</span>
                    <strong id="ov-fsr"><?= (float) $dev['live_fsr_pct'] >= 50 ? 'On' : 'Off' ?></strong>
                </div>
                <div class="mini-sensor">
                    <span class="mini-sensor-lbl">Compression</span>
                    <strong class="mono-num" id="ov-tof"><?= $ovTofOk ? ((int) $dev['live_tof_mm'] . ' mm') : '—' ?></strong>
                </div>
                <div class="mini-sensor">
                    <span class="mini-sensor-lbl">Tilt</span>
                    <strong class="mono-num" id="ov-tilt"><?= $ovImuOk ? e(number_format((float) $dev['live_tilt_deg'], 1)) . '°' : '—' ?></strong>
                </div>
            </div>
            <div class="ring-foot-link">
                <span>State: <strong id="ov-live-state"><?= e(fl_state_label($dev['live_state'])) ?></strong></span>
                <?php require __DIR__ . '/hardware_popover.php'; ?>
            </div>
        <?php else: ?>
            <p class="panel-copy">Pair your ring over Wi-Fi to see live touch, compression, and tilt.</p>
            <a class="text-link" href="dashboard.php?page=device">Pair your ring <?= icon('arrow-up-right', 'icon-sm') ?></a>
        <?php endif; ?>
    </section>

    <div class="tabs ov-tabs" role="tablist" aria-label="Overview sections">
        <button class="tab" type="button" role="tab" id="ov-tab-week" aria-selected="true" aria-controls="ov-panel-week" tabindex="0">This week</button>
        <button class="tab" type="button" role="tab" id="ov-tab-latest" aria-selected="false" aria-controls="ov-panel-latest" tabindex="-1">Latest</button>
        <button class="tab" type="button" role="tab" id="ov-tab-summary" aria-selected="false" aria-controls="ov-panel-summary" tabindex="-1">Summary</button>
    </div>

    <section class="panel activity ov-pane" role="tabpanel" id="ov-panel-week" aria-labelledby="ov-tab-week">
        <div class="panel-head">
            <h2>Activity</h2>
            <?php if ((int) $stats['streak'] > 0): ?>
                <span class="streak-chip"><?= icon('flame', 'icon-sm') ?> <?= (int) $stats['streak'] ?>-day streak</span>
            <?php endif; ?>
        </div>

        <ol class="week-strip<?= $hasActivity ? '' : ' is-empty' ?>" aria-label="This week">
            <?php for ($d = 0; $d < 7; $d++):
                $day = $weekStart->modify("+{$d} days");
                $iso = $day->format('Y-m-d');
                $info = $heatmap[$iso] ?? null;
                $isToday = $iso === $today->format('Y-m-d');
                $future = $day > $today;
                ?>
                <li class="week-day<?= $info ? ' is-done' : '' ?><?= $isToday ? ' is-today' : '' ?><?= $future ? ' is-future' : '' ?>">
                    <span class="week-day-name"><?= e($day->format('D')) ?></span>
                    <span class="week-day-dot" aria-hidden="true"><?= $info ? icon('check', 'icon-sm') : '' ?></span>
                    <span class="sr-only"><?= $info ? (int) $info['sessions'] . ' sets, ' . (int) $info['reps'] . ' reps' : ($future ? 'upcoming' : 'no sets') ?></span>
                </li>
            <?php endfor; ?>
        </ol>

        <?php if (!$hasActivity): ?>
            <p class="activity-empty">Finish your first full set to start your streak.</p>
        <?php else: ?>
            <div class="calendar-wrap heatmap-desktop">
                <div class="calendar" role="grid" aria-label="Activity for the last 12 weeks">
                    <?php for ($i = 0; $i < 84; $i++):
                        $day = $start->modify('+' . $i . ' days');
                        $iso = $day->format('Y-m-d');
                        $future = $day > $today;
                        $isToday = $iso === $today->format('Y-m-d');
                        $dayInfo = $heatmap[$iso] ?? null;
                        $cnt = $dayInfo ? (int) $dayInfo['sessions'] : 0;
                        $reps = $dayInfo ? (int) $dayInfo['reps'] : 0;
                        $levelClass = $cnt >= 2 ? ' is-full' : ($cnt === 1 ? ' is-some' : '');
                        $stateText = $future ? 'upcoming day' : ($cnt > 0 ? "{$cnt} set(s), {$reps} reps" : 'no sets');
                        ?>
                        <button class="day<?= $future ? ' is-future' : '' ?><?= $isToday ? ' is-today' : '' ?><?= $levelClass ?>"
                                type="button" <?= $future ? 'disabled' : '' ?>
                                tabindex="<?= $isToday ? '0' : '-1' ?>" role="gridcell"
                                aria-label="<?= e($day->format('j F Y')) ?>: <?= e($stateText) ?>"
                                data-date="<?= e($day->format('F j, Y')) ?>"
                                data-sessions="<?= $cnt ?>" data-reps="<?= $reps ?>"
                                data-state="<?= $isToday ? 'today' : ($future ? 'future' : ($cnt > 0 ? 'active' : 'empty')) ?>"></button>
                    <?php endfor; ?>
                </div>
                <p class="calendar-footer" id="day-detail" role="status" aria-live="polite">
                    <?= (int) $kpis['active_days'] ?> active day<?= ((int) $kpis['active_days']) === 1 ? '' : 's' ?> in 12 weeks. Select a day for details.
                </p>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel latest ov-pane" role="tabpanel" id="ov-panel-latest" aria-labelledby="ov-tab-latest" hidden>
        <div class="panel-head">
            <h2>Latest set</h2>
            <a class="text-link" href="dashboard.php?page=progress&tab=history">All sets</a>
        </div>
        <?php if ($latest !== null): ?>
            <div class="latest-body">
                <strong class="latest-name"><?= e($latest['routine_name_snapshot']) ?></strong>
                <span class="latest-stats"><?= (int) $latest['completed_reps'] ?> of <?= (int) $latest['planned_reps'] ?> reps, <?= e(number_format(((int) $latest['valid_hold_ms']) / 1000, 1)) ?> s held in good form</span>
                <small class="latest-date"><?= e((new DateTimeImmutable((string) $latest['started_at']))->format('D j M, g:i a')) ?></small>
                <span class="badge <?= $latest['status'] === 'completed' ? 'is-online' : 'is-stale' ?>"><?= $latest['status'] === 'completed' ? 'Completed' : 'Stopped early' ?></span>
            </div>
        <?php else: ?>
            <p class="panel-copy">No sets yet. Your most recent set will show here.</p>
        <?php endif; ?>
    </section>

    <section class="panel summary ov-pane" role="tabpanel" id="ov-panel-summary" aria-labelledby="ov-tab-summary" hidden>
        <h2 class="sr-only">Summary</h2>
        <div class="kpi-grid">
            <?php foreach ($kpiTiles as [$label, $value, $unit, $note]): ?>
                <div class="kpi">
                    <span class="kpi-label"><?= e($label) ?></span>
                    <strong class="kpi-value mono-num"><?= e($value) ?><?php if ($unit !== ''): ?> <small><?= e($unit) ?></small><?php endif; ?></strong>
                    <small class="kpi-note"><?= e($note) ?></small>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>
