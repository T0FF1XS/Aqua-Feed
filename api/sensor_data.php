<<<<<<< HEAD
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

$waterLevel = api_numeric_field($data, 'water_level', 0, 100, false);
$temperature = api_numeric_field($data, 'temperature', -55, 125);
$phLevel = api_numeric_field($data, 'ph_level', 0, 14, false);

try {
    $conn = db();
    $deviceId = api_device_id($conn, $deviceCode);

    $columnResult = $conn->query("SHOW COLUMNS FROM sensor_readings LIKE 'ph_level'");
    if (!$columnResult) {
        throw new RuntimeException('Unable to inspect sensor_readings: ' . $conn->error);
    }
    $hasPhLevel = $columnResult->num_rows > 0;
    $columnResult->free();
    if (!$hasPhLevel) {
        if (!$conn->query('ALTER TABLE sensor_readings ADD COLUMN ph_level DECIMAL(4,2) NULL AFTER temperature')) {
            throw new RuntimeException('Unable to add sensor_readings.ph_level: ' . $conn->error);
        }
    }

    $columnResult = $conn->query("SHOW COLUMNS FROM sensor_readings LIKE 'water_level'");
    if (!$columnResult) {
        throw new RuntimeException('Unable to inspect sensor_readings water_level: ' . $conn->error);
    }
    $waterLevelInfo = $columnResult->fetch_assoc();
    $columnResult->free();
    if ($waterLevelInfo && strtoupper((string) ($waterLevelInfo['Null'] ?? '')) === 'NO') {
        if (!$conn->query('ALTER TABLE sensor_readings MODIFY water_level DECIMAL(5,2) NULL')) {
            throw new RuntimeException('Unable to alter sensor_readings.water_level: ' . $conn->error);
        }
    }

    if (!$conn->begin_transaction()) {
        throw new RuntimeException('Unable to start sensor reading transaction: ' . $conn->error);
    }
    try {
        $stmt = $conn->prepare('INSERT INTO sensor_readings (device_id, water_level, temperature, ph_level, recorded_at) VALUES (?, ?, ?, ?, NOW())');
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare sensor reading insert: ' . $conn->error);
        }
        $stmt->bind_param('idds', $deviceId, $waterLevel, $temperature, $phLevel);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to save sensor reading: ' . $error);
        }
        $readingId = (int) $conn->insert_id;
        $stmt->close();

        $stmt = $conn->prepare("UPDATE devices SET status = 'online', last_seen = NOW() WHERE id = ?");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare device update: ' . $conn->error);
        }
        $stmt->bind_param('i', $deviceId);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to update device status: ' . $error);
        }
        $stmt->close();

        if (!$conn->commit()) {
            throw new RuntimeException('Unable to commit sensor reading: ' . $conn->error);
        }
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    api_json_response(201, ['ok' => true, 'reading_id' => $readingId]);
} catch (Throwable $e) {
    error_log('AquaFeed sensor API failure: ' . $e->getMessage());
    api_json_response(500, ['ok' => false, 'error' => 'sensor_reading_not_saved']);
}
=======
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

$waterLevel = api_numeric_field($data, 'water_level', 0, 100);
$temperature = api_numeric_field($data, 'temperature', -55, 125);
$phLevel = api_numeric_field($data, 'ph_level', 0, 14, false);

try {
    $conn = db();
    $deviceId = api_device_id($conn, $deviceCode);

    $columnResult = $conn->query("SHOW COLUMNS FROM sensor_readings LIKE 'ph_level'");
    if (!$columnResult) {
        throw new RuntimeException('Unable to inspect sensor_readings: ' . $conn->error);
    }
    $hasPhLevel = $columnResult->num_rows > 0;
    $columnResult->free();
    if (!$hasPhLevel) {
        if (!$conn->query('ALTER TABLE sensor_readings ADD COLUMN ph_level DECIMAL(4,2) NULL AFTER temperature')) {
            throw new RuntimeException('Unable to add sensor_readings.ph_level: ' . $conn->error);
        }
    }

    if (!$conn->begin_transaction()) {
        throw new RuntimeException('Unable to start sensor reading transaction: ' . $conn->error);
    }
    try {
        $stmt = $conn->prepare('INSERT INTO sensor_readings (device_id, water_level, temperature, ph_level, recorded_at) VALUES (?, ?, ?, ?, NOW())');
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare sensor reading insert: ' . $conn->error);
        }
        $stmt->bind_param('idds', $deviceId, $waterLevel, $temperature, $phLevel);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to save sensor reading: ' . $error);
        }
        $readingId = (int) $conn->insert_id;
        $stmt->close();

        $stmt = $conn->prepare("UPDATE devices SET status = 'online', last_seen = NOW() WHERE id = ?");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare device update: ' . $conn->error);
        }
        $stmt->bind_param('i', $deviceId);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to update device status: ' . $error);
        }
        $stmt->close();

        if (!$conn->commit()) {
            throw new RuntimeException('Unable to commit sensor reading: ' . $conn->error);
        }
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    api_json_response(201, ['ok' => true, 'reading_id' => $readingId]);
} catch (Throwable $e) {
    error_log('AquaFeed sensor API failure: ' . $e->getMessage());
    api_json_response(500, ['ok' => false, 'error' => 'sensor_reading_not_saved']);
}
>>>>>>> ac23a01fe795d67f3bd671e9e7d93db5066f1d06
