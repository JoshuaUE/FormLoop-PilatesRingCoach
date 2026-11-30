<?php
declare(strict_types=1);

$pgTab = in_array($tab, ['stats', 'history', 'community'], true) ? $tab : 'stats';
$stats = $insights['stats'] ?? [];
$sessions = $flState['sessions'] ?? [];
$bmi = fl_bmi(isset($profile['height_cm']) ? (float) $profile['height_cm'] : null, isset($profile['weight_kg']) ? (float) $profile['weight_kg'] : null);
$community = isset($pdo) ? fl_fetch_community($pdo, $userId) : ['opted_in' => false, 'members' => []];
$trendIcon = ['up' => 'trend-up', 'down' => 'trend-down', 'steady' => 'pulse'][$stats['trend'] ?? 'steady'];
$trendText = ['up' => 'Up on the previous 2 weeks', 'down' => 'Down on the previous 2 weeks', 'steady' => 'Steady versus the previous 2 weeks'][$stats['trend'] ?? 'steady'];
$statusLabel = static fn (string $s): string => match ($s) {
    'completed' => 'Completed',
    'stopped' => 'Stopped early',
    'fault' => 'Sensor problem',
    default => 'Ring restarted',
};
?>
<section class="page-grid tabbed-page" aria-label="Progress">
    <div class="tabs page-tabs" role="tablist" aria-label="Progress sections" data-url-tabs>
        <?php foreach (['stats' => 'My stats', 'history' => 'History', 'community' => 'Community'] as $key => $label): ?>
            <button class="tab" type="button" role="tab" id="pg-tab-<?= $key ?>" data-tab-key="<?= $key ?>"
                    aria-selected="<?= $pgTab === $key ? 'true' : 'false' ?>" aria-controls="pg-panel-<?= $key ?>"
                    tabindex="<?= $pgTab === $key ? '0' : '-1' ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
    </div>

    <div class="tab-panels">
        <!-- My stats -->
        <div class="tab-panel panel stats-panel" role="tabpanel" id="pg-panel-stats" aria-labelledby="pg-tab-stats" <?= $pgTab === 'stats' ? '' : 'hidden' ?>>
            <p class="stats-summary"><?= e($stats['summary'] ?? '') ?></p>
            <div class="stat-tiles">
                <div class="stat-tile">
                    <span class="kpi-label"><?= icon('flame', 'icon-sm') ?> Streak</span>
                    <strong class="kpi-value mono-num"><?= (int) ($stats['streak'] ?? 0) ?> <small><?= (int) ($stats['streak'] ?? 0) === 1 ? 'day' : 'days' ?></small></strong>
                    <small class="kpi-note">Longest: <?= (int) ($stats['longest_streak'] ?? 0) ?> <?= (int) ($stats['longest_streak'] ?? 0) === 1 ? 'day' : 'days' ?></small>
                </div>
                <div class="stat-tile">
                    <span class="kpi-label">Consistency</span>
                    <strong class="kpi-value mono-num"><?= (int) ($stats['consistency_pct'] ?? 0) ?><small>%</small></strong>
                    <small class="kpi-note"><?= (int) ($stats['active_days_28'] ?? 0) ?> of 12 practice days (4 weeks)</small>
                </div>
                <div class="stat-tile">
                    <span class="kpi-label">Full sets</span>
                    <strong class="kpi-value mono-num"><?= $stats['completion_pct'] !== null ? (int) $stats['completion_pct'] . '<small>%</small>' : '—' ?></strong>
                    <small class="kpi-note">Of <?= (int) ($stats['sessions_30'] ?? 0) ?> sets in 30 days</small>
                </div>
                <div class="stat-tile">
                    <span class="kpi-label">Longest set</span>
                    <strong class="kpi-value mono-num"><?= $stats['longest_set_s'] !== null ? e((string) $stats['longest_set_s']) . ' <small>s</small>' : '—' ?></strong>
                    <small class="kpi-note">Held in good form</small>
                </div>
                <div class="stat-tile">
                    <span class="kpi-label"><?= icon($trendIcon, 'icon-sm') ?> Hold, 14 days</span>
                    <strong class="kpi-value mono-num"><?= e((string) ($stats['valid_min_14'] ?? 0)) ?> <small>min</small></strong>
                    <small class="kpi-note"><?= e($trendText) ?></small>
                </div>
                <div class="stat-tile">
                    <span class="kpi-label">Most common pause</span>
                    <strong class="kpi-value kpi-text"><?= e($stats['top_cause_label'] ?? 'None yet') ?></strong>
                    <small class="kpi-note">Last 30 days</small>
                </div>
                <div class="stat-tile bmi-tile">
                    <span class="kpi-label">BMI <span class="private-tag">Only you</span></span>
                    <?php if ($bmi !== null): ?>
                        <strong class="kpi-value mono-num"><?= e(number_format($bmi['value'], 1)) ?></strong>
                        <small class="kpi-note"><?= e($bmi['band']) ?>. General info, not medical advice.</small>
                    <?php else: ?>
                        <strong class="kpi-value kpi-text">Not set</strong>
                        <small class="kpi-note"><a class="text-link" href="dashboard.php?page=settings&tab=body">Add height and weight</a></small>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- History -->
        <div class="tab-panel panel history-panel" role="tabpanel" id="pg-panel-history" aria-labelledby="pg-tab-history" <?= $pgTab === 'history' ? '' : 'hidden' ?>>
            <?php if ($sessions === []): ?>
                <div class="empty-state centered-empty">
                    <span class="empty-icon"><?= icon('sessions', '', 28) ?></span>
                    <h3>No sets yet</h3>
                    <p>Finish or stop a workout and it will appear here with reps, pauses, and a timeline.</p>
                    <a class="btn btn-primary" href="dashboard.php?page=workout"><?= icon('play', 'icon-sm') ?> Go to workout</a>
                </div>
            <?php else: ?>
                <div class="history-list-wrap">
                    <label class="chip-toggle">
                        <input type="checkbox" id="ses-show-all"> Show interrupted sets
                    </label>
                    <ul class="history-list scroll-box" id="ses-list" aria-label="Past sets">
                        <?php foreach ($sessions as $i => $s): $counted = (int) $s['is_counted'] === 1; ?>
                            <li <?= $counted ? '' : 'class="is-interrupted" hidden' ?>>
                                <button class="history-item" type="button" data-session-id="<?= (int) $s['id'] ?>" aria-pressed="false">
                                    <span class="history-name"><?= e($s['routine_name_snapshot']) ?></span>
                                    <span class="history-meta"><?= (int) $s['completed_reps'] ?> of <?= (int) $s['planned_reps'] ?> reps</span>
                                    <span class="history-date"><?= e((new DateTimeImmutable((string) $s['started_at']))->format('D j M, g:i a')) ?></span>
                                    <span class="badge <?= $s['status'] === 'completed' ? 'is-online' : 'is-stale' ?>"><?= e($statusLabel((string) $s['status'])) ?></span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="ses-detail" id="ses-detail" aria-live="polite">
                    <div class="ses-detail-head">
                        <h2 id="ses-detail-title">Select a set</h2>
                        <span class="badge" id="ses-status-badge"></span>
                        <button class="icon-btn ses-detail-close" type="button" id="ses-detail-close" aria-label="Close details"><?= icon('x', 'icon-sm') ?></button>
                    </div>
                    <div class="session-kpis" id="ses-summary-grid"></div>
                    <div class="cause-grid" id="ses-causes-grid"></div>
                    <h3 class="timeline-title">Timeline</h3>
                    <div class="timeline-list scroll-box" id="ses-timeline-list"></div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Community (opt-in, reciprocal) -->
        <div class="tab-panel panel community-panel" role="tabpanel" id="pg-panel-community" aria-labelledby="pg-tab-community" <?= $pgTab === 'community' ? '' : 'hidden' ?>>
            <?php if (!$community['opted_in']): ?>
                <div class="empty-state centered-empty">
                    <span class="empty-icon"><?= icon('users', '', 28) ?></span>
                    <h3>Practise alongside others</h3>
                    <p>Join to see members who chose to share their streak, sets, and reps. Others will see your name, picture, and the same stats. Your body details are never shared.</p>
                    <button class="btn btn-primary" type="button" id="community-join-btn"><?= icon('users', 'icon-sm') ?> Join Community</button>
                </div>
            <?php else: ?>
                <div class="panel-head">
                    <h2>Members</h2>
                    <a class="text-link" href="dashboard.php?page=settings&tab=privacy">Privacy settings</a>
                </div>
                <?php if (count($community['members']) <= 1): ?>
                    <p class="panel-copy">You're the first one here. Members appear as others join.</p>
                <?php endif; ?>
                <ul class="member-list scroll-box">
                    <?php foreach ($community['members'] as $m): ?>
                        <li class="member<?= $m['is_you'] ? ' is-you' : '' ?>">
                            <?= app_avatar(['avatar_url' => $m['avatar_url'], 'initial' => mb_strtoupper(mb_substr($m['name'], 0, 1))], 'avatar') ?>
                            <span class="member-name"><?= e($m['name']) ?><?= $m['is_you'] ? ' <span class="badge">You</span>' : '' ?></span>
                            <span class="member-stat"><?= icon('flame', 'icon-sm') ?> <span class="mono-num"><?= (int) $m['streak'] ?></span> <span class="member-unit">day streak</span></span>
                            <span class="member-stat"><span class="mono-num"><?= (int) $m['sessions_30'] ?></span> <span class="member-unit">sets in 30 days</span></span>
                            <span class="member-stat"><span class="mono-num"><?= (int) $m['total_reps'] ?></span> <span class="member-unit">reps</span></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</section>
