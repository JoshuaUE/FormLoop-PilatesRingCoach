<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token(?string $token): bool
{
    return isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

/**
 * Plain-language name for a ring state (firmware sends IDLE, HOLDING, ...).
 * Keep in sync with STATE_LABELS in assets/dashboard.js.
 */
function fl_state_label(?string $state): string
{
    return match (strtoupper((string) $state)) {
        'READY' => 'Get into position',
        'HOLDING' => 'Holding',
        'CORRECTING' => 'Paused, adjust form',
        'RECOVERY' => 'Rest',
        'COMPLETE' => 'Workout complete',
        'STOPPED' => 'Stopped',
        'FAULT' => 'Sensor problem',
        default => 'Idle',
    };
}
