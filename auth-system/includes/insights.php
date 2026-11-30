<?php
declare(strict_types=1);

/**
 * Practice insights (stats + recommendation) and the opt-in community list.
 * Everything counts sessions with FL_COUNTED_SQL so numbers match the rest of the app.
 */

const FL_LEVEL_ORDER = ['Beginner' => 0, 'Intermediate' => 1, 'Focused' => 2];

const FL_CAUSE_LABELS = [
    'squeeze' => 'Touch contact',
    'compression' => 'Compression range',
    'tilt' => 'Ring tilt',
];

const FL_FOCUS_TIPS = [
    'squeeze' => 'Keep your palm on the touch sensor for the whole hold. Lifting it pauses the timer.',
    'compression' => 'Press to the same depth every rep. If you feel 2 short buzzes, ease off or press a little more.',
    'tilt' => 'Keep the ring level: elbows at the same height, wrists straight.',
    'none' => 'Breathe out as you press and in as you release. Smooth beats strong.',
];

function fl_manila_today(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
}

/** Current and longest run of consecutive active days. Today or yesterday keeps a streak alive. */
function fl_streaks(array $activeDates): array
{
    if ($activeDates === []) {
        return ['current' => 0, 'longest' => 0];
    }
    $set = array_fill_keys($activeDates, true);
    sort($activeDates);
    $longest = 0;
    $run = 0;
    $prev = null;
    foreach ($activeDates as $d) {
        $run = ($prev !== null && (new DateTimeImmutable($prev))->modify('+1 day')->format('Y-m-d') === $d) ? $run + 1 : 1;
        $longest = max($longest, $run);
        $prev = $d;
    }
    $today = fl_manila_today();
    $cursor = isset($set[$today->format('Y-m-d')]) ? $today : $today->modify('-1 day');
    $current = 0;
    while (isset($set[$cursor->format('Y-m-d')])) {
        $current++;
        $cursor = $cursor->modify('-1 day');
    }
    return ['current' => $current, 'longest' => $longest];
}

function fl_fetch_insights(PDO $pdo, int $userId, array $state): array
{
    $counted = FL_COUNTED_SQL;
    $fullSet = FL_FULL_SET_SQL;
    $today = fl_manila_today();
    $d14 = $today->modify('-13 days')->format('Y-m-d 00:00:00');
    $d28 = $today->modify('-27 days')->format('Y-m-d 00:00:00');
    $d30 = $today->modify('-29 days')->format('Y-m-d 00:00:00');

    $dates = $pdo->prepare("SELECT DISTINCT DATE(started_at) AS d FROM sessions WHERE user_id = ? AND {$counted} ORDER BY d");
    $dates->execute([$userId]);
    $activeDates = array_map('strval', array_column($dates->fetchAll(), 'd'));
    $streaks = fl_streaks($activeDates);
    $days28 = count(array_filter($activeDates, static fn ($d) => $d >= substr($d28, 0, 10)));

    $agg = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN {$counted} AND started_at >= ? THEN 1 ELSE 0 END) AS sessions30,
            SUM(CASE WHEN {$fullSet} AND started_at >= ? THEN 1 ELSE 0 END) AS full30,
            MAX(CASE WHEN {$counted} THEN valid_hold_ms END) AS longest_set_ms,
            SUM(CASE WHEN {$counted} THEN valid_hold_ms ELSE 0 END) AS valid_ms,
            SUM(CASE WHEN {$counted} THEN elapsed_wall_ms ELSE 0 END) AS wall_ms,
            SUM(CASE WHEN {$counted} AND started_at >= ? THEN valid_hold_ms ELSE 0 END) AS valid_last14,
            SUM(CASE WHEN {$counted} AND started_at >= ? AND started_at < ? THEN valid_hold_ms ELSE 0 END) AS valid_prev14,
            SUM(CASE WHEN status IN ('fault','incomplete_reboot') AND started_at >= ? THEN 1 ELSE 0 END) AS faults30,
            SUM(CASE WHEN started_at >= ? THEN 1 ELSE 0 END) AS all30,
            MAX(CASE WHEN {$counted} THEN started_at END) AS last_at
         FROM sessions WHERE user_id = ?"
    );
    $prev14 = $today->modify('-27 days')->format('Y-m-d 00:00:00');
    $agg->execute([$d30, $d30, $d14, $prev14, $d14, $d30, $d30, $userId]);
    $a = $agg->fetch() ?: [];

    $causeStmt = $pdo->prepare(
        "SELECT e.causes_json FROM session_events e JOIN sessions s ON s.id = e.session_id
         WHERE s.user_id = ? AND e.event_type = 'episode_start' AND s.started_at >= ?"
    );
    $causeStmt->execute([$userId, $d30]);
    $causeCounts = ['squeeze' => 0, 'compression' => 0, 'tilt' => 0];
    foreach ($causeStmt->fetchAll() as $row) {
        foreach ((array) json_decode((string) $row['causes_json'], true) as $c) {
            if (isset($causeCounts[$c])) {
                $causeCounts[$c]++;
            }
        }
    }
    arsort($causeCounts);
    $topCause = (int) reset($causeCounts) > 0 ? (string) array_key_first($causeCounts) : null;

    $zoneStmt = $pdo->prepare(
        "SELECT r.body_zone AS zone, COUNT(*) AS n, MAX(s.started_at) AS last_at
         FROM sessions s JOIN routines r ON r.id = s.routine_id
         WHERE s.user_id = ? AND {$counted}
         GROUP BY r.body_zone"
    );
    $zoneStmt->execute([$userId]);
    $zones = [];
    foreach ($zoneStmt->fetchAll() as $z) {
        $zones[(string) $z['zone']] = ['count' => (int) $z['n'], 'last_at' => (string) $z['last_at']];
    }

    $validLast = (int) ($a['valid_last14'] ?? 0);
    $validPrev = (int) ($a['valid_prev14'] ?? 0);
    $trend = 'steady';
    if ($validPrev === 0 && $validLast > 0) {
        $trend = 'up';
    } elseif ($validPrev > 0) {
        $change = ($validLast - $validPrev) / $validPrev;
        $trend = $change > 0.10 ? 'up' : ($change < -0.10 ? 'down' : 'steady');
    }

    $sessions30 = (int) ($a['sessions30'] ?? 0);
    $lastAt = $a['last_at'] ?? null;
    $daysSince = $lastAt ? (int) $today->diff(new DateTimeImmutable(substr((string) $lastAt, 0, 10)))->days : null;

    $stats = [
        'streak' => $streaks['current'],
        'longest_streak' => $streaks['longest'],
        'active_days_28' => $days28,
        'consistency_pct' => (int) min(100, round($days28 / 12 * 100)),
        'sessions_30' => $sessions30,
        'completion_pct' => $sessions30 > 0 ? (int) round(((int) $a['full30']) / $sessions30 * 100) : null,
        'longest_set_s' => $a['longest_set_ms'] !== null ? round(((int) $a['longest_set_ms']) / 1000, 1) : null,
        'trend' => $trend,
        'valid_min_14' => round($validLast / 60000, 1),
        'top_cause' => $topCause,
        'top_cause_label' => $topCause !== null ? FL_CAUSE_LABELS[$topCause] : null,
        'cause_counts' => $causeCounts,
        'zones' => $zones,
        'days_since_last' => $daysSince,
        'fault_rate' => ((int) ($a['all30'] ?? 0)) > 0 ? ((int) $a['faults30']) / ((int) $a['all30']) : 0.0,
        'summary' => '',
    ];
    $stats['summary'] = fl_stats_summary($stats);

    return [
        'stats' => $stats,
        'recommendation' => fl_recommend($pdo, $userId, $state, $stats),
    ];
}

/** One or two plain sentences describing the user's pattern. */
function fl_stats_summary(array $s): string
{
    if ($s['sessions_30'] === 0) {
        return 'No sets in the last 30 days yet. Finish one set and your summary starts here.';
    }
    $parts = [];
    $parts[] = $s['streak'] > 1
        ? "You're on a {$s['streak']}-day streak."
        : "You practised on {$s['active_days_28']} of the last 28 days.";
    if ($s['trend'] === 'up') {
        $parts[] = 'Your time in good form is up on the previous two weeks.';
    } elseif ($s['trend'] === 'down') {
        $parts[] = 'Your time in good form dipped versus the previous two weeks.';
    }
    if ($s['top_cause_label'] !== null) {
        $parts[] = 'Most pauses come from ' . mb_strtolower($s['top_cause_label']) . '.';
    }
    return implode(' ', $parts);
}

/**
 * Pick one routine to do next, with up to 3 reasons. Deterministic and explainable.
 * Never edits a routine; only suggests.
 */
function fl_recommend(PDO $pdo, int $userId, array $state, array $stats): array
{
    $routines = $state['routines'] ?? [];
    $tip = FL_FOCUS_TIPS[$stats['top_cause'] ?? 'none'] ?? FL_FOCUS_TIPS['none'];
    if ($routines === []) {
        return ['routine' => null, 'reasons' => [], 'tip' => $tip, 'gate' => 'no_routines'];
    }

    $counted = FL_COUNTED_SQL;
    $per = $pdo->prepare(
        "SELECT routine_id,
                SUM(completed_reps) AS done, SUM(planned_reps) AS planned,
                MAX(started_at) AS last_at, COUNT(*) AS n
         FROM sessions WHERE user_id = ? AND routine_id IS NOT NULL AND {$counted}
         GROUP BY routine_id"
    );
    $per->execute([$userId]);
    $byRoutine = [];
    foreach ($per->fetchAll() as $row) {
        $byRoutine[(int) $row['routine_id']] = $row;
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    $today = fl_manila_today();
    $zoneLastDays = [];
    foreach ($routines as $r) {
        $zone = (string) $r['body_zone'];
        $last = $stats['zones'][$zone]['last_at'] ?? null;
        $zoneLastDays[$zone] = $last ? (int) $today->diff(new DateTimeImmutable(substr($last, 0, 10)))->days : 999;
    }
    $staleZone = array_search(max($zoneLastDays), $zoneLastDays, true);

    $best = null;
    foreach ($routines as $r) {
        $id = (int) $r['id'];
        $level = FL_LEVEL_ORDER[$r['level_label']] ?? 0;
        $hist = $byRoutine[$id] ?? null;
        $completion = $hist && (int) $hist['planned'] > 0 ? (int) $hist['done'] / (int) $hist['planned'] : null;
        $score = 0;
        $why = [];

        if (($stats['days_since_last'] ?? 999) >= 4 && $level === 0) {
            $score += 3;
            $d = $stats['days_since_last'];
            $why[] = [3, $d === null ? 'A gentle first set to get started.' : "It's been {$d} days, so ease back in gently."];
        }
        if ($stats['sessions_30'] === 0 && $level === 0 && $why === []) {
            $score += 3;
            $why[] = [3, 'A gentle first set to get started.'];
        }
        if ($completion !== null && $completion < 0.6 && $level === 0) {
            $score += 2;
            $why[] = [2, 'You finished ' . (int) round($completion * 100) . '% of planned reps here; build that up first.'];
        }
        if ((string) $r['body_zone'] === $staleZone && $zoneLastDays[$staleZone] >= 3) {
            $score += 2;
            $days = $zoneLastDays[$staleZone];
            $zw = strtolower((string) $staleZone);
            $why[] = [2, $days >= 999 ? "You haven't trained your {$zw} yet." : "Your {$zw} haven't been trained in {$days} days."];
        }
        if ($completion !== null && $completion >= 0.95 && $level === 0) {
            // Mastered a beginner routine: favour the next level in the same zone instead.
            $score -= 1;
        }
        if ($level === 1 && $completion === null) {
            foreach ($routines as $other) {
                $oc = $byRoutine[(int) $other['id']] ?? null;
                if ($oc && (string) $other['body_zone'] === (string) $r['body_zone'] && (FL_LEVEL_ORDER[$other['level_label']] ?? 0) === 0
                    && (int) $oc['planned'] > 0 && (int) $oc['done'] / (int) $oc['planned'] >= 0.95 && (int) $oc['n'] >= 3) {
                    $score += 2;
                    $why[] = [2, 'You complete the beginner version reliably. Ready for a step up.'];
                    break;
                }
            }
        }
        if ($stats['fault_rate'] > 0.4 && $level === 0) {
            $score += 1;
            $why[] = [1, 'Recent sets were often interrupted, so keep it simple while the ring settles.'];
        }
        if ($hist && $hist['last_at'] && $now->getTimestamp() - strtotime((string) $hist['last_at']) < 86400) {
            $score -= 1;
        }
        if (empty($r['is_calibrated'])) {
            $score -= 1;
        }

        if ($best === null || $score > $best['score']) {
            usort($why, static fn ($x, $y) => $y[0] <=> $x[0]);
            $best = ['score' => $score, 'routine' => $r, 'reasons' => array_slice(array_column($why, 1), 0, 3)];
        }
    }

    $gate = null;
    if (($state['primary_device'] ?? null) === null) {
        $gate = 'pair';
    } elseif (empty($best['routine']['is_calibrated'])) {
        $gate = 'calibrate';
    }
    if ($best['reasons'] === []) {
        $best['reasons'][] = 'A balanced pick for today based on your recent sets.';
    }

    return ['routine' => $best['routine'], 'reasons' => $best['reasons'], 'tip' => $tip, 'gate' => $gate];
}

/**
 * Community list: only users who opted in, and only when the viewer opted in too.
 * Returns explicit public fields. Never body metrics.
 */
function fl_fetch_community(PDO $pdo, int $viewerId): array
{
    $me = $pdo->prepare('SELECT COALESCE(show_in_community, 0) FROM user_profiles WHERE user_id = ?');
    $me->execute([$viewerId]);
    if ((int) $me->fetchColumn() !== 1) {
        return ['opted_in' => false, 'members' => []];
    }

    $members = $pdo->query(
        'SELECT u.id, u.username, p.display_name, p.avatar_file, p.avatar_updated_at
         FROM user_profiles p JOIN users u ON u.id = p.user_id
         WHERE p.show_in_community = 1
         ORDER BY p.community_joined_at ASC
         LIMIT 50'
    )->fetchAll();
    if ($members === []) {
        return ['opted_in' => true, 'members' => []];
    }

    $ids = array_map(static fn ($m) => (int) $m['id'], $members);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $counted = FL_COUNTED_SQL;
    $since = fl_manila_today()->modify('-29 days')->format('Y-m-d 00:00:00');
    $stmt = $pdo->prepare(
        "SELECT user_id, DATE(started_at) AS d, COUNT(*) AS n, SUM(completed_reps) AS reps,
                SUM(CASE WHEN started_at >= ? THEN 1 ELSE 0 END) AS n30
         FROM sessions WHERE user_id IN ({$in}) AND {$counted}
         GROUP BY user_id, DATE(started_at)"
    );
    $stmt->execute(array_merge([$since], $ids));
    $per = [];
    foreach ($stmt->fetchAll() as $row) {
        $uid = (int) $row['user_id'];
        $per[$uid]['dates'][] = (string) $row['d'];
        $per[$uid]['reps'] = ($per[$uid]['reps'] ?? 0) + (int) $row['reps'];
        $per[$uid]['n30'] = ($per[$uid]['n30'] ?? 0) + (int) $row['n30'];
    }

    $out = [];
    foreach ($members as $m) {
        $uid = (int) $m['id'];
        $out[] = [
            'id' => $uid,
            'name' => fl_profile_name($m),
            'avatar_url' => fl_avatar_url($uid, $m['avatar_file'], $m['avatar_updated_at']),
            'is_you' => $uid === $viewerId,
            'streak' => fl_streaks($per[$uid]['dates'] ?? [])['current'],
            'sessions_30' => (int) ($per[$uid]['n30'] ?? 0),
            'total_reps' => (int) ($per[$uid]['reps'] ?? 0),
        ];
    }
    usort($out, static fn ($x, $y) => [$y['streak'], $y['sessions_30']] <=> [$x['streak'], $x['sessions_30']]);
    return ['opted_in' => true, 'members' => $out];
}
