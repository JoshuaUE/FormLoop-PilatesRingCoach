<?php
declare(strict_types=1);

$participants = $flState['participants'] ?? [];
$activeParticipant = $flState['active_participant'] ?? null;
$routines = $flState['routines'] ?? [];
$devices = $flState['devices'] ?? [];
$primaryDevice = $flState['primary_device'] ?? null;
$activeCalibration = $flState['active_calibration'] ?? null;
$sessions = $flState['sessions'] ?? [];
$latestCommand = $flState['latest_command'] ?? null;
$calibrations = $flState['calibrations'] ?? [];

$freshness = $primaryDevice['freshness'] ?? ['status' => 'offline', 'label' => 'Not paired'];
$selectedRoutine = $routines[0] ?? null;
$requestedRoutineId = isset($_GET['routine_id']) ? (int) $_GET['routine_id'] : 0;
if ($requestedRoutineId > 0) {
    foreach ($routines as $routine) {
        if ((int) $routine['id'] === $requestedRoutineId) {
            $selectedRoutine = $routine;
            break;
        }
    }
}
$activeCalibration = null;
foreach ($calibrations as $calibration) {
    if ($activeParticipant && (int) $calibration['participant_id'] === (int) $activeParticipant['id']
        && $selectedRoutine && (int) ($calibration['routine_id'] ?? 0) === (int) $selectedRoutine['id']) {
        $activeCalibration = $calibration;
        break;
    }
}
?>
<div class="page-body">
<?php if ($page === 'workout'): ?>
    <section class="panel workspace-panel workout-hud" aria-label="Live workout controller">
        <div class="hud-top-bar">
            <div class="hud-selectors">
                <label class="sr-only" for="wk-participant">Participant</label>
                <select class="select-pill" id="wk-participant" data-participant-switch>
                    <?php foreach ($participants as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= ($activeParticipant && (int) $activeParticipant['id'] === (int) $p['id']) ? 'selected' : '' ?>>
                            <?= e($p['display_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label class="sr-only" for="wk-routine">Routine</label>
                <select class="select-pill" id="wk-routine">
                    <?php foreach ($routines as $r): ?>
                        <option value="<?= (int) $r['id'] ?>" <?= $selectedRoutine && (int) $selectedRoutine['id'] === (int) $r['id'] ? 'selected' : '' ?>>
                            <?= e($r['name']) ?> · <?= !empty($r['is_calibrated']) ? '✓ Calibrated' : 'Uncalibrated' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="hud-actions">
                <button class="btn btn-primary btn-sm" id="wk-start-btn" type="button" <?= !$activeCalibration ? 'disabled' : '' ?>>
                    <?= icon('play', 'icon-sm') ?>
                    <span>Send &amp; Start</span>
                </button>
                <button class="btn btn-outline btn-sm" id="wk-stop-btn" type="button" hidden>
                    <?= icon('stop', 'icon-sm') ?>
                    <span>Stop</span>
                </button>
            </div>
        </div>

        <div class="hud-hero">
            <div class="hud-state-pill is-idle" id="wk-state-pill">
                <?= icon('pulse', 'icon-xs') ?>
                <span id="wk-state-label"><?= e($primaryDevice['live_state'] ?? 'IDLE') ?></span>
            </div>

            <div class="hud-gauge-wrap">
                <svg class="hud-gauge" viewBox="0 0 160 160" aria-hidden="true">
                    <circle class="gauge-track" cx="80" cy="80" r="68"></circle>
                    <circle class="gauge-fill" id="wk-gauge-circle" cx="80" cy="80" r="68"
                            stroke-dasharray="427.25" stroke-dashoffset="427.25"></circle>
                    <ellipse class="gauge-ring-shape" id="wk-ring-ellipse" cx="80" cy="80" rx="40" ry="46"></ellipse>
                </svg>
                <div class="hud-gauge-center">
                    <strong class="hud-timer mono-num" id="wk-timer">0.0<small>s</small></strong>
                    <span class="hud-target mono-num" id="wk-target">TARGET <?= $selectedRoutine ? (int) $selectedRoutine['hold_seconds'] : 5 ?>.0s</span>
                    <span class="hud-rep" id="wk-rep">Rep 0 of <?= $selectedRoutine ? (int) $selectedRoutine['reps'] : 5 ?></span>
                </div>
            </div>

            <p class="hud-guidance" id="wk-guidance">
                <?php if (!$primaryDevice): ?>
                    Pair your ESP32-CAM in <a class="text-link" href="dashboard.php?page=device">Your ring</a>, then press <strong>Send &amp; Start</strong>.
                <?php elseif (!$activeCalibration): ?>
                    <strong>Calibrate this exercise before starting.</strong>
                    <a class="text-link" id="wk-calibrate-link" href="dashboard.php?page=calibration&routine_id=<?= $selectedRoutine ? (int) $selectedRoutine['id'] : 0 ?>">Calibrate this exercise</a>
                <?php else: ?>
                    Calibration v<?= (int) $activeCalibration['version'] ?> active · Hold timer advances only while all 3 sensors stay in range.
                <?php endif; ?>
            </p>
            <?php if ($selectedRoutine && !empty($selectedRoutine['posture_cue'])): ?>
                <p class="hud-guidance" id="wk-posture-cue"><?= e($selectedRoutine['posture_cue']) ?></p>
            <?php endif; ?>
        </div>

        <div class="sensor-trio">
            <article class="sensor-tile" id="wk-tile-fsr">
                <div class="sensor-tile-head">
                    <span class="sensor-name">Squeeze</span>
                    <span class="sensor-status is-neutral" id="wk-fsr-status"><?= icon('check', 'icon-xs') ?> <span>Ready</span></span>
                </div>
                <strong class="sensor-val mono-num" id="wk-fsr-val">0%</strong>
                <div class="sensor-bar"><span id="wk-fsr-bar" style="width: 0%"></span></div>
                <small class="sensor-range mono-num" id="wk-fsr-range">
                    <?= $selectedRoutine ? (int) $selectedRoutine['fsr_min_pct'] : 25 ?>–<?= $selectedRoutine ? (int) $selectedRoutine['fsr_max_pct'] : 85 ?>% · FSR402
                </small>
            </article>

            <article class="sensor-tile" id="wk-tile-tof">
                <div class="sensor-tile-head">
                    <span class="sensor-name">Compress</span>
                    <span class="sensor-status is-neutral" id="wk-tof-status"><?= icon('check', 'icon-xs') ?> <span>Ready</span></span>
                </div>
                <strong class="sensor-val mono-num" id="wk-tof-val">0 mm</strong>
                <div class="sensor-bar"><span id="wk-tof-bar" style="width: 0%"></span></div>
                <small class="sensor-range mono-num" id="wk-tof-range">
                    <?= $selectedRoutine ? (int) $selectedRoutine['tof_min_mm'] : 165 ?>–<?= $selectedRoutine ? (int) $selectedRoutine['tof_max_mm'] : 245 ?> mm · HC-SR04
                </small>
            </article>

            <article class="sensor-tile" id="wk-tile-imu">
                <div class="sensor-tile-head">
                    <span class="sensor-name">Tilt</span>
                    <span class="sensor-status is-neutral" id="wk-imu-status"><?= icon('check', 'icon-xs') ?> <span>Ready</span></span>
                </div>
                <strong class="sensor-val mono-num" id="wk-imu-val">0.0°</strong>
                <div class="sensor-bar"><span id="wk-imu-bar" style="width: 0%"></span></div>
                <small class="sensor-range mono-num" id="wk-imu-range">
                    ±<?= $selectedRoutine ? e((string) $selectedRoutine['tilt_max_deg']) : '15.0' ?>° · IMU
                </small>
            </article>
        </div>

        <p class="panel-note cue-legend">
            <?= icon('shield', 'icon-sm') ?>
            <span><strong>Motor cues:</strong> 1 short = Squeeze · 2 short = Compression · 1 long = Tilt · Hold pauses automatically on any violation.</span>
        </p>
    </section>

<?php elseif ($page === 'routines'): ?>
    <section class="panel workspace-panel routines-view" aria-label="Routine manager">
        <div class="hud-top-bar">
            <div class="hud-selectors">
                <label class="sr-only" for="rt-select">Choose routine</label>
                <select class="select-pill" id="rt-select">
                    <?php foreach ($routines as $r): ?>
                        <option value="<?= (int) $r['id'] ?>">
                            <?= e($r['name']) ?> · v<?= (int) $r['version'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="badge" id="rt-level-badge"><?= $selectedRoutine ? e($selectedRoutine['level_label']) : 'Beginner' ?></span>
            </div>

            <div class="hud-actions">
                <?php if ($selectedRoutine): ?>
                    <a class="btn btn-outline btn-sm" id="rt-calibrate-btn" href="dashboard.php?page=calibration&routine_id=<?= (int) $selectedRoutine['id'] ?>">
                        <?= icon('calibration', 'icon-sm') ?> <span><?= !empty($selectedRoutine['is_calibrated']) ? 'Recalibrate' : 'Calibrate' ?></span>
                    </a>
                <?php endif; ?>
                <button class="btn btn-outline btn-sm" id="rt-new-btn" type="button">
                    <?= icon('plus', 'icon-sm') ?> <span>New</span>
                </button>
                <div class="dropdown-wrap">
                    <button class="icon-btn" id="rt-more-btn" type="button" aria-expanded="false" aria-controls="rt-more-menu" aria-label="Routine actions">
                        <?= icon('more', 'icon-sm') ?>
                    </button>
                    <div class="popover-menu" id="rt-more-menu" hidden>
                        <button class="menu-link" id="rt-edit-btn" type="button"><?= icon('edit', 'icon-sm') ?> Edit routine</button>
                        <button class="menu-link" id="rt-sync-btn" type="button"><?= icon('wifi', 'icon-sm') ?> Sync to ring</button>
                        <button class="menu-link is-danger-text" id="rt-delete-btn" type="button"><?= icon('trash', 'icon-sm') ?> Delete / archive</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="routine-card-body">
            <div class="routine-summary-head">
                <div>
                    <h2 id="rt-title"><?= $selectedRoutine ? e($selectedRoutine['name']) : 'No routines' ?></h2>
                    <p id="rt-desc"><?= $selectedRoutine ? e($selectedRoutine['description'] ?: 'Guided stationary Pilates ring squeeze.') : '' ?></p>
                    <p id="rt-posture-cue"><?= $selectedRoutine ? e($selectedRoutine['posture_cue'] ?: '') : '' ?></p>
                </div>
                <div>
                    <span class="badge" id="rt-zone-badge"><?= $selectedRoutine ? e($selectedRoutine['body_zone']) : 'Hands' ?></span>
                    <span class="badge mono-num" id="rt-calibration-badge"><?= $selectedRoutine && !empty($selectedRoutine['is_calibrated']) ? 'Calibrated' : 'Needs calibration' ?></span>
                    <span class="badge mono-num" id="rt-version-pill">v<?= $selectedRoutine ? (int) $selectedRoutine['version'] : 1 ?></span>
                </div>
            </div>

            <div class="cadence-block">
                <div class="cadence-labels mono-num">
                    <span id="rt-cadence-hold">Hold: <strong><?= $selectedRoutine ? (int) $selectedRoutine['hold_seconds'] : 5 ?>s</strong></span>
                    <span id="rt-cadence-reps"><?= $selectedRoutine ? (int) $selectedRoutine['reps'] : 5 ?> repetitions</span>
                    <span id="rt-cadence-rest">Recovery: <strong><?= $selectedRoutine ? (int) $selectedRoutine['recovery_seconds'] : 4 ?>s</strong></span>
                </div>
                <div class="cadence-bar" aria-hidden="true">
                    <span class="cadence-hold-seg" id="rt-cadence-bar" style="width: 55%"></span>
                </div>
            </div>

            <div class="sensor-trio">
                <article class="sensor-tile">
                    <div class="sensor-tile-head">
                        <span class="sensor-name">Squeeze</span>
                        <span class="badge">FSR402</span>
                    </div>
                    <strong class="sensor-val mono-num" id="rt-fsr-val">
                        <?= $selectedRoutine ? (int) $selectedRoutine['fsr_min_pct'] . '–' . (int) $selectedRoutine['fsr_max_pct'] . '%' : '25–85%' ?>
                    </strong>
                    <small class="sensor-range">Contact span</small>
                </article>
                <article class="sensor-tile">
                    <div class="sensor-tile-head">
                        <span class="sensor-name">Compress</span>
                        <span class="badge">HC-SR04</span>
                    </div>
                    <strong class="sensor-val mono-num" id="rt-tof-val">
                        <?= $selectedRoutine ? (int) $selectedRoutine['tof_min_mm'] . '–' . (int) $selectedRoutine['tof_max_mm'] . ' mm' : '165–245 mm' ?>
                    </strong>
                    <small class="sensor-range">Ultrasonic span</small>
                </article>
                <article class="sensor-tile">
                    <div class="sensor-tile-head">
                        <span class="sensor-name">Tilt</span>
                        <span class="badge">IMU</span>
                    </div>
                    <strong class="sensor-val mono-num" id="rt-tilt-val">
                        ±<?= $selectedRoutine ? e((string) $selectedRoutine['tilt_max_deg']) : '15.0' ?>°
                    </strong>
                    <small class="sensor-range">MPU-6050 bound</small>
                </article>
            </div>
        </div>

        <div class="action-footer-row">
            <button class="btn btn-primary" id="rt-send-start-btn" type="button">
                <?= icon('play', 'icon-sm') ?> <span>Send to Ring &amp; Practice</span>
            </button>
            <button class="btn btn-outline" id="rt-edit-inline-btn" type="button">
                <?= icon('sliders', 'icon-sm') ?> <span>Edit bounds</span>
            </button>
        </div>
    </section>

    <dialog class="modal-dialog" id="routine-modal" aria-labelledby="rt-modal-title">
        <form class="modal-form" id="routine-form" novalidate>
            <div class="modal-head">
                <h2 id="rt-modal-title">New routine</h2>
                <button class="icon-btn" type="button" data-close-modal aria-label="Close"><?= icon('x', 'icon-sm') ?></button>
            </div>
            <input type="hidden" id="rf-id" value="">
            <div class="modal-error" id="rf-error" hidden></div>

            <div class="form-grid-2">
                <div class="field">
                    <label for="rf-name">Routine name</label>
                    <input id="rf-name" type="text" maxlength="80" required placeholder="e.g. Gentle Squeeze">
                </div>
                <div class="field">
                    <label for="rf-level">Level</label>
                    <select id="rf-level" class="input">
                        <option value="Beginner">Beginner</option>
                        <option value="Intermediate">Intermediate</option>
                        <option value="Focused">Focused</option>
                    </select>
                </div>
            </div>

            <div class="field">
                <label for="rf-desc">Short note (optional)</label>
                <input id="rf-desc" type="text" maxlength="255" placeholder="Steady grip and neutral ring angle">
            </div>

            <div class="form-grid-3">
                <div class="field">
                    <label for="rf-reps">Reps (1–30)</label>
                    <input id="rf-reps" type="number" min="1" max="30" value="5" required>
                </div>
                <div class="field">
                    <label for="rf-hold">Hold (sec)</label>
                    <input id="rf-hold" type="number" min="2" max="60" value="5" required>
                </div>
                <div class="field">
                    <label for="rf-rest">Recovery (sec)</label>
                    <input id="rf-rest" type="number" min="2" max="60" value="4" required>
                </div>
            </div>

            <div class="form-grid-3">
                <div class="field">
                    <label for="rf-fsr-min">Squeeze min %</label>
                    <input id="rf-fsr-min" type="number" min="5" max="95" value="25" required>
                </div>
                <div class="field">
                    <label for="rf-fsr-max">Squeeze max %</label>
                    <input id="rf-fsr-max" type="number" min="10" max="100" value="85" required>
                </div>
                <div class="field">
                    <label for="rf-tilt">Max tilt (°)</label>
                    <input id="rf-tilt" type="number" min="3" max="45" step="0.5" value="15" required>
                </div>
            </div>

            <div class="form-grid-2">
                <div class="field">
                    <label for="rf-tof-min">Distance min (mm)</label>
                    <input id="rf-tof-min" type="number" min="30" max="590" value="165" required>
                </div>
                <div class="field">
                    <label for="rf-tof-max">Distance max (mm)</label>
                    <input id="rf-tof-max" type="number" min="40" max="600" value="245" required>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" data-close-modal>Cancel</button>
                <button class="btn btn-primary" type="submit">Save routine</button>
            </div>
        </form>
    </dialog>

<?php elseif ($page === 'calibration'): ?>
    <section class="panel workspace-panel calibration-view" aria-label="Sensor calibration">
        <div class="hud-top-bar">
            <div class="hud-selectors">
                <label class="sr-only" for="cal-participant">Participant</label>
                <select class="select-pill" id="cal-participant" data-participant-switch>
                    <?php foreach ($participants as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= ($activeParticipant && (int) $activeParticipant['id'] === (int) $p['id']) ? 'selected' : '' ?>>
                            <?= e($p['display_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <label class="sr-only" for="cal-routine">Exercise</label>
                <select class="select-pill" id="cal-routine">
                    <?php foreach ($routines as $r): ?>
                        <option value="<?= (int) $r['id'] ?>" <?= $selectedRoutine && (int) $selectedRoutine['id'] === (int) $r['id'] ? 'selected' : '' ?>>
                            <?= e($r['name']) ?> · <?= !empty($r['is_calibrated']) ? 'Calibrated' : 'Needs calibration' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="hud-actions">
                <span class="badge mono-num" id="cal-active-ver">
                    <?= $activeCalibration ? 'Active v' . (int) $activeCalibration['version'] : 'Not calibrated' ?>
                </span>
            </div>
        </div>

        <ol class="stepper" aria-label="Calibration steps">
            <li class="step is-active" data-cal-step="1">
                <span class="step-num">1</span>
                <span>Relax</span>
            </li>
            <li class="step" data-cal-step="2">
                <span class="step-num">2</span>
                <span>Squeeze</span>
            </li>
            <li class="step" data-cal-step="3">
                <span class="step-num">3</span>
                <span>Save</span>
            </li>
        </ol>
        <?php if ($selectedRoutine && !empty($selectedRoutine['posture_cue'])): ?>
            <p class="panel-note" id="cal-posture-cue"><?= e($selectedRoutine['posture_cue']) ?></p>
        <?php endif; ?>

        <div class="cal-stage">
            <div class="cal-ring-preview">
                <svg class="cal-svg" viewBox="0 0 220 110" aria-hidden="true">
                    <ellipse class="cal-svg-outer" id="cal-ellipse" cx="110" cy="55" rx="68" ry="42"></ellipse>
                    <line class="cal-svg-ray" x1="42" y1="55" x2="178" y2="55"></line>
                    <circle cx="110" cy="55" r="3.5" fill="var(--accent)"></circle>
                </svg>
                <div class="cal-live-readouts mono-num">
                    <span>FSR: <strong id="cal-live-fsr">0</strong> raw</span>
                    <span>Dist: <strong id="cal-live-tof">0</strong> mm</span>
                    <span>Angle: <strong id="cal-live-angle">0.0° / 0.0°</strong></span>
                </div>
            </div>

            <div class="cal-step-card">
                <div class="cal-pane" id="cal-pane-1">
                    <h3>Step 1 · Hold ring untouched at target angle</h3>
                    <p>Keep hands off the FSR grip pad and aim the HC-SR04 ultrasonic sensor across the ring interior. Capture relaxed baseline &amp; starting orientation.</p>
                    <div class="cal-captured mono-num">
                        <span>Rest FSR: <strong id="cal-val-rest"><?= $activeCalibration ? (int) $activeCalibration['fsr_rest_raw'] : 10 ?></strong></span>
                        <span>Relaxed Dist: <strong id="cal-val-relaxed"><?= $activeCalibration ? (int) $activeCalibration['tof_relaxed_mm'] : 280 ?></strong> mm</span>
                        <span>Ref Pitch/Roll: <strong id="cal-val-ref"><?= $activeCalibration ? e($activeCalibration['ref_pitch_deg'] . '° / ' . $activeCalibration['ref_roll_deg'] . '°') : '0.0° / 0.0°' ?></strong></span>
                    </div>
                    <div class="cal-btn-row">
                        <button class="btn btn-primary btn-sm" id="cal-capture-1" type="button">Capture from live ring</button>
                        <button class="btn btn-outline btn-sm" id="cal-next-1" type="button">Next: Squeeze →</button>
                    </div>
                </div>

                <div class="cal-pane" id="cal-pane-2" hidden>
                    <h3>Step 2 · Apply a comfortable squeeze</h3>
                    <p>Squeeze smoothly to a sustainable target effort (not max strength), then capture compressed distance and contact counts.</p>
                    <div class="cal-captured mono-num">
                        <span>Comfort FSR: <strong id="cal-val-comfort"><?= $activeCalibration ? (int) $activeCalibration['fsr_comfort_raw'] : 1600 ?></strong></span>
                        <span>Compressed Dist: <strong id="cal-val-compressed"><?= $activeCalibration ? (int) $activeCalibration['tof_compressed_mm'] : 205 ?></strong> mm</span>
                    </div>
                    <div class="cal-btn-row">
                        <button class="btn btn-ghost btn-sm" id="cal-prev-2" type="button">← Back</button>
                        <button class="btn btn-primary btn-sm" id="cal-capture-2" type="button">Capture squeeze</button>
                        <button class="btn btn-outline btn-sm" id="cal-next-2" type="button">Next: Verify →</button>
                    </div>
                </div>

                <div class="cal-pane" id="cal-pane-3" hidden>
                    <h3>Step 3 · Verify span &amp; save profile</h3>
                    <p>Validates ≥ +120 FSR counts and ≥ 15 mm ultrasonic compression before saving.</p>
                    <div class="cal-captured mono-num" id="cal-summary-box">
                        <span>FSR: <strong id="cal-sum-fsr"><?= $activeCalibration ? (int) $activeCalibration['fsr_rest_raw'] . ' → ' . (int) $activeCalibration['fsr_comfort_raw'] : '10 → 1600' ?></strong></span>
                        <span>Dist: <strong id="cal-sum-tof"><?= $activeCalibration ? (int) $activeCalibration['tof_relaxed_mm'] . ' → ' . (int) $activeCalibration['tof_compressed_mm'] : '280 → 205' ?></strong> mm</span>
                        <span>Angle: <strong id="cal-sum-ang"><?= $activeCalibration ? e($activeCalibration['ref_pitch_deg'] . '° / ' . $activeCalibration['ref_roll_deg'] . '°') : '0.0° / 0.0°' ?></strong></span>
                    </div>
                    <div class="cal-edit-toggle-row">
                        <button class="btn btn-ghost btn-sm" id="cal-toggle-manual" type="button" aria-expanded="false" aria-controls="cal-manual-fields">Edit numbers manually</button>
                    </div>
                    <div class="form-grid-3 cal-manual-grid" id="cal-manual-fields" hidden>
                        <div class="field"><label for="cal-in-rest">Rest FSR</label><input id="cal-in-rest" type="number" min="0" max="4095" value="<?= $activeCalibration ? (int) $activeCalibration['fsr_rest_raw'] : 10 ?>"></div>
                        <div class="field"><label for="cal-in-comfort">Comfort FSR</label><input id="cal-in-comfort" type="number" min="0" max="4095" value="<?= $activeCalibration ? (int) $activeCalibration['fsr_comfort_raw'] : 1600 ?>"></div>
                        <div class="field"><label for="cal-in-mount">Mount ver.</label><input id="cal-in-mount" type="text" maxlength="32" value="<?= $activeCalibration ? e($activeCalibration['mounting_version']) : 'v1' ?>"></div>
                        <div class="field"><label for="cal-in-relaxed">Relaxed mm</label><input id="cal-in-relaxed" type="number" min="30" max="1200" value="<?= $activeCalibration ? (int) $activeCalibration['tof_relaxed_mm'] : 280 ?>"></div>
                        <div class="field"><label for="cal-in-compressed">Comp. mm</label><input id="cal-in-compressed" type="number" min="30" max="1200" value="<?= $activeCalibration ? (int) $activeCalibration['tof_compressed_mm'] : 205 ?>"></div>
                        <div class="field"><label for="cal-in-pitch">Ref pitch°</label><input id="cal-in-pitch" type="number" step="0.1" value="<?= $activeCalibration ? e((string) $activeCalibration['ref_pitch_deg']) : '0.0' ?>"></div>
                    </div>
                    <input type="hidden" id="cal-in-roll" value="<?= $activeCalibration ? e((string) $activeCalibration['ref_roll_deg']) : '0.0' ?>">
                    <div class="cal-btn-row">
                        <button class="btn btn-ghost btn-sm" id="cal-prev-3" type="button">← Back</button>
                        <button class="btn btn-primary btn-sm" id="cal-save-btn" type="button"><?= icon('check', 'icon-sm') ?> Save profile</button>
                    </div>
                </div>
            </div>
        </div>
    </section>

<?php elseif ($page === 'sessions'): ?>
    <section class="panel workspace-panel sessions-view" aria-label="Session history">
        <div class="hud-top-bar">
            <div class="hud-selectors">
                <label class="sr-only" for="ses-select">Select session</label>
                <select class="select-pill" id="ses-select" <?= $sessions === [] ? 'disabled' : '' ?>>
                    <?php if ($sessions === []): ?>
                        <option value="">No recorded sessions yet</option>
                    <?php else: ?>
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?= (int) $s['id'] ?>">
                                <?= e(substr((string) $s['started_at'], 0, 16)) ?> · <?= e($s['routine_name_snapshot']) ?> (<?= (int) $s['completed_reps'] ?>/<?= (int) $s['planned_reps'] ?>)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
                <span class="badge" id="ses-status-badge"><?= $sessions !== [] ? e(ucfirst((string) $sessions[0]['status'])) : 'Empty' ?></span>
            </div>
            <div class="tabs" role="tablist" aria-label="Session detail tabs">
                <button class="tab" type="button" role="tab" id="tab-ses-0" aria-selected="true" aria-controls="panel-ses-0" tabindex="0">Summary</button>
                <button class="tab" type="button" role="tab" id="tab-ses-1" aria-selected="false" aria-controls="panel-ses-1" tabindex="-1">Causes</button>
                <button class="tab" type="button" role="tab" id="tab-ses-2" aria-selected="false" aria-controls="panel-ses-2" tabindex="-1">Timeline</button>
            </div>
        </div>

        <?php if ($sessions === []): ?>
            <div class="empty-state centered-empty">
                <span class="empty-icon"><?= icon('sessions', '', 28) ?></span>
                <h3>No sessions recorded yet</h3>
                <p>Complete or stop a workout on your ESP32-CAM and it will appear here with interruption causes and per-rep timelines.</p>
                <a class="btn btn-primary btn-sm" href="dashboard.php?page=workout"><?= icon('play', 'icon-sm') ?> Go to workout</a>
            </div>
        <?php else: ?>
            <div class="tab-panel session-tab-pane" role="tabpanel" id="panel-ses-0" aria-labelledby="tab-ses-0">
                <div class="session-kpis" id="ses-summary-grid"></div>
            </div>
            <div class="tab-panel session-tab-pane" role="tabpanel" id="panel-ses-1" aria-labelledby="tab-ses-1" hidden>
                <div class="cause-grid" id="ses-causes-grid"></div>
            </div>
            <div class="tab-panel session-tab-pane" role="tabpanel" id="panel-ses-2" aria-labelledby="tab-ses-2" hidden>
                <div class="timeline-list mono-num" id="ses-timeline-list"></div>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($page === 'participants'): ?>
    <section class="panel workspace-panel participants-view" aria-label="Participants">
        <div class="hud-top-bar">
            <div class="hud-selectors">
                <label class="sr-only" for="pt-select">Participant</label>
                <select class="select-pill" id="pt-select">
                    <?php foreach ($participants as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= ($activeParticipant && (int) $activeParticipant['id'] === (int) $p['id']) ? 'selected' : '' ?>>
                            <?= e($p['display_name']) ?><?= (int) $p['is_active'] === 1 ? ' (Active)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="hud-actions">
                <button class="btn btn-primary btn-sm" id="pt-new-btn" type="button"><?= icon('plus', 'icon-sm') ?> Add participant</button>
            </div>
        </div>

        <div class="participant-card">
            <div class="participant-head">
                <span class="empty-icon"><?= icon('user', '', 24) ?></span>
                <div>
                    <h2 id="pt-name"><?= e($activeParticipant['display_name'] ?? 'My Practice') ?></h2>
                    <p id="pt-notes"><?= e(($activeParticipant['notes'] ?? '') !== '' ? $activeParticipant['notes'] : 'No notes recorded.') ?></p>
                </div>
                <span class="badge <?= $activeCalibration ? 'is-online' : 'is-stale' ?>" id="pt-cal-badge">
                    <?= $activeCalibration ? 'Calibrated v' . (int) $activeCalibration['version'] : 'Needs calibration' ?>
                </span>
            </div>
            <div class="action-footer-row">
                <button class="btn btn-outline btn-sm" id="pt-activate-btn" type="button"><?= icon('check', 'icon-sm') ?> Set active</button>
                <a class="btn btn-outline btn-sm" href="dashboard.php?page=calibration"><?= icon('calibration', 'icon-sm') ?> Calibrate</a>
                <button class="btn btn-ghost btn-sm is-danger-text" id="pt-archive-btn" type="button"><?= icon('trash', 'icon-sm') ?> Archive</button>
            </div>
        </div>
    </section>

    <dialog class="modal-dialog" id="participant-modal" aria-labelledby="pt-modal-title">
        <form class="modal-form" id="participant-form" novalidate>
            <div class="modal-head">
                <h2 id="pt-modal-title">Add participant</h2>
                <button class="icon-btn" type="button" data-close-modal aria-label="Close"><?= icon('x', 'icon-sm') ?></button>
            </div>
            <div class="modal-error" id="pf-error" hidden></div>
            <div class="field">
                <label for="pf-name">Display name</label>
                <input id="pf-name" type="text" maxlength="80" required placeholder="e.g. Alex">
            </div>
            <div class="field">
                <label for="pf-notes">Notes (optional)</label>
                <input id="pf-notes" type="text" maxlength="255" placeholder="Comfortable starter squeeze">
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" data-close-modal>Cancel</button>
                <button class="btn btn-primary" type="submit">Save participant</button>
            </div>
        </form>
    </dialog>

<?php elseif ($page === 'device'): ?>
    <section class="panel workspace-panel device-view" aria-label="Your ring">
        <div class="hud-top-bar">
            <div class="hud-selectors">
                <span class="badge is-<?= e($freshness['status']) ?>" id="dev-freshness-badge">
                    <?= icon($freshness['status'] === 'online' ? 'wifi' : 'alert', 'icon-xs') ?>
                    <span id="dev-freshness-text"><?= e($freshness['label']) ?></span>
                </span>
                <?php if ($primaryDevice): ?>
                    <span class="badge mono-num" id="dev-uid-pill"><?= e($primaryDevice['device_uid']) ?> · Token <?= e($primaryDevice['token_prefix']) ?></span>
                <?php endif; ?>
            </div>
            <div class="hud-actions">
                <button class="btn btn-primary btn-sm" id="dev-pair-btn" type="button">
                    <?= icon('plus', 'icon-sm') ?> <?= $primaryDevice ? 'Re-pair / New Ring' : 'Pair Ring' ?>
                </button>
                <?php if ($primaryDevice): ?>
                    <button class="btn btn-outline btn-sm" id="dev-motor-btn" type="button">
                        <?= icon('pulse', 'icon-sm') ?> Test Motor
                    </button>
                    <button class="btn btn-outline btn-sm" id="dev-motor-probe-btn" type="button">
                        <?= icon('pulse', 'icon-sm') ?> Probe 1s (100%)
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($primaryDevice):
            $devTofOk = ((int) ($primaryDevice['live_tof_ok'] ?? 1)) === 1 && !in_array('tof_missing', $primaryDevice['live_causes'] ?? [], true);
            $devImuOk = ((int) ($primaryDevice['live_imu_ok'] ?? 1)) === 1 && !in_array('imu_missing', $primaryDevice['live_causes'] ?? [], true);
            ?>
            <div class="sensor-trio">
                <article class="sensor-tile">
                    <div class="sensor-tile-head">
                        <span class="sensor-name">FSR402 · Squeeze</span>
                        <span class="badge">GPIO 12</span>
                    </div>
                    <strong class="sensor-val mono-num" id="dev-fsr"><?= (int) $primaryDevice['live_fsr_raw'] ?> <small>(<?= e(number_format((float) $primaryDevice['live_fsr_pct'], 0)) ?>%)</small></strong>
                    <small class="sensor-range">ADC2_CH5 · 0–4095 raw</small>
                </article>
                <article class="sensor-tile">
                    <div class="sensor-tile-head">
                        <span class="sensor-name">HC-SR04 · Compression</span>
                        <span class="badge">GPIO 4 / 2</span>
                    </div>
                    <strong class="sensor-val mono-num" id="dev-tof"><?= $devTofOk ? ((int) $primaryDevice['live_tof_mm'] . ' mm') : '—' ?></strong>
                    <small class="sensor-range">Ultrasonic compression distance</small>
                </article>
                <article class="sensor-tile">
                    <div class="sensor-tile-head">
                        <span class="sensor-name">MPU-6050 · Orientation</span>
                        <span class="badge">I²C 0x68</span>
                    </div>
                    <strong class="sensor-val mono-num" id="dev-imu"><?= $devImuOk ? e(number_format((float) $primaryDevice['live_tilt_deg'], 1)) . '°' : '—' ?></strong>
                    <small class="sensor-range mono-num" id="dev-rp"><?= $devImuOk ? ('P ' . e((string) $primaryDevice['live_pitch_deg']) . '° · R ' . e((string) $primaryDevice['live_roll_deg']) . '°') : 'Missing (0x68)' ?></small>
                </article>
            </div>

            <div class="device-ack-strip mono-num">
                <span>State: <strong id="dev-state"><?= e($primaryDevice['live_state']) ?></strong></span>
                <span>Acknowledged routine: <strong id="dev-ack-routine"><?= $primaryDevice['ack_routine_id'] ? '#' . (int) $primaryDevice['ack_routine_id'] . ' v' . (int) $primaryDevice['ack_routine_version'] : 'None yet' ?></strong></span>
                <span>FW: <strong id="dev-fw"><?= e($primaryDevice['firmware_version']) ?></strong></span>
            </div>
        <?php else: ?>
            <div class="empty-state centered-empty">
                <span class="empty-icon"><?= icon('device', '', 28) ?></span>
                <h3>No ring paired yet</h3>
                <p>Click <strong>Pair Ring</strong> to generate a secure <code>X-Device-Token</code> and ready-to-paste <code>config.py</code> for your ESP32-CAM.</p>
            </div>
        <?php endif; ?>

        <p class="panel-note">
            <?= icon('shield', 'icon-sm') ?>
            <span>API endpoint: <code class="mono-num">POST /auth-system/api/device.php</code> using <code>X-Device-Token</code> over local Wi-Fi.</span>
        </p>
    </section>

    <dialog class="modal-dialog" id="device-modal" aria-labelledby="dev-modal-title">
        <form class="modal-form" id="device-form" novalidate>
            <div class="modal-head">
                <h2 id="dev-modal-title">Pair ESP32-CAM</h2>
                <button class="icon-btn" type="button" data-close-modal aria-label="Close"><?= icon('x', 'icon-sm') ?></button>
            </div>
            <div class="modal-error" id="df-error" hidden></div>
            <div class="form-grid-2">
                <div class="field">
                    <label for="df-name">Ring label</label>
                    <input id="df-name" type="text" maxlength="80" value="FormLoop Ring #1" required>
                </div>
                <div class="field">
                    <label for="df-uid">Device ID</label>
                    <input id="df-uid" type="text" maxlength="64" value="esp32-cam-01" required>
                </div>
            </div>
            <div class="token-reveal" id="df-token-box" hidden>
                <p><strong>Copy <code>firmware/config.py</code> now</strong> (shown once for security):</p>
                <pre class="code-snippet mono-num" id="df-config-snippet"></pre>
                <button class="btn btn-outline btn-sm" id="df-copy-btn" type="button"><?= icon('copy', 'icon-sm') ?> Copy config.py</button>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" data-close-modal>Close</button>
                <button class="btn btn-primary" id="df-submit-btn" type="submit">Generate device token</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
</div>
