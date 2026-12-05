<<<<<<< HEAD
<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

function api_json_response(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}

function api_require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        api_json_response(405, ['ok' => false, 'error' => 'method_not_allowed']);
    }
}

function api_require_token(): void
{
    $expected = getenv('AQUAFEED_API_TOKEN');
    if (($expected === false || $expected === '') && is_file(dirname(__DIR__) . '/api_token.local.php')) {
        $expected = require dirname(__DIR__) . '/api_token.local.php';
    }
    if (!is_string($expected) || strlen($expected) < 32) {
        api_json_response(503, ['ok' => false, 'error' => 'api_token_not_configured']);
    }

    $authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($authorization === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) {
                $authorization = (string) $value;
                break;
            }
        }
    }

    if (!preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches) ||
        !hash_equals($expected, trim($matches[1]))) {
        api_json_response(401, ['ok' => false, 'error' => 'unauthorized']);
    }
}

function api_read_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        api_json_response(400, ['ok' => false, 'error' => 'json_body_required']);
    }

    try {
        $data = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        api_json_response(400, ['ok' => false, 'error' => 'invalid_json']);
    }

    if (!$data instanceof stdClass) {
        api_json_response(400, ['ok' => false, 'error' => 'json_object_required']);
    }
    return get_object_vars($data);
}

function api_device_id(mysqli $conn, string $deviceCode): int
{
    if (!preg_match('/^[A-Za-z0-9_-]{3,50}$/', $deviceCode)) {
        api_json_response(400, ['ok' => false, 'error' => 'invalid_device_code']);
    }

    $stmt = $conn->prepare('SELECT id FROM devices WHERE device_code = ? LIMIT 1');
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare device lookup: ' . $conn->error);
    }
    $stmt->bind_param('s', $deviceCode);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Unable to look up device: ' . $error);
    }
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        api_json_response(404, ['ok' => false, 'error' => 'device_not_found']);
    }
    return (int) $row['id'];
}

function api_numeric_field(array $data, string $field, float $minimum, float $maximum, bool $required = true): ?float
{
    if (!array_key_exists($field, $data) || $data[$field] === null) {
        if (!$required) return null;
        api_json_response(400, ['ok' => false, 'error' => 'missing_' . $field]);
    }

    $value = $data[$field];
    if ((!is_int($value) && !is_float($value) && !is_string($value)) ||
        !is_numeric($value) || !is_finite((float) $value) ||
        (float) $value < $minimum || (float) $value > $maximum) {
        api_json_response(400, [
            'ok' => false,
            'error' => 'invalid_' . $field,
            'range' => [$minimum, $maximum],
        ]);
    }
    return (float) $value;
}
=======
<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

function api_json_response(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}

function api_require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        api_json_response(405, ['ok' => false, 'error' => 'method_not_allowed']);
    }
}

function api_require_token(): void
{
    $expected = getenv('AQUAFEED_API_TOKEN');
    if (($expected === false || $expected === '') && is_file(dirname(__DIR__) . '/api_token.local.php')) {
        $expected = require dirname(__DIR__) . '/api_token.local.php';
    }
    if (!is_string($expected) || strlen($expected) < 32) {
        api_json_response(503, ['ok' => false, 'error' => 'api_token_not_configured']);
    }

    $authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($authorization === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) {
                $authorization = (string) $value;
                break;
            }
        }
    }

    if (!preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches) ||
        !hash_equals($expected, trim($matches[1]))) {
        api_json_response(401, ['ok' => false, 'error' => 'unauthorized']);
    }
}

function api_read_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        api_json_response(400, ['ok' => false, 'error' => 'json_body_required']);
    }

    try {
        $data = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        api_json_response(400, ['ok' => false, 'error' => 'invalid_json']);
    }

    if (!$data instanceof stdClass) {
        api_json_response(400, ['ok' => false, 'error' => 'json_object_required']);
    }
    return get_object_vars($data);
}

function api_device_id(mysqli $conn, string $deviceCode): int
{
    if (!preg_match('/^[A-Za-z0-9_-]{3,50}$/', $deviceCode)) {
        api_json_response(400, ['ok' => false, 'error' => 'invalid_device_code']);
    }

    $stmt = $conn->prepare('SELECT id FROM devices WHERE device_code = ? LIMIT 1');
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare device lookup: ' . $conn->error);
    }
    $stmt->bind_param('s', $deviceCode);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Unable to look up device: ' . $error);
    }
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        api_json_response(404, ['ok' => false, 'error' => 'device_not_found']);
    }
    return (int) $row['id'];
}

function api_numeric_field(array $data, string $field, float $minimum, float $maximum, bool $required = true): ?float
{
    if (!array_key_exists($field, $data) || $data[$field] === null) {
        if (!$required) return null;
        api_json_response(400, ['ok' => false, 'error' => 'missing_' . $field]);
    }

    $value = $data[$field];
    if ((!is_int($value) && !is_float($value) && !is_string($value)) ||
        !is_numeric($value) || !is_finite((float) $value) ||
        (float) $value < $minimum || (float) $value > $maximum) {
        api_json_response(400, [
            'ok' => false,
            'error' => 'invalid_' . $field,
            'range' => [$minimum, $maximum],
        ]);
    }
    return (float) $value;
}
>>>>>>> ac23a01fe795d67f3bd671e9e7d93db5066f1d06
