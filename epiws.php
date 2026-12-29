<?php
declare(strict_types=1);

/**
 * Receive attendance swipe rows and push them to greytHR.
 *
 * POST /epiws.php  (also /epiws via rewrite; avoid relying on /epiws/ redirect)
 * Header: X-Epiws-Api-Key: <secret>
 *   (or Authorization: Bearer <secret>)
 * Header: branchid: <allureone_branch.id>  (also BranchID / X-Branch-Id)
 * Config: app.epiws_api_key in config.php
 * Swipes are forwarded only when employeeNo + BranchID match allurehr_employee.
 *
 * JSON body:
 *   ["2026-12-26T13:02:00.000+05:30,26,Allure API,1"]
 *
 * Each item: timestamp,employeeId,device,1|0
 * employeeId is numeric from the device (26). Before greytHR it is mapped to
 * employeeNo: 26 → ALLU026, 1 → ALLU001, 133 → ALLU133.
 * IN/OUT is decided from greytHR swipes for that employee and date:
 *   no punches → 1 (IN), IN already present → 0 (OUT)
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/greythr.php';
require_once __DIR__ . '/includes/hr_employee_db.php';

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

/**
 * @return array<string, string>
 */
function epiws_request_headers(): array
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
    foreach ($_SERVER as $k => $v) {
        if (!is_string($k) || !str_starts_with($k, 'HTTP_')) {
            continue;
        }
        $name = strtolower(str_replace('_', '-', substr($k, 5)));
        if (!isset($normalized[$name])) {
            $normalized[$name] = (string) $v;
        }
    }

    return $normalized;
}

function epiws_api_extract_key(): string
{
    $normalized = epiws_request_headers();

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

function epiws_extract_branch_id(): int
{
    $normalized = epiws_request_headers();
    foreach (['branchid', 'branch-id', 'x-branch-id', 'x-branchid'] as $key) {
        $raw = trim((string) ($normalized[$key] ?? ''));
        if ($raw !== '' && preg_match('/^\d+$/', $raw) === 1) {
            return (int) $raw;
        }
    }

    return 0;
}

/**
 * Map device employee id to greytHR / allurehr employeeNo.
 * 26 → ALLU026, 1 → ALLU001, 133 → ALLU133.
 */
function epiws_to_greythr_employee_no(string $raw): string
{
    $raw = strtoupper(trim($raw));
    if ($raw === '') {
        return '';
    }
    if (str_starts_with($raw, 'ALLU')) {
        $raw = trim(substr($raw, 4));
    }
    if ($raw === '' || preg_match('/^\d+$/', $raw) !== 1) {
        return '';
    }
    $digits = (string) (int) $raw;
    if (strlen($digits) < 3) {
        $digits = str_pad($digits, 3, '0', STR_PAD_LEFT);
    }

    return 'ALLU' . $digits;
}

/**
 * Keep only swipe rows whose employeeNo + BranchID exist in allurehr_employee.
 *
 * @param list<string> $swipes
 * @return array{matched:list<string>,rejected:list<array{index:int,employeeNo:string,reason:string}>}
 */
function epiws_filter_swipes_for_branch(array $swipes, int $branchId): array
{
    allurehr_ensure_employee_table();
    $matched = [];
    $rejected = [];
    $cache = [];

    $st = db()->prepare(
        'SELECT employeeId
         FROM allurehr_employee
         WHERE BranchID = :branch
           AND UPPER(TRIM(IFNULL(employeeNo, \'\'))) = :empno
         LIMIT 1'
    );

    foreach ($swipes as $idx => $line) {
        $parts = explode(',', $line);
        $empNo = strtoupper(trim((string) ($parts[1] ?? '')));
        if ($empNo === '') {
            $rejected[] = [
                'index' => $idx,
                'employeeNo' => '',
                'reason' => 'Missing employee number.',
            ];
            continue;
        }
        if (!array_key_exists($empNo, $cache)) {
            $st->execute(['branch' => $branchId, 'empno' => $empNo]);
            $cache[$empNo] = (int) ($st->fetchColumn() ?: 0);
        }
        if ($cache[$empNo] <= 0) {
            $rejected[] = [
                'index' => $idx,
                'employeeNo' => $empNo,
                'reason' => 'employeeNo and BranchID do not match allurehr_employee.',
            ];
            continue;
        }
        $matched[] = $line;
    }

    return ['matched' => $matched, 'rejected' => $rejected];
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
            return ['error' => 'Swipe at index ' . $idx . ' must be timestamp,employeeId,device,1|0.'];
        }
        $ts = trim($parts[0]);
        $emp = epiws_to_greythr_employee_no(trim($parts[1]));
        $device = trim($parts[2]);
        $dir = trim($parts[3]);
        if ($ts === '' || $device === '') {
            return ['error' => 'Swipe at index ' . $idx . ' is missing timestamp, employee id, or device.'];
        }
        if ($emp === '') {
            return ['error' => 'Swipe at index ' . $idx . ' has an invalid employee id.'];
        }
        if ($dir !== '0' && $dir !== '1') {
            return ['error' => 'Swipe at index ' . $idx . ' must end with 1 (IN) or 0 (OUT).'];
        }
        $out[] = $ts . ',' . $emp . ',' . $device . ',' . $dir;
    }

    return $out;
}

function epiws_swipe_date(string $timestamp): string
{
    if (preg_match('/^(\d{4}-\d{2}-\d{2})/', trim($timestamp), $m) === 1) {
        return $m[1];
    }

    return '';
}

function epiws_employee_id_for_branch(string $employeeNo, int $branchId): int
{
    allurehr_ensure_employee_table();
    $st = db()->prepare(
        'SELECT employeeId
         FROM allurehr_employee
         WHERE BranchID = :branch
           AND UPPER(TRIM(IFNULL(employeeNo, \'\'))) = :empno
         LIMIT 1'
    );
    $st->execute([
        'branch' => $branchId,
        'empno' => strtoupper(trim($employeeNo)),
    ]);

    return (int) ($st->fetchColumn() ?: 0);
}

function epiws_day_has_punch(array $list): bool
{
    foreach ($list as $row) {
        if (!is_array($row)) {
            continue;
        }
        if (trim((string) ($row['punchDateTime'] ?? '')) !== '') {
            return true;
        }
        $indicator = strtoupper(trim((string) ($row['inOutIndicator'] ?? '')));
        if ($indicator === 'IN' || $indicator === 'OUT') {
            return true;
        }
    }

    return $list !== [];
}

/**
 * Decide IN (1) or OUT (0) from existing greytHR punches for that employee/date.
 *
 * @param list<string> $swipes
 * @return list<string>|array{error:string}
 */
function epiws_assign_in_out_from_greythr(array $swipes, int $branchId): array
{
    $swipeCache = [];
    $hasPunch = [];
    $order = array_keys($swipes);
    usort($order, static function (int $a, int $b) use ($swipes): int {
        $ta = explode(',', $swipes[$a])[0] ?? '';
        $tb = explode(',', $swipes[$b])[0] ?? '';

        return strcmp($ta, $tb);
    });

    $assigned = $swipes;
    foreach ($order as $idx) {
        $parts = explode(',', $swipes[$idx]);
        $ts = trim((string) ($parts[0] ?? ''));
        $empNo = strtoupper(trim((string) ($parts[1] ?? '')));
        $device = trim((string) ($parts[2] ?? ''));
        $date = epiws_swipe_date($ts);
        if ($date === '') {
            return ['error' => 'Swipe at index ' . $idx . ' has an invalid timestamp date.'];
        }
        $employeeId = epiws_employee_id_for_branch($empNo, $branchId);
        if ($employeeId <= 0) {
            return ['error' => 'Could not resolve employeeId for ' . $empNo . '.'];
        }
        $key = $employeeId . '|' . $date;
        if (!array_key_exists($key, $swipeCache)) {
            $res = greythr_employee_swipes($employeeId, $date, $date, true);
            if (!($res['ok'] ?? false)) {
                return [
                    'error' => (string) ($res['error'] ?? ('greytHR swipe lookup failed for ' . $empNo . '.')),
                ];
            }
            $list = is_array($res['list'] ?? null) ? $res['list'] : [];
            $swipeCache[$key] = $list;
            $hasPunch[$key] = epiws_day_has_punch($list);
        }
        $dir = $hasPunch[$key] ? '0' : '1';
        $hasPunch[$key] = true;
        $assigned[$idx] = $ts . ',' . $empNo . ',' . $device . ',' . $dir;
    }

    return $assigned;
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

$branchId = epiws_extract_branch_id();
if ($branchId <= 0) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'Missing or invalid branchid header.',
    ]);
    exit;
}

$filtered = epiws_filter_swipes_for_branch($swipes, $branchId);
$matched = $filtered['matched'];
$rejected = $filtered['rejected'];
if ($matched === []) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => 'No swipe matched employeeNo and BranchID in allurehr_employee.',
        'branchid' => $branchId,
        'rejected' => $rejected,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$assigned = epiws_assign_in_out_from_greythr($matched, $branchId);
if (isset($assigned['error'])) {
    http_response_code(502);
    echo json_encode([
        'ok' => false,
        'error' => (string) $assigned['error'],
        'branchid' => $branchId,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
$matched = $assigned;

$res = greythr_post_employee_swipes($matched);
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
    'branchid' => $branchId,
    'posted' => count($matched),
    'swipes' => $matched,
    'rejected' => $rejected,
    'greythr_http' => $http,
    'greythr' => $res['json'] ?? (string) ($res['body'] ?? ''),
], JSON_UNESCAPED_UNICODE);
