<?php
declare(strict_types=1);

/*
 * Pretends to be the FormLoop ring so the dashboard can be tested without hardware.
 * It sends the same JSON the firmware sends: squeezes every few seconds, a little wobble, and now and then a tilted rep.
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tools\simulate_ring.php http://localhost/formloop/ring/api/ingest.php YOUR_DEVICE_KEY [seconds]
 */

if ($argc < 3) {
    fwrite(STDERR, "Usage: php tools/simulate_ring.php <ingest URL> <device key> [seconds, default 120]\n");
    exit(1);
}

[$url, $key] = [$argv[1], $argv[2]];
$duration = (int) ($argv[3] ?? 120);

$bootId = bin2hex(random_bytes(4));
$start = microtime(true);
$repCounter = 0;
$target = 60;
$pendingReps = [];
$samples = [];
$inRep = false;
$rep = [];
$cycleStart = 0;
$cycle = null;

$millis = static fn (): int => (int) round((microtime(true) - $start) * 1000);

function new_cycle(int $now): array
{
    // One squeeze: rest, ramp up, hold, release. Some squeezes fall short, some tilt.
    return [
        'start' => $now,
        'rest' => random_int(1200, 2500),
        'ramp' => random_int(400, 700),
        'hold' => random_int(600, 1600),
        'release' => random_int(300, 500),
        'peak' => random_int(45, 92),
        'tilt' => random_int(1, 10) <= 2 ? random_int(18, 28) : random_int(1, 8),
    ];
}

function force_at(array $c, int $now): float
{
    $t = $now - $c['start'] - $c['rest'];
    if ($t < 0) {
        return 0;
    }
    if ($t < $c['ramp']) {
        return $c['peak'] * ($t / $c['ramp']);
    }
    $t -= $c['ramp'];
    if ($t < $c['hold']) {
        return $c['peak'] - random_int(0, 4);
    }
    $t -= $c['hold'];
    if ($t < $c['release']) {
        return $c['peak'] * (1 - $t / $c['release']);
    }
    return -1; // cycle finished
}

echo "Simulating the ring for {$duration} s. Open the ring dashboard to watch. Ctrl+C to stop.\n";
$cycle = new_cycle(0);
$lastSend = 0;

while ($millis() < $duration * 1000) {
    $now = $millis();
    $force = force_at($cycle, $now);
    if ($force < 0) {
        $cycle = new_cycle($now);
        $force = 0;
    }
    $force = (int) round(max(0, min(100, $force + random_int(-1, 1))));
    $squeezing = $force > 20;
    $roll = round(($squeezing ? $cycle['tilt'] : 2) * sin($now / 700) + random_int(-10, 10) / 10, 1);
    $pitch = round(random_int(-30, 30) / 10, 1);
    $tilt = (int) max(abs($pitch), abs($roll));

    // Same rep rules as the firmware.
    if (!$inRep && $force >= 15) {
        $inRep = true;
        $rep = ['t' => $now, 'peak' => $force, 'tilt' => $tilt];
    }
    if ($inRep) {
        $rep['peak'] = max($rep['peak'], $force);
        $rep['tilt'] = max($rep['tilt'], $tilt);
        if ($force < 8) {
            $inRep = false;
            $repCounter++;
            $pendingReps[] = ['id' => "{$bootId}-{$repCounter}", 't' => $rep['t'], 'dur' => $now - $rep['t'], 'peak' => $rep['peak'], 'tilt' => $rep['tilt']];
            printf("Rep %d: peak %d%%, tilt %d°\n", $repCounter, $rep['peak'], $rep['tilt']);
        }
    }

    $samples[] = ['t' => $now, 'raw' => 150 + $force * 31, 'f' => $force, 'p' => $pitch, 'r' => $roll];

    if ($now - $lastSend >= 500) {
        $lastSend = $now;
        $body = json_encode(['now' => $millis(), 'samples' => $samples, 'reps' => $pendingReps]);
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nX-Device-Key: {$key}\r\n",
            'content' => $body,
            'timeout' => 2,
            'ignore_errors' => true,
        ]]);
        $reply = @file_get_contents($url, false, $context);
        $samples = [];
        $data = is_string($reply) ? json_decode($reply, true) : null;
        if (is_array($data) && ($data['ok'] ?? false)) {
            $pendingReps = [];
            $target = (int) $data['target'];
            if ($data['buzz']) {
                echo "Bzzzt! (Buzz ring pressed on the dashboard)\n";
            }
        } else {
            echo 'Send failed: ' . (is_array($data) ? ($data['error'] ?? 'unknown error') : 'no response') . "\n";
        }
    }

    usleep(100000); // 10 readings a second, like the firmware
}

echo "Done.\n";
