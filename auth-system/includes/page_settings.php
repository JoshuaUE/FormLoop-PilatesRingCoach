<?php
declare(strict_types=1);

$stTab = in_array($tab, ['profile', 'appearance', 'body', 'privacy'], true) ? $tab : 'profile';
$bmiNow = fl_bmi(isset($profile['height_cm']) ? (float) $profile['height_cm'] : null, isset($profile['weight_kg']) ? (float) $profile['weight_kg'] : null);
$themeNow = (string) ($profile['theme'] ?? 'system');
?>
<section class="page-grid tabbed-page" aria-label="Settings">
    <div class="tabs page-tabs" role="tablist" aria-label="Settings sections" data-url-tabs>
        <?php foreach (['profile' => 'Profile', 'appearance' => 'Appearance', 'body' => 'Body', 'privacy' => 'Privacy'] as $key => $label): ?>
            <button class="tab" type="button" role="tab" id="st-tab-<?= $key ?>" data-tab-key="<?= $key ?>"
                    aria-selected="<?= $stTab === $key ? 'true' : 'false' ?>" aria-controls="st-panel-<?= $key ?>"
                    tabindex="<?= $stTab === $key ? '0' : '-1' ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
    </div>

    <div class="tab-panels">
        <!-- Profile: picture + display name -->
        <div class="tab-panel panel settings-panel" role="tabpanel" id="st-panel-profile" aria-labelledby="st-tab-profile" <?= $stTab === 'profile' ? '' : 'hidden' ?>>
            <div class="avatar-editor">
                <div class="avatar-preview" id="avatar-preview">
                    <?= app_avatar($profile, 'avatar avatar-lg') ?>
                </div>
                <div class="avatar-actions">
                    <label class="btn btn-outline" for="avatar-input"><?= icon('camera', 'icon-sm') ?> Choose picture</label>
                    <input class="sr-only" type="file" id="avatar-input" accept="image/jpeg,image/png,image/webp">
                    <button class="btn btn-ghost" type="button" id="avatar-remove" <?= empty($profile['avatar_url']) ? 'hidden' : '' ?>>Remove picture</button>
                    <small class="field-hint">JPG, PNG or WebP. It's cropped to a square.</small>
                </div>
            </div>
            <form class="settings-form" id="profile-form" novalidate>
                <div class="field">
                    <label for="pf-display-name">Display name</label>
                    <input id="pf-display-name" type="text" maxlength="40" value="<?= e((string) ($profile['display_name'] ?? '')) ?>"
                           placeholder="<?= e((string) ($profile['username'] ?? '')) ?>" aria-describedby="pf-display-hint pf-display-error">
                    <small class="field-hint" id="pf-display-hint">Shown on your dashboard and, if you join, in Community. Leave blank to use your username.</small>
                    <p class="field-error" id="pf-display-error" hidden></p>
                </div>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Save profile</button>
                </div>
            </form>
        </div>

        <!-- Appearance: theme -->
        <div class="tab-panel panel settings-panel" role="tabpanel" id="st-panel-appearance" aria-labelledby="st-tab-appearance" <?= $stTab === 'appearance' ? '' : 'hidden' ?>>
            <fieldset class="choice-group">
                <legend>Theme</legend>
                <?php foreach (['system' => ['Match my device', 'pulse'], 'light' => ['Light', 'sun'], 'dark' => ['Dark', 'moon']] as $value => [$label, $ic]): ?>
                    <label class="choice">
                        <input type="radio" name="theme" value="<?= $value ?>" <?= $themeNow === $value ? 'checked' : '' ?>>
                        <span class="choice-body"><?= icon($ic, 'icon-sm') ?> <?= e($label) ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <p class="panel-copy">Changes apply right away and are saved to your account.</p>
        </div>

        <!-- Body: private metrics -->
        <div class="tab-panel panel settings-panel" role="tabpanel" id="st-panel-body" aria-labelledby="st-tab-body" <?= $stTab === 'body' ? '' : 'hidden' ?>>
            <p class="panel-copy">Used only to show your BMI on <strong>Progress</strong>. Only you can see these. Never shared with Community.</p>
            <form class="settings-form" id="body-form" novalidate>
                <div class="form-grid-2">
                    <div class="field">
                        <label for="bd-height">Height (cm)</label>
                        <input id="bd-height" type="number" inputmode="decimal" min="100" max="250" step="0.1" value="<?= e((string) ($profile['height_cm'] ?? '')) ?>">
                    </div>
                    <div class="field">
                        <label for="bd-weight">Weight (kg)</label>
                        <input id="bd-weight" type="number" inputmode="decimal" min="25" max="300" step="0.1" value="<?= e((string) ($profile['weight_kg'] ?? '')) ?>">
                    </div>
                </div>
                <p class="field-error" id="bd-error" hidden></p>
                <p class="bmi-readout" id="bmi-readout"><?= $bmiNow ? 'BMI ' . e(number_format($bmiNow['value'], 1)) . ', ' . e(mb_strtolower($bmiNow['band'])) . '. General info, not medical advice.' : 'Enter both to see your BMI.' ?></p>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Save body details</button>
                    <button class="btn btn-ghost" type="button" id="bd-clear">Clear</button>
                </div>
            </form>
        </div>

        <!-- Privacy: community opt-in -->
        <div class="tab-panel panel settings-panel" role="tabpanel" id="st-panel-privacy" aria-labelledby="st-tab-privacy" <?= $stTab === 'privacy' ? '' : 'hidden' ?>>
            <label class="switch-row">
                <span class="switch-copy">
                    <strong>Show me in Community</strong>
                    <small>Members who also joined see your name, picture, streak, sets, and reps. Never your height, weight, or BMI.</small>
                </span>
                <input class="switch" type="checkbox" role="switch" id="community-toggle" <?= (int) ($profile['show_in_community'] ?? 0) === 1 ? 'checked' : '' ?>>
            </label>
        </div>
    </div>
</section>
