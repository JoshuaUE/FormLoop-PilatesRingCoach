<?php
declare(strict_types=1);

/**
 * Form guide: front-view stick figures drawn as inline SVG.
 * One renderer (fl_pose_svg) + a small pose table per exercise, so adding an
 * exercise means adding numbers, not drawing. Lines use currentColor and the
 * ring uses var(--primary), so figures follow light/dark themes.
 *
 * Angles are degrees from straight down; positive points away from the body
 * (outward), negative points across the body (inward).
 */

const FL_FIG = [
    'head' => [60, 30, 9],
    'neck' => [60, 41],
    'pelvis' => [60, 92],
    'shoulder' => [[46, 50], [74, 50]], // left, right (viewer's left = figure's right; we keep it simple)
    'hip' => [[53, 92], [67, 92]],
    'upper_arm' => 23,
    'forearm' => 21,
    'thigh' => 30,
    'shin' => 30,
];

function fl_limb(array $from, float $angle, float $len, int $side): array
{
    $rad = deg2rad($angle);
    return [$from[0] + $side * sin($rad) * $len, $from[1] + cos($rad) * $len];
}

/** @param array{arms:array, legs:array, ring:array, press?:array} $pose */
function fl_pose_svg(array $pose, string $title): string
{
    $f = FL_FIG;
    $lines = [];
    $line = static function (array $a, array $b) use (&$lines): void {
        $lines[] = sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f"/>', $a[0], $a[1], $b[0], $b[1]);
    };

    $line($f['neck'], $f['pelvis']);
    $line($f['shoulder'][0], $f['shoulder'][1]);
    $line($f['hip'][0], $f['hip'][1]);
    foreach ([0 => -1, 1 => 1] as $i => $side) {
        [$ua, $fa] = $pose['arms'][$i];
        $elbow = fl_limb($f['shoulder'][$i], $ua, $f['upper_arm'], $side);
        $hand = fl_limb($elbow, $fa, $f['forearm'], $side);
        $line($f['shoulder'][$i], $elbow);
        $line($elbow, $hand);
        [$ta, $sa] = $pose['legs'][$i];
        $knee = fl_limb($f['hip'][$i], $ta, $f['thigh'], $side);
        $foot = fl_limb($knee, $sa, $f['shin'], $side);
        $line($f['hip'][$i], $knee);
        $line($knee, $foot);
    }

    [$cx, $cy, $rx, $ry] = $pose['ring'];
    $press = '';
    foreach ($pose['press'] ?? [] as [$x1, $y1, $x2, $y2]) {
        $ang = atan2($y2 - $y1, $x2 - $x1);
        $h1 = [$x2 - 5 * cos($ang - 0.5), $y2 - 5 * sin($ang - 0.5)];
        $h2 = [$x2 - 5 * cos($ang + 0.5), $y2 - 5 * sin($ang + 0.5)];
        $press .= sprintf(
            '<path class="pose-press" d="M%.1f %.1fL%.1f %.1fM%.1f %.1fL%.1f %.1fL%.1f %.1f"/>',
            $x1, $y1, $x2, $y2, $h1[0], $h1[1], $x2, $y2, $h2[0], $h2[1]
        );
    }

    return sprintf(
        '<svg class="pose-svg" viewBox="0 0 120 160" role="img" aria-labelledby="%1$s"><title id="%1$s">%2$s</title>'
        . '<g class="pose-body">%3$s<circle cx="%4$d" cy="%5$d" r="%6$d"/></g>'
        . '<ellipse class="pose-ring" cx="%7$.1f" cy="%8$.1f" rx="%9$.1f" ry="%10$.1f"/>%11$s</svg>',
        'pose-' . bin2hex(random_bytes(4)),
        htmlspecialchars($title, ENT_QUOTES, 'UTF-8'),
        implode('', $lines),
        $f['head'][0], $f['head'][1], $f['head'][2],
        $cx, $cy, $rx, $ry,
        $press
    );
}

/** Standing legs used by most poses. */
const FL_LEGS_STAND = [[6, 0], [6, 0]];

const FL_FORM_GUIDES = [
    'hands_chest_press' => [
        'name' => 'Chest-level palm press',
        'start' => ['arms' => [[28, -95], [28, -95]], 'legs' => FL_LEGS_STAND, 'ring' => [60, 66, 9, 15]],
        'hold' => ['arms' => [[22, -112], [22, -112]], 'legs' => FL_LEGS_STAND, 'ring' => [60, 64, 5, 16],
            'press' => [[38, 64, 50, 64], [82, 64, 70, 64]]],
        'cues' => [
            'Stand tall, feet hip-width apart, ring between both palms at chest height.',
            'Press palms evenly toward each other; keep elbows level with each other.',
            'Keep one palm on the touch sensor the whole hold; breathe out as you press.',
        ],
    ],
    'arms_overhead_press' => [
        'name' => 'Overhead arm squeeze',
        'start' => ['arms' => [[160, 215], [160, 215]], 'legs' => FL_LEGS_STAND, 'ring' => [60, 10, 9, 9]],
        'hold' => ['arms' => [[160, 225], [160, 225]], 'legs' => FL_LEGS_STAND, 'ring' => [60, 11, 6, 10],
            'press' => [[38, 11, 49, 11], [82, 11, 71, 11]]],
        'cues' => [
            'Raise the ring overhead with soft, slightly bent elbows.',
            'Squeeze inward evenly; keep your shoulders down, away from your ears.',
            'Keep the ring level. A long buzz means it is tilting.',
        ],
    ],
    'arms_forearm_press' => [
        'name' => 'Forearm isometric press',
        'start' => ['arms' => [[8, -80], [8, -80]], 'legs' => FL_LEGS_STAND, 'ring' => [60, 72, 8, 13]],
        'hold' => ['arms' => [[4, -92], [4, -92]], 'legs' => FL_LEGS_STAND, 'ring' => [60, 72, 5, 14],
            'press' => [[40, 66, 51, 70], [80, 66, 69, 70]]],
        'cues' => [
            'Elbows bent 90° and tucked at your sides; ring between your forearms.',
            'Press forearms together without lifting your elbows.',
            'Wrists straight and relaxed; press from the forearms, not the hands.',
        ],
    ],
    'thighs_standing_squeeze' => [
        'name' => 'Standing inner-thigh squeeze',
        'start' => ['arms' => [[14, 8], [14, 8]], 'legs' => [[10, 0], [10, 0]], 'ring' => [60, 112, 7, 11]],
        'hold' => ['arms' => [[14, 8], [14, 8]], 'legs' => [[5, 2], [5, 2]], 'ring' => [60, 112, 4, 12],
            'press' => [[44, 112, 53, 112], [76, 112, 67, 112]]],
        'cues' => [
            'Feet hip-width apart, ring placed between your upper thighs.',
            'Squeeze the thighs together gently; keep knees soft, not locked.',
            'Hips level and spine tall; hold a wall or chair if you need balance.',
        ],
    ],
    'hands_side_hip_press' => [
        'name' => 'Single-arm side press',
        'start' => ['arms' => [[14, 8], [20, 0]], 'legs' => FL_LEGS_STAND, 'ring' => [76, 92, 5, 11]],
        'hold' => ['arms' => [[14, 8], [16, -5]], 'legs' => FL_LEGS_STAND, 'ring' => [74.5, 92, 3.5, 12],
            'press' => [[93, 92, 83, 92]]],
        'cues' => [
            'Stand upright; place the ring between one palm and your outer hip.',
            'Press the palm in toward the hip without leaning sideways.',
            'Switch sides after the set so both sides get equal work.',
        ],
    ],
];

/** Guide for a routine; routines without an exercise key fall back to the chest press. */
function fl_form_guide_for(?string $exerciseKey): array
{
    $key = ($exerciseKey !== null && isset(FL_FORM_GUIDES[$exerciseKey])) ? $exerciseKey : 'hands_chest_press';
    return ['key' => $key] + FL_FORM_GUIDES[$key];
}
