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
    <section class="page-grid workout-v2" aria-label="Live workout">
        <div class="panel wk-controls">
            <label class="sr-only" for="wk-participant">Participant</label>
            <select class="select-pill" id="wk-participant" data-participant-switch <?= count($participants) > 1 ? '' : 'hidden' ?>>
                <?php foreach ($participants as $p): ?>
                    <option value="<?= (int) $p['id'] ?>" <?= ($activeParticipant && (int) $activeParticipant['id'] === (int) $p['id']) ? 'selected' : '' ?>><?= e($p['display_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="sr-only" for="wk-routine">Routine</label>
            <select class="select-pill wk-routine-select" id="wk-routine">
                <?php foreach ($routines as $r): ?>
                    <option value="<?= (int) $r['id'] ?>" <?= $selectedRoutine && (int) $selectedRoutine['id'] === (int) $r['id'] ? 'selected' : '' ?>>
                        <?= e($r['name']) ?><?= empty($r['is_calibrated']) ? ' (needs calibration)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary wk-start" id="wk-start-btn" type="button" <?= !$activeCalibration ? 'disabled' : '' ?>>
                <?= icon('play', 'icon-sm') ?><span>Start</span>
            </button>
            <button class="btn btn-outline wk-start" id="wk-stop-btn" type="button" hidden>
                <?= icon('stop', 'icon-sm') ?><span>Stop</span>
            </button>
            <button class="icon-btn wk-sound-btn" id="wk-sound-btn" type="button" aria-pressed="true"
                    aria-label="Sound cues" title="Sound cues: play a sound wherever the ring would vibrate">
                <span class="wk-sound-on"><?= icon('volume', 'icon-sm') ?></span>
                <span class="wk-sound-off" hidden><?= icon('volume-off', 'icon-sm') ?></span>
            </button>
        </div>

        <div class="panel wk-hero hud-hero">
            <div class="hud-state-pill is-idle" id="wk-state-pill">
                <?= icon('pulse', 'icon-xs') ?>
                <span id="wk-state-label"><?= e(fl_state_label($primaryDevice['live_state'] ?? 'IDLE')) ?></span>
            </div>

            <div class="gauge-box">
                <div class="hud-gauge-wrap">
                    <svg class="hud-gauge" viewBox="0 0 160 160" aria-hidden="true">
                        <circle class="gauge-track" cx="80" cy="80" r="68"></circle>
                        <circle class="gauge-fill" id="wk-gauge-circle" cx="80" cy="80" r="68"
                                stroke-dasharray="427.25" stroke-dashoffset="427.25"></circle>
                        <ellipse class="gauge-ring-shape" id="wk-ring-ellipse" cx="80" cy="80" rx="40" ry="46"></ellipse>
                    </svg>
                    <div class="hud-gauge-center">
                        <strong class="hud-timer mono-num" id="wk-timer">0.0<small>s</small></strong>
                        <span class="hud-target" id="wk-target">of <?= $selectedRoutine ? (int) $selectedRoutine['hold_seconds'] : 5 ?>.0 s</span>
                        <span class="hud-rep" id="wk-rep">Rep 0 of <?= $selectedRoutine ? (int) $selectedRoutine['reps'] : 5 ?></span>
                    </div>
                </div>
            </div>

            <p class="hud-guidance" id="wk-guidance">
                <?php if (!$primaryDevice): ?>
                    Pair your ring in <a class="text-link" href="dashboard.php?page=device">Your ring</a>, then press <strong>Start</strong>.
                <?php elseif (!$activeCalibration): ?>
                    <strong>Calibrate this exercise before starting.</strong>
                    <a class="text-link" id="wk-calibrate-link" href="dashboard.php?page=calibration&routine_id=<?= $selectedRoutine ? (int) $selectedRoutine['id'] : 0 ?>">Calibrate this exercise</a>
                <?php else: ?>
                    Press Start. The timer runs while touch, compression and tilt are all in range.
                <?php endif; ?>
            </p>
        </div>

        <div class="wk-sensors">
            <article class="sensor-tile" id="wk-tile-fsr">
                <div class="sensor-tile-head">
                    <span class="sensor-name">Touch</span>
                    <span class="sensor-status is-neutral" id="wk-fsr-status"><?= icon('check', 'icon-xs') ?> <span>Ready</span></span>
                </div>
                <strong class="sensor-val" id="wk-fsr-val">Off</strong>
                <div class="sensor-bar"><span id="wk-fsr-bar" style="width: 0%"></span></div>
                <small class="sensor-range" id="wk-fsr-range">Keep touching</small>
            </article>
            <article class="sensor-tile" id="wk-tile-tof">
                <div class="sensor-tile-head">
                    <span class="sensor-name">Compression</span>
                    <span class="sensor-status is-neutral" id="wk-tof-status"><?= icon('check', 'icon-xs') ?> <span>Ready</span></span>
                </div>
                <strong class="sensor-val mono-num" id="wk-tof-val">0 mm</strong>
                <div class="sensor-bar"><span id="wk-tof-bar" style="width: 0%"></span></div>
                <small class="sensor-range" id="wk-tof-range">Target <?= $selectedRoutine ? (int) $selectedRoutine['tof_min_mm'] : 165 ?>–<?= $selectedRoutine ? (int) $selectedRoutine['tof_max_mm'] : 245 ?> mm</small>
            </article>
            <article class="sensor-tile" id="wk-tile-imu">
                <div class="sensor-tile-head">
                    <span class="sensor-name">Tilt</span>
                    <span class="sensor-status is-neutral" id="wk-imu-status"><?= icon('check', 'icon-xs') ?> <span>Ready</span></span>
                </div>
                <strong class="sensor-val mono-num" id="wk-imu-val">0.0°</strong>
                <div class="sensor-bar"><span id="wk-imu-bar" style="width: 0%"></span></div>
                <small class="sensor-range" id="wk-imu-range">Limit ±<?= $selectedRoutine ? e((string) $selectedRoutine['tilt_max_deg']) : '15.0' ?>°</small>
            </article>
        </div>

        <div class="wk-help">
            <button class="btn btn-ghost btn-sm" type="button" popovertarget="buzz-popover"><?= icon('info', 'icon-sm') ?> What the buzzes mean</button>
            <?php if ($selectedRoutine): $guide = fl_form_guide_for($selectedRoutine['exercise_key'] ?? null); ?>
                <a class="btn btn-ghost btn-sm" href="dashboard.php?page=routines&tab=form&exercise=<?= e($guide['key']) ?>"><?= icon('book', 'icon-sm') ?> Form guide</a>
            <?php endif; ?>
        </div>
        <div class="hw-popover" id="buzz-popover" popover>
            <h3>What the buzzes mean</h3>
            <dl class="hw-list">
                <dt>1 short</dt><dd>Put your palm back on the touch sensor.</dd>
                <dt>2 short</dt><dd>Adjust how hard you press the ring.</dd>
                <dt>1 long</dt><dd>Straighten the ring; it is tilting.</dd>
            </dl>
            <p>The hold pauses until you correct it, then carries on.</p>
            <button class="btn btn-outline btn-sm" type="button" popovertarget="buzz-popover" popovertargetaction="hide">Close</button>
        </div>
    </section>

<?php elseif ($page === 'routines'):
    $rtTab = in_array($tab, ['for_you', 'library', 'form'], true) ? $tab : 'for_you';
    $rec = $insights['recommendation'] ?? ['routine' => null, 'reasons' => [], 'tip' => '', 'gate' => null];
    $recR = $rec['routine'];
    $formKey = isset($_GET['exercise']) && is_string($_GET['exercise']) && isset(FL_FORM_GUIDES[$_GET['exercise']])
        ? $_GET['exercise']
        : fl_form_guide_for($recR['exercise_key'] ?? null)['key'];
    ?>
    <section class="page-grid tabbed-page" aria-label="Routines">
        <div class="tabs page-tabs" role="tablist" aria-label="Routine sections" data-url-tabs>
            <?php foreach (['for_you' => 'For you', 'library' => 'Library', 'form' => 'Form guide'] as $key => $label): ?>
                <button class="tab" type="button" role="tab" id="rt-tab-<?= $key ?>" data-tab-key="<?= $key ?>"
                        aria-selected="<?= $rtTab === $key ? 'true' : 'false' ?>" aria-controls="rt-panel-<?= $key ?>"
                        tabindex="<?= $rtTab === $key ? '0' : '-1' ?>"><?= e($label) ?></button>
            <?php endforeach; ?>
        </div>

        <div class="tab-panels">
            <!-- For you: one recommendation, with reasons -->
            <div class="tab-panel panel rec-panel" role="tabpanel" id="rt-panel-for_you" aria-labelledby="rt-tab-for_you" <?= $rtTab === 'for_you' ? '' : 'hidden' ?>>
                <?php if ($recR !== null): $recGuide = fl_form_guide_for($recR['exercise_key'] ?? null); ?>
                    <div class="rec-main">
                        <p class="panel-kicker">Suggested next</p>
                        <h2><?= e($recR['name']) ?></h2>
                        <p class="qs-meta">
                            <span><?= (int) $recR['reps'] ?> reps, <?= (int) $recR['hold_seconds'] ?> s hold, <?= (int) $recR['recovery_seconds'] ?> s rest</span>
                            <span class="badge"><?= e($recR['level_label']) ?></span>
                            <span class="badge"><?= e($recR['body_zone']) ?></span>
                        </p>
                        <h3 class="rec-why-title">Why this one</h3>
                        <ul class="rec-reasons">
                            <?php foreach ($rec['reasons'] as $reason): ?>
                                <li><?= icon('check', 'icon-sm') ?><span><?= e($reason) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="rec-tip"><strong>Focus today:</strong> <?= e($rec['tip']) ?></p>
                        <div class="btn-row">
                            <?php if ($rec['gate'] === 'pair'): ?>
                                <a class="btn btn-primary" href="dashboard.php?page=device"><?= icon('wifi', 'icon-sm') ?> Pair your ring</a>
                            <?php elseif ($rec['gate'] === 'calibrate'): ?>
                                <a class="btn btn-primary" href="dashboard.php?page=calibration&routine_id=<?= (int) $recR['id'] ?>"><?= icon('calibration', 'icon-sm') ?> Calibrate this routine</a>
                            <?php else: ?>
                                <a class="btn btn-primary" href="dashboard.php?page=workout&routine_id=<?= (int) $recR['id'] ?>"><?= icon('play', 'icon-sm') ?> Start this routine</a>
                            <?php endif; ?>
                            <a class="btn btn-outline" href="dashboard.php?page=routines&tab=form&exercise=<?= e($recGuide['key']) ?>"><?= icon('book', 'icon-sm') ?> How to hold it</a>
                        </div>
                    </div>
                    <figure class="rec-figure" aria-label="Hold position">
                        <?= fl_pose_svg($recGuide['hold'], $recGuide['name'] . ': hold position') ?>
                    </figure>
                <?php else: ?>
                    <p class="panel-copy">Add a routine in the Library and we will suggest what to do next.</p>
                <?php endif; ?>
            </div>

            <!-- Library: existing routine manager -->
            <div class="tab-panel panel routines-view" role="tabpanel" id="rt-panel-library" aria-labelledby="rt-tab-library" <?= $rtTab === 'library' ? '' : 'hidden' ?>>
                <div class="lib-top">
                    <label class="sr-only" for="rt-select">Choose routine</label>
                    <select class="select-pill" id="rt-select">
                        <?php foreach ($routines as $r): ?>
                            <option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="dropdown-wrap">
                        <button class="btn btn-outline btn-sm" id="rt-more-btn" type="button" aria-expanded="false" aria-controls="rt-more-menu">
                            <?= icon('more', 'icon-sm') ?> <span>More</span>
                        </button>
                        <div class="popover-menu" id="rt-more-menu" hidden>
                            <button class="menu-link" id="rt-new-btn" type="button"><?= icon('plus', 'icon-sm') ?> New routine</button>
                            <button class="menu-link" id="rt-edit-btn" type="button"><?= icon('edit', 'icon-sm') ?> Edit routine</button>
                            <?php if ($selectedRoutine): ?>
                                <a class="menu-link" id="rt-calibrate-btn" href="dashboard.php?page=calibration&routine_id=<?= (int) $selectedRoutine['id'] ?>"><?= icon('calibration', 'icon-sm') ?> <span><?= !empty($selectedRoutine['is_calibrated']) ? 'Recalibrate' : 'Calibrate' ?></span></a>
                            <?php endif; ?>
                            <button class="menu-link" id="rt-sync-btn" type="button"><?= icon('wifi', 'icon-sm') ?> Sync to ring</button>
                            <button class="menu-link is-danger-text" id="rt-delete-btn" type="button"><?= icon('trash', 'icon-sm') ?> Delete routine</button>
                        </div>
                    </div>
                </div>

                <div class="lib-body">
                    <div class="lib-head">
                        <h2 id="rt-title"><?= $selectedRoutine ? e($selectedRoutine['name']) : 'No routines' ?></h2>
                        <div class="badge-row">
                            <span class="badge" id="rt-level-badge"><?= $selectedRoutine ? e($selectedRoutine['level_label']) : 'Beginner' ?></span>
                            <span class="badge" id="rt-zone-badge"><?= $selectedRoutine ? e($selectedRoutine['body_zone']) : 'Hands' ?></span>
                            <span class="badge" id="rt-calibration-badge"><?= $selectedRoutine && !empty($selectedRoutine['is_calibrated']) ? 'Calibrated' : 'Needs calibration' ?></span>
                            <span class="badge" id="rt-version-pill" hidden>v<?= $selectedRoutine ? (int) $selectedRoutine['version'] : 1 ?></span>
                        </div>
                    </div>
                    <p class="lib-desc" id="rt-desc"><?= $selectedRoutine ? e($selectedRoutine['description'] ?: '') : '' ?></p>
                    <p class="lib-desc" id="rt-posture-cue" hidden><?= $selectedRoutine ? e($selectedRoutine['posture_cue'] ?: '') : '' ?></p>

                    <div class="cadence-block">
                        <div class="cadence-labels">
                            <span id="rt-cadence-hold">Hold: <strong><?= $selectedRoutine ? (int) $selectedRoutine['hold_seconds'] : 5 ?>s</strong></span>
                            <span id="rt-cadence-reps"><?= $selectedRoutine ? (int) $selectedRoutine['reps'] : 5 ?> repetitions</span>
                            <span id="rt-cadence-rest">Recovery: <strong><?= $selectedRoutine ? (int) $selectedRoutine['recovery_seconds'] : 4 ?>s</strong></span>
                        </div>
                        <div class="cadence-bar" aria-hidden="true"><span class="cadence-hold-seg" id="rt-cadence-bar" style="width: 55%"></span></div>
                    </div>

                    <dl class="limit-row">
                        <div><dt>Touch</dt><dd id="rt-fsr-val">Required</dd></div>
                        <div><dt>Compression</dt><dd class="mono-num" id="rt-tof-val"><?= $selectedRoutine ? (int) $selectedRoutine['tof_min_mm'] . '–' . (int) $selectedRoutine['tof_max_mm'] . ' mm' : '165–245 mm' ?></dd></div>
                        <div><dt>Tilt limit</dt><dd class="mono-num" id="rt-tilt-val">±<?= $selectedRoutine ? e((string) $selectedRoutine['tilt_max_deg']) : '15.0' ?>°</dd></div>
                    </dl>
                </div>

                <div class="btn-row">
                    <button class="btn btn-primary" id="rt-send-start-btn" type="button"><?= icon('play', 'icon-sm') ?> <span>Start this routine</span></button>
                    <button class="btn btn-outline" id="rt-edit-inline-btn" type="button"><?= icon('sliders', 'icon-sm') ?> <span>Edit</span></button>
                </div>
            </div>

            <!-- Form guide: drawn start + hold poses and 3 cues per exercise -->
            <div class="tab-panel panel form-panel" role="tabpanel" id="rt-panel-form" aria-labelledby="rt-tab-form" <?= $rtTab === 'form' ? '' : 'hidden' ?>>
                <label class="sr-only" for="fg-select">Exercise</label>
                <select class="select-pill" id="fg-select">
                    <?php foreach (FL_FORM_GUIDES as $key => $g): ?>
                        <option value="<?= e($key) ?>" <?= $key === $formKey ? 'selected' : '' ?>><?= e($g['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php foreach (FL_FORM_GUIDES as $key => $g): ?>
                    <div class="fg-guide" data-guide="<?= e($key) ?>" <?= $key === $formKey ? '' : 'hidden' ?>>
                        <div class="fg-figures">
                            <figure><?= fl_pose_svg($g['start'], $g['name'] . ': start position') ?><figcaption>1. Start</figcaption></figure>
                            <figure><?= fl_pose_svg($g['hold'], $g['name'] . ': hold position') ?><figcaption>2. Press and hold</figcaption></figure>
                        </div>
                        <ol class="fg-cues">
                            <?php foreach ($g['cues'] as $cue): ?><li><?= e($cue) ?></li><?php endforeach; ?>
                        </ol>
                    </div>
                <?php endforeach; ?>
            </div>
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
                <!-- Touch sensor is on/off, so there is no range to edit; these keep the stored defaults. -->
                <input id="rf-fsr-min" type="hidden" value="25">
                <input id="rf-fsr-max" type="hidden" value="85">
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
                <select class="select-pill" id="cal-participant" data-participant-switch <?= count($participants) > 1 ? '' : 'hidden' ?>>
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
                            <?= e($r['name']) ?> (<?= !empty($r['is_calibrated']) ? 'calibrated' : 'needs calibration' ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="hud-actions">
                <span class="badge" id="cal-active-ver">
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
                <span>Touch</span>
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
                <div class="cal-live-readouts">
                    <span>Touch: <strong id="cal-live-fsr">No</strong></span>
                    <span>Dist: <strong id="cal-live-tof">0</strong> mm</span>
                    <span>Angle: <strong id="cal-live-angle">0.0° / 0.0°</strong></span>
                </div>
            </div>

            <div class="cal-step-card">
                <div class="cal-pane" id="cal-pane-1">
                    <h3>Hold the ring still, hands off the sensor</h3>
                    <p>Keep hands off the touch sensor and aim the HC-SR04 ultrasonic sensor across the ring interior. Capture relaxed baseline &amp; starting orientation.</p>
                    <div class="cal-captured">
                        <span>Rest touch raw: <strong id="cal-val-rest"><?= $activeCalibration ? (int) $activeCalibration['fsr_rest_raw'] : 10 ?></strong></span>
                        <span>Relaxed Dist: <strong id="cal-val-relaxed"><?= $activeCalibration ? (int) $activeCalibration['tof_relaxed_mm'] : 280 ?></strong> mm</span>
                        <span>Ref Pitch/Roll: <strong id="cal-val-ref"><?= $activeCalibration ? e($activeCalibration['ref_pitch_deg'] . '° / ' . $activeCalibration['ref_roll_deg'] . '°') : '0.0° / 0.0°' ?></strong></span>
                    </div>
                    <div class="cal-btn-row">
                        <button class="btn btn-primary btn-sm" id="cal-capture-1" type="button">Capture from live ring</button>
                        <button class="btn btn-outline btn-sm" id="cal-next-1" type="button">Next: touch step</button>
                    </div>
                </div>

                <div class="cal-pane" id="cal-pane-2" hidden>
                    <h3>Touch the sensor and compress the ring</h3>
                    <p>Keep your hand on the touch sensor and squeeze the ring to a comfortable, sustainable compression (not max strength), then capture.</p>
                    <div class="cal-captured">
                        <span>Touched raw: <strong id="cal-val-comfort"><?= $activeCalibration ? (int) $activeCalibration['fsr_comfort_raw'] : 1600 ?></strong></span>
                        <span>Compressed Dist: <strong id="cal-val-compressed"><?= $activeCalibration ? (int) $activeCalibration['tof_compressed_mm'] : 205 ?></strong> mm</span>
                    </div>
                    <div class="cal-btn-row">
                        <button class="btn btn-ghost btn-sm" id="cal-prev-2" type="button">Back</button>
                        <button class="btn btn-primary btn-sm" id="cal-capture-2" type="button">Capture touch &amp; compression</button>
                        <button class="btn btn-outline btn-sm" id="cal-next-2" type="button">Next: review</button>
                    </div>
                </div>

                <div class="cal-pane" id="cal-pane-3" hidden>
                    <h3>Review and save</h3>
                    <p>Checks that the touch sensor registered a touch in Step 2 and ≥ 15 mm ultrasonic compression before saving.</p>
                    <div class="cal-captured" id="cal-summary-box">
                        <span>Touch raw: <strong id="cal-sum-fsr"><?= $activeCalibration ? (int) $activeCalibration['fsr_rest_raw'] . ' → ' . (int) $activeCalibration['fsr_comfort_raw'] : '10 → 1600' ?></strong></span>
                        <span>Dist: <strong id="cal-sum-tof"><?= $activeCalibration ? (int) $activeCalibration['tof_relaxed_mm'] . ' → ' . (int) $activeCalibration['tof_compressed_mm'] : '280 → 205' ?></strong> mm</span>
                        <span>Angle: <strong id="cal-sum-ang"><?= $activeCalibration ? e($activeCalibration['ref_pitch_deg'] . '° / ' . $activeCalibration['ref_roll_deg'] . '°') : '0.0° / 0.0°' ?></strong></span>
                    </div>
                    <div class="cal-edit-toggle-row">
                        <button class="btn btn-ghost btn-sm" id="cal-toggle-manual" type="button" aria-haspopup="dialog" aria-controls="cal-manual-dialog">Enter numbers manually</button>
                    </div>
                    <input type="hidden" id="cal-in-roll" value="<?= $activeCalibration ? e((string) $activeCalibration['ref_roll_deg']) : '0.0' ?>">
                    <div class="cal-btn-row">
                        <button class="btn btn-ghost btn-sm" id="cal-prev-3" type="button">Back</button>
                        <button class="btn btn-primary btn-sm" id="cal-save-btn" type="button"><?= icon('check', 'icon-sm') ?> Save profile</button>
                    </div>
                </div>
            </div>
        </div>
    </section>


    <dialog class="modal-dialog" id="cal-manual-dialog" aria-labelledby="cal-manual-title">
        <form class="modal-form" method="dialog">
            <div class="modal-head">
                <h2 id="cal-manual-title">Enter numbers manually</h2>
                <button class="icon-btn" type="button" data-close-modal aria-label="Close"><?= icon('x', 'icon-sm') ?></button>
            </div>
            <p class="panel-copy">Only needed if the ring is offline. Values are checked when you save.</p>
                    <div class="form-grid-2 cal-manual-grid" id="cal-manual-fields">
                <div class="field"><label for="cal-in-rest">Rest touch raw</label><input id="cal-in-rest" type="number" min="0" max="4095" value="<?= $activeCalibration ? (int) $activeCalibration['fsr_rest_raw'] : 10 ?>"></div>
                <div class="field"><label for="cal-in-comfort">Touched raw</label><input id="cal-in-comfort" type="number" min="0" max="4095" value="<?= $activeCalibration ? (int) $activeCalibration['fsr_comfort_raw'] : 1600 ?>"></div>
                <div class="field"><label for="cal-in-mount">Mount ver.</label><input id="cal-in-mount" type="text" maxlength="32" value="<?= $activeCalibration ? e($activeCalibration['mounting_version']) : 'v1' ?>"></div>
                <div class="field"><label for="cal-in-relaxed">Relaxed mm</label><input id="cal-in-relaxed" type="number" min="30" max="1200" value="<?= $activeCalibration ? (int) $activeCalibration['tof_relaxed_mm'] : 280 ?>"></div>
                <div class="field"><label for="cal-in-compressed">Comp. mm</label><input id="cal-in-compressed" type="number" min="30" max="1200" value="<?= $activeCalibration ? (int) $activeCalibration['tof_compressed_mm'] : 205 ?>"></div>
                <div class="field"><label for="cal-in-pitch">Ref pitch°</label><input id="cal-in-pitch" type="number" step="0.1" value="<?= $activeCalibration ? e((string) $activeCalibration['ref_pitch_deg']) : '0.0' ?>"></div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-primary" type="submit">Done</button>
            </div>
        </form>
    </dialog>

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

<?php elseif ($page === 'device'):
    $dvTab = in_array($tab, ['status', 'pair', 'hardware'], true) ? $tab : 'status';
    ?>
    <section class="page-grid tabbed-page device-view" aria-label="Your ring">
        <div class="tabs page-tabs" role="tablist" aria-label="Ring sections" data-url-tabs>
            <?php foreach (['status' => 'Status', 'pair' => 'Pair & test', 'hardware' => 'Hardware details'] as $key => $label): ?>
                <button class="tab" type="button" role="tab" id="dv-tab-<?= $key ?>" data-tab-key="<?= $key ?>"
                        aria-selected="<?= $dvTab === $key ? 'true' : 'false' ?>" aria-controls="dv-panel-<?= $key ?>"
                        tabindex="<?= $dvTab === $key ? '0' : '-1' ?>"><?= e($label) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="tab-panels">
            <div class="tab-panel panel" role="tabpanel" id="dv-panel-status" aria-labelledby="dv-tab-status" <?= $dvTab === 'status' ? '' : 'hidden' ?>>
                <div class="panel-head">
                    <h2>Connection</h2>
                    <span class="badge is-<?= e($freshness['status']) ?>" id="dev-freshness-badge">
                        <?= icon($freshness['status'] === 'online' ? 'wifi' : 'alert', 'icon-xs') ?>
                        <span id="dev-freshness-text"><?= e($freshness['label']) ?></span>
                    </span>
                </div>
                <?php if ($primaryDevice):
                    $devTofOk = ((int) ($primaryDevice['live_tof_ok'] ?? 1)) === 1 && !in_array('tof_missing', $primaryDevice['live_causes'] ?? [], true);
                    $devImuOk = ((int) ($primaryDevice['live_imu_ok'] ?? 1)) === 1 && !in_array('imu_missing', $primaryDevice['live_causes'] ?? [], true);
                    ?>
                    <div class="sensor-trio">
                        <article class="sensor-tile">
                            <span class="sensor-name">Touch</span>
                            <strong class="sensor-val" id="dev-fsr"><?= (float) $primaryDevice['live_fsr_pct'] >= 50 ? 'Touched' : 'Not touched' ?></strong>
                        </article>
                        <article class="sensor-tile">
                            <span class="sensor-name">Compression</span>
                            <strong class="sensor-val mono-num" id="dev-tof"><?= $devTofOk ? ((int) $primaryDevice['live_tof_mm'] . ' mm') : '—' ?></strong>
                        </article>
                        <article class="sensor-tile">
                            <span class="sensor-name">Tilt</span>
                            <strong class="sensor-val mono-num" id="dev-imu"><?= $devImuOk ? e(number_format((float) $primaryDevice['live_tilt_deg'], 1)) . '°' : '—' ?></strong>
                            <small class="sensor-range" id="dev-rp"><?= $devImuOk ? ('Pitch ' . e((string) $primaryDevice['live_pitch_deg']) . '°, roll ' . e((string) $primaryDevice['live_roll_deg']) . '°') : 'Not detected' ?></small>
                        </article>
                    </div>
                    <dl class="limit-row device-ack-strip">
                        <div><dt>State</dt><dd id="dev-state"><?= e(fl_state_label($primaryDevice['live_state'])) ?></dd></div>
                        <div><dt>Routine on ring</dt><dd id="dev-ack-routine"><?= $primaryDevice['ack_routine_id'] ? '#' . (int) $primaryDevice['ack_routine_id'] . ' v' . (int) $primaryDevice['ack_routine_version'] : 'None yet' ?></dd></div>
                        <div><dt>Firmware</dt><dd class="mono-num" id="dev-fw"><?= e($primaryDevice['firmware_version']) ?></dd></div>
                    </dl>
                <?php else: ?>
                    <div class="empty-state centered-empty">
                        <span class="empty-icon"><?= icon('device', '', 28) ?></span>
                        <h3>No ring paired yet</h3>
                        <p>Open <strong>Pair &amp; test</strong> to connect your ring over Wi-Fi.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="tab-panel panel" role="tabpanel" id="dv-panel-pair" aria-labelledby="dv-tab-pair" <?= $dvTab === 'pair' ? '' : 'hidden' ?>>
                <h2><?= $primaryDevice ? 'Pair and test' : 'Pair your ring' ?></h2>
                <?php if ($primaryDevice): ?>
                    <div class="badge-row">
                        <span class="badge" id="dev-uid-pill">Ring ID <span class="mono-num"><?= e($primaryDevice['device_uid']) ?></span></span>
                        <span class="badge">Token <span class="mono-num"><?= e($primaryDevice['token_prefix']) ?></span></span>
                    </div>
                    <p class="panel-copy">Test the buzz motor to check the ring responds. Pairing a new ring creates a new token for it.</p>
                <?php else: ?>
                    <p class="panel-copy">Pairing creates a secure token and a ready-to-copy settings file for your ring.</p>
                <?php endif; ?>
                <div class="dev-actions">
                    <button class="btn <?= $primaryDevice ? 'btn-outline' : 'btn-primary' ?>" id="dev-pair-btn" type="button"><?= icon('plus', 'icon-sm') ?> <?= $primaryDevice ? 'Pair new ring' : 'Pair ring' ?></button>
                    <?php if ($primaryDevice): ?>
                        <button class="btn btn-primary" id="dev-motor-btn" type="button"><?= icon('pulse', 'icon-sm') ?> Test buzz</button>
                        <button class="btn btn-outline" id="dev-motor-probe-btn" type="button"><?= icon('pulse', 'icon-sm') ?> Long buzz</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="tab-panel panel" role="tabpanel" id="dv-panel-hardware" aria-labelledby="dv-tab-hardware" <?= $dvTab === 'hardware' ? '' : 'hidden' ?>>
                <h2>Inside your ring</h2>
                <dl class="hw-list hw-list-wide">
                    <dt>Touch</dt><dd>Touch sensor on GPIO 12. Raw 0 means not touched, 1400 means touched.</dd>
                    <dt>Compression</dt><dd>HC-SR04 ultrasonic distance sensor on GPIO 4 / 2.</dd>
                    <dt>Tilt</dt><dd>MPU-6050 motion sensor on I²C address 0x68.</dd>
                    <dt>Buzz</dt><dd>Coin vibration motor on GPIO 13.</dd>
                    <dt>Controller</dt><dd>ESP32-CAM, talking to <code>POST /auth-system/api/device.php</code> with an <code>X-Device-Token</code> over local Wi-Fi.</dd>
                </dl>
            </div>
        </div>
    </section>

    <dialog class="modal-dialog" id="device-modal" aria-labelledby="dev-modal-title">
        <form class="modal-form" id="device-form" novalidate>
            <div class="modal-head">
                <h2 id="dev-modal-title">Pair your ring</h2>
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
