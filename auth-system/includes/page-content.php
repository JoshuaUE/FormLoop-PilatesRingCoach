<?php
declare(strict_types=1);

$content = [
    'routines' => [
        'icon' => 'routines',
        'title' => 'Your routine library',
        'lede' => 'Bring touch, compression, orientation, timing, and recovery together.',
        'empty_title' => 'No routines yet',
        'empty_text' => 'A routine will hold your compression range, tilt tolerance, hold time, recovery, and repetition count.',
        'cta' => ['Prepare a workout', 'workout', 'play'],
        'tabs' => [
            ['Touch & compression', 'target', 'Hold the touch sensor and keep compression inside its calibrated range so every hold starts from the same place.'],
            ['Orientation', 'calibration', 'Define the permitted deviation from the starting ring angle.'],
            ['Timing & repetitions', 'clock', 'Choose accumulated valid hold time, recovery time, and repetition count.'],
        ],
        'note' => 'Settings stay fixed during a session, so trends compare like with like.',
    ],
    'participants' => [
        'icon' => 'participants',
        'title' => 'People & practice',
        'lede' => 'A profile connects one person to their routines, calibration, and history.',
        'empty_title' => 'Add your first participant',
        'empty_text' => 'Participant profiles keep each practice separate, with its own calibration and session history.',
        'cta' => ['Start a session', 'workout', 'play'],
        'tabs' => [
            ['Participant profile', 'user', 'Keep a display name and optional practice notes.'],
            ['Personal calibration', 'target', 'Associate the profile with the correct ring and mounting version.'],
            ['Practice history', 'sessions', 'Review sessions for the selected participant only.'],
        ],
        'note' => 'One ring can be shared. Calibration keeps each person’s starting point separate.',
    ],
    'workout' => [
        'icon' => 'workout',
        'title' => 'Prepare your workout',
        'lede' => 'Choose your settings, confirm the ring is ready, then practice and review.',
        'empty_title' => 'Before your first hold',
        'empty_text' => 'Choose a participant, saved routine, and calibration profile. The ring acknowledges the settings before practice begins.',
        'cta' => ['Review routines', 'routines', 'routines'],
        'tabs' => [
            ['1. Choose your settings', 'list', 'Participant, routine version, and the matching calibration profile.'],
            ['2. Confirm your ring', 'device', 'Check connection, sensor readiness, and settings acknowledgement.'],
            ['3. Begin your practice', 'play', 'The ring counts valid time and gives correction cues locally.'],
        ],
        'note' => 'Hold time only accumulates while you are touching the sensor and compression and orientation are all in range.',
    ],
    'sessions' => [
        'icon' => 'sessions',
        'title' => 'Your session journal',
        'lede' => 'A record of the effort you put in, hold by hold.',
        'empty_title' => 'No sessions recorded',
        'empty_text' => 'Completed and interrupted workouts will appear here with repetitions, valid hold time, and correction details.',
        'cta' => ['Prepare a workout', 'workout', 'play'],
        'tabs' => [
            ['Completion', 'check', 'Compare completed repetitions with the planned routine.'],
            ['Correction breakdown', 'alert', 'Review tilt, touch, and compression interruptions. Causes can overlap.'],
            ['Repetition timeline', 'clock', 'See holds, corrections, recovery, and sensor faults in order.'],
        ],
        'note' => 'Compare sessions with equivalent routine and calibration settings.',
    ],
    'calibration' => [
        'icon' => 'calibration',
        'title' => 'A personal starting point',
        'lede' => 'Calibration ties sensor readings to a comfortable range.',
        'empty_title' => 'No calibration profiles yet',
        'empty_text' => 'Record a starting point before practice. Recalibrate when the participant or ring mounting changes.',
        'cta' => ['View routines', 'routines', 'routines'],
        'tabs' => [
            ['Touch check', 'target', 'Confirm the touch sensor reads off at rest and on when touched.'],
            ['Compression references', 'arrow-right', 'Record relaxed and compressed ring distances against a stable target.'],
            ['Starting orientation', 'calibration', 'Save the reference pitch and roll, device, and mounting version.'],
        ],
        'note' => 'FormLoop measures ring handling, not full-body posture or muscle engagement.',
    ],
    'device' => [
        'icon' => 'device',
        'title' => 'Your connected ring',
        'lede' => 'One ring, three ways to understand your practice.',
        'empty_title' => 'Waiting for your first connection',
        'empty_text' => 'The ESP32-CAM will send measurements and session events over Wi-Fi. Pairing is not implemented yet.',
        'cta' => ['Check calibration', 'calibration', 'calibration'],
        'tabs' => [
            ['Touch sensor', 'target', 'On/off touch input at the grip.'],
            ['Compression (HC-SR04)', 'arrow-right', 'Ultrasonic distance change as the ring compresses and releases.'],
            ['Orientation (MPU-6050)', 'calibration', 'Pitch and roll relative to your calibrated starting angle.'],
        ],
        'note' => 'Sensor readings describe ring handling only. They do not establish posture or muscle engagement.',
    ],
];

$c = $content[$page];
?>
<div class="page-body">
    <section class="panel workspace-panel" aria-labelledby="workspace-title">
        <div class="panel-head">
            <div>
                <h2 id="workspace-title"><?= e($c['title']) ?></h2>
                <p><?= e($c['lede']) ?></p>
            </div>
            <span class="badge">Getting started</span>
        </div>

        <div class="workspace-content">
            <div class="empty-state">
                <span class="empty-icon"><?= icon($c['icon'], '', 30) ?></span>
                <h3><?= e($c['empty_title']) ?></h3>
                <p><?= e($c['empty_text']) ?></p>
                <a class="btn btn-outline" href="dashboard.php?page=<?= e($c['cta'][1]) ?>">
                    <?= icon($c['cta'][2], 'icon-sm') ?> <?= e($c['cta'][0]) ?>
                </a>
            </div>

            <div class="tabs-wrap">
                <div class="tabs" role="tablist" aria-label="<?= e($c['title']) ?> details">
                    <?php foreach ($c['tabs'] as $i => $tab): ?>
                        <button class="tab" type="button" role="tab"
                                id="tab-<?= e($page) ?>-<?= $i ?>"
                                aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"
                                aria-controls="panel-<?= e($page) ?>-<?= $i ?>"
                                tabindex="<?= $i === 0 ? '0' : '-1' ?>">
                            <?= icon($tab[1], 'icon-sm') ?>
                            <span><?= e($tab[0]) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <?php foreach ($c['tabs'] as $i => $tab): ?>
                    <div class="tab-panel" role="tabpanel"
                         id="panel-<?= e($page) ?>-<?= $i ?>"
                         aria-labelledby="tab-<?= e($page) ?>-<?= $i ?>"
                         tabindex="0"
                         <?= $i === 0 ? '' : 'hidden' ?>>
                        <span class="tab-mark"><?= icon($tab[1]) ?></span>
                        <div>
                            <h3><?= e($tab[0]) ?></h3>
                            <p><?= e($tab[2]) ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <p class="panel-note"><?= icon('shield', 'icon-sm') ?> <?= e($c['note']) ?></p>
    </section>
</div>
