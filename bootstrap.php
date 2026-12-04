<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('aquafeed_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');

require_once __DIR__ . '/config.php';

function h(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function check_csrf(): void
{
    if (!isset($_POST['csrf_token']) || !is_string($_POST['csrf_token']) ||
        !hash_equals(csrf_token(), $_POST['csrf_token'])) {
        throw new RuntimeException('Session expired or form validation failed. Refresh the page and try again.');
    }
}

function flash(string $kind, string $message): void
{
    $_SESSION['flash'] = ['kind' => $kind, 'message' => $message];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function go(string $location = 'index.php'): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

function current_user(): ?array
{
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if ($uid < 1) {
        return null;
    }
    $conn = db();
    $stmt = $conn->prepare('SELECT id, name, email, created_at FROM users WHERE id = ? LIMIT 1');
    if (!$stmt) {
        throw new RuntimeException('Database query preparation failed: ' . $conn->error);
    }
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

function require_account(): int
{
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if ($uid < 1) {
        throw new RuntimeException('Please sign in before performing this action.');
    }
    return $uid;
}

function require_device(mysqli $conn, int $id): void
{
    $stmt = $conn->prepare('SELECT id FROM devices WHERE id = ? LIMIT 1');
    if (!$stmt) {
        throw new RuntimeException('Database query preparation failed: ' . $conn->error);
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_row() : null;
    $stmt->close();
    if (!$row) {
        throw new RuntimeException('Please select a valid device.');
    }
}

function valid_schedule_input(mysqli $conn): array
{
    $deviceId = (int) ($_POST['device_id'] ?? 0);
    $time = (string) ($_POST['feeding_time'] ?? '');
    $amountRaw = (string) ($_POST['food_amount'] ?? '');
    require_device($conn, $deviceId);
    if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
        throw new RuntimeException('Enter a valid feeding time.');
    }
    if (!is_numeric($amountRaw) || (float) $amountRaw <= 0 || (float) $amountRaw > 999.99 ||
        !preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $amountRaw)) {
        throw new RuntimeException('Food amount must be more than 0 and at most 999.99 (up to 2 decimals).');
    }
    return [$deviceId, $time . ':00', number_format((float) $amountRaw, 2, '.', '')];
}

function pretty_time(?string $value): string
{
    if (!$value) return '—';
    $date = DateTimeImmutable::createFromFormat('!H:i:s', $value);
    return $date ? $date->format('g:i A') : h($value);
}

function pretty_date(?string $value, string $format = 'M j, Y · g:i A'): string
{
    if (!$value) return 'Not yet reported';
    try { return (new DateTimeImmutable($value))->format($format); }
    catch (Exception $e) { return 'Unknown'; }
}

function device_live_state(array $device): string
{
    if (($device['status'] ?? 'offline') !== 'online') return 'offline';
    if (empty($device['last_seen'])) return 'stale';
    try {
        $then = new DateTimeImmutable((string) $device['last_seen']);
        return (time() - $then->getTimestamp() <= 600) ? 'online' : 'stale';
    } catch (Exception $e) {
        return 'stale';
    }
}

function next_feeding(array $schedules): ?array
{
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    $next = null;
    foreach ($schedules as $s) {
        if (!(int) $s['is_active']) continue;
        $clock = substr((string) $s['feeding_time'], 0, 5);
        $at = new DateTimeImmutable($now->format('Y-m-d') . ' ' . $clock, new DateTimeZone('Asia/Manila'));
        if ($at <= $now) $at = $at->modify('+1 day');
        if ($next === null || $at < $next['at']) $next = ['at' => $at, 'schedule' => $s];
    }
    return $next;
}
