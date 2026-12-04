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

$status = $data['status'] ?? null;
if (!is_string($status) || !in_array($status, ['success', 'failed'], true)) {
    api_json_response(400, ['ok' => false, 'error' => 'invalid_status']);
}

$commandId = $data['command_id'] ?? null;
if (!(is_int($commandId) || (is_string($commandId) && ctype_digit($commandId))) || (int) $commandId < 1) {
    api_json_response(400, ['ok' => false, 'error' => 'invalid_command_id']);
}
$commandId = (int) $commandId;

try {
    $conn = db();
    $deviceId = api_device_id($conn, $deviceCode);
    ensure_device_commands_table($conn);

    if (!$conn->begin_transaction()) {
        throw new RuntimeException('Unable to start acknowledge transaction: ' . $conn->error);
    }
    try {
        $stmt = $conn->prepare('SELECT user_id, device_id, food_amount, status FROM device_commands WHERE id = ? AND device_id = ? FOR UPDATE');
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare command lookup: ' . $conn->error);
        }
        $stmt->bind_param('ii', $commandId, $deviceId);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to look up command: ' . $error);
        }
        $result = $stmt->get_result();
        $command = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        if (!$command) {
            $conn->rollback();
            api_json_response(404, ['ok' => false, 'error' => 'command_not_found']);
        }

        $commandStatus = (string) $command['status'];
        if ($commandStatus === 'done' || $commandStatus === 'failed') {
            $conn->commit();
            api_json_response(200, ['ok' => true, 'already_acknowledged' => true]);
        }
        if (!in_array($commandStatus, ['pending', 'sent'], true)) {
            $conn->rollback();
            api_json_response(409, ['ok' => false, 'error' => 'command_not_acknowledgeable']);
        }

        $finalStatus = $status === 'success' ? 'done' : 'failed';
        $stmt = $conn->prepare('UPDATE device_commands SET status = ?, completed_at = NOW() WHERE id = ? AND device_id = ?');
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare command update: ' . $conn->error);
        }
        $stmt->bind_param('sii', $finalStatus, $commandId, $deviceId);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to update command: ' . $error);
        }
        $stmt->close();

        $stmt = $conn->prepare("INSERT INTO feeding_history (user_id, device_id, schedule_id, feeding_type, food_amount, status) VALUES (?, ?, NULL, 'manual', ?, ?)");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare feeding history insert: ' . $conn->error);
        }
        $userId = (int) $command['user_id'];
        $amount = (string) $command['food_amount'];
        $stmt->bind_param('iiss', $userId, $deviceId, $amount, $status);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to save feeding history: ' . $error);
        }
        $stmt->close();

        if (!$conn->commit()) {
            throw new RuntimeException('Unable to commit acknowledgement: ' . $conn->error);
        }
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    api_json_response(200, ['ok' => true, 'already_acknowledged' => false]);
} catch (Throwable $e) {
    error_log('AquaFeed acknowledge API failure: ' . $e->getMessage());
    api_json_response(500, ['ok' => false, 'error' => 'acknowledgement_failed']);
}
