<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

// The public landing page is the default GET route; auth and dashboard routes remain unchanged.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !isset($_GET['page']) && !isset($_GET['auth'])) {
    require __DIR__ . '/landing.php';
    exit;
}

$validPages = ['overview', 'devices', 'schedules', 'history', 'notifications'];
$page = (string) ($_GET['page'] ?? 'overview');
if (!in_array($page, $validPages, true)) $page = 'overview';
$authTab = ($_GET['auth'] ?? 'login') === 'register' ? 'register' : 'login';
$databaseError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $back = 'index.php?page=' . $page;
    if (in_array($action, ['login', 'register'], true)) $back = 'index.php?auth=' . $action;
    try {
        check_csrf();
        if ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            flash('success', 'You have been signed out.');
            go('index.php');
        }

        $conn = db();
        if ($action === 'login') {
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            $tries = array_values(array_filter($_SESSION['login_attempts'] ?? [], fn($t) => $t > time() - 900));
            if (count($tries) >= 5) throw new RuntimeException('Too many attempts. Try again in 15 minutes.');
            $stmt = $conn->prepare('SELECT id, password FROM users WHERE email = ? LIMIT 1');
            if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $record = $result ? $result->fetch_assoc() : null;
            $stmt->close();
            if (!$record || !password_verify($password, (string) $record['password'])) {
                $tries[] = time();
                $_SESSION['login_attempts'] = $tries;
                throw new RuntimeException('Incorrect email or password.');
            }
            unset($_SESSION['login_attempts']);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $record['id'];
            if (password_needs_rehash((string) $record['password'], PASSWORD_DEFAULT)) {
                $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                if ($stmt) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $recordId = (int) $record['id'];
                    $stmt->bind_param('si', $newHash, $recordId);
                    $stmt->execute();
                    $stmt->close();
                }
            }
            go('index.php?page=overview');
        }

        if ($action === 'register') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['confirm_password'] ?? '');
            if (strlen($name) < 2 || strlen($name) > 100) throw new RuntimeException('Name must be between 2 and 100 characters.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) throw new RuntimeException('Enter a valid email address.');
            if (strlen($password) < 8 || strlen($password) > 72) throw new RuntimeException('Password must be 8–72 characters long.');
            if ($password !== $confirm) throw new RuntimeException('Passwords do not match.');
            $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $checkRes = $stmt->get_result();
            $exists = $checkRes && $checkRes->fetch_row();
            $stmt->close();
            if ($exists) throw new RuntimeException('This email address is already registered.');
            $stmt = $conn->prepare('INSERT INTO users (name, email, password) VALUES (?, ?, ?)');
            if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt->bind_param('sss', $name, $email, $hash);
            $stmt->execute();
            $newUserId = (int) $conn->insert_id;
            $stmt->close();
            session_regenerate_id(true);
            $_SESSION['user_id'] = $newUserId;
            flash('success', 'Welcome to AquaFeed! Your account is ready.');
            go('index.php?page=overview');
        }

        $userId = require_account();
        switch ($action) {
            case 'add_device':
                $name = trim((string) ($_POST['device_name'] ?? ''));
                $code = trim((string) ($_POST['device_code'] ?? ''));
                if (strlen($name) < 2 || strlen($name) > 100) throw new RuntimeException('Device name must be 2–100 characters.');
                if (!preg_match('/^[A-Za-z0-9_-]{3,50}$/', $code)) throw new RuntimeException('Device code must be 3–50 letters, numbers, hyphens, or underscores.');
                $stmt = $conn->prepare("INSERT INTO devices (device_name, device_code, status) VALUES (?, ?, 'offline')");
                if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
                $stmt->bind_param('ss', $name, $code);
                $stmt->execute();
                $stmt->close();
                flash('success', 'Device added to the shared registry. It will appear offline until the hardware reports in.');
                $back = 'index.php?page=devices';
                break;

            case 'queue_feed':
                $did = (int) ($_POST['device_id'] ?? 0);
                require_device($conn, $did);
                $amountRaw = (string) ($_POST['food_amount'] ?? '');
                if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $amountRaw) || (float) $amountRaw <= 0 || (float) $amountRaw > 999.99) {
                    throw new RuntimeException('Enter a valid amount between 0.01 and 999.99.');
                }
                ensure_device_commands_table($conn);
                $amountFormatted = number_format((float) $amountRaw, 2, '.', '');
                $stmt = $conn->prepare("INSERT INTO device_commands (device_id, user_id, command, food_amount, status, created_at) VALUES (?, ?, 'feed', ?, 'pending', NOW())");
                if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
                $stmt->bind_param('iis', $did, $userId, $amountFormatted);
                $stmt->execute();
                $stmt->close();
                flash('success', 'Feed command queued. The device will execute it on its next poll.');
                $back = 'index.php?page=devices';
                break;

            case 'add_schedule':
                [$did, $clock, $amount] = valid_schedule_input($conn);
                $stmt = $conn->prepare('INSERT INTO feeding_schedules (user_id, device_id, feeding_time, food_amount) VALUES (?, ?, ?, ?)');
                if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
                $stmt->bind_param('iiss', $userId, $did, $clock, $amount);
                $stmt->execute();
                $stmt->close();
                flash('success', 'Daily feeding schedule added.');
                $back = 'index.php?page=schedules&device=' . $did;
                break;

            case 'edit_schedule':
                $id = (int) ($_POST['schedule_id'] ?? 0);
                [$did, $clock, $amount] = valid_schedule_input($conn);
                $stmt = $conn->prepare('UPDATE feeding_schedules SET device_id = ?, feeding_time = ?, food_amount = ? WHERE id = ? AND user_id = ?');
                if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
                $stmt->bind_param('issii', $did, $clock, $amount, $id, $userId);
                $stmt->execute();
                $affected = $stmt->affected_rows;
                $stmt->close();
                if ($affected < 1) {
                    $stmt = $conn->prepare('SELECT id FROM feeding_schedules WHERE id = ? AND user_id = ?');
                    if ($stmt) {
                        $stmt->bind_param('ii', $id, $userId);
                        $stmt->execute();
                        $res = $stmt->get_result();
                        $found = $res && $res->fetch_row();
                        $stmt->close();
                        if (!$found) throw new RuntimeException('Schedule not found or access denied.');
                    }
                }
                flash('success', 'Feeding schedule updated.');
                $back = 'index.php?page=schedules&device=' . $did;
                break;

            case 'toggle_schedule':
                $id = (int) ($_POST['schedule_id'] ?? 0);
                $stmt = $conn->prepare('UPDATE feeding_schedules SET is_active = NOT is_active WHERE id = ? AND user_id = ?');
                if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
                $stmt->bind_param('ii', $id, $userId);
                $stmt->execute();
                $affected = $stmt->affected_rows;
                $stmt->close();
                if ($affected < 1) throw new RuntimeException('Schedule not found or access denied.');
                flash('success', 'Schedule status updated.');
                $back = 'index.php?page=schedules';
                break;

            case 'delete_schedule':
                $id = (int) ($_POST['schedule_id'] ?? 0);
                $stmt = $conn->prepare('DELETE FROM feeding_schedules WHERE id = ? AND user_id = ?');
                if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
                $stmt->bind_param('ii', $id, $userId);
                $stmt->execute();
                $affected = $stmt->affected_rows;
                $stmt->close();
                if ($affected < 1) throw new RuntimeException('Schedule not found or access denied.');
                flash('success', 'Feeding schedule deleted.');
                $back = 'index.php?page=schedules';
                break;

            case 'record_feed':
                $did = (int) ($_POST['device_id'] ?? 0);
                $status = (string) ($_POST['status'] ?? '');
                $amountRaw = (string) ($_POST['food_amount'] ?? '');
                require_device($conn, $did);
                if (!in_array($status, ['success', 'failed'], true)) throw new RuntimeException('Choose a valid result.');
                if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $amountRaw) || (float) $amountRaw <= 0 || (float) $amountRaw > 999.99) {
                    throw new RuntimeException('Enter a valid amount between 0.01 and 999.99.');
                }
                $amountFormatted = number_format((float) $amountRaw, 2, '.', '');
                $stmt = $conn->prepare("INSERT INTO feeding_history (user_id, device_id, schedule_id, feeding_type, food_amount, status) VALUES (?, ?, NULL, 'manual', ?, ?)");
                if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
                $stmt->bind_param('iiss', $userId, $did, $amountFormatted, $status);
                $stmt->execute();
                $stmt->close();
                flash('success', 'Manual feeding event recorded. This did not send a command to the feeder.');
                $back = 'index.php?page=history&device=' . $did;
                break;

            case 'read_notification':
                $id = (int) ($_POST['notification_id'] ?? 0);
                $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
                if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
                $stmt->bind_param('ii', $id, $userId);
                $stmt->execute();
                $stmt->close();
                $back = 'index.php?page=notifications';
                break;

            case 'read_all_notifications':
                $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
                if (!$stmt) throw new RuntimeException('Database query failed: ' . $conn->error);
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $stmt->close();
                flash('success', 'Notifications marked as read.');
                $back = 'index.php?page=notifications';
                break;

            default:
                throw new RuntimeException('Unknown action.');
        }
        go($back);
    } catch (RuntimeException $e) {
        flash('danger', $e->getMessage());
    } catch (mysqli_sql_exception $e) {
        error_log('AquaFeed database failure: ' . $e->getMessage());
        flash('danger', $e->getCode() === 1062 ? 'A duplicate entry or database relationship prevented this action.' : 'Database unavailable or unable to process the request. Check your connection.');
    } catch (Throwable $e) {
        error_log('AquaFeed request failure: ' . $e->getMessage());
        flash('danger', 'Unable to complete the request. Please try again.');
    }
    go($back);
}

try {
    $user = current_user();
} catch (Throwable $e) {
    error_log('AquaFeed connection failure: ' . $e->getMessage());
    $user = null;
    $databaseError = 'Unable to connect to aquafeed_db. Check MySQL, the imported SQL file, and config.php settings.';
}

$flash = take_flash();
$devices = $schedules = $histories = $readings = $notifications = [];
$activeDevice = null;
$next = null;
$todayFeeds = $unreadCount = $activeCount = 0;
$latestReading = null;
$deviceId = 0;

if ($user && !$databaseError) {
    try {
        $conn = db();
        $uid = (int) $user['id'];
        $result = $conn->query('SELECT id, device_name, device_code, status, last_seen, created_at FROM devices ORDER BY created_at DESC, id DESC');
        $devices = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        if ($result) $result->free();

        $requestedDevice = (int) ($_GET['device'] ?? 0);
        foreach ($devices as $d) if ((int) $d['id'] === $requestedDevice) $activeDevice = $d;
        if (!$activeDevice && $devices) $activeDevice = $devices[0];
        $deviceId = $activeDevice ? (int) $activeDevice['id'] : 0;

        $stmt = $conn->prepare('SELECT s.*, d.device_name FROM feeding_schedules s INNER JOIN devices d ON d.id=s.device_id WHERE s.user_id = ? ORDER BY s.feeding_time ASC, s.id ASC');
        if ($stmt) {
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $res = $stmt->get_result();
            $schedules = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();
        }
        $activeSchedules = array_values(array_filter($schedules, fn($s) => (int) $s['device_id'] === $deviceId));
        $activeCount = count(array_filter($activeSchedules, fn($s) => (int) $s['is_active'] === 1));
        $next = next_feeding($activeSchedules);

        $stmt = $conn->prepare('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = 0');
        if ($stmt) {
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $unreadCount = (int) ($row['total'] ?? 0);
            $stmt->close();
        }

        $stmt = $conn->prepare('SELECT n.*, d.device_name FROM notifications n INNER JOIN devices d ON d.id=n.device_id WHERE n.user_id = ? ORDER BY n.created_at DESC, n.id DESC LIMIT 40');
        if ($stmt) {
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $res = $stmt->get_result();
            $notifications = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();
        }

        $stmt = $conn->prepare('SELECT h.*, d.device_name FROM feeding_history h INNER JOIN devices d ON d.id=h.device_id WHERE h.user_id = ? ORDER BY h.fed_at DESC, h.id DESC LIMIT 50');
        if ($stmt) {
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $res = $stmt->get_result();
            $histories = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();
        }

        if ($deviceId) {
            $columnResult = $conn->query("SHOW COLUMNS FROM sensor_readings LIKE 'ph_level'");
            $hasPhLevel = $columnResult && $columnResult->num_rows > 0;
            if ($columnResult) $columnResult->free();
            if (!$hasPhLevel) {
                $conn->query('ALTER TABLE sensor_readings ADD COLUMN ph_level DECIMAL(4,2) NULL AFTER temperature');
                $columnResult = $conn->query("SHOW COLUMNS FROM sensor_readings LIKE 'ph_level'");
                $hasPhLevel = $columnResult && $columnResult->num_rows > 0;
                if ($columnResult) $columnResult->free();
            }

            $readingSelect = $hasPhLevel
                ? 'SELECT water_level, temperature, ph_level, recorded_at FROM sensor_readings WHERE device_id = ? ORDER BY recorded_at DESC, id DESC LIMIT 30'
                : 'SELECT water_level, temperature, NULL AS ph_level, recorded_at FROM sensor_readings WHERE device_id = ? ORDER BY recorded_at DESC, id DESC LIMIT 30';
            $stmt = $conn->prepare($readingSelect);
            if ($stmt) {
                $stmt->bind_param('i', $deviceId);
                $stmt->execute();
                $res = $stmt->get_result();
                $readings = array_reverse($res ? $res->fetch_all(MYSQLI_ASSOC) : []);
                $stmt->close();
            }
            if ($readings) $latestReading = $readings[count($readings) - 1];

            $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM feeding_history WHERE user_id = ? AND device_id = ? AND status = 'success' AND DATE(fed_at) = CURRENT_DATE()");
            if ($stmt) {
                $stmt->bind_param('ii', $uid, $deviceId);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                $todayFeeds = (int) ($row['total'] ?? 0);
                $stmt->close();
            }
        }
    } catch (Throwable $e) {
        error_log('AquaFeed dashboard failure: ' . $e->getMessage());
        $databaseError = 'The dashboard could not load data. Verify that all seven tables were imported into aquafeed_db.';
    }
}

$nav = [
    ['overview', 'grid-1x2', 'Overview'],
    ['devices', 'cpu', 'Devices'],
    ['schedules', 'calendar-clock', 'Feeding schedules'],
    ['history', 'clock-history', 'Feeding history'],
    ['notifications', 'bell', 'Notifications'],
];
$pageTitles = ['overview' => 'Overview', 'devices' => 'My devices', 'schedules' => 'Feeding schedules', 'history' => 'Feeding history', 'notifications' => 'Notifications'];
$timeLabels = array_map(static fn($r) => pretty_date((string) $r['recorded_at'], 'M j, g:i A'), $readings);
$levels = array_map(static fn($r) => (float) $r['water_level'], $readings);
$temperatures = array_map(static fn($r) => (float) $r['temperature'], $readings);
$phLevels = array_map(static fn($r) => $r['ph_level'] !== null ? (float) $r['ph_level'] : null, $readings);
$chartData = json_encode(['labels' => $timeLabels, 'water' => $levels, 'temperature' => $temperatures, 'ph' => $phLevels], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#0d2537">
    <meta name="description" content="AquaFeed: smart fish feeding and aquarium monitoring dashboard.">
    <title><?= h(($user ? $pageTitles[$page] . ' · ' : '') . 'AquaFeed') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/style.css" rel="stylesheet">
</head>
<body class="<?= !$user ? 'auth-body' : 'dashboard-body' ?>">
<?php if (!$user): ?>
    <div class="auth-shell">
        <div class="auth-art">
            <a class="brand brand-light" href="index.php"><span class="brand-icon"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4 17c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M4 23c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M9 9c1.3-3 2.5-4.6 3.5-5.8" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></span><span>Aqua<span class="brand-second">Feed</span></span></a>
            <div class="auth-art-content">
                <div class="eyebrow light"><span class="eyebrow-dot"></span> SMART AQUARIUM SYSTEM</div>
                <h1>Smarter feeding.<br><em>Happier fish.</em></h1>
                <p>Keep your feeding routine organized and monitor your aquarium's conditions — all in one place.</p>
                <div class="aquarium-scene" aria-hidden="true">
                    <div class="aqua-glow"></div><div class="aqua-ring ring-one"></div><div class="aqua-ring ring-two"></div>
                    <div class="aqua-circle"><svg viewBox="0 0 220 220" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none"><path d="M29 147c24-13 48-13 72 0 24 13 48 13 73 0 8-4 16-7 23-8" stroke="#9DF4E5" stroke-width="6" stroke-linecap="round" opacity=".84"/><path d="M29 169c24-13 48-13 72 0 24 13 48 13 73 0 8-4 16-7 23-8" stroke="#82DBD4" stroke-width="5" stroke-linecap="round" opacity=".58"/><path d="M71 98c22-30 60-34 84-8l22-19v52l-22-19c-25 24-64 22-84-6Z" fill="#A0F5E6" opacity=".96"/><circle cx="97" cy="94" r="5" fill="#12677A"/><path d="M111 78l11-19 8 24" fill="#7DD8D4"/><circle cx="167" cy="40" r="5" stroke="#A4F4E7" stroke-width="3"/><circle cx="184" cy="27" r="3" stroke="#A4F4E7" stroke-width="2"/></svg></div>
                    <span class="bubble b1"></span><span class="bubble b2"></span><span class="bubble b3"></span><span class="bubble b4"></span>
                    <div class="floating-chip chip-top"><i class="bi bi-droplet-fill"></i><span>Water monitoring</span></div>
                    <div class="floating-chip chip-bottom"><i class="bi bi-clock-history"></i><span>Scheduled feeding</span></div>
                </div>
            </div>
            <div class="auth-art-footer"><span>Built for your aquarium's daily routine</span><span>© <?= date('Y') ?> AquaFeed</span></div>
        </div>
        <main class="auth-main">
            <div class="auth-mobile-brand"><span class="brand-icon"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4 17c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M4 23c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M9 9c1.3-3 2.5-4.6 3.5-5.8" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></span><strong>AquaFeed</strong></div>
            <div class="auth-form-wrap">
                <div class="auth-header">
                    <div class="eyebrow"><span class="eyebrow-dot"></span> WELCOME TO AQUAFEED</div>
                    <h2><?= $authTab === 'register' ? 'Create your account' : 'Welcome back' ?><span class="title-point">.</span></h2>
                    <p><?= $authTab === 'register' ? 'Start managing your aquarium with a personal account.' : 'Sign in to see your aquarium dashboard and feeding activity.' ?></p>
                </div>
                <?php if ($databaseError): ?><div class="notice error"><i class="bi bi-exclamation-triangle"></i><span><?= h($databaseError) ?></span></div><?php endif; ?>
                <?php if ($flash): ?><div class="notice <?= $flash['kind'] === 'danger' ? 'error' : 'success' ?>"><i class="bi bi-info-circle"></i><span><?= h($flash['message']) ?></span></div><?php endif; ?>
                <?php if ($authTab === 'login'): ?>
                    <form method="post" action="index.php?auth=login" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="login">
                        <label for="email">Email address</label>
                        <div class="input-icon"><i class="bi bi-envelope"></i><input id="email" name="email" type="email" placeholder="you@example.com" required autocomplete="email" maxlength="100"></div>
                        <div class="form-label-row"><label for="password">Password</label></div>
                        <div class="input-icon"><i class="bi bi-lock"></i><input id="password" name="password" type="password" placeholder="Enter your password" required autocomplete="current-password"><button class="password-toggle" type="button" aria-label="Show password" data-password-toggle="password"><i class="bi bi-eye"></i></button></div>
                        <button class="button button-primary auth-submit" type="submit">Sign in to dashboard <i class="bi bi-arrow-right"></i></button>
                    </form>
                    <p class="auth-switch">New to AquaFeed? <a href="index.php?auth=register">Create an account</a></p>
                <?php else: ?>
                    <form method="post" action="index.php?auth=register" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="register">
                        <label for="name">Full name</label><div class="input-icon"><i class="bi bi-person"></i><input id="name" name="name" type="text" placeholder="Your name" required minlength="2" maxlength="100" autocomplete="name"></div>
                        <label for="email">Email address</label><div class="input-icon"><i class="bi bi-envelope"></i><input id="email" name="email" type="email" placeholder="you@example.com" required autocomplete="email" maxlength="100"></div>
                        <label for="password">Password</label><div class="input-icon"><i class="bi bi-lock"></i><input id="password" name="password" type="password" placeholder="At least 8 characters" required minlength="8" maxlength="72" autocomplete="new-password"><button class="password-toggle" type="button" aria-label="Show password" data-password-toggle="password"><i class="bi bi-eye"></i></button></div>
                        <label for="confirm_password">Confirm password</label><div class="input-icon"><i class="bi bi-shield-check"></i><input id="confirm_password" name="confirm_password" type="password" placeholder="Repeat your password" required minlength="8" maxlength="72" autocomplete="new-password"></div>
                        <button class="button button-primary auth-submit" type="submit">Create account <i class="bi bi-arrow-right"></i></button>
                    </form>
                    <p class="auth-switch">Already have an account? <a href="index.php?auth=login">Sign in</a></p>
                <?php endif; ?>
                <div class="auth-footnote"><i class="bi bi-shield-lock"></i> Secured with server-side sessions and hashed passwords</div>
                <div class="auth-home-link"><a href="landing.php"><i class="bi bi-arrow-left"></i> Back to AquaFeed homepage</a></div>
            </div>
            <div class="auth-legal">AquaFeed · Smart Fish Feeder & Aquarium Monitoring</div>
        </main>
    </div>
<?php elseif ($databaseError): ?>
    <main class="fatal-card"><i class="bi bi-database-exclamation"></i><h1>Database unavailable</h1><p><?= h($databaseError) ?></p><a class="button button-primary" href="index.php?auth=login">Try again</a></main>
<?php else: ?>
<div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Primary navigation">
        <div class="sidebar-top"><a class="brand brand-light" href="index.php?page=overview"><span class="brand-icon"><svg viewBox="0 0 32 32" aria-hidden="true" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4 17c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M4 23c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M9 9c1.3-3 2.5-4.6 3.5-5.8" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></span><span>Aqua<span class="brand-second">Feed</span></span></a><button id="sidebarClose" class="mobile-side-close" type="button" aria-label="Close navigation"><i class="bi bi-x-lg"></i></button></div>
        <div class="sidebar-subtitle">AQUARIUM MANAGEMENT</div>
        <nav class="side-nav">
            <?php foreach ($nav as [$key, $icon, $label]): ?>
                <a href="index.php?page=<?= h($key) ?>" class="nav-item <?= $page === $key ? 'selected' : '' ?>" <?= $page === $key ? 'aria-current="page"' : '' ?>><i class="bi bi-<?= h($icon) ?>"></i><span><?= h($label) ?></span><?php if ($key === 'notifications' && $unreadCount): ?><span class="side-count"><?= $unreadCount ?></span><?php endif; ?></a>
            <?php endforeach; ?>
                <a href="landing.php" class="nav-item"><i class="bi bi-box-arrow-up-right"></i><span>Visit website</span></a>
        </nav>
        <div class="sidebar-bottom">
            <div class="sidebar-device">
                <div class="small-caps">DEVICE NETWORK</div>
                <div class="sidebar-device-icon"><i class="bi bi-router"></i></div>
                <strong><?= count($devices) ?> registered <?= count($devices) === 1 ? 'device' : 'devices' ?></strong>
                <span>Readings appear when your connected device reports data.</span>
            </div>
            <div class="side-profile"><div class="avatar"><?= h(strtoupper(substr((string)$user['name'], 0, 1))) ?></div><div class="profile-info"><strong><?= h($user['name']) ?></strong><span><?= h($user['email']) ?></span></div></div>
        </div>
    </aside>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <div class="content-shell">
        <header class="topbar"><div class="topbar-left"><button id="sidebarOpen" class="icon-button menu-button" type="button" aria-label="Open navigation"><i class="bi bi-list"></i></button><span class="breadcrumb-app">Workspace</span><i class="bi bi-chevron-right separator"></i><span class="breadcrumb-active"><?= h($pageTitles[$page]) ?></span></div>
            <div class="topbar-actions"><span class="today-label"><i class="bi bi-calendar3"></i> <?= h(date('D, M j, Y')) ?></span><a href="index.php?page=notifications" class="icon-button notification-button" aria-label="Notifications<?= $unreadCount ? ', ' . $unreadCount . ' unread' : '' ?>"><i class="bi bi-bell"></i><?php if ($unreadCount): ?><span class="notification-dot"></span><?php endif; ?></a><div class="topbar-avatar" title="<?= h($user['name']) ?>"><?= h(strtoupper(substr((string)$user['name'], 0, 1))) ?></div><form method="post" action="index.php" class="logout-form"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="logout"><button type="submit" title="Sign out" class="icon-button"><i class="bi bi-box-arrow-right"></i></button></form></div>
        </header>
        <main class="content-main">
            <?php if ($flash): ?><div class="notice global-notice <?= $flash['kind'] === 'danger' ? 'error' : 'success' ?>"><i class="bi bi-<?= $flash['kind'] === 'danger' ? 'exclamation-circle' : 'check-circle' ?>"></i><span><?= h($flash['message']) ?></span></div><?php endif; ?>
            <?php if ($page === 'overview'): ?>
                <div class="page-heading"><div><div class="eyebrow"><span class="eyebrow-dot"></span> AQUARIUM OVERVIEW</div><h1>Your aquarium, at a glance<span class="title-point">.</span></h1><p>See water conditions, feeding routines, and recent device activity.</p></div><a class="button button-outline" href="index.php?page=schedules"><i class="bi bi-plus-lg"></i> Feeding schedule</a></div>
                <div class="welcome-banner"><div class="banner-content"><span class="banner-tag"><i class="bi bi-stars"></i> YOUR SMART AQUARIUM</span><h2>Good to see you, <?= h(explode(' ', trim((string)$user['name']))[0]) ?>!</h2><p>Stay on top of every feeding and keep an eye on your tank's environment.</p></div><div class="banner-graphic" aria-hidden="true"><div class="banner-ring b-r1"></div><div class="banner-ring b-r2"></div><div class="banner-drop"><i class="bi bi-water"></i></div><span class="banner-bubble bb1"></span><span class="banner-bubble bb2"></span></div></div>
                <div class="section-toolbar"><div><h2 class="section-title">Latest tank snapshot</h2><p class="section-caption">Latest values stored by your monitoring device</p></div><form method="get" action="index.php" class="device-select-form"><input type="hidden" name="page" value="overview"><i class="bi bi-cpu"></i><select name="device" aria-label="Choose device" onchange="this.form.submit()" <?= !$devices ? 'disabled' : '' ?>><?php if (!$devices): ?><option>No devices yet</option><?php endif; ?><?php foreach ($devices as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (int)$d['id'] === $deviceId ? 'selected' : '' ?>><?= h($d['device_name']) ?></option><?php endforeach; ?></select><i class="bi bi-chevron-down"></i></form></div>
                <div class="stat-grid">
                    <article class="stat-card"><div class="stat-top"><span class="stat-icon water"><i class="bi bi-droplet-half"></i></span><span class="stat-tag">Sensor reading</span></div><div class="stat-value"><?= $latestReading ? h(number_format((float)$latestReading['water_level'], 1)) . '<span>%</span>' : '—' ?></div><div class="stat-name">Water level</div><div class="stat-foot"><?= $latestReading ? 'Updated ' . h(pretty_date($latestReading['recorded_at'], 'M j, g:i A')) : 'Awaiting sensor data' ?></div></article>
                    <article class="stat-card"><div class="stat-top"><span class="stat-icon temp"><i class="bi bi-thermometer-half"></i></span><span class="stat-tag">Sensor reading</span></div><div class="stat-value"><?= $latestReading ? h(number_format((float)$latestReading['temperature'], 1)) . '<span>°C</span>' : '—' ?></div><div class="stat-name">Water temperature</div><div class="stat-foot"><?= $latestReading ? 'Updated ' . h(pretty_date($latestReading['recorded_at'], 'M j, g:i A')) : 'Awaiting sensor data' ?></div></article>
                    <article class="stat-card"><div class="stat-top"><span class="stat-icon ph"><i class="bi bi-eyedropper"></i></span><span class="stat-tag">Sensor reading</span></div><div class="stat-value"><?= $latestReading && $latestReading['ph_level'] !== null ? h(number_format((float)$latestReading['ph_level'], 2)) : '—' ?></div><div class="stat-name">pH level</div><div class="stat-foot"><?= $latestReading && $latestReading['ph_level'] !== null ? 'Updated ' . h(pretty_date($latestReading['recorded_at'], 'M j, g:i A')) : 'Awaiting pH sensor data' ?></div></article>
                    <article class="stat-card"><div class="stat-top"><span class="stat-icon feed"><i class="bi bi-check2-circle"></i></span><span class="stat-tag">Today</span></div><div class="stat-value"><?= $todayFeeds ?><span> feeds</span></div><div class="stat-name">Successful feedings</div><div class="stat-foot">From your feeding history</div></article>
                    <article class="stat-card"><div class="stat-top"><span class="stat-icon schedule"><i class="bi bi-calendar-check"></i></span><span class="stat-tag">Daily routine</span></div><div class="stat-value"><?= $activeCount ?><span> active</span></div><div class="stat-name">Feeding schedules</div><div class="stat-foot">Enabled schedules for this device</div></article>
                </div>
                <div class="dashboard-grid">
                    <section class="panel chart-panel"><div class="panel-header"><div><h2>Water conditions</h2><p>Last <?= count($readings) ?> recorded <?= count($readings) === 1 ? 'reading' : 'readings' ?></p></div><span class="subtle-tag"><i class="bi bi-graph-up"></i> Sensor history</span></div>
                        <?php if ($readings): ?><div class="chart-tabs"><button type="button" class="chart-tab is-active" data-chart="water"><span class="legend-swatch water"></span>Water level</button><button type="button" class="chart-tab" data-chart="temperature"><span class="legend-swatch temperature"></span>Temperature</button><button type="button" class="chart-tab" data-chart="ph"><span class="legend-swatch ph"></span>pH level</button></div><div class="chart-wrap"><canvas id="conditionsChart" aria-label="Water conditions chart" role="img"></canvas></div><?php else: ?><div class="empty-chart"><div class="empty-graphic"><i class="bi bi-activity"></i></div><strong>No sensor readings yet</strong><p>Values and trends will appear here after your ESP32 sends readings to the database.</p></div><?php endif; ?>
                    </section>
                    <section class="panel next-panel"><div class="panel-header"><div><h2>Next feeding</h2><p>Your upcoming daily routine</p></div><span class="icon-soft"><i class="bi bi-clock"></i></span></div>
                        <?php if ($next): ?><div class="next-time"><?= h($next['at']->format('g:i')) ?><span><?= h($next['at']->format('A')) ?></span></div><div class="next-day"><i class="bi bi-calendar3"></i> <?= h($next['at']->format('D, M j')) ?></div><div class="next-divider"></div><div class="next-row"><span>Device</span><strong><?= h($next['schedule']['device_name']) ?></strong></div><div class="next-row"><span>Food amount</span><strong><?= h(number_format((float)$next['schedule']['food_amount'], 2)) ?> g</strong></div><div class="next-row"><span>Frequency</span><strong>Every day</strong></div><a href="index.php?page=schedules" class="button button-secondary full">Manage schedules <i class="bi bi-arrow-up-right"></i></a>
                        <?php else: ?><div class="next-empty"><i class="bi bi-calendar2-plus"></i><h3>No upcoming feeding</h3><p>Create or enable a daily schedule for this aquarium.</p><a class="button button-secondary" href="index.php?page=schedules"><i class="bi bi-plus-lg"></i> Add schedule</a></div><?php endif; ?>
                    </section>
                </div>
                <div class="dashboard-grid lower-grid">
                    <section class="panel activity-panel"><div class="panel-header"><div><h2>Recent feeding activity</h2><p>History logged under your account</p></div><a class="text-link" href="index.php?page=history">View all <i class="bi bi-arrow-right"></i></a></div>
                        <?php if ($histories): ?><div class="activity-list"><?php foreach (array_slice($histories, 0, 5) as $history): ?><div class="activity-item"><div class="activity-icon <?= $history['status'] === 'success' ? 'ok' : 'fail' ?>"><i class="bi bi-<?= $history['status'] === 'success' ? 'check2' : 'exclamation-lg' ?>"></i></div><div class="activity-main"><strong><?= h(ucfirst($history['feeding_type'])) ?> feeding · <?= h($history['device_name']) ?></strong><span><?= h(number_format((float)$history['food_amount'], 2)) ?> g · <?= h(pretty_date($history['fed_at'])) ?></span></div><span class="status-pill <?= h($history['status']) ?>"><?= h(ucfirst($history['status'])) ?></span></div><?php endforeach; ?></div>
                        <?php else: ?><div class="compact-empty"><i class="bi bi-clock-history"></i><strong>No feeding activity yet</strong><p>Events will appear when the hardware logs feeding or you manually record one.</p></div><?php endif; ?>
                    </section>
                    <section class="panel device-panel"><div class="panel-header"><div><h2>Selected device</h2><p>Connectivity information</p></div><a class="text-link" href="index.php?page=devices">See devices <i class="bi bi-arrow-right"></i></a></div>
                        <?php if ($activeDevice): ?><div class="device-feature"><span class="feature-chip"><i class="bi bi-cpu"></i></span><div><strong><?= h($activeDevice['device_name']) ?></strong><span><?= h($activeDevice['device_code']) ?></span></div></div><div class="device-state"><span>Connection status</span><span class="status-pill <?= h(device_live_state($activeDevice)) ?>"><span class="state-dot"></span><?= h(ucfirst(device_live_state($activeDevice))) ?></span></div><div class="device-state"><span>Last reported</span><strong><?= h(pretty_date($activeDevice['last_seen'])) ?></strong></div><p class="tiny-note">Online requires a recent report within 10 minutes.</p>
                        <?php else: ?><div class="compact-empty"><i class="bi bi-router"></i><strong>No devices registered</strong><p>Add an aquarium device to start viewing sensor readings.</p><a class="button button-secondary" href="index.php?page=devices">Add device</a></div><?php endif; ?>
                    </section>
                </div>
            <?php elseif ($page === 'devices'): ?>
                <div class="page-heading"><div><div class="eyebrow"><span class="eyebrow-dot"></span> HARDWARE & CONNECTIVITY</div><h1>Connected devices<span class="title-point">.</span></h1><p>Register an aquarium controller and view its latest reporting status.</p></div><div class="heading-actions"><button class="button button-outline" type="button" data-open-modal="commandModal" <?= !$devices ? 'disabled title="Register a device first"' : '' ?>><i class="bi bi-lightning-charge"></i> Send feed command</button><button class="button button-primary" type="button" data-open-modal="deviceModal"><i class="bi bi-plus-lg"></i> Add device</button></div></div>
                <div class="insight-banner"><i class="bi bi-info-circle"></i><span>Devices are shared across accounts because the schema doesn't include device ownership. Queued feed commands are delivered the next time the device polls the command API; device status and sensors are updated by the hardware itself.</span></div>
                <?php if ($devices): ?><div class="device-cards"><?php foreach ($devices as $d): $state = device_live_state($d); ?><article class="panel device-card"><div class="device-card-top"><span class="device-big-icon"><i class="bi bi-cpu"></i></span><span class="status-pill <?= h($state) ?>"><span class="state-dot"></span><?= h(ucfirst($state)) ?></span></div><h2><?= h($d['device_name']) ?></h2><p class="device-code"><?= h($d['device_code']) ?></p><div class="device-card-detail"><span>Last reported</span><strong><?= h(pretty_date($d['last_seen'])) ?></strong></div><div class="device-card-detail"><span>Registered</span><strong><?= h(pretty_date($d['created_at'], 'M j, Y')) ?></strong></div><div class="device-actions"><a class="button button-secondary full" href="index.php?page=overview&device=<?= (int)$d['id'] ?>">View monitoring <i class="bi bi-arrow-right"></i></a></div></article><?php endforeach; ?></div><?php else: ?><div class="panel big-empty"><div class="big-empty-icon"><i class="bi bi-cpu"></i></div><h2>Your first device starts here</h2><p>Register your ESP32 aquarium controller with a unique code. It will be shown as offline until it sends a status update.</p><button class="button button-primary" data-open-modal="deviceModal" type="button"><i class="bi bi-plus-lg"></i> Register a device</button></div><?php endif; ?>
            <?php elseif ($page === 'schedules'): ?>
                <div class="page-heading"><div><div class="eyebrow"><span class="eyebrow-dot"></span> AUTOMATED FEEDING</div><h1>Feeding schedules<span class="title-point">.</span></h1><p>Organize the feeding times and portions for your aquarium.</p></div><button class="button button-primary" type="button" data-open-modal="scheduleModal" <?= !$devices ? 'disabled title="Register a device first"' : '' ?>><i class="bi bi-plus-lg"></i> New schedule</button></div>
                <div class="insight-banner"><i class="bi bi-info-circle"></i><span>Schedules here are saved in <code>feeding_schedules</code>. Your ESP32 still needs a separate integration to fetch and execute them automatically. Portion amounts are displayed in grams (g).</span></div>
                <div class="panel table-panel"><div class="panel-header"><div><h2>My daily schedule</h2><p><?= count($schedules) ?> total schedule<?= count($schedules) === 1 ? '' : 's' ?> across registered devices</p></div><span class="subtle-tag">Daily repeat</span></div>
                    <?php if ($schedules): ?><div class="table-scroll"><table class="data-table"><thead><tr><th>Feeding time</th><th>Device</th><th>Food amount</th><th>Status</th><th class="end">Actions</th></tr></thead><tbody><?php foreach ($schedules as $s): ?><tr><td><span class="time-cell"><i class="bi bi-clock"></i> <?= h(pretty_time($s['feeding_time'])) ?></span></td><td><?= h($s['device_name']) ?></td><td><strong><?= h(number_format((float)$s['food_amount'], 2)) ?> g</strong></td><td><span class="status-pill <?= $s['is_active'] ? 'success' : 'stale' ?>"><?= $s['is_active'] ? 'Active' : 'Paused' ?></span></td><td><div class="table-actions"><button class="table-icon" type="button" title="Edit schedule" data-edit-schedule='<?= h(json_encode(['id' => (int)$s['id'], 'device_id' => (int)$s['device_id'], 'feeding_time' => substr($s['feeding_time'], 0, 5), 'food_amount' => $s['food_amount']])) ?>'><i class="bi bi-pencil-square"></i></button><form method="post" action="index.php?page=schedules"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="toggle_schedule"><input type="hidden" name="schedule_id" value="<?= (int)$s['id'] ?>"><button class="table-icon" type="submit" title="<?= $s['is_active'] ? 'Pause' : 'Resume' ?> schedule"><i class="bi bi-<?= $s['is_active'] ? 'pause-circle' : 'play-circle' ?>"></i></button></form><form method="post" action="index.php?page=schedules" data-confirm="Delete this schedule? Existing feeding history will be retained."><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="delete_schedule"><input type="hidden" name="schedule_id" value="<?= (int)$s['id'] ?>"><button class="table-icon danger" type="submit" title="Delete schedule"><i class="bi bi-trash3"></i></button></form></div></td></tr><?php endforeach; ?></tbody></table></div>
                    <?php else: ?><div class="compact-empty table-empty"><i class="bi bi-calendar2-week"></i><strong>No feeding schedules yet</strong><p><?= !$devices ? 'Register a device first, then set a daily feeding time.' : 'Create your first feeding schedule to plan the daily routine.' ?></p><?php if ($devices): ?><button class="button button-secondary" data-open-modal="scheduleModal" type="button">Add schedule</button><?php else: ?><a class="button button-secondary" href="index.php?page=devices">Register device</a><?php endif; ?></div><?php endif; ?>
                </div>
            <?php elseif ($page === 'history'): ?>
                <div class="page-heading"><div><div class="eyebrow"><span class="eyebrow-dot"></span> FEEDING RECORDS</div><h1>Feeding history<span class="title-point">.</span></h1><p>A record of completed and failed feedings tied to your account.</p></div><button class="button button-primary" type="button" data-open-modal="feedModal" <?= !$devices ? 'disabled title="Register a device first"' : '' ?>><i class="bi bi-plus-lg"></i> Record manual event</button></div>
                <div class="insight-banner"><i class="bi bi-info-circle"></i><span>Manual event logging is for feedings that have <strong>already occurred</strong>. It writes a record to the database but does not trigger the ESP32 servo.</span></div>
                <div class="panel table-panel"><div class="panel-header"><div><h2>Recent feedings</h2><p>Showing the 50 most recent database entries</p></div><span class="subtle-tag">My account</span></div>
                    <?php if ($histories): ?><div class="table-scroll"><table class="data-table"><thead><tr><th>Date & time</th><th>Device</th><th>Type</th><th>Amount</th><th>Status</th></tr></thead><tbody><?php foreach ($histories as $history): ?><tr><td><strong><?= h(pretty_date($history['fed_at'])) ?></strong></td><td><?= h($history['device_name']) ?></td><td><span class="type-cell"><i class="bi bi-<?= $history['feeding_type'] === 'manual' ? 'hand-index' : 'calendar2-check' ?>"></i> <?= h(ucfirst($history['feeding_type'])) ?></span></td><td><?= h(number_format((float)$history['food_amount'], 2)) ?> g</td><td><span class="status-pill <?= h($history['status']) ?>"><?= h(ucfirst($history['status'])) ?></span></td></tr><?php endforeach; ?></tbody></table></div>
                    <?php else: ?><div class="compact-empty table-empty"><i class="bi bi-clock-history"></i><strong>No feeding events recorded</strong><p>Once a device reports feeding results, the latest activity will appear here.</p></div><?php endif; ?>
                </div>
            <?php else: ?>
                <div class="page-heading"><div><div class="eyebrow"><span class="eyebrow-dot"></span> SYSTEM ACTIVITY</div><h1>Notifications<span class="title-point">.</span></h1><p>Updates and alerts recorded by your AquaFeed system.</p></div><?php if ($unreadCount): ?><form method="post" action="index.php?page=notifications"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="read_all_notifications"><button class="button button-outline" type="submit"><i class="bi bi-check2-all"></i> Mark all as read</button></form><?php endif; ?></div>
                <section class="panel notification-panel"><div class="panel-header"><div><h2>Inbox</h2><p><?= $unreadCount ?> unread <?= $unreadCount === 1 ? 'notification' : 'notifications' ?></p></div><span class="subtle-tag">Latest updates</span></div>
                    <?php if ($notifications): ?><div class="notification-list"><?php foreach ($notifications as $n): ?><div class="notification-row <?= !$n['is_read'] ? 'unread' : '' ?>"><span class="notification-icon"><i class="bi bi-<?= stripos($n['type'], 'alert') !== false || stripos($n['type'], 'warning') !== false ? 'exclamation-triangle' : 'bell' ?>"></i></span><div class="notification-copy"><div class="notification-title"><strong><?= h($n['title']) ?></strong><?php if (!$n['is_read']): ?><span class="unread-mark"></span><?php endif; ?></div><p><?= h($n['message']) ?></p><small><?= h($n['device_name']) ?> · <?= h(pretty_date($n['created_at'])) ?></small></div><?php if (!$n['is_read']): ?><form method="post" action="index.php?page=notifications"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="read_notification"><input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>"><button class="button button-tiny" type="submit">Mark read</button></form><?php endif; ?></div><?php endforeach; ?></div>
                    <?php else: ?><div class="compact-empty table-empty"><i class="bi bi-bell-slash"></i><strong>You're all caught up</strong><p>Your alerts and notifications will appear here when the system logs them.</p></div><?php endif; ?>
                </section>
            <?php endif; ?>
            <footer class="main-footer"><span>© <?= date('Y') ?> AquaFeed · Smart Aquarium Monitoring</span><span>All times in Philippine Standard Time (UTC+8)</span></footer>
        </main>
    </div>
</div>
<!-- Queue a hardware feed command -->
<div class="modal-backdrop" id="commandModal" aria-hidden="true"><div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="commandModalTitle"><div class="modal-heading"><div><span class="modal-overline">HARDWARE COMMAND</span><h2 id="commandModalTitle">Send feed command</h2><p>Queue a feeding for the device to run on its next poll.</p></div><button class="modal-close" data-close-modal type="button" aria-label="Close"><i class="bi bi-x-lg"></i></button></div><form method="post" action="index.php?page=devices" class="modal-form"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="queue_feed"><label for="commandDevice">Device</label><select id="commandDevice" name="device_id" required><?php foreach ($devices as $d): ?><option value="<?= (int)$d['id'] ?>"><?= h($d['device_name']) ?></option><?php endforeach; ?></select><label for="commandAmount">Food amount (grams)</label><input id="commandAmount" type="number" name="food_amount" placeholder="e.g. 5.00" min="0.01" max="999.99" step="0.01" value="5.00" required><p class="field-hint">The command is stored until the device polls. Its result is written to feeding history after acknowledgement.</p><div class="modal-actions"><button class="button button-outline" data-close-modal type="button">Cancel</button><button class="button button-primary" type="submit">Queue command</button></div></form></div></div>
<!-- Device registration -->
<div class="modal-backdrop" id="deviceModal" aria-hidden="true"><div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="deviceModalTitle"><div class="modal-heading"><div><span class="modal-overline">HARDWARE SETUP</span><h2 id="deviceModalTitle">Register a device</h2><p>Register a controller in the database.</p></div><button class="modal-close" data-close-modal type="button" aria-label="Close"><i class="bi bi-x-lg"></i></button></div><form method="post" action="index.php?page=devices" class="modal-form"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="add_device"><label for="deviceName">Device name</label><input id="deviceName" type="text" name="device_name" placeholder="e.g. Aquarium Controller 01" required minlength="2" maxlength="100"><label for="deviceCode">Unique device code</label><input id="deviceCode" type="text" name="device_code" placeholder="e.g. AQUA-ESP32-001" required pattern="[A-Za-z0-9_-]{3,50}" maxlength="50"><p class="field-hint">Devices are registered as offline by default. Keep the code consistent with your hardware configuration.</p><div class="modal-actions"><button class="button button-outline" data-close-modal type="button">Cancel</button><button class="button button-primary" type="submit">Register device</button></div></form></div></div>
<!-- Schedule create/edit -->
<div class="modal-backdrop" id="scheduleModal" aria-hidden="true"><div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="scheduleModalTitle"><div class="modal-heading"><div><span class="modal-overline">FEEDING ROUTINE</span><h2 id="scheduleModalTitle">New feeding schedule</h2><p>Set the time and portion for a daily feeding.</p></div><button class="modal-close" data-close-modal type="button" aria-label="Close"><i class="bi bi-x-lg"></i></button></div><form method="post" action="index.php?page=schedules" class="modal-form" id="scheduleForm"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" id="scheduleAction" value="add_schedule"><input type="hidden" name="schedule_id" id="scheduleId" value=""><label for="scheduleDevice">Device</label><select id="scheduleDevice" name="device_id" required><?php foreach ($devices as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (int)$d['id'] === $deviceId ? 'selected' : '' ?>><?= h($d['device_name']) ?></option><?php endforeach; ?></select><label for="feedingTime">Feeding time</label><input id="feedingTime" type="time" name="feeding_time" required><label for="foodAmount">Food amount (grams)</label><input id="foodAmount" type="number" name="food_amount" placeholder="e.g. 5.00" min="0.01" max="999.99" step="0.01" required><p class="field-hint">Daily recurring schedule. This saves a database record; device-side scheduling requires ESP32 integration.</p><div class="modal-actions"><button class="button button-outline" data-close-modal type="button">Cancel</button><button class="button button-primary" id="scheduleSubmit" type="submit">Save schedule</button></div></form></div></div>
<!-- Manual historical event -->
<div class="modal-backdrop" id="feedModal" aria-hidden="true"><div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="feedModalTitle"><div class="modal-heading"><div><span class="modal-overline">HISTORY ENTRY</span><h2 id="feedModalTitle">Record manual feeding</h2><p>Use only after feeding has actually taken place.</p></div><button class="modal-close" data-close-modal type="button" aria-label="Close"><i class="bi bi-x-lg"></i></button></div><form method="post" action="index.php?page=history" class="modal-form"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="record_feed"><label for="feedDevice">Device</label><select id="feedDevice" name="device_id" required><?php foreach ($devices as $d): ?><option value="<?= (int)$d['id'] ?>"><?= h($d['device_name']) ?></option><?php endforeach; ?></select><label for="feedAmount">Amount dispensed (grams)</label><input id="feedAmount" type="number" name="food_amount" min="0.01" max="999.99" step="0.01" placeholder="e.g. 5.00" required><label for="feedStatus">Actual result</label><select id="feedStatus" name="status" required><option value="success">Success — food was dispensed</option><option value="failed">Failed — feeding attempt did not succeed</option></select><p class="field-hint">This logs an event only. It does not control the servo or issue a feeding command.</p><div class="modal-actions"><button class="button button-outline" data-close-modal type="button">Cancel</button><button class="button button-primary" type="submit">Save feeding record</button></div></form></div></div>
<?php endif; ?>
<?php if ($user && !$databaseError && $readings): ?><script id="chart-data" type="application/json"><?= $chartData ?></script><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script><?php endif; ?>
<script src="assets/app.js" defer></script>
</body>
</html>
