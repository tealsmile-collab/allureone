<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/leads_helpers.php';
require_once __DIR__ . '/includes/meta_ads.php';
require_once __DIR__ . '/includes/gift_helpers.php';
require_once __DIR__ . '/includes/work_branch.php';

require_login();
require_owner_dashboard_access();

header('Content-Type: application/json; charset=utf-8');
set_time_limit(300);

/**
 * @return string Y-m-d in Asia/Kolkata
 */
function owner_dash_today_ymd(): string
{
    try {
        return (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    } catch (Throwable $e) {
        return date('Y-m-d');
    }
}

function owner_dash_parse_amount(mixed $val): float
{
    if ($val === null || $val === '') {
        return 0.0;
    }
    if (is_numeric($val)) {
        return (float) $val;
    }
    $cleaned = preg_replace('/[^0-9.\-]/', '', (string) $val);

    return is_numeric($cleaned) ? (float) $cleaned : 0.0;
}

function owner_dash_branch_is_excluded(array $branch): bool
{
    $loc = strtolower(trim((string) ($branch['locality'] ?? '')));
    $bn = strtolower(trim((string) ($branch['business_name'] ?? '')));
    $hay = $loc . ' ' . $bn;

    return str_contains($hay, 'vadodara');
}

function owner_dash_branch_label(array $branch): string
{
    $loc = trim((string) ($branch['locality'] ?? ''));
    $bn = trim((string) ($branch['business_name'] ?? ''));
    $id = (int) ($branch['id'] ?? 0);

    return $loc !== '' ? $loc : ($bn !== '' ? $bn : ('Branch #' . $id));
}

/**
 * null = all active branches; list = Branch Owner assigned ids only.
 *
 * @return list<int>|null
 */
function owner_dash_allowed_branch_ids(?array $user = null): ?array
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return [];
    }
    if ((int) ($u['role_id'] ?? 0) !== ROLE_BRANCH_OWNER) {
        return null;
    }
    $ids = [];
    foreach (array_keys(work_branch_options($u)) as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $ids[] = $id;
        }
    }

    return $ids;
}

/**
 * @return list<array{branch_id:int,branch_name:string,locality:string,is_dingg:bool,enable_sale_record:bool}>
 */
function owner_dash_list_branches(?int $onlyBranchId = null): array
{
    $allowedIds = owner_dash_allowed_branch_ids();
    if ($allowedIds !== null && $allowedIds === []) {
        return [];
    }
    if ($onlyBranchId !== null && $onlyBranchId > 0) {
        if ($allowedIds !== null && !in_array($onlyBranchId, $allowedIds, true)) {
            return [];
        }
    }

    $sql = 'SELECT id, business_name, locality, isDingg, enableSaleRecord, MonthlyTarget
            FROM allureone_branch
            WHERE isActive = 1';
    $params = [];
    if ($onlyBranchId !== null && $onlyBranchId > 0) {
        $sql .= ' AND id = :id';
        $params['id'] = $onlyBranchId;
    } elseif ($allowedIds !== null) {
        $placeholders = [];
        foreach ($allowedIds as $i => $id) {
            $key = 'aid' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }
        $sql .= ' AND id IN (' . implode(',', $placeholders) . ')';
    }
    $sql .= ' ORDER BY locality ASC, business_name ASC';
    $st = db()->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row) || owner_dash_branch_is_excluded($row)) {
            continue;
        }
        $targetRaw = $row['MonthlyTarget'] ?? null;
        $monthlyTarget = ($targetRaw !== null && $targetRaw !== '') ? (float) $targetRaw : null;
        $out[] = [
            'branch_id' => (int) ($row['id'] ?? 0),
            'branch_name' => owner_dash_branch_label($row),
            'locality' => trim((string) ($row['locality'] ?? '')),
            'is_dingg' => (int) ($row['isDingg'] ?? 0) === 1,
            'enable_sale_record' => (int) ($row['enableSaleRecord'] ?? 0) === 1,
            'monthly_target' => $monthlyTarget,
        ];
    }

    return $out;
}

/**
 * Same Dingg target endpoint / parse as sales_target.php (total_sales = monthly target).
 */
function owner_dash_parse_sales_target_total(string $body): ?float
{
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        return null;
    }
    $data = $decoded['data'] ?? null;
    if (!is_array($data) || $data === []) {
        return null;
    }
    $row = $data[0];
    if (!is_array($row)) {
        return null;
    }
    $ts = $row['total_sales'] ?? null;
    if (!is_numeric($ts)) {
        return null;
    }

    return (float) $ts;
}

/**
 * Fetch one branch monthly target the same way as sales_target_api.php.
 */
function owner_dash_fetch_branch_sales_target(int $branchId, string $monthStart, string $monthEnd): ?float
{
    if ($branchId <= 0) {
        return null;
    }
    $config = require __DIR__ . '/config.php';
    $base = trim((string) (($config['dingg']['sales_target_url'] ?? 'https://api.dingg.app/api/v1/vendor/target/all')));
    if ($base === '') {
        return null;
    }

    $params = [
        'employee_ids' => '-1',
        'time_type' => 'monthly',
        'start_date' => $monthStart,
        'end_date' => $monthEnd,
    ];
    $url = $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

    $token = owner_dash_branch_session_key($branchId);
    if ($token !== '') {
        $resp = dingg_http_request_authenticated('GET', $url, $token, null);
        $http = (int) ($resp['http'] ?? 0);
        $body = (string) ($resp['body'] ?? '');
        if ($http >= 200 && $http < 300 && !dingg_response_looks_unauthorized($http, $body)) {
            $parsed = owner_dash_parse_sales_target_total($body);
            if ($parsed !== null) {
                return $parsed;
            }
        }
        $needsAdmin = dingg_response_looks_unauthorized($http, $body)
            || owner_dash_is_unauthorized_error(null, $http);
        if (!$needsAdmin) {
            return null;
        }
    }

    $adminTok = owner_dash_admin_fallback_token();
    if ($adminTok === '' || $adminTok === $token) {
        return null;
    }
    $adminParams = [
        'employee_ids' => '-1',
        'time_type' => 'monthly',
        'start_date' => $monthStart,
        'end_date' => $monthEnd,
        'location_ids' => (string) $branchId,
    ];
    $adminUrl = $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($adminParams, '', '&', PHP_QUERY_RFC3986);
    $adminResp = dingg_http_request_authenticated('GET', $adminUrl, $adminTok, null);
    $adminHttp = (int) ($adminResp['http'] ?? 0);
    $adminBody = (string) ($adminResp['body'] ?? '');
    if ($adminHttp < 200 || $adminHttp >= 300) {
        return null;
    }

    return owner_dash_parse_sales_target_total($adminBody);
}

/**
 * Monthly target using the same rules as sales_target.php:
 * Dingg branches → Dingg total_sales; otherwise Branch Master MonthlyTarget.
 * Month window is the calendar month of the selected range end date.
 *
 * @param list<array{branch_id?:int,is_dingg?:bool,enable_sale_record?:bool,monthly_target?:?float}> $branches
 *
 * @return array{target:?float,month_label:string,branches_with_target:int}
 */
function owner_dash_month_target(array $branches, string $start, string $end): array
{
    $monthLabel = '';
    $monthStart = '';
    $monthEnd = '';
    try {
        $anchor = preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) === 1 ? $end : $start;
        $tz = new DateTimeZone('Asia/Kolkata');
        $dt = new DateTime($anchor . ' 00:00:00', $tz);
        $monthLabel = $dt->format('M Y');
        $monthStart = (clone $dt)->modify('first day of this month')->format('Y-m-d');
        $monthEnd = (clone $dt)->modify('last day of this month')->format('Y-m-d');
    } catch (Throwable $e) {
        return ['target' => null, 'month_label' => '', 'branches_with_target' => 0];
    }

    $sum = 0.0;
    $withTarget = 0;
    foreach ($branches as $b) {
        if (!is_array($b)) {
            continue;
        }
        $bid = (int) ($b['branch_id'] ?? 0);
        $isDingg = !empty($b['is_dingg']);
        $manual = $b['monthly_target'] ?? null;
        $manualTarget = ($manual !== null && $manual !== '') ? (float) $manual : null;

        $t = null;
        if ($isDingg && $bid > 0) {
            $t = owner_dash_fetch_branch_sales_target($bid, $monthStart, $monthEnd);
        }
        if ($t === null) {
            $t = $manualTarget;
        }
        // Match sales_target: non-Dingg uses manual; Dingg without API/manual contributes nothing.
        if ($t === null) {
            continue;
        }
        $sum += (float) $t;
        $withTarget++;
    }

    return [
        'target' => $withTarget > 0 ? round($sum, 2) : null,
        'month_label' => $monthLabel,
        'branches_with_target' => $withTarget,
    ];
}

/**
 * Gift card sales for the calendar month of the selected range
 * (same logic as gift_codes.php Monthly Gift Card Summary).
 *
 * @param list<array{branch_id:int,branch_name:string,locality:string,is_dingg:bool,enable_sale_record:bool}> $branches
 *
 * @return array{
 *   month_label:string,
 *   year:int,
 *   month:int,
 *   grand_total:float,
 *   sale_count:int,
 *   rows:list<array{location:string,total:float,count:int}>,
 *   error:?string
 * }
 */
function owner_dash_gift_card_sales(array $branches, string $start, string $end, int $branchId = 0): array
{
    $monthAnchor = $end !== '' ? $end : $start;
    $year = (int) substr($monthAnchor, 0, 4);
    $month = (int) substr($monthAnchor, 5, 2);
    if ($year < 2000 || $month < 1 || $month > 12) {
        $year = (int) substr($start, 0, 4);
        $month = (int) substr($start, 5, 2);
    }

    $locationFilter = null;
    if ($branchId > 0) {
        $loc = '';
        foreach ($branches as $b) {
            if ((int) ($b['branch_id'] ?? 0) === $branchId) {
                $loc = trim((string) ($b['locality'] ?? ''));
                if ($loc === '') {
                    $loc = trim((string) ($b['branch_name'] ?? ''));
                }
                break;
            }
        }
        if ($loc === '') {
            return [
                'month_label' => '',
                'year' => $year,
                'month' => $month,
                'grand_total' => 0.0,
                'sale_count' => 0,
                'rows' => [],
                'error' => 'Branch locality not found for gift card filter',
            ];
        }
        $locationFilter = $loc;
    }

    try {
        $summary = gift_fetch_monthly_location_summary($year, $month, $locationFilter);
    } catch (Throwable $e) {
        error_log('Owner dashboard gift card sales: ' . $e->getMessage());

        return [
            'month_label' => '',
            'year' => $year,
            'month' => $month,
            'grand_total' => 0.0,
            'sale_count' => 0,
            'rows' => [],
            'error' => 'Could not load gift card sales',
        ];
    }

    return [
        'month_label' => (string) ($summary['month_label'] ?? ''),
        'year' => $year,
        'month' => $month,
        'grand_total' => (float) ($summary['grand_total'] ?? 0),
        'sale_count' => (int) ($summary['sale_count'] ?? 0),
        'rows' => is_array($summary['rows'] ?? null) ? $summary['rows'] : [],
        'error' => null,
    ];
}

function owner_dash_branch_session_key(int $branchId): string
{
    if ($branchId <= 0) {
        return '';
    }
    try {
        $st = db()->prepare(
            'SELECT session_key
             FROM allureone_session_data
             WHERE branch_id = :branch_id
             ORDER BY updated_date DESC
             LIMIT 1'
        );
        $st->execute(['branch_id' => $branchId]);

        return trim((string) ($st->fetchColumn() ?: ''));
    } catch (Throwable $e) {
        error_log('Owner dashboard session key: ' . $e->getMessage());

        return '';
    }
}

function owner_dash_admin_fallback_token(): string
{
    try {
        $st = db()->query(
            "SELECT session_key
             FROM allureone_session_data
             WHERE LOWER(TRIM(mobile_number)) = 'admin'
             ORDER BY updated_date DESC
             LIMIT 1"
        );
        $tok = trim((string) ($st->fetchColumn() ?: ''));
        if ($tok !== '') {
            return $tok;
        }
    } catch (Throwable $e) {
        error_log('Owner dashboard admin token: ' . $e->getMessage());
    }

    return '';
}

function owner_dash_is_unauthorized_error(?string $error, int $http = 0): bool
{
    if ($http === 401 || $http === 403 || $http === 422) {
        return true;
    }
    $e = strtolower(trim((string) $error));
    if ($e === '') {
        return false;
    }

    return str_contains($e, 'not authorized')
        || str_contains($e, 'no access')
        || str_contains($e, 'unauthorized');
}

/**
 * @return array{ok:bool,http:int,error:?string,rows:list<array<string,mixed>>,keys:list<string>}
 */
function owner_dash_fetch_sales_report(
    string $token,
    string $reportType,
    string $startDate,
    string $endDate,
    string $locations,
    string $rangeType
): array {
    $config = require __DIR__ . '/config.php';
    $base = trim((string) (($config['dingg']['daily_sale_url'] ?? 'https://api.dingg.app/api/v1/vendor/report/sales')));
    if ($base === '' || $token === '') {
        return ['ok' => false, 'http' => 0, 'error' => 'missing_token_or_url', 'rows' => [], 'keys' => []];
    }

    $params = [
        'start_date' => $startDate,
        'report_type' => $reportType,
        'locations' => $locations,
        'app_type' => 'web',
        'range_type' => $rangeType,
    ];
    if ($endDate !== '') {
        $params['end_date'] = $endDate;
    }
    $url = $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $resp = dingg_http_request_authenticated('GET', $url, $token, null);
    $http = (int) ($resp['http'] ?? 0);
    $body = (string) ($resp['body'] ?? '');
    $json = json_decode($body, true);

    if ($http < 200 || $http >= 300) {
        $msg = is_array($json) ? trim((string) ($json['message'] ?? '')) : '';

        return [
            'ok' => false,
            'http' => $http,
            'error' => $msg !== '' ? $msg : ('HTTP ' . $http),
            'rows' => [],
            'keys' => [],
        ];
    }
    if (!is_array($json)) {
        return ['ok' => false, 'http' => $http, 'error' => 'invalid_json', 'rows' => [], 'keys' => []];
    }
    if (array_key_exists('success', $json) && $json['success'] === false) {
        $msg = trim((string) ($json['message'] ?? 'request_failed'));

        return ['ok' => false, 'http' => $http, 'error' => $msg !== '' ? $msg : 'request_failed', 'rows' => [], 'keys' => []];
    }
    if (isset($json['status']) && strtolower((string) $json['status']) !== 'success') {
        $msg = trim((string) ($json['message'] ?? 'request_failed'));

        return ['ok' => false, 'http' => $http, 'error' => $msg !== '' ? $msg : 'request_failed', 'rows' => [], 'keys' => []];
    }

    $rows = $json['data'] ?? [];
    if (!is_array($rows)) {
        $rows = [];
    }
    $keys = [];
    if (isset($json['key']) && is_array($json['key'])) {
        foreach ($json['key'] as $k) {
            if (is_array($k)) {
                $keys[] = (string) ($k['name'] ?? '');
            }
        }
    }

    return ['ok' => true, 'http' => $http, 'error' => null, 'rows' => array_values($rows), 'keys' => $keys];
}

/**
 * @return array{ok:bool,http:int,error:?string,rows:list<array<string,mixed>>}
 */
function owner_dash_fetch_sales_report_for_branch(
    int $branchId,
    string $reportType,
    string $startDate,
    string $endDate,
    string $rangeType
): array {
    $token = owner_dash_branch_session_key($branchId);
    $result = null;
    if ($token !== '') {
        $result = owner_dash_fetch_sales_report($token, $reportType, $startDate, $endDate, 'null', $rangeType);
        if ($result['ok']) {
            return $result;
        }
        if (!owner_dash_is_unauthorized_error($result['error'] ?? null, (int) ($result['http'] ?? 0))) {
            return $result;
        }
    }

    $adminTok = owner_dash_admin_fallback_token();
    if ($adminTok === '' || $adminTok === $token) {
        return $result ?? ['ok' => false, 'http' => 0, 'error' => 'No session token', 'rows' => []];
    }

    return owner_dash_fetch_sales_report(
        $adminTok,
        $reportType,
        $startDate,
        $endDate,
        (string) $branchId,
        $rangeType
    );
}

/**
 * @return array{0:string,1:string}|null [startYmd, endYmd]
 */
/**
 * Max inclusive end date for a custom range start (start + 6 months − 1 day).
 */
function owner_dash_custom_range_max_end(string $startYmd): ?string
{
    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $start = new DateTime($startYmd . ' 00:00:00', $tz);
        $maxEnd = (clone $start)->modify('+6 months')->modify('-1 day');

        return $maxEnd->format('Y-m-d');
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Dingg range_type: use month only for a full single calendar month, else custom.
 */
function owner_dash_dingg_range_type(string $start, string $end): string
{
    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $s = new DateTime($start . ' 00:00:00', $tz);
        $monthStart = (clone $s)->modify('first day of this month')->format('Y-m-d');
        $monthEnd = (clone $s)->modify('last day of this month')->format('Y-m-d');

        return ($start === $monthStart && $end === $monthEnd) ? 'month' : 'custom';
    } catch (Throwable $e) {
        return 'custom';
    }
}

function owner_dash_resolve_range(string $preset, string $start, string $end): ?array
{
    $today = owner_dash_today_ymd();
    $tz = new DateTimeZone('Asia/Kolkata');
    try {
        // Day / week / month / custom always prefer explicit start/end from the picker.
        if (in_array($preset, ['day', 'week', 'month', 'custom', 'this_month'], true)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) === 1
            && $start <= $end
        ) {
            if ($preset === 'custom') {
                $maxEnd = owner_dash_custom_range_max_end($start);
                if ($maxEnd === null || $end > $maxEnd) {
                    return null;
                }
            }

            return [$start, $end];
        }

        if ($preset === 'day') {
            $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1 ? $start : $today;

            return [$d, $d];
        }

        if ($preset === 'week') {
            $anchorYmd = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1 ? $start : $today;
            $anchor = new DateTime($anchorYmd . ' 00:00:00', $tz);
            // Monday-start week (matches Dingg calendar).
            $dow = (int) $anchor->format('N'); // 1=Mon … 7=Sun
            $from = (clone $anchor)->modify('-' . ($dow - 1) . ' days');
            $to = (clone $from)->modify('+6 days');

            return [$from->format('Y-m-d'), $to->format('Y-m-d')];
        }

        if ($preset === 'month' || $preset === 'this_month') {
            $anchorYmd = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1 ? $start : $today;
            $anchor = new DateTime($anchorYmd . ' 00:00:00', $tz);
            $from = (clone $anchor)->modify('first day of this month')->format('Y-m-d');
            $to = (clone $anchor)->modify('last day of this month')->format('Y-m-d');

            return [$from, $to];
        }

        if ($preset === 'last_30') {
            $anchor = new DateTime($today . ' 00:00:00', $tz);
            $to = $anchor->format('Y-m-d');
            $from = (clone $anchor)->modify('-29 days')->format('Y-m-d');

            return [$from, $to];
        }

        if ($preset === 'custom') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) !== 1) {
                return null;
            }
            if ($start > $end) {
                return null;
            }
            $maxEnd = owner_dash_custom_range_max_end($start);
            if ($maxEnd === null || $end > $maxEnd) {
                return null;
            }

            return [$start, $end];
        }
    } catch (Throwable $e) {
        return null;
    }

    return null;
}

/**
 * Previous period of equal length ending the day before $start.
 *
 * @return array{0:string,1:string}|null
 */
function owner_dash_previous_range(string $start, string $end): ?array
{
    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $startDt = new DateTime($start . ' 00:00:00', $tz);
        $endDt = new DateTime($end . ' 00:00:00', $tz);
        $days = (int) $startDt->diff($endDt)->days + 1;
        $prevEnd = (clone $startDt)->modify('-1 day');
        $prevStart = (clone $prevEnd)->modify('-' . ($days - 1) . ' days');

        return [$prevStart->format('Y-m-d'), $prevEnd->format('Y-m-d')];
    } catch (Throwable $e) {
        return null;
    }
}

function owner_dash_pct_change(float $current, float $previous): ?float
{
    if ($previous == 0.0) {
        return $current > 0 ? 100.0 : null;
    }

    return round((($current - $previous) / $previous) * 100, 1);
}

/**
 * @param list<array{branch_id:int,branch_name:string,is_dingg:bool,enable_sale_record:bool}> $branches
 *
 * @return array<string,float> date => total
 */
function owner_dash_sale_record_totals(array $branches, string $start, string $end): array
{
    $ids = [];
    foreach ($branches as $b) {
        if (!empty($b['enable_sale_record'])) {
            $ids[] = (int) $b['branch_id'];
        }
    }
    if ($ids === []) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    try {
        $st = db()->prepare(
            "SELECT SaleDate AS d, SUM(TotalSale) AS total
             FROM allureone_salerecord
             WHERE IsActive = 1
               AND SaleDate >= ?
               AND SaleDate <= ?
               AND BranchId IN ($placeholders)
             GROUP BY SaleDate"
        );
        $bind = array_merge([$start, $end], $ids);
        $st->execute($bind);
        $out = [];
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $d = (string) ($row['d'] ?? '');
            if ($d !== '') {
                $out[$d] = (float) ($row['total'] ?? 0);
            }
        }

        return $out;
    } catch (Throwable $e) {
        error_log('Owner dashboard sale record totals: ' . $e->getMessage());

        return [];
    }
}

/**
 * Day-wise sale metrics for one branch (Dingg by_revenue day + optional sale record),
 * same source as Daily Sale on the main dashboard.
 *
 * @param array{branch_id:int,branch_name:string,is_dingg:bool,enable_sale_record:bool} $branch
 *
 * @return array{date:string,total_sale:?float,services:?float,membership:?float,error:?string}
 */
function owner_dash_day_metrics(array $branch, string $dateYmd): array
{
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd) === 1 ? $dateYmd : owner_dash_today_ymd();
    $bid = (int) ($branch['branch_id'] ?? 0);
    if ($bid <= 0) {
        return [
            'date' => $date,
            'total_sale' => null,
            'services' => null,
            'membership' => null,
            'error' => 'Invalid branch',
        ];
    }

    $isDingg = !empty($branch['is_dingg']);
    $enableSaleRecord = !empty($branch['enable_sale_record']);
    $dinggTotal = null;
    $dinggServices = null;
    $dinggMembership = null;
    $dinggError = null;

    if ($isDingg) {
        $res = owner_dash_fetch_sales_report_for_branch($bid, 'by_revenue', $date, '', 'day');
        if ($res['ok']) {
            $dinggTotal = 0.0;
            $dinggServices = 0.0;
            $dinggMembership = 0.0;
            foreach ($res['rows'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $map = [];
                foreach ($row as $k => $v) {
                    $map[strtolower(trim((string) $k))] = $v;
                }
                $dinggTotal += owner_dash_parse_amount($map['total collection'] ?? null);
                $dinggServices += owner_dash_parse_amount($map['services'] ?? null);
                $dinggMembership += owner_dash_parse_amount($map['packages'] ?? null);
            }
        } else {
            $dinggError = (string) ($res['error'] ?? 'failed');
        }
    }

    $recordTotal = null;
    if ($enableSaleRecord) {
        $records = owner_dash_sale_record_totals([$branch], $date, $date);
        $recordTotal = (float) ($records[$date] ?? 0);
    }

    if ($isDingg && $enableSaleRecord) {
        return [
            'date' => $date,
            'total_sale' => round(($dinggTotal ?? 0.0) + ($recordTotal ?? 0.0), 2),
            'services' => $dinggServices,
            'membership' => $dinggMembership,
            'error' => ($dinggTotal === null && $recordTotal === null) ? ($dinggError ?: 'No sale data') : null,
        ];
    }
    if ($enableSaleRecord && !$isDingg) {
        return [
            'date' => $date,
            'total_sale' => $recordTotal,
            'services' => null,
            'membership' => null,
            'error' => $recordTotal === null ? 'Could not load sale record' : null,
        ];
    }
    if ($isDingg) {
        return [
            'date' => $date,
            'total_sale' => $dinggTotal !== null ? round($dinggTotal, 2) : null,
            'services' => $dinggServices,
            'membership' => $dinggMembership,
            'error' => $dinggTotal === null ? ($dinggError ?: 'No sale data') : null,
        ];
    }

    return [
        'date' => $date,
        'total_sale' => null,
        'services' => null,
        'membership' => null,
        'error' => 'No Dingg or sale record for this branch',
    ];
}

/**
 * @param array{branch_id:int,branch_name:string,is_dingg:bool,enable_sale_record:bool} $branch
 *
 * @return array{date:string,total:?float,error:?string}
 */
function owner_dash_sale_today(array $branch): array
{
    $m = owner_dash_day_metrics($branch, owner_dash_today_ymd());

    return [
        'date' => $m['date'],
        'total' => $m['total_sale'],
        'error' => $m['error'],
    ];
}

/**
 * Month dates from 1st through min(month end, today) for the anchor date's month.
 *
 * @return list<string>
 */
function owner_dash_month_date_list(string $dateYmd): array
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd) !== 1) {
        return [];
    }
    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $anchor = new DateTime($dateYmd . ' 00:00:00', $tz);
        $today = new DateTime('now', $tz);
        $today->setTime(0, 0, 0);
        $start = (clone $anchor)->modify('first day of this month');
        $end = (clone $anchor)->modify('last day of this month');
        if ($end > $today) {
            $end = $today;
        }
        if ($end < $start) {
            return [];
        }
        $out = [];
        $cursor = clone $start;
        while ($cursor <= $end) {
            $out[] = $cursor->format('Y-m-d');
            $cursor->modify('+1 day');
        }

        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * @param array{branch_id:int,branch_name:string,is_dingg:bool,enable_sale_record:bool} $branch
 *
 * @return array{
 *   branch_id:int,
 *   branch_name:string,
 *   month_label:string,
 *   date:string,
 *   start:string,
 *   end:string,
 *   rows:list<array{date:string,total_sale:?float,services:?float,membership:?float,error:?string}>
 * }
 */
function owner_dash_sale_month(array $branch, string $dateYmd): array
{
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd) === 1 ? $dateYmd : owner_dash_today_ymd();
    $dates = owner_dash_month_date_list($date);
    $monthLabel = '';
    if ($dates !== []) {
        try {
            $monthLabel = (new DateTime($dates[0] . ' 00:00:00', new DateTimeZone('Asia/Kolkata')))->format('F Y');
        } catch (Throwable $e) {
            $monthLabel = substr($dates[0], 0, 7);
        }
    }

    $rows = [];
    foreach ($dates as $dayYmd) {
        $m = owner_dash_day_metrics($branch, $dayYmd);
        $rows[] = [
            'date' => $dayYmd,
            'total_sale' => $m['total_sale'],
            'services' => $m['services'],
            'membership' => $m['membership'],
            'error' => $m['error'],
        ];
    }

    return [
        'branch_id' => (int) ($branch['branch_id'] ?? 0),
        'branch_name' => (string) ($branch['branch_name'] ?? ''),
        'month_label' => $monthLabel,
        'date' => $date,
        'start' => $dates[0] ?? '',
        'end' => $dates !== [] ? $dates[count($dates) - 1] : '',
        'rows' => $rows,
    ];
}

/**
 * @param list<array{branch_id:int,branch_name:string,is_dingg:bool,enable_sale_record:bool}> $branches
 *
 * @return array{series:list<array{date:string,revenue:float}>,total:float,errors:list<string>}
 */
function owner_dash_revenue_trend(array $branches, string $start, string $end): array
{
    $byDate = [];
    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $cursor = new DateTime($start . ' 00:00:00', $tz);
        $last = new DateTime($end . ' 00:00:00', $tz);
        while ($cursor <= $last) {
            $byDate[$cursor->format('Y-m-d')] = 0.0;
            $cursor->modify('+1 day');
        }
    } catch (Throwable $e) {
        return ['series' => [], 'total' => 0.0, 'errors' => ['Invalid date range']];
    }

    $errors = [];
    foreach ($branches as $branch) {
        if (empty($branch['is_dingg'])) {
            continue;
        }
        $bid = (int) $branch['branch_id'];
        $res = owner_dash_fetch_sales_report_for_branch($bid, 'by_revenue', $start, $end, 'custom');
        if (!$res['ok']) {
            $errors[] = $branch['branch_name'] . ': ' . (string) ($res['error'] ?? 'failed');
            continue;
        }
        foreach ($res['rows'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $d = trim((string) ($row['date'] ?? ''));
            if ($d === '' || !array_key_exists($d, $byDate)) {
                continue;
            }
            $byDate[$d] += owner_dash_parse_amount($row['total collection'] ?? null);
        }
    }

    $saleRecord = owner_dash_sale_record_totals($branches, $start, $end);
    foreach ($saleRecord as $d => $amt) {
        if (array_key_exists($d, $byDate)) {
            $byDate[$d] += $amt;
        }
    }

    $series = [];
    $total = 0.0;
    foreach ($byDate as $d => $amt) {
        $series[] = ['date' => $d, 'revenue' => round($amt, 2)];
        $total += $amt;
    }

    return ['series' => $series, 'total' => round($total, 2), 'errors' => $errors];
}

/**
 * @param list<array{branch_id:int,branch_name:string,is_dingg:bool,enable_sale_record:bool}> $branches
 *
 * @return array{unique_customers:int,total_visits:int,errors:list<string>}
 */
function owner_dash_unique_customers(array $branches, string $start, string $end): array
{
    $mobiles = [];
    $totalVisits = 0;
    $errors = [];
    foreach ($branches as $branch) {
        if (empty($branch['is_dingg'])) {
            continue;
        }
        $bid = (int) $branch['branch_id'];
        $res = owner_dash_fetch_sales_report_for_branch($bid, 'customer_visits', $start, $end, owner_dash_dingg_range_type($start, $end));
        if (!$res['ok']) {
            $errors[] = $branch['branch_name'] . ': ' . (string) ($res['error'] ?? 'failed');
            continue;
        }
        foreach ($res['rows'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $map = [];
            foreach ($row as $k => $v) {
                $map[strtolower(trim((string) $k))] = $v;
            }
            $mobile = preg_replace('/\D+/', '', (string) ($map['mobile'] ?? ''));
            $name = strtolower(trim((string) ($map['customer name'] ?? '')));
            $key = $mobile !== '' ? $mobile : ('n:' . $name . ':' . $bid);
            if ($key === 'n:' || $key === 'n::' . $bid) {
                continue;
            }
            $mobiles[$key] = true;
            $totalVisits += (int) owner_dash_parse_amount($map['total visits'] ?? 1);
        }
    }

    return [
        'unique_customers' => count($mobiles),
        'total_visits' => $totalVisits,
        'errors' => $errors,
    ];
}

function owner_dash_service_category(string $serviceName): string
{
    $s = strtolower(trim($serviceName));
    if ($s === '') {
        return 'Others';
    }
    if (str_contains($s, 'thai')) {
        return 'Thai Massage';
    }
    if (str_contains($s, 'swedish')) {
        return 'Swedish Massage';
    }
    if (str_contains($s, 'deep tissue') || str_contains($s, 'deeptissue')) {
        return 'Deep Tissue';
    }
    if (str_contains($s, 'aroma')) {
        return 'Aroma Therapy';
    }
    if (str_contains($s, 'four hand') || str_contains($s, 'four-hand') || str_contains($s, '4 hand') || str_contains($s, 'signature')) {
        return 'Signature/Four Hand';
    }
    if (str_contains($s, 'balinese') || str_contains($s, 'bali')) {
        return 'Balinese';
    }
    if (str_contains($s, 'hot stone') || str_contains($s, 'hotstone')) {
        return 'Hot Stone';
    }
    if (str_contains($s, 'foot') || str_contains($s, 'reflexology')) {
        return 'Foot Reflexology';
    }

    return 'Others';
}

/**
 * @param list<array{branch_id:int,branch_name:string,is_dingg:bool,enable_sale_record:bool}> $branches
 *
 * @return array{categories:list<array{name:string,amount:float,pct:float}>,total:float,errors:list<string>}
 */
function owner_dash_service_performance(array $branches, string $start, string $end): array
{
    $totals = [];
    $errors = [];
    foreach ($branches as $branch) {
        if (empty($branch['is_dingg'])) {
            continue;
        }
        $bid = (int) $branch['branch_id'];
        $res = owner_dash_fetch_sales_report_for_branch($bid, 'by_service', $start, $end, owner_dash_dingg_range_type($start, $end));
        if (!$res['ok']) {
            $errors[] = $branch['branch_name'] . ': ' . (string) ($res['error'] ?? 'failed');
            continue;
        }
        foreach ($res['rows'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $map = [];
            foreach ($row as $k => $v) {
                $map[strtolower(trim((string) $k))] = $v;
            }
            $service = trim((string) ($map['service'] ?? ''));
            if ($service === '') {
                continue;
            }
            $amount = owner_dash_parse_amount($map['total'] ?? $map['payment'] ?? $map['price'] ?? null);
            $cat = owner_dash_service_category($service);
            $totals[$cat] = ($totals[$cat] ?? 0.0) + $amount;
        }
    }

    $grand = array_sum($totals);
    arsort($totals);
    $categories = [];
    foreach ($totals as $name => $amount) {
        $categories[] = [
            'name' => $name,
            'amount' => round($amount, 2),
            'pct' => $grand > 0 ? round(($amount / $grand) * 100, 1) : 0.0,
        ];
    }

    return ['categories' => $categories, 'total' => round($grand, 2), 'errors' => $errors];
}

/**
 * Normalize Dingg staff/stylist row keys to a lowercase map.
 *
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function owner_dash_therapist_row_map(array $row): array
{
    $map = [];
    foreach ($row as $k => $v) {
        $map[strtolower(trim((string) $k))] = $v;
    }

    return $map;
}

/**
 * Activity count for Therapist Performance from Dingg staff_performance_summary.
 * Prefers "service count" when present; Dingg often only returns "total bills".
 *
 * @param array<string,mixed> $map
 */
function owner_dash_therapist_service_count(array $map): int
{
    foreach (['service count', 'service_count'] as $key) {
        if (array_key_exists($key, $map)) {
            return (int) owner_dash_parse_amount($map[$key]);
        }
    }
    foreach ($map as $key => $val) {
        $k = strtolower(trim((string) $key));
        if (preg_match('/^service[\s_-]*count$/', $k) === 1) {
            return (int) owner_dash_parse_amount($val);
        }
    }
    // staff_performance_summary typically exposes bill count, not "service count".
    foreach (['total bills', 'total_bills'] as $key) {
        if (array_key_exists($key, $map)) {
            return (int) owner_dash_parse_amount($map[$key]);
        }
    }

    return 0;
}

/**
 * Therapist performance for one branch via Dingg staff_performance_summary.
 *
 * Columns: staff, service count (or total bills when service count is absent),
 * total bill value as Amount. Rows with count = 0 are omitted.
 *
 * @param list<array{branch_id:int,branch_name:string,is_dingg:bool,enable_sale_record:bool}> $branches
 *
 * @return array{
 *   rows:list<array{stylist:string,service_count:int,amount:float}>,
 *   totals:array{service_count:int,amount:float},
 *   error:?string
 * }
 */
function owner_dash_therapist_performance(array $branches, string $start, string $end): array
{
    $empty = [
        'rows' => [],
        'totals' => ['service_count' => 0, 'amount' => 0.0],
        'error' => null,
    ];
    if ($branches === []) {
        return $empty + ['error' => 'Select a branch to view therapist performance'];
    }
    $branch = $branches[0];
    if (empty($branch['is_dingg'])) {
        return $empty + ['error' => 'Therapist performance is available for Dingg branches only'];
    }

    $bid = (int) $branch['branch_id'];
    $perfRes = owner_dash_fetch_sales_report_for_branch($bid, 'staff_performance_summary', $start, $end, owner_dash_dingg_range_type($start, $end));
    if (!$perfRes['ok']) {
        return $empty + ['error' => trim((string) ($perfRes['error'] ?? 'Could not load therapist performance'))];
    }

    $rows = [];
    $totCount = 0;
    $totAmount = 0.0;
    foreach ($perfRes['rows'] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $map = owner_dash_therapist_row_map($row);
        $stylist = trim((string) ($map['staff'] ?? $map['stylist'] ?? $map['therapist'] ?? $map['name'] ?? ''));
        if ($stylist === '') {
            continue;
        }
        $serviceCount = owner_dash_therapist_service_count($map);
        if ($serviceCount <= 0) {
            continue;
        }
        $amount = owner_dash_parse_amount(
            $map['total bill value']
                ?? $map['total_bill_value']
                ?? $map['net service amount']
                ?? $map['amount']
                ?? 0
        );
        $rows[] = [
            'stylist' => $stylist,
            'service_count' => $serviceCount,
            'amount' => round($amount, 2),
        ];
        $totCount += $serviceCount;
        $totAmount += $amount;
    }

    usort($rows, static function (array $a, array $b): int {
        $cmp = ($b['amount'] <=> $a['amount']);
        if ($cmp !== 0) {
            return $cmp;
        }

        return ($b['service_count'] <=> $a['service_count']);
    });

    return [
        'rows' => $rows,
        'totals' => [
            'service_count' => $totCount,
            'amount' => round($totAmount, 2),
        ],
        'error' => null,
    ];
}

/**
 * Converted status id from allureone_leads_status (status_key = converted), same as leads.php.
 */
function owner_dash_leads_converted_status_id(): int
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $cached = 0;
    try {
        $st = db()->query(
            "SELECT id
             FROM allureone_leads_status
             WHERE is_active = 1
               AND status_key = 'converted'
               AND applies_to IN ('all', 'meta')
             ORDER BY id ASC
             LIMIT 1"
        );
        $cached = (int) ($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        error_log('Owner dashboard converted status id: ' . $e->getMessage());
        $cached = 0;
    }

    return $cached;
}

/**
 * Leads channels (same rules as leads.php):
 * - Meta Ad = sourceName insta-fb
 * - Google = Organic (sourceName or campaign = organic)
 * Also returns converted counts and converted amounts per channel.
 * Optional branch_id matches leads.php branch filter.
 *
 * @return array{
 *   total:int,
 *   meta_ad:int,
 *   meta_ad_converted:int,
 *   meta_ad_converted_amount:float,
 *   google:int,
 *   google_converted:int,
 *   google_converted_amount:float
 * }
 */
function owner_dash_leads_counts(string $start, string $end, int $branchId = 0): array
{
    $empty = [
        'total' => 0,
        'meta_ad' => 0,
        'meta_ad_converted' => 0,
        'meta_ad_converted_amount' => 0.0,
        'google' => 0,
        'google_converted' => 0,
        'google_converted_amount' => 0.0,
    ];
    $map = leads_meta_leads_column_map();
    if ($map === null) {
        return $empty;
    }
    $qCreated = leads_ml_qualify_ml($map, ['Created_Datetime', 'created_datetime', 'DateTime']);
    $qSource = leads_ml_qualify_ml($map, ['sourceName', 'SourceName']);
    $qCampaign = leads_ml_qualify_ml($map, ['Campaiign', 'Campaign', 'campaign']);
    $qStatus = leads_ml_qualify_ml($map, ['status', 'Status']);
    $qBranch = leads_ml_qualify_ml($map, ['branch_id', 'BranchId']);
    $qAmount = leads_ml_qualify_ml($map, ['amount', 'Amount']);
    if ($qCreated === null) {
        return $empty;
    }

    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $utc = new DateTimeZone('UTC');
        $startDt = new DateTime($start . ' 00:00:00', $tz);
        $endDt = new DateTime($end . ' 23:59:59', $tz);
        $startDt->setTimezone($utc);
        $endDt->setTimezone($utc);
        $startUtc = $startDt->format('Y-m-d H:i:s');
        $endUtc = $endDt->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return $empty;
    }

    $metaCond = '0';
    if ($qSource !== null) {
        $metaCond = 'LOWER(TRIM(IFNULL(' . $qSource . ', \'\'))) = \'insta-fb\'';
    }

    $organicParts = [];
    if ($qSource !== null) {
        $organicParts[] = 'LOWER(TRIM(IFNULL(' . $qSource . ', \'\'))) = \'organic\'';
    }
    if ($qCampaign !== null) {
        $organicParts[] = 'LOWER(TRIM(IFNULL(' . $qCampaign . ', \'\'))) = \'organic\'';
    }
    $googleCond = $organicParts !== [] ? ('(' . implode(' OR ', $organicParts) . ')') : '0';

    $convertedId = owner_dash_leads_converted_status_id();
    $convertedCond = ($qStatus !== null && $convertedId > 0)
        ? ($qStatus . ' = ' . (int) $convertedId)
        : '0';

    $where = $qCreated . ' >= :a AND ' . $qCreated . ' <= :b';
    $bind = ['a' => $startUtc, 'b' => $endUtc];
    if ($branchId > 0 && $qBranch !== null) {
        $where .= ' AND ' . $qBranch . ' = :branch_id';
        $bind['branch_id'] = $branchId;
    }

    $metaAmtSelect = '0 AS meta_ad_converted_amount';
    $googleAmtSelect = '0 AS google_converted_amount';
    if ($qAmount !== null) {
        $amtCast = 'CAST(TRIM(IFNULL(CAST(' . $qAmount . ' AS CHAR), \'\')) AS DECIMAL(22, 4))';
        $metaAmtSelect = 'SUM(CASE WHEN ' . $metaCond . ' AND ' . $convertedCond . ' THEN ' . $amtCast . ' ELSE 0 END) AS meta_ad_converted_amount';
        $googleAmtSelect = 'SUM(CASE WHEN ' . $googleCond . ' AND ' . $convertedCond . ' THEN ' . $amtCast . ' ELSE 0 END) AS google_converted_amount';
    }

    try {
        $sql = 'SELECT
                    SUM(CASE WHEN ' . $metaCond . ' THEN 1 ELSE 0 END) AS meta_ad,
                    SUM(CASE WHEN ' . $metaCond . ' AND ' . $convertedCond . ' THEN 1 ELSE 0 END) AS meta_ad_converted,
                    ' . $metaAmtSelect . ',
                    SUM(CASE WHEN ' . $googleCond . ' THEN 1 ELSE 0 END) AS google_cnt,
                    SUM(CASE WHEN ' . $googleCond . ' AND ' . $convertedCond . ' THEN 1 ELSE 0 END) AS google_converted,
                    ' . $googleAmtSelect . '
                FROM ' . META_LEADS_TABLE_SQL . ' ml
                WHERE ' . $where;
        $st = db()->prepare($sql);
        $st->execute($bind);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $meta = (int) ($row['meta_ad'] ?? 0);
        $metaConv = (int) ($row['meta_ad_converted'] ?? 0);
        $metaAmt = (float) ($row['meta_ad_converted_amount'] ?? 0);
        $google = (int) ($row['google_cnt'] ?? 0);
        $googleConv = (int) ($row['google_converted'] ?? 0);
        $googleAmt = (float) ($row['google_converted_amount'] ?? 0);
        if ($metaConv > $meta) {
            $metaConv = $meta;
        }
        if ($googleConv > $google) {
            $googleConv = $google;
        }

        return [
            'total' => $meta + $google,
            'meta_ad' => $meta,
            'meta_ad_converted' => $metaConv,
            'meta_ad_converted_amount' => $metaAmt,
            'google' => $google,
            'google_converted' => $googleConv,
            'google_converted_amount' => $googleAmt,
        ];
    } catch (Throwable $e) {
        error_log('Owner dashboard leads counts: ' . $e->getMessage());

        return $empty;
    }
}

/**
 * Branch-wise Insta-Fb summary (same columns as leads.php summary for Insta-Fb):
 * location, leads count, converted, amount converted, amount spent (Meta campaigns).
 *
 * @return array{
 *   rows:list<array{branch_id:int,location:string,count:int,converted:int,amount_converted:string,amount_conv_raw:float,amount_spent:string,amount_spent_raw:float}>,
 *   totals:array{count:int,converted:int,amount_converted:string,amount_spent:string},
 *   show_amount_spent:bool,
 *   error:?string
 * }
 */
function owner_dash_meta_insta_branch_summary(string $start, string $end, int $branchId = 0): array
{
    $empty = [
        'rows' => [],
        'totals' => [
            'count' => 0,
            'converted' => 0,
            'amount_converted' => '0',
            'amount_spent' => '0',
        ],
        'show_amount_spent' => false,
        'error' => null,
    ];
    $map = leads_meta_leads_column_map();
    if ($map === null) {
        return $empty + ['error' => 'Leads table not available'];
    }

    $qCreated = leads_ml_qualify_ml($map, ['Created_Datetime', 'created_datetime', 'DateTime']);
    $qSource = leads_ml_qualify_ml($map, ['sourceName', 'SourceName']);
    $qStatus = leads_ml_qualify_ml($map, ['status', 'Status']);
    $qBranch = leads_ml_qualify_ml($map, ['branch_id', 'BranchId']);
    $qAmount = leads_ml_qualify_ml($map, ['amount']);
    if ($qCreated === null || $qSource === null || $qBranch === null || $qStatus === null) {
        return $empty + ['error' => 'Required lead columns missing'];
    }

    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $utc = new DateTimeZone('UTC');
        $startDt = new DateTime($start . ' 00:00:00', $tz);
        $endDt = new DateTime($end . ' 23:59:59', $tz);
        $startDt->setTimezone($utc);
        $endDt->setTimezone($utc);
        $startUtc = $startDt->format('Y-m-d H:i:s');
        $endUtc = $endDt->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return $empty + ['error' => 'Invalid date range'];
    }

    $convertedId = owner_dash_leads_converted_status_id();
    $where = $qCreated . ' >= :a AND ' . $qCreated . ' <= :b'
        . ' AND LOWER(TRIM(IFNULL(' . $qSource . ', \'\'))) = :src';
    $bind = [
        'a' => $startUtc,
        'b' => $endUtc,
        'src' => 'insta-fb',
        'conv_c' => $convertedId > 0 ? $convertedId : -1,
    ];
    if ($branchId > 0) {
        $where .= ' AND ' . $qBranch . ' = :branch_id';
        $bind['branch_id'] = $branchId;
    }

    $convAmtSelect = '0 AS conv_amt_sum';
    if ($qAmount !== null && $convertedId > 0) {
        $convAmtSelect = 'SUM(CASE WHEN ' . $qStatus . ' = :conv_a THEN CAST(TRIM(IFNULL(CAST(' . $qAmount . ' AS CHAR), \'\')) AS DECIMAL(22, 4)) ELSE 0 END) AS conv_amt_sum';
        $bind['conv_a'] = $convertedId;
    }

    try {
        $sql = 'SELECT ' . $qBranch . ' AS branch_id,
                       MAX(TRIM(IFNULL(br.`locality`, \'\'))) AS bn,
                       COUNT(*) AS cnt,
                       SUM(CASE WHEN ' . $qStatus . ' = :conv_c THEN 1 ELSE 0 END) AS conv_cnt,
                       ' . $convAmtSelect . '
                FROM ' . META_LEADS_TABLE_SQL . ' ml
                LEFT JOIN `allureone_branch` br ON br.`id` = ' . $qBranch . '
                WHERE ' . $where . '
                GROUP BY ' . $qBranch . '
                ORDER BY cnt DESC';
        $st = db()->prepare($sql);
        $st->execute($bind);
        $aggRows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        error_log('Owner dashboard meta summary agg: ' . $e->getMessage());

        return $empty + ['error' => 'Could not load Insta-Fb summary'];
    }

    // Same campaign_ids + Amount spent rules as leads.php Insta-Fb summary:
    // load ALL configured campaign_ids (not filtered), then sum per branch.
    // Spend window = calendar month of the selected range (1st → last day).
    $campIndexAll = leads_meta_campaign_ids_by_branch(null);
    $campaignIdsByBranch = $campIndexAll['by_branch'];
    $allCampaignIds = $campIndexAll['all_ids'];

    // Prefer month of range end (selected month in Month mode); fall back to start.
    $monthAnchor = $end !== '' ? $end : $start;
    $summaryYear = (int) substr($monthAnchor, 0, 4);
    $summaryMonth = (int) substr($monthAnchor, 5, 2);
    if ($summaryYear < 2000 || $summaryMonth < 1 || $summaryMonth > 12) {
        $summaryYear = (int) substr($start, 0, 4);
        $summaryMonth = (int) substr($start, 5, 2);
    }

    $spendInfo = $allCampaignIds !== []
        ? leads_meta_insta_fb_spend_for_month($summaryYear, $summaryMonth, $allCampaignIds)
        : [
            'ok' => false,
            'token_expired' => false,
            'show' => false,
            'error' => 'No Meta campaign IDs configured',
            'spend' => [],
            'since' => '',
            'until' => '',
        ];
    $spendByCampaignId = $spendInfo['spend'];
    $showAmountSpent = !empty($spendInfo['show']);
    $spendError = null;
    if (!empty($spendInfo['token_expired'])) {
        $spendError = 'Meta token expired — Amount spent unavailable. Open Meta Config / Meta Ads to refresh the token.';
        error_log('Owner dashboard meta summary spend skipped: session expired. ' . trim((string) ($spendInfo['error'] ?? '')));
    } elseif (!$showAmountSpent && trim((string) ($spendInfo['error'] ?? '')) !== '') {
        $spendError = trim((string) $spendInfo['error']);
        error_log('Owner dashboard meta summary spend failed: ' . $spendError);
    }

    $rows = [];
    $totCount = 0;
    $totConv = 0;
    $totAmt = 0.0;
    $totSpent = 0.0;
    foreach ($aggRows as $agr) {
        $bid = (int) ($agr['branch_id'] ?? 0);
        $bn = trim((string) ($agr['bn'] ?? ''));
        $cnt = (int) ($agr['cnt'] ?? 0);
        $conv = (int) ($agr['conv_cnt'] ?? 0);
        $amtRaw = (float) ($agr['conv_amt_sum'] ?? 0);
        $spentRaw = $showAmountSpent
            ? leads_meta_spend_total_for_branch($campaignIdsByBranch[$bid] ?? [], $spendByCampaignId)
            : 0.0;
        $totCount += $cnt;
        $totConv += $conv;
        $totAmt += $amtRaw;
        $totSpent += $spentRaw;
        $rows[] = [
            'branch_id' => $bid,
            'location' => $bn !== '' ? $bn : '—',
            'count' => $cnt,
            'converted' => $conv,
            'amount_converted' => leads_format_aggregate_amount_scalar((string) ($agr['conv_amt_sum'] ?? '0')),
            'amount_conv_raw' => $amtRaw,
            'amount_spent' => leads_format_aggregate_amount_scalar(sprintf('%.2F', $spentRaw)),
            'amount_spent_raw' => $spentRaw,
        ];
    }

    return [
        'rows' => $rows,
        'totals' => [
            'count' => $totCount,
            'converted' => $totConv,
            'amount_converted' => leads_format_aggregate_amount_scalar(sprintf('%.4f', $totAmt)),
            'amount_spent' => leads_format_aggregate_amount_scalar(sprintf('%.2F', $totSpent)),
        ],
        'show_amount_spent' => $showAmountSpent,
        'spend_since' => (string) ($spendInfo['since'] ?? ''),
        'spend_until' => (string) ($spendInfo['until'] ?? ''),
        'spend_month' => sprintf('%04d-%02d', $summaryYear, $summaryMonth),
        'error' => $spendError,
    ];
}

/**
 * Date-wise Insta-Fb leads received for one branch in [start, end] (IST calendar days).
 *
 * @return array{
 *   branch_id:int,
 *   location:string,
 *   rows:list<array{date:string,count:int,converted:int}>,
 *   totals:array{count:int,converted:int},
 *   error:?string
 * }
 */
function owner_dash_meta_insta_daily_counts(string $start, string $end, int $branchId): array
{
    $empty = [
        'branch_id' => $branchId,
        'location' => '',
        'rows' => [],
        'totals' => ['count' => 0, 'converted' => 0],
        'error' => null,
    ];
    if ($branchId <= 0) {
        return $empty + ['error' => 'Branch required'];
    }

    $map = leads_meta_leads_column_map();
    if ($map === null) {
        return $empty + ['error' => 'Leads table not available'];
    }
    $qCreated = leads_ml_qualify_ml($map, ['Created_Datetime', 'created_datetime', 'DateTime']);
    $qSource = leads_ml_qualify_ml($map, ['sourceName', 'SourceName']);
    $qStatus = leads_ml_qualify_ml($map, ['status', 'Status']);
    $qBranch = leads_ml_qualify_ml($map, ['branch_id', 'BranchId']);
    if ($qCreated === null || $qSource === null || $qBranch === null || $qStatus === null) {
        return $empty + ['error' => 'Required lead columns missing'];
    }

    $location = '';
    try {
        $bst = db()->prepare('SELECT locality, business_name FROM allureone_branch WHERE id = :id LIMIT 1');
        $bst->execute(['id' => $branchId]);
        $brow = $bst->fetch(PDO::FETCH_ASSOC);
        if (is_array($brow)) {
            $loc = trim((string) ($brow['locality'] ?? ''));
            $bn = trim((string) ($brow['business_name'] ?? ''));
            $location = $loc !== '' ? $loc : $bn;
        }
    } catch (Throwable $e) {
        // keep empty location
    }

    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $utc = new DateTimeZone('UTC');
        $startDt = new DateTime($start . ' 00:00:00', $tz);
        $endDt = new DateTime($end . ' 23:59:59', $tz);
        $startDt->setTimezone($utc);
        $endDt->setTimezone($utc);
        $startUtc = $startDt->format('Y-m-d H:i:s');
        $endUtc = $endDt->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return $empty + ['error' => 'Invalid date range', 'location' => $location];
    }

    $convertedId = owner_dash_leads_converted_status_id();
    $dayExpr = 'DATE(DATE_ADD(' . $qCreated . ', INTERVAL 330 MINUTE))';
    $where = $qCreated . ' >= :a AND ' . $qCreated . ' <= :b'
        . ' AND LOWER(TRIM(IFNULL(' . $qSource . ', \'\'))) = :src'
        . ' AND ' . $qBranch . ' = :branch_id';
    $bind = [
        'a' => $startUtc,
        'b' => $endUtc,
        'src' => 'insta-fb',
        'branch_id' => $branchId,
        'conv_c' => $convertedId > 0 ? $convertedId : -1,
    ];

    try {
        $sql = 'SELECT ' . $dayExpr . ' AS lead_date,
                       COUNT(*) AS cnt,
                       SUM(CASE WHEN ' . $qStatus . ' = :conv_c THEN 1 ELSE 0 END) AS conv_cnt
                FROM ' . META_LEADS_TABLE_SQL . ' ml
                WHERE ' . $where . '
                GROUP BY ' . $dayExpr . '
                ORDER BY lead_date ASC';
        $st = db()->prepare($sql);
        $st->execute($bind);
        $agg = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        error_log('Owner dashboard meta daily counts: ' . $e->getMessage());

        return $empty + ['error' => 'Could not load date-wise leads', 'location' => $location];
    }

    $rows = [];
    $totCount = 0;
    $totConv = 0;
    foreach ($agg as $agr) {
        $d = trim((string) ($agr['lead_date'] ?? ''));
        if ($d === '') {
            continue;
        }
        $cnt = (int) ($agr['cnt'] ?? 0);
        $conv = (int) ($agr['conv_cnt'] ?? 0);
        $totCount += $cnt;
        $totConv += $conv;
        $rows[] = [
            'date' => $d,
            'count' => $cnt,
            'converted' => $conv,
        ];
    }

    return [
        'branch_id' => $branchId,
        'location' => $location !== '' ? $location : ('Branch #' . $branchId),
        'rows' => $rows,
        'totals' => [
            'count' => $totCount,
            'converted' => $totConv,
        ],
        'error' => null,
    ];
}

$action = trim((string) ($_GET['action'] ?? 'bootstrap'));
$preset = trim((string) ($_GET['preset'] ?? 'month'));
$startIn = trim((string) ($_GET['start'] ?? ''));
$endIn = trim((string) ($_GET['end'] ?? ''));
$branchId = isset($_GET['branch_id']) ? (int) $_GET['branch_id'] : 0;

$allowedBranchIds = owner_dash_allowed_branch_ids();
if ($allowedBranchIds !== null) {
    if ($branchId > 0 && !in_array($branchId, $allowedBranchIds, true)) {
        $branchId = 0;
    }
    if ($branchId <= 0 && count($allowedBranchIds) === 1) {
        $branchId = (int) $allowedBranchIds[0];
    }
}

$range = owner_dash_resolve_range($preset, $startIn, $endIn);
if ($range === null) {
    $range = owner_dash_resolve_range('month', '', '');
}
[$start, $end] = $range;
$prev = owner_dash_previous_range($start, $end);
$branches = owner_dash_list_branches($branchId > 0 ? $branchId : null);

try {
    if ($action === 'bootstrap') {
        $bootstrapBranches = owner_dash_list_branches(null);
        $branchCount = count($bootstrapBranches);
        $hideBranchSelect = $branchCount <= 1;
        $defaultBranchId = 0;
        if ($branchCount === 1) {
            $defaultBranchId = (int) ($bootstrapBranches[0]['branch_id'] ?? 0);
        }
        echo json_encode([
            'ok' => true,
            'today' => owner_dash_today_ymd(),
            'start' => $start,
            'end' => $end,
            'preset' => $preset,
            'branches' => array_map(static function (array $b): array {
                return [
                    'branch_id' => $b['branch_id'],
                    'branch_name' => $b['branch_name'],
                ];
            }, $bootstrapBranches),
            'branch_count' => $branchCount,
            'hide_branch_select' => $hideBranchSelect,
            'default_branch_id' => $defaultBranchId,
            'show_all_option' => $allowedBranchIds === null || $branchCount > 1,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'revenue') {
        $cur = owner_dash_revenue_trend($branches, $start, $end);
        $prevTotal = 0.0;
        if ($prev !== null) {
            $prevData = owner_dash_revenue_trend($branches, $prev[0], $prev[1]);
            $prevTotal = (float) ($prevData['total'] ?? 0);
        }
        $saleToday = null;
        if ($branchId > 0 && count($branches) === 1) {
            $saleToday = owner_dash_sale_today($branches[0]);
        }
        $monthTarget = owner_dash_month_target($branches, $start, $end);
        $targetVal = $monthTarget['target'];
        $pctOfTarget = null;
        if ($targetVal !== null && $targetVal > 0) {
            $pctOfTarget = round(((float) $cur['total'] / $targetVal) * 100, 1);
        }
        echo json_encode([
            'ok' => true,
            'start' => $start,
            'end' => $end,
            'series' => $cur['series'],
            'total' => $cur['total'],
            'previous_total' => $prevTotal,
            'growth_pct' => owner_dash_pct_change((float) $cur['total'], $prevTotal),
            'errors' => $cur['errors'],
            'sale_today' => $saleToday,
            'monthly_target' => $targetVal,
            'monthly_target_label' => $monthTarget['month_label'],
            'pct_of_target' => $pctOfTarget,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'sale_month') {
        set_time_limit(300);
        if ($branchId <= 0 || count($branches) !== 1) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Select a branch to view day-wise sale.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $anchor = owner_dash_today_ymd();
        $month = owner_dash_sale_month($branches[0], $anchor);
        echo json_encode([
            'ok' => true,
            'branch_id' => $month['branch_id'],
            'branch_name' => $month['branch_name'],
            'month_label' => $month['month_label'],
            'date' => $month['date'],
            'start' => $month['start'],
            'end' => $month['end'],
            'rows' => $month['rows'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'unique_customers') {
        $cur = owner_dash_unique_customers($branches, $start, $end);
        $prevCount = 0;
        if ($prev !== null) {
            $prevData = owner_dash_unique_customers($branches, $prev[0], $prev[1]);
            $prevCount = (int) ($prevData['unique_customers'] ?? 0);
        }
        echo json_encode([
            'ok' => true,
            'start' => $start,
            'end' => $end,
            'unique_customers' => $cur['unique_customers'],
            'total_visits' => $cur['total_visits'],
            'previous_unique_customers' => $prevCount,
            'growth_pct' => owner_dash_pct_change((float) $cur['unique_customers'], (float) $prevCount),
            'errors' => $cur['errors'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'services') {
        $cur = owner_dash_service_performance($branches, $start, $end);
        echo json_encode([
            'ok' => true,
            'start' => $start,
            'end' => $end,
            'categories' => $cur['categories'],
            'total' => $cur['total'],
            'errors' => $cur['errors'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'leads') {
        $leadsBranchId = $branchId > 0 ? $branchId : 0;
        $cur = owner_dash_leads_counts($start, $end, $leadsBranchId);
        $prevCounts = ['total' => 0, 'meta_ad' => 0, 'google' => 0];
        if ($prev !== null) {
            $prevCounts = owner_dash_leads_counts($prev[0], $prev[1], $leadsBranchId);
        }
        echo json_encode([
            'ok' => true,
            'start' => $start,
            'end' => $end,
            'total' => $cur['total'],
            'meta_ad' => $cur['meta_ad'],
            'meta_ad_converted' => $cur['meta_ad_converted'],
            'meta_ad_converted_amount' => $cur['meta_ad_converted_amount'],
            'google' => $cur['google'],
            'google_converted' => $cur['google_converted'],
            'google_converted_amount' => $cur['google_converted_amount'],
            'previous_total' => $prevCounts['total'],
            'growth_pct' => owner_dash_pct_change((float) $cur['total'], (float) $prevCounts['total']),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'meta_summary') {
        $summary = owner_dash_meta_insta_branch_summary($start, $end, $branchId > 0 ? $branchId : 0);
        echo json_encode([
            'ok' => true,
            'start' => $start,
            'end' => $end,
            'branch_id' => $branchId > 0 ? $branchId : 0,
            'show_amount_spent' => $summary['show_amount_spent'],
            'spend_since' => $summary['spend_since'] ?? '',
            'spend_until' => $summary['spend_until'] ?? '',
            'spend_month' => $summary['spend_month'] ?? '',
            'rows' => $summary['rows'],
            'totals' => $summary['totals'],
            'error' => $summary['error'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'meta_daily') {
        $dailyBranchId = isset($_GET['meta_branch_id']) ? (int) $_GET['meta_branch_id'] : 0;
        if ($dailyBranchId <= 0) {
            $dailyBranchId = $branchId;
        }
        if ($allowedBranchIds !== null && $dailyBranchId > 0 && !in_array($dailyBranchId, $allowedBranchIds, true)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Branch not allowed.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $daily = owner_dash_meta_insta_daily_counts($start, $end, $dailyBranchId);
        echo json_encode([
            'ok' => empty($daily['error']),
            'start' => $start,
            'end' => $end,
            'branch_id' => $daily['branch_id'],
            'location' => $daily['location'],
            'rows' => $daily['rows'],
            'totals' => $daily['totals'],
            'error' => $daily['error'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'therapists') {
        if ($branchId <= 0) {
            echo json_encode([
                'ok' => true,
                'start' => $start,
                'end' => $end,
                'branch_id' => 0,
                'rows' => [],
                'totals' => ['service_count' => 0, 'amount' => 0],
                'error' => null,
                'visible' => false,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $cur = owner_dash_therapist_performance($branches, $start, $end);
        echo json_encode([
            'ok' => true,
            'start' => $start,
            'end' => $end,
            'branch_id' => $branchId,
            'rows' => $cur['rows'],
            'totals' => $cur['totals'],
            'error' => $cur['error'],
            'visible' => true,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'gift_cards') {
        // Use full branch list so locality is available when filtering one branch.
        $giftBranches = $branchId > 0 ? owner_dash_list_branches($branchId) : $branches;
        $cur = owner_dash_gift_card_sales($giftBranches, $start, $end, $branchId > 0 ? $branchId : 0);
        echo json_encode([
            'ok' => true,
            'start' => $start,
            'end' => $end,
            'branch_id' => $branchId > 0 ? $branchId : 0,
            'month_label' => $cur['month_label'],
            'year' => $cur['year'],
            'month' => $cur['month'],
            'grand_total' => $cur['grand_total'],
            'sale_count' => $cur['sale_count'],
            'rows' => $cur['rows'],
            'error' => $cur['error'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown action.'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Owner dashboard API: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not load dashboard data.'], JSON_UNESCAPED_UNICODE);
}
