<?php
declare(strict_types=1);

/**
 * Receive branch-wise Google review counts from an external application.
 *
 * POST google_reviews_api.php
 * Header: X-Google-Reviews-Api-Key: <secret>
 *   (or Authorization: Bearer <secret>)
 * Config: app.google_reviews_api_key in config.php
 *
 * JSON body — single row:
 *   {
 *     "branchName": "Manikonda",
 *     "monthYear": "03-2026",
 *     "reviewCount": 12
 *   }
 *
 * Or batch:
 *   {
 *     "rows": [
 *       { "branchName": "Manikonda", "monthYear": "03-2026", "reviewCount": 12 },
 *       { "branchName": "Jubilee Hills", "monthYear": "03-2026", "reviewCount": 8 }
 *     ]
 *   }
 *
 * Aliases accepted:
 *   branchName / branch_name
 *   monthYear / month_year / month
 *   reviewCount / google_reviews_count / review_count / count
 */

require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

/**
 * @return array<string, mixed>
 */
function greviews_api_config(): array
{
    global $config;
    if (!is_array($config ?? null)) {
        $config = require __DIR__ . '/config.php';
    }

    return is_array($config['app'] ?? null) ? $config['app'] : [];
}

function greviews_api_expected_key(): string
{
    return trim((string) (greviews_api_config()['google_reviews_api_key'] ?? ''));
}

function greviews_api_extract_key(): string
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

    $fromHeader = trim((string) ($normalized['x-google-reviews-api-key'] ?? ''));
    if ($fromHeader !== '') {
        return $fromHeader;
    }

    $auth = trim((string) ($normalized['authorization'] ?? ''));
    if ($auth !== '' && preg_match('/^Bearer\s+(.+)$/i', $auth, $m) === 1) {
        return trim((string) $m[1]);
    }

    return '';
}

/**
 * @param array<string, mixed> $row
 * @return array{branch_name:string,month_year:string,review_count:int}|array{error:string}
 */
function greviews_api_normalize_row(array $row): array
{
    $branchName = trim((string) ($row['branchName'] ?? $row['branch_name'] ?? ''));
    $monthYear = trim((string) ($row['monthYear'] ?? $row['month_year'] ?? $row['month'] ?? ''));
    $countRaw = $row['reviewCount'] ?? $row['google_reviews_count'] ?? $row['review_count'] ?? $row['count'] ?? null;

    if ($branchName === '') {
        return ['error' => 'branchName is required'];
    }
    if ($monthYear === '' || preg_match('/^(0[1-9]|1[0-2])-\d{4}$/', $monthYear) !== 1) {
        return ['error' => 'monthYear must be mm-yyyy (e.g. 03-2026)'];
    }
    if ($countRaw === null || $countRaw === '' || !is_numeric($countRaw)) {
        return ['error' => 'reviewCount must be a non-negative number'];
    }
    $reviewCount = (int) $countRaw;
    if ($reviewCount < 0) {
        return ['error' => 'reviewCount must be a non-negative number'];
    }

    return [
        'branch_name' => $branchName,
        'month_year' => $monthYear,
        'review_count' => $reviewCount,
    ];
}

function greviews_api_month_start(string $monthYear): string
{
    // mm-yyyy → yyyy-mm-01
    $parts = explode('-', $monthYear);
    $mm = $parts[0] ?? '01';
    $yyyy = $parts[1] ?? '1970';

    return sprintf('%04d-%02d-01', (int) $yyyy, (int) $mm);
}

function greviews_api_ensure_table(): void
{
    db()->exec(
        'CREATE TABLE IF NOT EXISTS allureone_google_reviews (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          branch_id INT NULL,
          branch_name VARCHAR(255) NOT NULL,
          month_year CHAR(7) NOT NULL COMMENT \'mm-yyyy\',
          month_start DATE NOT NULL,
          review_count INT UNSIGNED NOT NULL DEFAULT 0,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_google_reviews_branch_month (branch_name, month_year),
          KEY idx_google_reviews_branch_id (branch_id),
          KEY idx_google_reviews_month_start (month_start)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function greviews_api_resolve_branch_id(string $branchName): ?int
{
    try {
        $st = db()->prepare(
            'SELECT id FROM allureone_branch
             WHERE isActive = 1
               AND (
                 LOWER(TRIM(locality)) = LOWER(TRIM(:n1))
                 OR LOWER(TRIM(business_name)) = LOWER(TRIM(:n2))
               )
             ORDER BY
               CASE WHEN LOWER(TRIM(locality)) = LOWER(TRIM(:n3)) THEN 0 ELSE 1 END,
               id ASC
             LIMIT 1'
        );
        $st->execute([
            'n1' => $branchName,
            'n2' => $branchName,
            'n3' => $branchName,
        ]);
        $id = (int) ($st->fetchColumn() ?: 0);

        return $id > 0 ? $id : null;
    } catch (Throwable $e) {
        error_log('google_reviews_api branch resolve: ' . $e->getMessage());

        return null;
    }
}

/**
 * @param array{branch_name:string,month_year:string,review_count:int} $row
 * @return array{ok:bool,branch_name:string,month_year:string,review_count:int,branch_id:?int,action:string}
 */
function greviews_api_upsert(array $row): array
{
    $branchId = greviews_api_resolve_branch_id($row['branch_name']);
    $monthStart = greviews_api_month_start($row['month_year']);

    $st = db()->prepare(
        'INSERT INTO allureone_google_reviews
            (branch_id, branch_name, month_year, month_start, review_count)
         VALUES
            (:branch_id, :branch_name, :month_year, :month_start, :review_count)
         ON DUPLICATE KEY UPDATE
            branch_id = VALUES(branch_id),
            month_start = VALUES(month_start),
            review_count = VALUES(review_count),
            updated_at = CURRENT_TIMESTAMP'
    );
    $st->execute([
        'branch_id' => $branchId,
        'branch_name' => $row['branch_name'],
        'month_year' => $row['month_year'],
        'month_start' => $monthStart,
        'review_count' => $row['review_count'],
    ]);

    $action = $st->rowCount() === 1 ? 'inserted' : 'updated';

    return [
        'ok' => true,
        'branch_name' => $row['branch_name'],
        'month_year' => $row['month_year'],
        'review_count' => $row['review_count'],
        'branch_id' => $branchId,
        'action' => $action,
    ];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed. Use POST.']);
    exit;
}

$expectedKey = greviews_api_expected_key();
if ($expectedKey === '') {
    http_response_code(503);
    echo json_encode([
        'ok' => false,
        'error' => 'Google Reviews API is not configured. Set app.google_reviews_api_key in config.php.',
    ]);
    exit;
}

$providedKey = greviews_api_extract_key();
if ($providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'error' => 'Invalid or missing API key. Send header X-Google-Reviews-Api-Key.',
    ]);
    exit;
}

$raw = file_get_contents('php://input');
$json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
if (!is_array($json)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON body.']);
    exit;
}

/** @var list<array<string, mixed>> $incoming */
$incoming = [];
$isList = function_exists('array_is_list')
    ? array_is_list($json)
    : ($json === [] || array_keys($json) === range(0, count($json) - 1));
if ($isList) {
    foreach ($json as $item) {
        if (is_array($item)) {
            $incoming[] = $item;
        }
    }
} elseif (isset($json['rows']) && is_array($json['rows'])) {
    foreach ($json['rows'] as $item) {
        if (is_array($item)) {
            $incoming[] = $item;
        }
    }
} elseif (isset($json['reviews']) && is_array($json['reviews'])) {
    foreach ($json['reviews'] as $item) {
        if (is_array($item)) {
            $incoming[] = $item;
        }
    }
} else {
    $incoming[] = $json;
}

if ($incoming === []) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'No review rows provided.']);
    exit;
}

try {
    greviews_api_ensure_table();
} catch (Throwable $e) {
    error_log('google_reviews_api ensure table: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not prepare storage table.']);
    exit;
}

$saved = [];
$errors = [];
foreach ($incoming as $idx => $item) {
    $normalized = greviews_api_normalize_row($item);
    if (isset($normalized['error'])) {
        $errors[] = [
            'index' => $idx,
            'error' => (string) $normalized['error'],
            'row' => $item,
        ];
        continue;
    }
    try {
        $saved[] = greviews_api_upsert($normalized);
    } catch (Throwable $e) {
        error_log('google_reviews_api upsert: ' . $e->getMessage());
        $errors[] = [
            'index' => $idx,
            'error' => 'Could not save row',
            'branchName' => $normalized['branch_name'] ?? '',
            'monthYear' => $normalized['month_year'] ?? '',
        ];
    }
}

$ok = $saved !== [] && $errors === [];
if ($saved === [] && $errors !== []) {
    http_response_code(400);
} elseif ($errors !== []) {
    http_response_code(207);
} else {
    http_response_code(200);
}

echo json_encode([
    'ok' => $ok,
    'saved' => count($saved),
    'failed' => count($errors),
    'results' => $saved,
    'errors' => $errors,
], JSON_UNESCAPED_UNICODE);
