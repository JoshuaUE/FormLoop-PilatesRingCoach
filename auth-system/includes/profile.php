<?php
declare(strict_types=1);

/**
 * User profile: display name, avatar, theme, private body metrics, community opt-in.
 * Body metrics (height/weight/BMI) are only ever returned to their owner.
 */

const FL_AVATAR_DIR = __DIR__ . '/../storage/avatars';
const FL_AVATAR_NAME_RE = '/^[a-f0-9]{32}\.(webp|png|jpg)$/';
const FL_THEMES = ['system', 'light', 'dark'];

function fl_get_profile(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT u.id AS user_id, u.username, p.display_name, p.avatar_file, p.avatar_updated_at,
                COALESCE(p.theme, \'system\') AS theme, p.height_cm, p.weight_kg,
                COALESCE(p.show_in_community, 0) AS show_in_community, p.community_joined_at
         FROM users u
         LEFT JOIN user_profiles p ON p.user_id = u.id
         WHERE u.id = ?'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch() ?: [
        'user_id' => $userId, 'username' => '', 'display_name' => null, 'avatar_file' => null,
        'avatar_updated_at' => null, 'theme' => 'system', 'height_cm' => null, 'weight_kg' => null,
        'show_in_community' => 0, 'community_joined_at' => null,
    ];
    $row['name'] = fl_profile_name($row);
    $row['avatar_url'] = fl_avatar_url((int) $row['user_id'], $row['avatar_file'], $row['avatar_updated_at']);
    $row['initial'] = mb_strtoupper(mb_substr($row['name'], 0, 1));
    return $row;
}

/** Name shown in the UI: the chosen display name, else the username. */
function fl_profile_name(array $row): string
{
    $name = trim((string) ($row['display_name'] ?? ''));
    return $name !== '' ? $name : (string) ($row['username'] ?? 'You');
}

function fl_avatar_url(int $userId, ?string $file, ?string $updatedAt): ?string
{
    if ($file === null || $file === '') {
        return null;
    }
    $v = $updatedAt !== null ? strtotime($updatedAt) : 0;
    return 'avatar.php?u=' . $userId . '&v=' . (int) $v;
}

/** Make sure a profile row exists so UPDATE statements have something to change. */
function fl_ensure_profile_row(PDO $pdo, int $userId): void
{
    $pdo->prepare('INSERT IGNORE INTO user_profiles (user_id) VALUES (?)')->execute([$userId]);
}

/** BMI with the WHO adult band. General information only. */
function fl_bmi(?float $heightCm, ?float $weightKg): ?array
{
    if (!$heightCm || !$weightKg || $heightCm <= 0) {
        return null;
    }
    $m = $heightCm / 100;
    $bmi = round($weightKg / ($m * $m), 1);
    $band = match (true) {
        $bmi < 18.5 => 'Underweight',
        $bmi < 25.0 => 'Healthy range',
        $bmi < 30.0 => 'Overweight',
        default => 'Obesity range',
    };
    return ['value' => $bmi, 'band' => $band];
}
