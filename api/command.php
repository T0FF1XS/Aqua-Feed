<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';
api_require_method('GET');
api_require_token();

$deviceCode = $_GET['device_code'] ?? null;
if (!is_string($deviceCode)) {
    api_json_response(400, ['ok' => false, 'error' => 'device_code_required']);
}

try {
    $conn = db();
    $deviceId = api_device_id($conn, $deviceCode);
    ensure_device_commands_table($conn);

    $command = null;
    $commandId = null;
    $foodAmount = null;

    // Claim one pending command at a time so two polls cannot execute the same feed.
    if (!$conn->begin_transaction()) {
        throw new RuntimeException('Unable to start command transaction: ' . $conn->error);
    }
    try {
        // Stale "sent" commands are re-issued if an acknowledgement was lost.
        $stmt = $conn->prepare("SELECT id, food_amount FROM device_commands WHERE device_id = ? AND (status = 'pending' OR (status = 'sent' AND sent_at < NOW() - INTERVAL 10 MINUTE)) ORDER BY id ASC LIMIT 1 FOR UPDATE");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare command lookup: ' . $conn->error);
        }
        $stmt->bind_param('i', $deviceId);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to look up command: ' . $error);
        }
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        if ($row) {
            $id = (int) $row['id'];
            $stmt = $conn->prepare("UPDATE device_commands SET status = 'sent', sent_at = NOW() WHERE id = ? AND status = 'pending'");
            if (!$stmt) {
                throw new RuntimeException('Unable to prepare command claim: ' . $conn->error);
            }
            $stmt->bind_param('i', $id);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException('Unable to claim command: ' . $error);
            }
            $stmt->close();
            $command = 'feed';
            $commandId = $id;
            $foodAmount = (string) $row['food_amount'];
        }

        if (!$conn->commit()) {
            throw new RuntimeException('Unable to commit command claim: ' . $conn->error);
        }
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    api_json_response(200, [
        'ok' => true,
        'device_code' => $deviceCode,
        'command' => $command,
        'command_id' => $commandId,
        'food_amount' => $foodAmount,
        'message' => $command === null ? 'No queued command.' : 'Execute the feeding, then acknowledge it.',
    ]);
} catch (Throwable $e) {
    error_log('AquaFeed command API failure: ' . $e->getMessage());
    api_json_response(500, ['ok' => false, 'error' => 'command_poll_failed']);
}
