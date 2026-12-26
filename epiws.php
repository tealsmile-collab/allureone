<?php
declare(strict_types=1);

/**
 * Receive attendance swipe rows and push them to greytHR.
 *
 * POST /epiws.php  (also /epiws via rewrite; avoid relying on /epiws/ redirect)
 * Header: X-Epiws-Api-Key: <secret>
 *   (or Authorization: Bearer <secret>)
 * Config: app.epiws_api_key in config.php
 *
 * JSON body (same payload greytHR expects):
 *   ["2026-12-26T13:02:00.000+05:30,ALLU026,Allure API,1"]
 *
 * Each item: timestamp,employeeCode,device,1|0
 *   1 = IN, 0 = OUT
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/greythr.php';

header('Content-Type: application/json; charset=utf-8');

/**
 * @return array<string, mixed>
 */
function epiws_api_config(): array
{
    global $config;
    if (!is_array($config ?? null)) {
        $config = require __DIR__ . '/config.php';
    }

    return is_array($config['app'] ?? null) ? $config['app'] : [];
}

function epiws_api_expected_key(): string
{
    return trim((string) (epiws_api_config()['epiws_api_key'] ?? ''));
}

function epiws_api_extract_key(): string
{
    $headers = [];
    if (function_exists('getallheaders')) {
        $h = getallheaders();
        if (is_array($h)) {
            $headers = $h;
        }
    }
    $normalized = [];
    foreach ($headers as $k => $v) {
        $normalized[strtolower((string) $k)] = (string) $v;
    }

    $fromHeader = trim((string) ($normalized['x-epiws-api-key'] ?? ''));
    if ($fromHeader !== '') {
        return $fromHeader;
    }

    $auth = trim((string) ($normalized['authorization'] ?? ''));
    if ($auth !== '' && preg_match('/^Bearer\s+(.+)$/i', $auth, $m) === 1) {
        return trim((string) $m[1]);
    }

    return '';
}

function epiws_is_list(array $arr): bool
{
    if (function_exists('array_is_list')) {
        return array_is_list($arr);
    }

    return $arr === [] || array_keys($arr) === range(0, count($arr) - 1);
}

/**
 * @param mixed $json
 * @return list<string>|array{error:string}
 */
function epiws_normalize_swipes(mixed $json): array
{
    $rows = null;
    if (is_array($json) && epiws_is_list($json)) {
        $rows = $json;
    } elseif (is_array($json) && isset($json['swipes']) && is_array($json['swipes'])) {
        $rows = $json['swipes'];
    } elseif (is_string($json) && trim($json) !== '') {
        $rows = [$json];
    }

    if (!is_array($rows) || $rows === []) {
        return ['error' => 'JSON body must be an array of swipe strings.'];
    }

    $out = [];
    foreach ($rows as $idx => $item) {
        if (!is_string($item) && !is_numeric($item)) {
            return ['error' => 'Swipe at index ' . $idx . ' must be a string.'];
        }
        $line = trim((string) $item);
        $parts = explode(',', $line);
        if (count($parts) !== 4) {
            return ['error' => 'Swipe at index ' . $idx . ' must be timestamp,employeeCode,device,1|0.'];
        }
        $ts = trim($parts[0]);
        $emp = trim($parts[1]);
        $device = trim($parts[2]);
        $dir = trim($parts[3]);
        if ($ts === '' || $emp === '' || $device === '') {
            return ['error' => 'Swipe at index ' . $idx . ' is missing timestamp, employee code, or device.'];
        }
        if ($dir !== '0' && $dir !== '1') {
            return ['error' => 'Swipe at index ' . $idx . ' must end with 1 (IN) or 0 (OUT).'];
        }
        $out[] = $ts . ',' . $emp . ',' . $device . ',' . $dir;
    }

    return $out;
}

$requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
if ($requestMethod !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode([
        'ok' => false,
        'error' => 'Method not allowed. Use POST.',
        'method' => $requestMethod !== '' ? $requestMethod : 'UNKNOWN',
    ]);
    exit;
}

$expectedKey = epiws_api_expected_key();
if ($expectedKey === '') {
    http_response_code(503);
    echo json_encode([
        'ok' => false,
        'error' => 'EPIWS API is not configured. Set app.epiws_api_key in config.php.',
    ]);
    exit;
}

$providedKey = epiws_api_extract_key();
if ($providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'error' => 'Invalid or missing API key. Send header X-Epiws-Api-Key.',
    ]);
    exit;
}

$raw = file_get_contents('php://input');
$json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
if ($json === null && is_string($raw) && trim($raw) !== '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON body.']);
    exit;
}

$swipes = epiws_normalize_swipes($json);
if (isset($swipes['error'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => (string) $swipes['error']]);
    exit;
}

$res = greythr_post_employee_swipes($swipes);
$http = (int) ($res['http'] ?? 0);
if (!($res['ok'] ?? false)) {
    error_log('epiws greytHR swipe POST HTTP ' . $http . ' body=' . substr((string) ($res['body'] ?? ''), 0, 500));
    http_response_code($http >= 400 ? $http : 502);
    echo json_encode([
        'ok' => false,
        'error' => (string) ($res['error'] ?? 'greytHR swipe post failed.'),
        'greythr_http' => $http,
        'greythr' => $res['json'] ?? (string) ($res['body'] ?? ''),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'ok' => true,
    'posted' => count($swipes),
    'greythr_http' => $http,
    'greythr' => $res['json'] ?? (string) ($res['body'] ?? ''),
], JSON_UNESCAPED_UNICODE);
