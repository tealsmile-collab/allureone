<?php
declare(strict_types=1);

/**
 * Shared Meta Leads helpers (list/filters).
 */

function leads_format_date_ist_dm(?string $utcDateTime): string
{
    $raw = trim((string) ($utcDateTime ?? ''));
    if ($raw === '') {
        return '—';
    }
    try {
        $dt = new DateTime($raw, new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone('Asia/Kolkata'));

        return $dt->format('d-M-y h:i');
    } catch (Exception $e) {
        return $raw;
    }
}

/** IST date for mobile list cells: dd-MMM (short month label, no time). */
function leads_format_date_ist_dd_mmm(?string $utcDateTime): string
{
    $raw = trim((string) ($utcDateTime ?? ''));
    if ($raw === '') {
        return '—';
    }
    try {
        $dt = new DateTime($raw, new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone('Asia/Kolkata'));

        return $dt->format('d-M');
    } catch (Exception $e) {
        return $raw;
    }
}

function leads_format_datetime_ist_full(?string $utcDateTime): string
{
    $raw = trim((string) ($utcDateTime ?? ''));
    if ($raw === '') {
        return '—';
    }
    try {
        $dt = new DateTime($raw, new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone('Asia/Kolkata'));

        return $dt->format('d-M-Y h:i A');
    } catch (Exception $e) {
        return $raw;
    }
}

/**
 * Normalize lead source for list display: Organic / Insta-Fb / other non-empty label.
 */
function leads_source_display_label(?string $sourceName, ?string $campaign): string
{
    $src = strtolower(trim((string) ($sourceName ?? '')));
    $camp = strtolower(trim((string) ($campaign ?? '')));
    if ($src === 'insta-fb') {
        return 'Insta-Fb';
    }
    if ($src === 'organic' || $camp === 'organic') {
        return 'Organic';
    }
    $raw = trim((string) ($sourceName ?? ''));

    return $raw !== '' ? $raw : '';
}

/** Status cell text: "New (Organic)", "New (Insta-Fb)", or status alone. */
function leads_status_with_source(string $statusLabel, ?string $sourceName, ?string $campaign): string
{
    $status = trim($statusLabel);
    if ($status === '') {
        $status = '—';
    }
    $source = leads_source_display_label($sourceName, $campaign);
    if ($source === '') {
        return $status;
    }

    return $status . ' (' . $source . ')';
}

function leads_parse_datetime_local_to_mysql_utc(string $value): ?string
{
    $raw = trim($value);
    if ($raw === '') {
        return null;
    }
    try {
        $dt = new DateTime($raw, new DateTimeZone('Asia/Kolkata'));
        $dt->setTimezone(new DateTimeZone('UTC'));

        return $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        return null;
    }
}

function leads_format_utc_to_datetime_local_input(?string $utcDateTime): string
{
    $raw = trim((string) ($utcDateTime ?? ''));
    if ($raw === '') {
        return '';
    }
    try {
        $dt = new DateTime($raw, new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone('Asia/Kolkata'));

        return $dt->format('Y-m-d\TH:i');
    } catch (Exception $e) {
        return '';
    }
}

/** Normalise DECIMAL string from aggregates (strip trailing fractional zeros). */
function leads_format_aggregate_amount_scalar(string|int|float|null $value): string
{
    $raw = trim((string) ($value ?? ''));
    if ($raw === '') {
        return '0';
    }
    if (str_contains($raw, '.')) {
        $trim = rtrim(rtrim($raw, '0'), '.');

        return $trim === '' ? '0' : $trim;
    }

    return $raw;
}

/** Integer digits for lead detail Amount input (matches POST validation and pattern="[0-9]{1,20}"). */
function leads_amount_detail_input_string(?string $dbAmount): string
{
    $raw = trim((string) ($dbAmount ?? ''));
    if ($raw === '') {
        return '';
    }
    $whole = strstr($raw, '.', true);
    if ($whole === false) {
        $whole = $raw;
    }
    $digits = preg_replace('/\D+/', '', $whole);
    if ($digits === '') {
        return '';
    }
    $digits = ltrim($digits, '0');
    $digits = $digits === '' ? '0' : $digits;
    if (strlen($digits) > 20) {
        return substr($digits, 0, 20);
    }

    return $digits;
}

function leads_whatsapp_chat_url(?string $phone): ?string
{
    $digits = preg_replace('/\D+/', '', (string) ($phone ?? ''));
    if ($digits === '') {
        return null;
    }
    if (strlen($digits) === 11 && $digits[0] === '0') {
        $digits = substr($digits, 1);
    }
    if (strlen($digits) === 10) {
        $digits = '91' . $digits;
    }
    if (strlen($digits) < 10) {
        return null;
    }

    return 'https://wa.me/' . $digits;
}

/**
 * @return array{where:string,params:array<string,mixed>}
 */
function leads_scope_clause(bool $isBranchScopedRole, ?int $branchId): array
{
    if (!$isBranchScopedRole) {
        return ['where' => '', 'params' => []];
    }
    if ($branchId === null) {
        return ['where' => ' WHERE 1=0', 'params' => []];
    }

    return ['where' => ' WHERE branch_id = :branch_id', 'params' => ['branch_id' => $branchId]];
}

/**
 * IST calendar range for follow-up filter presets; returns inclusive UTC bounds for DB comparison.
 *
 * @return array{0:string,1:string}|null UTC 'Y-m-d H:i:s' start/end, or null when no effective filter.
 */
function leads_followup_boundaries_utc(string $preset, string $customYmd): ?array
{
    $allowed = ['today', 'tomorrow', 'week', 'month', 'custom'];
    if (!in_array($preset, $allowed, true)) {
        return null;
    }

    $tz = new DateTimeZone('Asia/Kolkata');
    $utc = new DateTimeZone('UTC');
    $now = new DateTime('now', $tz);

    if ($preset === 'custom') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $customYmd)) {
            return null;
        }
        try {
            $start = new DateTime($customYmd . ' 00:00:00', $tz);
            $end = new DateTime($customYmd . ' 23:59:59', $tz);
        } catch (Exception $e) {
            return null;
        }
    } elseif ($preset === 'today') {
        $start = (clone $now)->setTime(0, 0, 0);
        $end = (clone $now)->setTime(23, 59, 59);
    } elseif ($preset === 'tomorrow') {
        $start = (clone $now)->modify('+1 day')->setTime(0, 0, 0);
        $end = (clone $start)->setTime(23, 59, 59);
    } elseif ($preset === 'week') {
        $dow = (int) $now->format('N');
        $start = (clone $now)->modify('-' . ($dow - 1) . ' days')->setTime(0, 0, 0);
        $end = (clone $start)->modify('+6 days')->setTime(23, 59, 59);
    } else {
        $start = new DateTime($now->format('Y-m-01') . ' 00:00:00', $tz);
        $end = new DateTime($now->format('Y-m-t') . ' 23:59:59', $tz);
    }

    $start->setTimezone($utc);
    $end->setTimezone($utc);

    return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
}

/**
 * IST calendar month bounds for lead created date; returns inclusive UTC bounds for DB comparison.
 *
 * @return array{0:string,1:string}|null
 */
function leads_created_month_boundaries_utc(int $year, int $month): ?array
{
    if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
        return null;
    }
    try {
        $tz = new DateTimeZone('Asia/Kolkata');
        $utc = new DateTimeZone('UTC');
        $start = new DateTime(sprintf('%04d-%02d-01 00:00:00', $year, $month), $tz);
        $end = new DateTime($start->format('Y-m-t') . ' 23:59:59', $tz);
        $start->setTimezone($utc);
        $end->setTimezone($utc);

        return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
    } catch (Exception $e) {
        return null;
    }
}

/** Qualify branch_id in scope WHERE for queries using alias `ml`. */
function leads_scope_where_ml(string $scopeWhere): string
{
    if ($scopeWhere === '') {
        return '';
    }

    return str_replace('branch_id', 'ml.branch_id', $scopeWhere);
}

const META_LEADS_TABLE_SQL = '`allureone_meta_leads`';

/**
 * lowercase column key => exact column name on server (for quoting).
 *
 * @return array<string, string>|null
 */
function leads_meta_leads_column_map(): ?array
{
    static $loaded = false;
    static $map = null;
    if ($loaded) {
        return $map;
    }
    $loaded = true;
    try {
        $pdo = db();
        $stmt = $pdo->query('SHOW COLUMNS FROM ' . META_LEADS_TABLE_SQL);
        if (!$stmt instanceof PDOStatement) {
            return null;
        }
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $f = isset($row['Field']) ? (string) $row['Field'] : '';
            if ($f !== '') {
                $out[strtolower($f)] = $f;
            }
        }

        return $map = ($out !== [] ? $out : null);
    } catch (Throwable $e) {
        error_log('AllureOne leads SHOW COLUMNS ' . META_LEADS_TABLE_SQL . ': ' . $e->getMessage());

        return $map = null;
    }
}

/**
 * @param array<string, string> $map
 *
 * @return string|null Fragment like ml.`ActualCol`
 */
function leads_ml_qualify_ml(array $map, array $preferNames): ?string
{
    foreach ($preferNames as $p) {
        $lk = strtolower($p);
        if (isset($map[$lk])) {
            return 'ml.`' . str_replace('`', '``', $map[$lk]) . '`';
        }
    }

    return null;
}

/**
 * Backtick identifier only (UPDATE ... SET uses no ml. alias).
 *
 * @param array<string, string> $map
 */
function leads_ml_ident_bare(array $map, array $preferNames): ?string
{
    foreach ($preferNames as $p) {
        $lk = strtolower($p);
        if (isset($map[$lk])) {
            return '`' . str_replace('`', '``', $map[$lk]) . '`';
        }
    }

    return null;
}

/**
 * @param array<string, string> $map
 *
 * @return array{sql:string,params:array<string,mixed>}
 */
function leads_ml_branch_scope_where(array $map, bool $isBranchScopedRole, ?int $branchId): array
{
    if (!$isBranchScopedRole) {
        return ['sql' => ' WHERE 1=1', 'params' => []];
    }
    if ($branchId === null || $branchId <= 0) {
        return ['sql' => ' WHERE 1=0', 'params' => []];
    }
    $b = leads_ml_qualify_ml($map, ['branch_id', 'BranchId']);
    if ($b === null) {
        return ['sql' => ' WHERE 1=0', 'params' => []];
    }

    return ['sql' => ' WHERE ' . $b . ' = :branch_id', 'params' => ['branch_id' => $branchId]];
}

/**
 * Campaign IDs from meta form config, keyed by BranchId (same source as leads.php summary).
 *
 * @return array{by_branch: array<int, list<string>>, all_ids: list<string>}
 */
function leads_meta_campaign_ids_by_branch(?int $onlyBranchId = null): array
{
    $byBranch = [];
    $allIds = [];
    try {
        $sql = 'SELECT BranchId, campaign_ids
                FROM allureone_meta_form_config
                WHERE IsActive = 1
                  AND campaign_ids IS NOT NULL
                  AND TRIM(campaign_ids) <> \'\'';
        $params = [];
        if ($onlyBranchId !== null && $onlyBranchId > 0) {
            $sql .= ' AND BranchId = :bid';
            $params['bid'] = $onlyBranchId;
        }
        $st = db()->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $campRow) {
            $cfgBid = (int) ($campRow['BranchId'] ?? 0);
            $rawIds = trim((string) ($campRow['campaign_ids'] ?? ''));
            if ($cfgBid <= 0 || $rawIds === '') {
                continue;
            }
            if (!isset($byBranch[$cfgBid])) {
                $byBranch[$cfgBid] = [];
            }
            foreach (preg_split('/[\s,;]+/', $rawIds) ?: [] as $cidPart) {
                $cid = preg_replace('/\D+/', '', (string) $cidPart) ?? '';
                if ($cid === '') {
                    continue;
                }
                if (!in_array($cid, $byBranch[$cfgBid], true)) {
                    $byBranch[$cfgBid][] = $cid;
                }
                $allIds[$cid] = true;
            }
        }
    } catch (Throwable $e) {
        error_log('AllureOne leads meta campaign_ids index failed: ' . $e->getMessage());
    }

    return [
        'by_branch' => $byBranch,
        'all_ids' => array_keys($allIds),
    ];
}

/**
 * Meta Ad Amount spent for campaigns in a date window — same API path as leads.php Insta-Fb summary.
 *
 * @param list<string|int> $campaignIds
 * @return array{ok:bool,token_expired:bool,show:bool,error:string,spend:array<string,float>,since:string,until:string}
 */
function leads_meta_insta_fb_spend_for_range(string $sinceYmd, string $untilYmd, array $campaignIds): array
{
    require_once __DIR__ . '/meta_ads.php';

    $out = [
        'ok' => false,
        'token_expired' => false,
        'show' => false,
        'error' => '',
        'spend' => [],
        'since' => $sinceYmd,
        'until' => $untilYmd,
    ];
    if ($campaignIds === [] || preg_match('/^\d{4}-\d{2}-\d{2}$/', $sinceYmd) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $untilYmd) !== 1) {
        return $out;
    }

    try {
        @set_time_limit(180);
        // Clear per-request runtime cache so we re-read session/config
        // (same path leads.php uses on a fresh page load).
        meta_ads_runtime_token('');
        meta_ads_ensure_access_token(true);
        // Release session lock before slow Meta Graph calls so parallel
        // dashboard section fetches (and leads.php) are not blocked.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $spendRes = meta_ads_campaign_spend_by_ids($campaignIds, $sinceYmd, $untilYmd);

        // One retry after re-resolving token (handles stale runtime / just-refreshed session).
        if (!empty($spendRes['token_expired']) || (empty($spendRes['ok']) && trim((string) ($spendRes['error'] ?? '')) !== '')) {
            meta_ads_runtime_token('');
            // Session may already be closed; ensure still reads config/stored.
            $ensured = meta_ads_ensure_access_token(true);
            if (($ensured['token'] ?? '') !== '') {
                meta_ads_runtime_token($ensured['token']);
                $spendRes = meta_ads_campaign_spend_by_ids($campaignIds, $sinceYmd, $untilYmd);
            }
        }

        if (!empty($spendRes['token_expired'])) {
            $out['token_expired'] = true;
            $out['error'] = trim((string) ($spendRes['error'] ?? 'Meta session expired.'));

            return $out;
        }
        if (!empty($spendRes['ok'])) {
            $spend = is_array($spendRes['spend'] ?? null) ? $spendRes['spend'] : [];
            $normalized = [];
            foreach ($spend as $k => $v) {
                $cid = preg_replace('/\D+/', '', (string) $k) ?? '';
                if ($cid === '') {
                    continue;
                }
                $normalized[$cid] = (float) $v;
            }
            $out['ok'] = true;
            $out['show'] = true;
            $out['spend'] = $normalized;

            return $out;
        }
        $out['error'] = trim((string) ($spendRes['error'] ?? 'Meta spend request failed.'));
    } catch (Throwable $e) {
        $out['error'] = $e->getMessage();
        error_log('AllureOne leads meta spend range failed: ' . $e->getMessage());
    }

    return $out;
}

/**
 * Calendar-month spend window used by leads.php summary (1st → last day of month).
 *
 * @param list<string|int> $campaignIds
 * @return array{ok:bool,token_expired:bool,show:bool,error:string,spend:array<string,float>,since:string,until:string}
 */
function leads_meta_insta_fb_spend_for_month(int $year, int $month, array $campaignIds): array
{
    if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
        return [
            'ok' => false,
            'token_expired' => false,
            'show' => false,
            'error' => 'Invalid month',
            'spend' => [],
            'since' => '',
            'until' => '',
        ];
    }
    $since = sprintf('%04d-%02d-01', $year, $month);
    $untilTs = strtotime($since);
    $until = $untilTs !== false ? date('Y-m-t', $untilTs) : $since;

    return leads_meta_insta_fb_spend_for_range($since, $until, $campaignIds);
}

/**
 * Sum Meta spend for one branch using campaign_ids mapped to that branch.
 *
 * @param list<string> $campaignIdsForBranch
 * @param array<string,float> $spendByCampaignId
 */
function leads_meta_spend_total_for_branch(array $campaignIdsForBranch, array $spendByCampaignId): float
{
    $spent = 0.0;
    foreach ($campaignIdsForBranch as $cid) {
        $key = preg_replace('/\D+/', '', (string) $cid) ?? '';
        if ($key === '') {
            continue;
        }
        $spent += (float) ($spendByCampaignId[$key] ?? 0);
    }

    return $spent;
}
