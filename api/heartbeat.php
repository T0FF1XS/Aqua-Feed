<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';
api_require_method('POST');
api_require_token();

$data = api_read_json();
$deviceCode = $data['device_code'] ?? null;
if (!is_string($deviceCode)) {
    api_json_response(400, ['ok' => false, 'error' => 'device_code_required']);
}

try {
    $conn = db();
    $deviceId = api_device_id($conn, $deviceCode);

    $stmt = $conn->prepare("UPDATE devices SET status = 'online', last_seen = NOW() WHERE id = ?");
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare heartbeat update: ' . $conn->error);
    }
    $stmt->bind_param('i', $deviceId);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Unable to update device status: ' . $error);
    }
    $stmt->close();

    api_json_response(200, ['ok' => true]);
} catch (Throwable $e) {
    error_log('AquaFeed heartbeat failure: ' . $e->getMessage());
    api_json_response(500, ['ok' => false, 'error' => 'heartbeat_not_saved']);
}
