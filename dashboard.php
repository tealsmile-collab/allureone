<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/app_client.php';
require_once __DIR__ . '/includes/gift_helpers.php';
require_login();
require_not_accounts_role();
require_not_franchise_officer_role();
require_not_hr_manager_role();

$userEarly = current_user();
if (is_array($userEarly) && in_array((int) ($userEarly['role_id'] ?? 0), [ROLE_THERAPIST, ROLE_HOUSEKEEPING], true)) {
    allureone_redirect('appointment.php');
    exit;
}
if (is_branch_owner_role($userEarly)) {
    allureone_redirect('owner_dashboard.php');
    exit;
}

/**
 * Save cancellation request metadata for admin review.
 *
 * @param array<string, mixed> $requestData
 */
function allureone_save_invoice_cancellation_request(array $requestData): bool
{
    $sql = 'INSERT INTO allurepro_InvoiceCancellation (
        `Invoice Number`,
        `Invoice ID`,
        `Branch Name`,
        `Branch ID`,
        `Invoice Date`,
        `Client Name`,
        `Invoice Amount`,
        `Invoice Status`,
        `CancellationRemark`,
        `AdminRemark`,
        `AdminID`,
        `AdminName`,
        `RequestUserID`,
        `RequestUserName`,
        `CancellationRequestDate`,
        `CancelledDate`,
        `CancellationStatus`
    ) VALUES (
        :invoice_number,
        :invoice_id,
        :branch_name,
        :branch_id,
        :invoice_date,
        :client_name,
        :invoice_amount,
        :invoice_status,
        :cancellation_remark,
        :admin_remark,
        :admin_id,
        :admin_name,
        :request_user_id,
        :request_user_name,
        NOW(),
        NULL,
        0
    )';

    $stmt = db()->prepare($sql);

    return $stmt->execute([
        'invoice_number' => (string) ($requestData['invoice_number'] ?? ''),
        'invoice_id' => (int) ($requestData['invoice_id'] ?? 0),
        'branch_name' => (string) ($requestData['branch_name'] ?? ''),
        'branch_id' => (int) ($requestData['branch_id'] ?? 0),
        'invoice_date' => (string) ($requestData['invoice_date'] ?? ''),
        'client_name' => (string) ($requestData['client_name'] ?? ''),
        'invoice_amount' => (string) ($requestData['invoice_amount'] ?? ''),
        'invoice_status' => (string) ($requestData['invoice_status'] ?? ''),
        'cancellation_remark' => (string) ($requestData['cancellation_remark'] ?? ''),
        'admin_remark' => null,
        'admin_id' => null,
        'admin_name' => null,
        'request_user_id' => (int) ($requestData['request_user_id'] ?? 0),
        'request_user_name' => (string) ($requestData['request_user_name'] ?? ''),
    ]);
}

/**
 * @return array<int, array<string, mixed>>
 */
function allureone_fetch_pending_cancellation_reviews(?int $branchId = null): array
{
    $sql = 'SELECT
        id,
        `Invoice Number` AS invoice_number,
        `Invoice ID` AS invoice_id,
        `Branch Name` AS branch_name,
        `Branch ID` AS branch_id,
        `Invoice Date` AS invoice_date,
        `Client Name` AS client_name,
        `Invoice Amount` AS invoice_amount,
        `Invoice Status` AS invoice_status,
        CancellationRemark AS cancellation_remark,
        AdminRemark AS admin_remark,
        RequestUserID AS request_user_id,
        RequestUserName AS request_user_name,
        CancellationRequestDate AS cancellation_request_date
    FROM allurepro_InvoiceCancellation
    WHERE CancellationStatus = 0';
    $params = [];
    if ($branchId !== null && $branchId > 0) {
        $sql .= ' AND `Branch ID` = :branch_id';
        $params['branch_id'] = $branchId;
    }
    $sql .= ' ORDER BY id DESC';

    $st = db()->prepare($sql);
    $st->execute($params);

    return $st->fetchAll();
}

function allureone_format_datetime_ist(?string $utcDateTime): string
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

function allureone_reject_cancellation_request(
    int $requestId,
    string $adminRemark,
    int $adminId,
    string $adminName,
    ?int $branchId = null
): bool {
    $sql = 'UPDATE allurepro_InvoiceCancellation
            SET CancellationStatus = 2,
                AdminRemark = :admin_remark,
                AdminID = :admin_id,
                AdminName = :admin_name,
                CancelledDate = NOW()
            WHERE id = :id
              AND CancellationStatus = 0';
    $params = [
        'admin_remark' => $adminRemark,
        'admin_id' => $adminId,
        'admin_name' => $adminName,
        'id' => $requestId,
    ];
    if ($branchId !== null && $branchId > 0) {
        $sql .= ' AND `Branch ID` = :branch_id';
        $params['branch_id'] = $branchId;
    }

    $st = db()->prepare($sql);
    $st->execute($params);

    return $st->rowCount() > 0;
}

function allureone_mark_cancellation_approved(
    int $requestId,
    string $adminRemark,
    int $adminId,
    string $adminName,
    ?int $branchId = null
): bool {
    $sql = 'UPDATE allurepro_InvoiceCancellation
            SET CancellationStatus = 1,
                AdminRemark = :admin_remark,
                AdminID = :admin_id,
                AdminName = :admin_name,
                CancelledDate = NOW()
            WHERE id = :id
              AND CancellationStatus = 0';
    $params = [
        'admin_remark' => $adminRemark,
        'admin_id' => $adminId,
        'admin_name' => $adminName,
        'id' => $requestId,
    ];
    if ($branchId !== null && $branchId > 0) {
        $sql .= ' AND `Branch ID` = :branch_id';
        $params['branch_id'] = $branchId;
    }

    $st = db()->prepare($sql);
    $st->execute($params);

    return $st->rowCount() > 0;
}

function allureone_auto_reject_cancellation_request(int $requestId, ?int $branchId = null): bool
{
    if ($requestId <= 0) {
        return false;
    }

    $sql = 'UPDATE allurepro_InvoiceCancellation
            SET CancellationStatus = 2
            WHERE id = :id
              AND CancellationStatus = 0';
    $params = ['id' => $requestId];
    if ($branchId !== null && $branchId > 0) {
        $sql .= ' AND `Branch ID` = :branch_id';
        $params['branch_id'] = $branchId;
    }

    $st = db()->prepare($sql);
    $st->execute($params);

    return $st->rowCount() > 0;
}

/**
 * @return array<string, mixed>|null
 */
function allureone_fetch_pending_cancellation_review_by_id(int $requestId, ?int $branchId = null): ?array
{
    $sql = 'SELECT
        id,
        `Invoice Number` AS invoice_number,
        `Invoice ID` AS invoice_id,
        `Branch Name` AS branch_name,
        `Branch ID` AS branch_id,
        `Invoice Date` AS invoice_date,
        `Client Name` AS client_name,
        `Invoice Amount` AS invoice_amount,
        `Invoice Status` AS invoice_status,
        CancellationRemark AS cancellation_remark,
        AdminRemark AS admin_remark,
        RequestUserID AS request_user_id,
        RequestUserName AS request_user_name,
        CancellationRequestDate AS cancellation_request_date
    FROM allurepro_InvoiceCancellation
    WHERE id = :id
      AND CancellationStatus = 0';
    $params = ['id' => $requestId];
    if ($branchId !== null && $branchId > 0) {
        $sql .= ' AND `Branch ID` = :branch_id';
        $params['branch_id'] = $branchId;
    }
    $sql .= ' LIMIT 1';

    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();

    return is_array($row) ? $row : null;
}

function allureone_session_key_for_branch_id(int $branchId): string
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
    } catch (PDOException $e) {
        error_log('AllureOne branch session key lookup failed: ' . $e->getMessage());
    }

    return '';
}

/**
 * Resolve live invoice status from Dingg using invoice search API (term=invoice number)
 * with branch-scoped token.
 *
 * @param array<string, mixed> $reviewRow
 *
 * @return array{status_label:string,is_cancelled:bool}
 */
function allureone_fetch_live_invoice_status_for_review(array $reviewRow): array
{
    $fallback = trim((string) ($reviewRow['invoice_status'] ?? ''));
    $invoiceId = (int) ($reviewRow['invoice_id'] ?? 0);
    $invoiceNumber = trim((string) ($reviewRow['invoice_number'] ?? ''));
    $branchId = (int) ($reviewRow['branch_id'] ?? 0);
    if ($invoiceNumber === '' || $branchId <= 0) {
        return ['status_label' => $fallback, 'is_cancelled' => false];
    }

    $token = allureone_session_key_for_branch_id($branchId);
    if ($token === '') {
        return ['status_label' => $fallback, 'is_cancelled' => false];
    }

    $term = sanitize_invoice_search_term($invoiceNumber);
    if ($term === '') {
        return ['status_label' => $fallback, 'is_cancelled' => false];
    }
    $url = 'https://api.dingg.app/api/v1/vendor/bills?' . http_build_query(
        [
            'web' => 'true',
            'page' => '1',
            'limit' => '1000',
            'term' => $term,
            'is_product_only' => '',
        ],
        '',
        '&',
        PHP_QUERY_RFC3986
    );
    $resp = dingg_http_request_authenticated('GET', $url, $token, null);
    $http = (int) ($resp['http'] ?? 0);
    $body = (string) ($resp['body'] ?? '');
    $GLOBALS['allureone_review_invoice_api_debug'] = [
        'url' => $url,
        'term' => $term,
        'http' => $http,
        'body' => $body,
        'invoice_id' => $invoiceId,
        'invoice_number' => $invoiceNumber,
        'branch_id' => $branchId,
    ];
    if ($http < 200 || $http >= 300 || $body === '' || dingg_response_looks_unauthorized($http, $body)) {
        return ['status_label' => $fallback, 'is_cancelled' => false];
    }

    $json = json_decode($body, true);
    if (!is_array($json)) {
        return ['status_label' => $fallback, 'is_cancelled' => false];
    }

    $data = $json['data'] ?? null;
    $bill = null;
    if (is_array($data)) {
        if (isset($data[0]) && is_array($data[0])) {
            // Pick the exact row by id first, then by invoice number.
            foreach ($data as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if ((int) ($row['id'] ?? 0) === $invoiceId) {
                    $bill = $row;
                    break;
                }
            }
            if (!is_array($bill)) {
                $invoiceNoMatch = strtolower($invoiceNumber);
                foreach ($data as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $candidate = strtolower(trim((string) (
                        $row['bill_no_with_prefix']
                        ?? $row['bill_no']
                        ?? $row['invoice_number']
                        ?? ''
                    )));
                    if ($candidate !== '' && $candidate === $invoiceNoMatch) {
                        $bill = $row;
                        break;
                    }
                }
            }
            // Fallback to first row only if exact id row is missing.
            if (!is_array($bill) && is_array($data[0])) {
                $bill = $data[0];
            }
        } elseif (isset($data['id']) || isset($data['payment_status']) || isset($data['status'])) {
            $bill = $data;
        }
    }
    if (!is_array($bill)) {
        return ['status_label' => $fallback, 'is_cancelled' => false];
    }

    // Normalize status values like "false"/"0" to boolean false before formatting.
    if (array_key_exists('status', $bill)) {
        $rawStatus = $bill['status'];
        if (is_string($rawStatus)) {
            $normalized = strtolower(trim($rawStatus));
            if ($normalized === 'false' || $normalized === '0' || $normalized === 'inactive') {
                $bill['status'] = false;
            } elseif ($normalized === 'true' || $normalized === '1' || $normalized === 'active') {
                $bill['status'] = true;
            }
        } elseif (is_int($rawStatus)) {
            $bill['status'] = ($rawStatus === 1);
        }
    }
    $hasStatus = array_key_exists('status', $bill) && is_bool($bill['status']);
    $paymentStatus = trim((string) ($bill['payment_status'] ?? ''));
    $paymentStatusLabel = $paymentStatus !== '' ? ucwords(str_replace('_', ' ', strtolower($paymentStatus))) : '';

    if ($hasStatus && $bill['status'] === false) {
        return ['status_label' => 'Cancelled', 'is_cancelled' => true];
    }
    if ($hasStatus && $bill['status'] === true) {
        return [
            'status_label' => $paymentStatusLabel !== '' ? ('Active - ' . $paymentStatusLabel) : 'Active',
            'is_cancelled' => false,
        ];
    }

    return ['status_label' => $fallback, 'is_cancelled' => false];
}

$invoiceCancelFlash = null;
$invoiceReviewFlash = null;
$user = current_user();
$userRoleId = (int) ($user['role_id'] ?? 0);
$userBranchId = isset($user['branch_id']) && (int) $user['branch_id'] > 0 ? (int) $user['branch_id'] : null;
$invoiceCancellationEnabled = is_invoice_cancellation_enabled($user);
$reviewScopeBranchId = $userRoleId === ROLE_ADMIN ? null : $userBranchId;
$selectedReviewId = isset($_GET['review']) ? (int) $_GET['review'] : 0;
$canReviewCancellations = $invoiceCancellationEnabled && ($userRoleId === ROLE_ADMIN || $userRoleId === ROLE_SUPERADMIN);
$canShowInvoiceCancellationRequest = $invoiceCancellationEnabled
    && $userRoleId !== ROLE_ADMIN
    && $userRoleId !== ROLE_SUPERADMIN;
$canDailySale = ($userRoleId === ROLE_ADMIN || $userRoleId === ROLE_SUPERADMIN);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['invoice_review_action']) && $canReviewCancellations) {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        $invoiceReviewFlash = ['type' => 'error', 'text' => 'Invalid session. Please refresh and try again.'];
    } else {
        $reviewAction = trim((string) ($_POST['invoice_review_action'] ?? ''));
        $reviewId = isset($_POST['invoice_review_id']) ? (int) $_POST['invoice_review_id'] : 0;
        $adminRemark = trim((string) ($_POST['admin_remark'] ?? ''));
        if ($reviewId <= 0) {
            $invoiceReviewFlash = ['type' => 'error', 'text' => 'Invalid cancellation request.'];
        } elseif ($adminRemark === '') {
            $invoiceReviewFlash = ['type' => 'error', 'text' => 'Please enter Admin Remark.'];
        } elseif ((function_exists('mb_strlen') ? mb_strlen($adminRemark) : strlen($adminRemark)) > 100) {
            $invoiceReviewFlash = ['type' => 'error', 'text' => 'Admin Remark can be maximum 100 characters.'];
        } elseif ($reviewAction === 'reject') {
            try {
                $ok = allureone_reject_cancellation_request(
                    $reviewId,
                    $adminRemark,
                    (int) ($user['id'] ?? 0),
                    trim((string) ($user['full_name'] ?? '')),
                    $reviewScopeBranchId
                );
                $invoiceReviewFlash = $ok
                    ? ['type' => 'ok', 'text' => 'Cancellation request rejected.']
                    : ['type' => 'error', 'text' => 'Request not found, already reviewed, or not in your branch scope.'];
                if ($ok) {
                    $selectedReviewId = 0;
                } else {
                    $selectedReviewId = $reviewId;
                }
            } catch (PDOException $e) {
                error_log('AllureOne cancellation reject failed: ' . $e->getMessage());
                $invoiceReviewFlash = ['type' => 'error', 'text' => 'Could not process rejection. Please try again.'];
                $selectedReviewId = $reviewId;
            }
        } elseif ($reviewAction === 'approve') {
            try {
                $reviewRow = allureone_fetch_pending_cancellation_review_by_id($reviewId, $reviewScopeBranchId);
                if ($reviewRow === null) {
                    $invoiceReviewFlash = ['type' => 'error', 'text' => 'Request not found, already reviewed, or not in your branch scope.'];
                    $selectedReviewId = 0;
                } else {
                    $apiToken = allureone_session_key_for_branch_id((int) ($reviewRow['branch_id'] ?? 0));
                    if ($apiToken === '') {
                        $invoiceReviewFlash = ['type' => 'error', 'text' => 'Dingg session key not found for invoice branch.'];
                        $selectedReviewId = $reviewId;
                    } else {
                        $approveResp = dingg_delete_vendor_bill(
                            (int) ($reviewRow['invoice_id'] ?? 0),
                            (string) ($reviewRow['cancellation_remark'] ?? ''),
                            $apiToken
                        );
                        if (!($approveResp['ok'] ?? false)) {
                            $invoiceReviewFlash = ['type' => 'error', 'text' => 'Could not call cancellation API.'];
                            $selectedReviewId = $reviewId;
                        } else {
                            $http = (int) ($approveResp['http'] ?? 0);
                            $body = (string) ($approveResp['body'] ?? '');
                            if (dingg_response_looks_unauthorized($http, $body)) {
                                $invoiceReviewFlash = ['type' => 'error', 'text' => dingg_auth_expired_user_message()];
                                $selectedReviewId = $reviewId;
                            } elseif ($http >= 200 && $http < 300) {
                                $updated = allureone_mark_cancellation_approved(
                                    $reviewId,
                                    $adminRemark,
                                    (int) ($user['id'] ?? 0),
                                    trim((string) ($user['full_name'] ?? '')),
                                    $reviewScopeBranchId
                                );
                                if ($updated) {
                                    $invoiceReviewFlash = ['type' => 'ok', 'text' => 'Cancellation approved successfully.'];
                                    $selectedReviewId = 0;
                                } else {
                                    $invoiceReviewFlash = ['type' => 'error', 'text' => 'API succeeded but request row could not be updated.'];
                                    $selectedReviewId = $reviewId;
                                }
                            } else {
                                $errMsg = 'Cancellation API failed (HTTP ' . $http . ').';
                                $decoded = json_decode($body, true);
                                if (is_array($decoded) && isset($decoded['message']) && trim((string) $decoded['message']) !== '') {
                                    $errMsg .= ' ' . trim((string) $decoded['message']);
                                }
                                $invoiceReviewFlash = ['type' => 'error', 'text' => $errMsg];
                                $selectedReviewId = $reviewId;
                            }
                        }
                    }
                }
            } catch (PDOException $e) {
                error_log('AllureOne cancellation approve failed: ' . $e->getMessage());
                $invoiceReviewFlash = ['type' => 'error', 'text' => 'Could not process approval. Please try again.'];
                $selectedReviewId = $reviewId;
            }
        } else {
            $invoiceReviewFlash = ['type' => 'error', 'text' => 'Invalid review action.'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['invoice_cancel'])) {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        $invoiceCancelFlash = ['type' => 'error', 'text' => 'Invalid session. Please refresh and try again.'];
    } else {
        $cancelBillId = isset($_POST['bill_id']) ? (int) $_POST['bill_id'] : 0;
        if ($cancelBillId <= 0) {
            $invoiceCancelFlash = ['type' => 'error', 'text' => 'Invalid invoice.'];
        } else {
            $cancelBearer = isset($_POST['dingg_bearer']) ? trim((string) $_POST['dingg_bearer']) : '';
            $cancelReason = isset($_POST['cancel_reason']) ? trim((string) $_POST['cancel_reason']) : '';
            if ($cancelReason === '') {
                $invoiceCancelFlash = ['type' => 'error', 'text' => 'Please enter a cancellation reason.'];
            } elseif ((function_exists('mb_strlen') ? mb_strlen($cancelReason) : strlen($cancelReason)) > 100) {
                $invoiceCancelFlash = ['type' => 'error', 'text' => 'Cancellation reason can be maximum 100 characters.'];
                $cancelReason = '';
            }
            if ($invoiceCancelFlash === null) {
                $loggedInUser = current_user();
                try {
                    allureone_save_invoice_cancellation_request([
                        'invoice_number' => trim((string) ($_POST['invoice_number'] ?? '')),
                        'invoice_id' => $cancelBillId,
                        'branch_name' => trim((string) ($_POST['invoice_branch_name'] ?? '')),
                        'branch_id' => (int) ($_POST['invoice_branch_id'] ?? 0),
                        'invoice_date' => trim((string) ($_POST['invoice_date'] ?? '')),
                        'client_name' => trim((string) ($_POST['invoice_client_name'] ?? '')),
                        'invoice_amount' => trim((string) ($_POST['invoice_amount'] ?? '')),
                        'invoice_status' => trim((string) ($_POST['invoice_status'] ?? '')),
                        'cancellation_remark' => $cancelReason,
                        'request_user_id' => (int) (($loggedInUser['id'] ?? 0)),
                        'request_user_name' => trim((string) (($loggedInUser['full_name'] ?? ''))),
                    ]);
                    $invoiceCancelFlash = ['type' => 'ok', 'text' => 'Cancellation request raised and sent to Admin for review.'];
                } catch (PDOException $e) {
                    error_log('AllureOne invoice cancellation save failed: ' . $e->getMessage());
                    $invoiceCancelFlash = ['type' => 'error', 'text' => 'Could not save cancellation request. Please try again.'];
                }
            }
        }
    }
}

$branchLookupId = $userBranchId ?? 0;
$branchLocality = '';
if ($branchLookupId > 0) {
    try {
        $mainPdo = db();
        $bs = $mainPdo->prepare('SELECT locality FROM allureone_branch WHERE id = :id AND isActive = 1 LIMIT 1');
        $bs->execute(['id' => $branchLookupId]);
        $branchRow = $bs->fetch();
        if ($branchRow !== false) {
            $branchLocality = trim((string) ($branchRow['locality'] ?? ''));
        }
    } catch (PDOException $e) {
        error_log('AllureOne dashboard branch lookup: ' . $e->getMessage());
    }
}

$pendingCancellationRows = [];
$selectedReviewRow = null;
if ($canReviewCancellations) {
    try {
        $pendingCancellationRows = allureone_fetch_pending_cancellation_reviews($reviewScopeBranchId);
        if ($selectedReviewId > 0) {
            foreach ($pendingCancellationRows as $r) {
                if ((int) ($r['id'] ?? 0) === $selectedReviewId) {
                    $selectedReviewRow = $r;
                    $liveStatus = allureone_fetch_live_invoice_status_for_review($selectedReviewRow);
                    $selectedReviewRow['invoice_status'] = (string) ($liveStatus['status_label'] ?? ($selectedReviewRow['invoice_status'] ?? ''));
                    $selectedReviewRow['is_live_cancelled'] = !empty($liveStatus['is_cancelled']);
                    if (!empty($selectedReviewRow['is_live_cancelled'])) {
                        try {
                            if (allureone_auto_reject_cancellation_request((int) ($selectedReviewRow['id'] ?? 0), $reviewScopeBranchId)) {
                                $invoiceReviewFlash = [
                                    'type' => 'ok',
                                    'text' => 'Invoice is already cancelled in Dingg. Request auto-marked as Rejected.',
                                ];
                                $selectedReviewRow = null;
                                $selectedReviewId = 0;
                            }
                        } catch (PDOException $e) {
                            error_log('AllureOne auto reject cancellation review failed: ' . $e->getMessage());
                        }
                    }
                    break;
                }
            }
        }
    } catch (PDOException $e) {
        error_log('AllureOne cancellation review fetch failed: ' . $e->getMessage());
        if ($invoiceReviewFlash === null) {
            $invoiceReviewFlash = ['type' => 'error', 'text' => 'Could not load cancellation review requests.'];
        }
    }
}

$selectedItemId = isset($_GET['gift']) ? (int) $_GET['gift'] : 0;

$giftRows = [];
$giftDetail = null;
try {
    $pdo = wp_db();
    $wpPrefix = wp_table_prefix();
    $baseSelect = "SELECT
            oi.order_item_id,
            oi.order_id,
            MAX(CASE WHEN oim.meta_key = '_ywgc_gift_card_code' THEN oim.meta_value END) AS gift_card_code,
            MAX(CASE WHEN oim.meta_key = '_ywgc_design' THEN oim.meta_value END) AS design_attachment_id,
            (
                SELECT pm2.meta_value
                FROM wp_postmeta pm2
                JOIN wp_posts gp ON gp.ID = pm2.post_id
                WHERE pm2.meta_key = '_ywgc_recipient'
                  AND gp.post_title = (
                      SELECT oim2.meta_value
                      FROM wp_woocommerce_order_itemmeta oim2
                      WHERE oim2.order_item_id = oi.order_item_id
                        AND oim2.meta_key = '_ywgc_gift_card_code'
                      LIMIT 1
                  )
                LIMIT 1
            ) AS recipient_email,
            MAX(CASE WHEN oim.meta_key = '_ywgc_recipient_name' THEN oim.meta_value END) AS recipient_name,
            MAX(CASE WHEN oim.meta_key = 'Recipient Mobile' THEN oim.meta_value END) AS recipient_mobile,
            MAX(CASE WHEN oim.meta_key = '_ywgc_sender_name' THEN oim.meta_value END) AS sender_name,
            MAX(CASE WHEN oim.meta_key = '_ywgc_message' THEN oim.meta_value END) AS message,
            MAX(CASE WHEN oim.meta_key = '_line_total' THEN oim.meta_value END) AS amount,
            p.post_date,
            REPLACE(p.post_status, 'wc-', '') AS order_status,
            MAX(CASE WHEN pm.meta_key = '_billing_first_name' THEN pm.meta_value END) AS buyer_first_name,
            MAX(CASE WHEN pm.meta_key = '_billing_email' THEN pm.meta_value END) AS buyer_email,
            MAX(CASE WHEN pm.meta_key = '_billing_phone' THEN pm.meta_value END) AS buyer_phone,
            MAX(CASE WHEN pm.meta_key = 'billing_location' THEN pm.meta_value END) AS location,
            MAX(CASE WHEN pm.meta_key = '_payment_method' THEN pm.meta_value END) AS payment_method,
            MAX(CASE WHEN pm.meta_key = '_transaction_id' THEN pm.meta_value END) AS transaction_id,
            MAX(CASE WHEN pm.meta_key = '_razorpay_payment_id' THEN pm.meta_value END) AS razorpay_payment_id
        FROM wp_woocommerce_order_items oi
        JOIN wp_woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
        JOIN wp_posts p ON p.ID = oi.order_id
        LEFT JOIN wp_postmeta pm ON p.ID = pm.post_id
        WHERE oi.order_item_type = 'line_item'
          AND oi.order_item_id IN (
              SELECT order_item_id
              FROM wp_woocommerce_order_itemmeta
              WHERE meta_key = '_ywgc_gift_card_code'
          )";
    $baseSelect = str_replace('wp_', $wpPrefix, $baseSelect);

    $baseParams = [];
    if ($branchLocality !== '' && gift_cards_filter_by_branch_locality_enabled()) {
        $baseSelect .= "
          AND EXISTS (
              SELECT 1
              FROM wp_postmeta pmf
              WHERE pmf.post_id = oi.order_id
                AND pmf.meta_key = 'billing_location'
                AND LOWER(TRIM(pmf.meta_value)) = LOWER(TRIM(:branch_locality))
          )";
        $baseParams['branch_locality'] = $branchLocality;
    }

    if ($selectedItemId > 0) {
        $detailSql = $baseSelect . "
          AND oi.order_item_id = :item_id
        GROUP BY oi.order_item_id, oi.order_id, p.post_date, p.post_status
        ORDER BY p.post_date DESC
        LIMIT 1";
        $stmt = $pdo->prepare($detailSql);
        $detailParams = $baseParams;
        $detailParams['item_id'] = $selectedItemId;
        $stmt->execute($detailParams);
        $giftDetail = $stmt->fetch() ?: null;
        if ($giftDetail !== null) {
            $resolvedRecipientEmail = '';
            $orderId = (int) ($giftDetail['order_id'] ?? 0);
            if ($orderId > 0) {
                $emailSql = "SELECT
                    pm.post_id,
                    pm.meta_value AS recipient_email
                 FROM wp_postmeta pm
                 WHERE pm.meta_key = '_ywgc_recipient'
                   AND pm.post_id = :order_id
                     LIMIT 5";
                $emailSql = str_replace('wp_', $wpPrefix, $emailSql);
                $emailStmt = $pdo->prepare($emailSql);
                $emailStmt->execute(['order_id' => $orderId]);
            $emailRows = $emailStmt->fetchAll();
                foreach ($emailRows as $er) {
                    $candidate = extract_email_value((string) ($er['recipient_email'] ?? ''));
                    if ($candidate !== '') {
                        $resolvedRecipientEmail = $candidate;
                        break;
                    }
                }
            }

            // Fallback: some setups store _ywgc_recipient on gift-card post (post_title = code)
            if ($resolvedRecipientEmail === '') {
                $giftCode = extract_gift_code((string) ($giftDetail['gift_card_code'] ?? ''));
                if ($giftCode !== '') {
                    $emailByCodeSql = "SELECT pm.meta_value AS recipient_email
                         FROM wp_postmeta pm
                         JOIN wp_posts gp ON gp.ID = pm.post_id
                         WHERE pm.meta_key = '_ywgc_recipient'
                           AND gp.post_title = :gift_code
                         LIMIT 1";
                    $emailByCodeSql = str_replace('wp_', $wpPrefix, $emailByCodeSql);
                    $emailByCodeStmt = $pdo->prepare($emailByCodeSql);
                    $emailByCodeStmt->execute(['gift_code' => $giftCode]);
                    $emailByCode = $emailByCodeStmt->fetchColumn();
                    $resolvedRecipientEmail = extract_email_value((string) ($emailByCode ?: ''));
                }
            }

            if ($resolvedRecipientEmail !== '') {
                $giftDetail['recipient_email'] = $resolvedRecipientEmail;
            }

            $designAttachmentId = (int) ($giftDetail['design_attachment_id'] ?? 0);
            $giftDetail['design_image_url'] = $designAttachmentId > 0
                ? gift_design_image_url_from_attachment_id($pdo, $designAttachmentId, $wpPrefix)
                : '';
        }
    } else {
        $listSql = $baseSelect . "
        GROUP BY oi.order_item_id, oi.order_id, p.post_date, p.post_status
        ORDER BY p.post_date DESC
        LIMIT 5";
        $stmt = $pdo->prepare($listSql);
        $stmt->execute($baseParams);
        $giftRows = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log('AllureOne dashboard WP DB: ' . $e->getMessage());
}

$invoice_input_pattern = '[^\'"%&()#:<>?\\[\\]]+';

$canShowDashboardLeads = in_array($userRoleId, [ROLE_SUPERADMIN, ROLE_ADMIN, ROLE_MANAGER], true);
$dashLeadsRows = [];
$dashLeadsTotal = 0;
$dashLeadsPage = 1;
$dashLeadsTotalPages = 1;
$dashLeadsPerPage = 10;
$dashLeadsLoadError = '';
$dashLeadsSourceFilterAvailable = false;
$dashLeadsBranchOptions = [];
$dashLeadsStatusOptions = [];
$dashLeadsStatusIdToKey = [];
$dashLeadsStatusIdToLabel = [];
$dashLeadsFollowUpStatusId = null;
$dashLeadsNewStatusId = null;
$dashLeadsSourceFilterOptions = [
    'organic' => 'Organic',
    'insta_fb' => 'Insta-Fb',
];
$dashLeadsMonthNames = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June',
    7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
];
$dashLeadsFStatus = 'all';
$dashLeadsFSource = 'all';
$dashLeadsFBranch = 'all';
$dashLeadsFFu = 'all';
$dashLeadsFFuDate = '';
$dashLeadsFMonthIsAll = true;
$dashLeadsFMonthSel = 0;
$dashLeadsMonthLabel = 'all months';
$dashLeadsCurMonth = (int) (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('n');
$dashLeadsCurYear = (int) (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y');
$dashLeadsListParams = [];
$dashLeadsStatusIsFollowUp = false;

if ($canShowDashboardLeads) {
    require_once __DIR__ . '/includes/leads_helpers.php';
    try {
        $statusStmt = db()->prepare(
            "SELECT id, status_key, status_label
             FROM allureone_leads_status
             WHERE is_active = 1
               AND applies_to IN ('all', 'meta')
             ORDER BY sort_order ASC, id ASC"
        );
        $statusStmt->execute();
        foreach ($statusStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $statusRow) {
            $sid = (int) ($statusRow['id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $skey = trim((string) ($statusRow['status_key'] ?? ''));
            $slabel = trim((string) ($statusRow['status_label'] ?? ''));
            if ($slabel === '') {
                continue;
            }
            $dashLeadsStatusOptions[] = ['id' => $sid, 'key' => $skey, 'label' => $slabel];
            $dashLeadsStatusIdToKey[$sid] = $skey;
            $dashLeadsStatusIdToLabel[$sid] = $slabel;
            if ($skey === 'new') {
                $dashLeadsNewStatusId = $sid;
            }
            if ($skey === 'follow_up') {
                $dashLeadsFollowUpStatusId = $sid;
            }
        }
    } catch (Throwable $e) {
        error_log('AllureOne dashboard leads status load failed: ' . $e->getMessage());
    }

    if ($userRoleId === ROLE_SUPERADMIN || $userRoleId === ROLE_ADMIN) {
        try {
            $branchFilterStmt = db()->query(
                'SELECT id, locality, business_name
                 FROM allureone_branch
                 WHERE isActive = 1
                 ORDER BY locality ASC, business_name ASC, id ASC'
            );
            foreach ($branchFilterStmt->fetchAll(PDO::FETCH_ASSOC) as $bRow) {
                $bid = (int) ($bRow['id'] ?? 0);
                if ($bid <= 0) {
                    continue;
                }
                $loc = trim((string) ($bRow['locality'] ?? ''));
                $bn = trim((string) ($bRow['business_name'] ?? ''));
                $dashLeadsBranchOptions[(string) $bid] = $loc !== '' ? $loc : ($bn !== '' ? $bn : ('Branch #' . $bid));
            }
        } catch (Throwable $e) {
            error_log('AllureOne dashboard leads branch filter failed: ' . $e->getMessage());
        }
    }

    $defaultStatus = $dashLeadsNewStatusId !== null ? (string) $dashLeadsNewStatusId : 'all';
    $dashLeadsFStatus = isset($_GET['f_status']) ? trim((string) $_GET['f_status']) : $defaultStatus;
    if ($dashLeadsFStatus === '') {
        $dashLeadsFStatus = $defaultStatus;
    }
    if ($dashLeadsFStatus !== 'all' && !isset($dashLeadsStatusIdToLabel[(int) $dashLeadsFStatus])) {
        $dashLeadsFStatus = $defaultStatus;
    }

    $dashLeadsFSource = isset($_GET['f_source']) ? trim((string) $_GET['f_source']) : 'all';
    if ($dashLeadsFSource === '' || ($dashLeadsFSource !== 'all' && !isset($dashLeadsSourceFilterOptions[$dashLeadsFSource]))) {
        $dashLeadsFSource = 'all';
    }

    $dashLeadsFBranch = isset($_GET['f_branch']) ? trim((string) $_GET['f_branch']) : 'all';
    if ($dashLeadsFBranch === '' || ($dashLeadsFBranch !== 'all' && !isset($dashLeadsBranchOptions[$dashLeadsFBranch]))) {
        $dashLeadsFBranch = 'all';
    }

    $dashLeadsFFu = isset($_GET['f_fu']) ? trim((string) $_GET['f_fu']) : 'all';
    $fuAllowed = ['all', 'today', 'tomorrow', 'week', 'month', 'custom'];
    if (!in_array($dashLeadsFFu, $fuAllowed, true)) {
        $dashLeadsFFu = 'all';
    }
    $dashLeadsFFuDate = isset($_GET['f_fu_date']) ? trim((string) $_GET['f_fu_date']) : '';
    $dashLeadsStatusIsFollowUp = ($dashLeadsFollowUpStatusId !== null
        && $dashLeadsFStatus !== 'all'
        && (int) $dashLeadsFStatus === (int) $dashLeadsFollowUpStatusId);
    if (!$dashLeadsStatusIsFollowUp) {
        $dashLeadsFFu = 'all';
        $dashLeadsFFuDate = '';
    }

    $fMonthRaw = isset($_GET['f_month']) ? trim((string) $_GET['f_month']) : 'all';
    $dashLeadsFMonthIsAll = ($fMonthRaw === 'all' || $fMonthRaw === '');
    $dashLeadsFMonthSel = $dashLeadsFMonthIsAll ? 0 : (int) $fMonthRaw;
    if (!$dashLeadsFMonthIsAll && ($dashLeadsFMonthSel < 1 || $dashLeadsFMonthSel > 12)) {
        $dashLeadsFMonthSel = $dashLeadsCurMonth;
        $dashLeadsFMonthIsAll = false;
    }
    $listMonthYear = 0;
    if (!$dashLeadsFMonthIsAll) {
        $listMonthYear = ($dashLeadsFMonthSel > $dashLeadsCurMonth) ? ($dashLeadsCurYear - 1) : $dashLeadsCurYear;
        $dashLeadsMonthLabel = strtolower($dashLeadsMonthNames[$dashLeadsFMonthSel] ?? 'month') . ' ' . $listMonthYear;
    }

    $dashLeadsPage = max(1, (int) ($_GET['lead_page'] ?? 1));
    $dashLeadsListParams = ['f_status' => $dashLeadsFStatus, 'f_month' => $dashLeadsFMonthIsAll ? 'all' : $dashLeadsFMonthSel];
    if ($dashLeadsFSource !== 'all') {
        $dashLeadsListParams['f_source'] = $dashLeadsFSource;
    }
    if ($dashLeadsFBranch !== 'all') {
        $dashLeadsListParams['f_branch'] = $dashLeadsFBranch;
    }
    if ($dashLeadsStatusIsFollowUp) {
        $dashLeadsListParams['f_fu'] = $dashLeadsFFu;
        if ($dashLeadsFFu === 'custom' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dashLeadsFFuDate) === 1) {
            $dashLeadsListParams['f_fu_date'] = $dashLeadsFFuDate;
        }
    }

    $map = leads_meta_leads_column_map();
    if ($map === null || $map === []) {
        $dashLeadsLoadError = 'Could not load leads data.';
    } else {
        try {
            $isBranchScopedRole = $userRoleId === ROLE_MANAGER;
            $branchScope = leads_ml_branch_scope_where($map, $isBranchScopedRole, $userBranchId);
            $qId = leads_ml_qualify_ml($map, ['id']);
            $qLeadName = leads_ml_qualify_ml($map, ['lead_name']);
            $qPhone = leads_ml_qualify_ml($map, ['lead_phone_number', 'Lead_Phone_Number', 'phone_number']);
            $qBranchName = leads_ml_qualify_ml($map, ['branch_name']);
            $qStatus = leads_ml_qualify_ml($map, ['status']);
            $qCreated = leads_ml_qualify_ml($map, ['Created_Datetime', 'created_datetime', 'DateTime']);
            $qFollowupCol = leads_ml_qualify_ml($map, ['followup_datetime', 'Followup_Datetime']);
            $qCampaignCol = leads_ml_qualify_ml($map, ['Campaiign', 'Campaign', 'campaign']);
            $qSourceCol = leads_ml_qualify_ml($map, ['sourceName', 'SourceName']);
            $dashLeadsSourceFilterAvailable = ($qSourceCol !== null || $qCampaignCol !== null);
            if ($qId === null || $qLeadName === null || $qPhone === null || $qStatus === null) {
                throw new RuntimeException('Missing required leads columns');
            }

            $baseWhereMl = $branchScope['sql'];
            $branchBind = $branchScope['params'];
            $listFilterSql = '';
            $listFilterBind = [];

            if ($dashLeadsFStatus !== 'all') {
                $listFilterSql .= ' AND ' . $qStatus . ' = :list_f_status';
                $listFilterBind['list_f_status'] = (int) $dashLeadsFStatus;
            }
            if ($dashLeadsStatusIsFollowUp && $dashLeadsFFu !== 'all' && $qFollowupCol !== null) {
                $fuBounds = leads_followup_boundaries_utc($dashLeadsFFu, $dashLeadsFFuDate);
                if ($fuBounds !== null) {
                    $listFilterSql .= ' AND ' . $qFollowupCol . ' IS NOT NULL AND ' . $qFollowupCol . ' >= :list_fu_a AND ' . $qFollowupCol . ' <= :list_fu_b';
                    $listFilterBind['list_fu_a'] = $fuBounds[0];
                    $listFilterBind['list_fu_b'] = $fuBounds[1];
                }
            }
            if ($dashLeadsFSource === 'organic') {
                $organicParts = [];
                if ($qSourceCol !== null) {
                    $organicParts[] = 'LOWER(TRIM(IFNULL(' . $qSourceCol . ', \'\'))) = :list_f_source_organic';
                    $listFilterBind['list_f_source_organic'] = 'organic';
                }
                if ($qCampaignCol !== null) {
                    $organicParts[] = 'LOWER(TRIM(IFNULL(' . $qCampaignCol . ', \'\'))) = :list_f_source_organic_camp';
                    $listFilterBind['list_f_source_organic_camp'] = 'organic';
                }
                if ($organicParts !== []) {
                    $listFilterSql .= ' AND (' . implode(' OR ', $organicParts) . ')';
                }
            } elseif ($dashLeadsFSource === 'insta_fb' && $qSourceCol !== null) {
                $listFilterSql .= ' AND LOWER(TRIM(IFNULL(' . $qSourceCol . ', \'\'))) = :list_f_source_insta';
                $listFilterBind['list_f_source_insta'] = 'insta-fb';
            }
            if (!$dashLeadsFMonthIsAll && $qCreated !== null) {
                $listMonthBounds = leads_created_month_boundaries_utc($listMonthYear, $dashLeadsFMonthSel);
                if ($listMonthBounds !== null) {
                    $listFilterSql .= ' AND ' . $qCreated . ' >= :list_f_month_a AND ' . $qCreated . ' <= :list_f_month_b';
                    $listFilterBind['list_f_month_a'] = $listMonthBounds[0];
                    $listFilterBind['list_f_month_b'] = $listMonthBounds[1];
                }
            }
            $qMlBranchId = leads_ml_qualify_ml($map, ['branch_id', 'BranchId']);
            if (($userRoleId === ROLE_SUPERADMIN || $userRoleId === ROLE_ADMIN) && $dashLeadsFBranch !== 'all' && $qMlBranchId !== null) {
                $listFilterSql .= ' AND ' . $qMlBranchId . ' = :list_f_branch';
                $listFilterBind['list_f_branch'] = (int) $dashLeadsFBranch;
            }

            $countSql = 'SELECT COUNT(*) FROM ' . META_LEADS_TABLE_SQL . ' ml' . $baseWhereMl . $listFilterSql;
            $countStmt = db()->prepare($countSql);
            $countStmt->execute(array_merge($branchBind, $listFilterBind));
            $dashLeadsTotal = (int) ($countStmt->fetchColumn() ?: 0);
            $dashLeadsTotalPages = max(1, (int) ceil($dashLeadsTotal / $dashLeadsPerPage));
            $dashLeadsPage = min($dashLeadsPage, $dashLeadsTotalPages);
            $offset = ($dashLeadsPage - 1) * $dashLeadsPerPage;
            $orderBy = ($qCreated !== null) ? $qCreated : $qId;

            $listSel = [
                $qId . ' AS id',
                $qLeadName . ' AS lead_name',
                $qPhone . ' AS lead_phone_number',
                ($qCreated !== null ? $qCreated . ' AS Created_Datetime' : 'NULL AS Created_Datetime'),
                ($qBranchName !== null ? $qBranchName . ' AS branch_name' : 'NULL AS branch_name'),
                $qStatus . ' AS status',
                ($qSourceCol !== null ? $qSourceCol . ' AS sourceName' : 'NULL AS sourceName'),
                ($qCampaignCol !== null ? $qCampaignCol . ' AS Campaiign' : 'NULL AS Campaiign'),
            ];
            $dataSql = 'SELECT ' . implode(', ', $listSel) . '
                        FROM ' . META_LEADS_TABLE_SQL . ' ml' . $baseWhereMl . $listFilterSql . '
                        ORDER BY ' . $orderBy . ' DESC, ' . $qId . ' DESC
                        LIMIT ' . (int) $dashLeadsPerPage . ' OFFSET ' . (int) $offset;
            $dataStmt = db()->prepare($dataSql);
            $dataStmt->execute(array_merge($branchBind, $listFilterBind));
            $dashLeadsRows = $dataStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($dashLeadsRows as $ir => $lr) {
                $rsid = (int) ($lr['status'] ?? 0);
                $statusLabel = $dashLeadsStatusIdToLabel[$rsid] ?? ($rsid > 0 ? 'Status #' . $rsid : '—');
                $dashLeadsRows[$ir]['status_label'] = $statusLabel;
                $dashLeadsRows[$ir]['status_key'] = $dashLeadsStatusIdToKey[$rsid] ?? '';
                $dashLeadsRows[$ir]['status_with_source'] = leads_status_with_source(
                    $statusLabel,
                    isset($lr['sourceName']) ? (string) $lr['sourceName'] : null,
                    isset($lr['Campaiign']) ? (string) $lr['Campaiign'] : null
                );
            }
        } catch (Throwable $e) {
            error_log('AllureOne dashboard leads list failed: ' . $e->getMessage());
            $dashLeadsLoadError = 'Could not load leads data.';
            $dashLeadsRows = [];
        }
    }

    if ($dashLeadsPage > 1) {
        $dashLeadsListParams['lead_page'] = $dashLeadsPage;
    }
}

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/layout_start.php';
?>

<?php ob_start(); ?>
<details class="card<?= ($canReviewCancellations || ($canShowDashboardLeads && $selectedItemId <= 0)) ? ' card--spaced-top' : '' ?>" open>
    <summary class="card__head card__toggle">
        <span class="card__toggle-inner">
            <span>Invoice cancellation request</span>
            <span class="card__chevron" aria-hidden="true">▼</span>
        </span>
    </summary>
    <div class="card__body" style="padding:1.25rem">
        <?php if ($invoiceCancelFlash !== null): ?>
            <p class="alert alert--<?= ($invoiceCancelFlash['type'] ?? '') === 'ok' ? 'ok' : 'error' ?>" style="margin-top:0;margin-bottom:1rem"><?= e((string) ($invoiceCancelFlash['text'] ?? '')) ?></p>
        <?php endif; ?>
        <form id="invoice-search-form" class="form form--invoice-search" method="get" action="dashboard.php">
            <div class="form__row">
                <label for="invoice_no">Invoice number</label>
                <input id="invoice_no" name="invoice_no" type="text" maxlength="64" autocomplete="off"
                       placeholder="Enter invoice number"
                       title="Not allowed: quotes, %, &amp;, ( ), #, :, &lt; &gt;, ?, [ ]"
                       pattern="<?= e($invoice_input_pattern) ?>"
                       value="">
            </div>
            <div class="form__row form__row--submit">
                <button class="btn btn--primary" type="submit">Search</button>
            </div>
        </form>
        <p id="invoice-search-status" class="main__meta" style="margin-top:0.75rem;display:none" aria-live="polite"></p>
        <div id="invoice-search-results"></div>
    </div>
</details>
<?php $invoiceCancellationRequestMarkup = (string) ob_get_clean(); ?>

<?php if ($canDailySale): ?>
<?php
$dailySaleNowIst = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
$dailySaleTodayYmd = $dailySaleNowIst->format('Y-m-d');
$dailySaleDefaultYmd = $dailySaleTodayYmd;
// Before 12:00 IST (11:59 AM and earlier), default to previous day.
if ($dailySaleNowIst->format('H:i') < '12:00') {
    $dailySaleDefaultYmd = (clone $dailySaleNowIst)->modify('-1 day')->format('Y-m-d');
}
?>
<details class="card" id="daily-sale-card">
    <summary class="card__head card__toggle">
        <span class="card__toggle-inner">
            <span>Daily Sale</span>
            <span class="card__chevron" aria-hidden="true">▼</span>
        </span>
    </summary>
    <div class="card__body daily-sale-card-body">
        <div class="daily-sale-toolbar">
            <div class="daily-sale-date-row">
                <label for="daily-sale-date" class="daily-sale-date-label">Date</label>
                <input type="date" id="daily-sale-date" class="daily-sale-date-input" value="<?= e($dailySaleDefaultYmd) ?>" max="<?= e($dailySaleTodayYmd) ?>">
                <button type="button" class="btn btn--primary daily-sale-view-btn" id="daily-sale-view" title="View">
                    <svg class="daily-sale-view-icon" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path fill="currentColor" d="M12 5c-7 0-10 7-10 7s3 7 10 7 10-7 10-7-3-7-10-7zm0 12a5 5 0 1 1 0-10 5 5 0 0 1 0 10zm0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/>
                    </svg>
                    <span>View</span>
                </button>
            </div>
        </div>
        <div id="daily-sale-status" class="daily-sale-status" aria-live="polite"></div>
        <div class="table-wrap" id="daily-sale-table-wrap" hidden>
            <table class="data" id="daily-sale-table">
                <thead>
                    <tr>
                        <th>Branch</th>
                        <th>Total Sale (₹)</th>
                        <th>Membership (₹)</th>
                        <th>Services (₹)</th>
                    </tr>
                </thead>
                <tbody id="daily-sale-body"></tbody>
            </table>
        </div>
        <div id="daily-sale-month-view" hidden>
            <div class="daily-sale-month-toolbar">
                <button type="button" class="btn btn--ghost" id="daily-sale-month-back">← Back</button>
                <strong id="daily-sale-month-heading" class="daily-sale-month-heading">Monthly sale</strong>
            </div>
            <div class="table-wrap" id="daily-sale-month-table-wrap">
                <table class="data" id="daily-sale-month-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Total Sale (₹)</th>
                            <th>Membership (₹)</th>
                            <th>Services (₹)</th>
                        </tr>
                    </thead>
                    <tbody id="daily-sale-month-body"></tbody>
                </table>
            </div>
        </div>
    </div>
</details>
<style>
.daily-sale-card-body {
    padding: 0.85rem 0.65rem 1rem;
}
.daily-sale-toolbar {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
    margin: 0 0 0.75rem;
}
.daily-sale-date-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}
.daily-sale-date-label {
    font-size: 0.9rem;
    color: #475569;
    margin: 0;
}
.daily-sale-date-input {
    padding: 0.4rem 0.55rem;
    border: 1px solid var(--border, #d0d7de);
    border-radius: 6px;
    font: inherit;
    min-width: 10.5rem;
}
.daily-sale-view-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}
.daily-sale-view-icon {
    display: block;
}
.daily-sale-status {
    display: none;
    align-items: center;
    gap: 0.55rem;
    margin: 0 0 0.85rem;
    min-height: 1.75rem;
    color: #334155;
    font-size: 0.9rem;
}
.daily-sale-status.is-visible {
    display: flex;
}
.daily-sale-spinner {
    display: inline-block;
    width: 22px;
    height: 22px;
    border: 3px solid #c9d8ea;
    border-top-color: #2f5f90;
    border-radius: 50%;
    animation: dailySaleSpin 0.8s linear infinite;
    flex: 0 0 auto;
}
@keyframes dailySaleSpin {
    to { transform: rotate(360deg); }
}
#daily-sale-table-wrap,
#daily-sale-month-table-wrap {
    overflow-x: auto;
    max-width: 100%;
    margin-left: -0.2rem;
}
#daily-sale-table,
#daily-sale-month-table {
    width: 100%;
    border-collapse: collapse;
}
#daily-sale-table th,
#daily-sale-table td,
#daily-sale-month-table th,
#daily-sale-month-table td {
    white-space: nowrap;
    padding: 0.35rem 0.45rem;
    font-size: 0.88rem;
}
#daily-sale-table th:first-child,
#daily-sale-table td:first-child,
#daily-sale-month-table th:first-child,
#daily-sale-month-table td:first-child {
    padding-left: 0.35rem;
}
#daily-sale-table th,
#daily-sale-month-table th {
    letter-spacing: 0.02em;
}
.daily-sale-month-toolbar {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
    margin: 0 0 0.75rem;
}
.daily-sale-month-heading {
    font-size: 0.95rem;
    color: #1e293b;
}
</style>
<?php endif; ?>

<?php if ($canReviewCancellations): ?>
<?php
$cancellationReviewOpen = count($pendingCancellationRows) > 0
    || $selectedReviewRow !== null
    || $invoiceReviewFlash !== null;
?>
<details class="card<?= $canDailySale ? ' card--spaced-top' : '' ?>"<?= $cancellationReviewOpen ? ' open' : '' ?>>
    <summary class="card__head card__toggle">
        <span class="card__toggle-inner">
            <span>Cancellation Review</span>
            <span class="card__chevron" aria-hidden="true">▼</span>
        </span>
    </summary>
    <div class="card__body" style="padding:1.25rem">
        <?php if ($invoiceReviewFlash !== null): ?>
            <p class="alert alert--<?= ($invoiceReviewFlash['type'] ?? '') === 'ok' ? 'ok' : 'error' ?>" style="margin-top:0;margin-bottom:1rem"><?= e((string) ($invoiceReviewFlash['text'] ?? '')) ?></p>
        <?php endif; ?>
        <?php if (count($pendingCancellationRows) === 0): ?>
            <p class="empty" style="margin:0">No pending cancellation requests.</p>
        <?php else: ?>
            <?php if ($selectedReviewRow === null): ?>
                <div class="table-wrap" id="cancellation-review-list">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>Branch name</th>
                                <th>Invoice number</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingCancellationRows as $row): ?>
                                <tr>
                                    <td><?= e((string) ($row['branch_name'] ?? '')) ?></td>
                                    <td>
                                        <a class="link--underlined" href="dashboard.php?review=<?= (int) ($row['id'] ?? 0) ?>#cancellation-review-list">
                                            <?= e((string) ($row['invoice_number'] ?? '')) ?>
                                        </a>
                                    </td>
                                    <td><?= e((string) ($row['invoice_amount'] ?? '')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="invoice-detail" style="margin-top:1rem;padding:1rem;border:1px solid var(--border);border-radius:8px">
                    <table class="data">
                        <tbody>
                            <tr><th>Invoice number</th><td><?= e((string) ($selectedReviewRow['invoice_number'] ?? '')) ?></td></tr>
                            <tr><th>Branch</th><td><?= e((string) ($selectedReviewRow['branch_name'] ?? '')) ?></td></tr>
                            <tr><th>Invoice date</th><td><?= e((string) ($selectedReviewRow['invoice_date'] ?? '')) ?></td></tr>
                            <tr><th>Client name</th><td><?= e((string) ($selectedReviewRow['client_name'] ?? '')) ?></td></tr>
                            <tr><th>Invoice amount</th><td><?= e((string) ($selectedReviewRow['invoice_amount'] ?? '')) ?></td></tr>
                            <tr><th>Invoice status</th><td><?= e((string) ($selectedReviewRow['invoice_status'] ?? '')) ?></td></tr>
                            <tr><th>Cancellation reason</th><td><?= e((string) ($selectedReviewRow['cancellation_remark'] ?? '')) ?></td></tr>
                            <tr><th>Request user</th><td><?= e((string) ($selectedReviewRow['request_user_name'] ?? '')) ?> (ID: <?= (int) ($selectedReviewRow['request_user_id'] ?? 0) ?>)</td></tr>
                            <tr><th>Request date</th><td><?= e(allureone_format_datetime_ist((string) ($selectedReviewRow['cancellation_request_date'] ?? ''))) ?></td></tr>
                        </tbody>
                    </table>
                    <?php if (!empty($selectedReviewRow['is_live_cancelled'])): ?>
                        <div class="alert alert--warn" style="margin-top:0.75rem;margin-bottom:0">
                            Invoice is already cancelled in Dingg. Approve/Reject actions are hidden.
                        </div>
                        <div style="display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap;margin-top:0.75rem">
                            <a class="btn btn--ghost" href="dashboard.php#cancellation-review-list">Back to list</a>
                        </div>
                    <?php else: ?>
                        <form method="post" action="dashboard.php" style="margin-top:0.75rem"
                              onsubmit="return confirm(this.dataset.confirmText || 'Are you sure?');">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="invoice_review_id" value="<?= (int) ($selectedReviewRow['id'] ?? 0) ?>">
                            <div class="form__row" style="margin-bottom:0.5rem">
                                <label for="admin_remark_<?= (int) ($selectedReviewRow['id'] ?? 0) ?>">Admin Remark <span class="required-mark" aria-hidden="true">*</span></label>
                                <textarea id="admin_remark_<?= (int) ($selectedReviewRow['id'] ?? 0) ?>" name="admin_remark" maxlength="100" rows="3"
                                          required aria-required="true"
                                          placeholder="Enter admin remark (required, max 100 characters)"
                                          style="width:100%;height:80px;box-sizing:border-box;resize:vertical"></textarea>
                            </div>
                            <div style="display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap">
                                <button type="submit" name="invoice_review_action" value="approve" class="btn btn--primary"
                                        onclick="this.form.dataset.confirmText = this.getAttribute('data-confirm-text');"
                                        data-confirm-text="Are you sure you want to approve cancellation?">Approve Cancellation</button>
                                <button type="submit" name="invoice_review_action" value="reject" class="btn btn--danger"
                                        onclick="this.form.dataset.confirmText = this.getAttribute('data-confirm-text');"
                                        data-confirm-text="Are you sure you want to reject cancellation?">Reject Cancellation</button>
                                <a class="btn btn--ghost" href="dashboard.php#cancellation-review-list">Back to list</a>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</details>
<?php endif; ?>

<?php if ($canShowDashboardLeads && $selectedItemId <= 0): ?>
<div id="dashboard-leads-section" class="card<?= ($canDailySale || $canReviewCancellations) ? ' card--spaced-top' : '' ?>">
    <div class="card__head" style="display:flex;align-items:center;justify-content:space-between;gap:0.75rem;flex-wrap:wrap">
        <span>Leads</span>
        <a class="btn btn--ghost" href="leads.php?<?= e(http_build_query($dashLeadsListParams)) ?>">Open Leads</a>
    </div>
    <div class="card__body">
        <div id="dash-leads-detail-view" style="display:none" aria-live="polite"></div>
        <div id="dash-leads-list-view">
        <?php if ($dashLeadsLoadError !== ''): ?>
            <p class="alert alert--error" style="margin:1rem 1.25rem"><?= e($dashLeadsLoadError) ?></p>
        <?php else: ?>
            <p class="main__meta main__meta--mobile-visible leads-summary">Total leads received: <span class="leads-summary__count"><?= (int) $dashLeadsTotal ?></span></p>
            <form method="get" action="dashboard.php" class="leads-filters">
                <?php if (($userRoleId === ROLE_SUPERADMIN || $userRoleId === ROLE_ADMIN) && $dashLeadsBranchOptions !== []): ?>
                <div class="form__row">
                    <label for="dash_f_branch">Branch</label>
                    <select id="dash_f_branch" name="f_branch">
                        <option value="all"<?= $dashLeadsFBranch === 'all' ? ' selected' : '' ?>>All</option>
                        <?php foreach ($dashLeadsBranchOptions as $branchFilterId => $branchFilterLabel): ?>
                            <option value="<?= e((string) $branchFilterId) ?>"<?= $dashLeadsFBranch === (string) $branchFilterId ? ' selected' : '' ?>><?= e($branchFilterLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="form__row">
                    <label for="dash_f_status">Status</label>
                    <select id="dash_f_status" name="f_status">
                        <option value="all"<?= $dashLeadsFStatus === 'all' ? ' selected' : '' ?>>All</option>
                        <?php foreach ($dashLeadsStatusOptions as $stOpt): ?>
                            <option value="<?= (int) ($stOpt['id'] ?? 0) ?>"<?= $dashLeadsFStatus !== 'all' && (int) $dashLeadsFStatus === (int) ($stOpt['id'] ?? 0) ? ' selected' : '' ?>><?= e((string) ($stOpt['label'] ?? '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($dashLeadsSourceFilterAvailable): ?>
                <div class="form__row">
                    <label for="dash_f_source">Source</label>
                    <select id="dash_f_source" name="f_source">
                        <option value="all"<?= $dashLeadsFSource === 'all' ? ' selected' : '' ?>>All</option>
                        <?php foreach ($dashLeadsSourceFilterOptions as $srcSlug => $srcLabel): ?>
                        <option value="<?= e($srcSlug) ?>"<?= $dashLeadsFSource === $srcSlug ? ' selected' : '' ?>><?= e($srcLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="form__row form__row--month">
                    <label for="dash_f_month">Month</label>
                    <select id="dash_f_month" name="f_month"
                            data-cur-month="<?= (int) $dashLeadsCurMonth ?>"
                            data-cur-year="<?= (int) $dashLeadsCurYear ?>">
                        <option value="all"<?= $dashLeadsFMonthIsAll ? ' selected' : '' ?>>All</option>
                        <?php foreach ($dashLeadsMonthNames as $mi => $label): ?>
                            <option value="<?= $mi ?>"<?= !$dashLeadsFMonthIsAll && $dashLeadsFMonthSel === $mi ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($dashLeadsFollowUpStatusId !== null && $dashLeadsFollowUpStatusId > 0): ?>
                <div id="dash_leads_filter_fu_wrap" class="leads-filter-fu-inner" style="display:<?= $dashLeadsStatusIsFollowUp ? 'flex' : 'none' ?>;" data-follow-up-status-id="<?= (int) $dashLeadsFollowUpStatusId ?>">
                    <div class="form__row">
                        <label for="dash_f_fu">Follow-up date range</label>
                        <select id="dash_f_fu" name="f_fu">
                            <option value="all"<?= $dashLeadsFFu === 'all' ? ' selected' : '' ?>>All</option>
                            <option value="today"<?= $dashLeadsFFu === 'today' ? ' selected' : '' ?>>Today</option>
                            <option value="tomorrow"<?= $dashLeadsFFu === 'tomorrow' ? ' selected' : '' ?>>Tomorrow</option>
                            <option value="week"<?= $dashLeadsFFu === 'week' ? ' selected' : '' ?>>This week</option>
                            <option value="month"<?= $dashLeadsFFu === 'month' ? ' selected' : '' ?>>This month</option>
                            <option value="custom"<?= $dashLeadsFFu === 'custom' ? ' selected' : '' ?>>Custom</option>
                        </select>
                    </div>
                    <div class="form__row" id="dash_leads_fu_custom_wrap"<?= $dashLeadsStatusIsFollowUp && $dashLeadsFFu === 'custom' ? '' : ' style="display:none"' ?>>
                        <label for="dash_f_fu_date">Follow-up date</label>
                        <input type="date" id="dash_f_fu_date" name="f_fu_date" value="<?= e($dashLeadsFFuDate) ?>">
                    </div>
                </div>
                <?php endif; ?>
                <button type="submit" class="btn btn--primary">Apply</button>
                <span id="dash_leads_month_hint" class="leads-month-hint" style="font-size:.9rem;color:var(--muted, #64748b);align-self:center">showing data of <?= e($dashLeadsMonthLabel) ?></span>
            </form>
            <script>
            (function () {
                var fu = document.getElementById('dash_f_fu');
                var wrapCustom = document.getElementById('dash_leads_fu_custom_wrap');
                var fuRow = document.getElementById('dash_leads_filter_fu_wrap');
                var st = document.getElementById('dash_f_status');
                var monthEl = document.getElementById('dash_f_month');
                var monthHint = document.getElementById('dash_leads_month_hint');
                var monthNames = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

                function updateMonthHint() {
                    if (!monthEl || !monthHint) return;
                    var raw = String(monthEl.value || '');
                    if (raw === 'all') {
                        monthHint.textContent = 'showing data of all months';
                        return;
                    }
                    var m = parseInt(raw, 10);
                    var curM = parseInt(String(monthEl.getAttribute('data-cur-month') || '0'), 10);
                    var curY = parseInt(String(monthEl.getAttribute('data-cur-year') || '0'), 10);
                    if (!(m >= 1 && m <= 12) || !(curM >= 1 && curM <= 12) || !(curY > 0)) return;
                    var y = m > curM ? (curY - 1) : curY;
                    monthHint.textContent = 'showing data of ' + monthNames[m - 1] + ' ' + y;
                }

                function toggleCustom() {
                    if (!fu || !wrapCustom) return;
                    wrapCustom.style.display = (fu.value === 'custom') ? '' : 'none';
                }

                function syncFuRow() {
                    if (!fuRow || !st || !fu) return;
                    var fid = parseInt(String(fuRow.getAttribute('data-follow-up-status-id') || '0'), 10);
                    if (!(fid > 0)) {
                        fuRow.style.display = 'none';
                        return;
                    }
                    var showRow = String(st.value) !== 'all' && parseInt(String(st.value), 10) === fid;
                    fuRow.style.display = showRow ? 'flex' : 'none';
                    if (!showRow) {
                        fu.value = 'all';
                        wrapCustom = document.getElementById('dash_leads_fu_custom_wrap');
                        if (wrapCustom) wrapCustom.style.display = 'none';
                        var dt = document.getElementById('dash_f_fu_date');
                        if (dt) dt.value = '';
                    }
                    toggleCustom();
                }

                if (fu && wrapCustom) {
                    fu.addEventListener('change', toggleCustom);
                    toggleCustom();
                }
                if (st && fuRow) {
                    st.addEventListener('change', syncFuRow);
                    syncFuRow();
                }
                if (monthEl) {
                    monthEl.addEventListener('change', updateMonthHint);
                    updateMonthHint();
                }
            })();
            </script>
            <?php if ($dashLeadsRows === []): ?>
                <p class="empty">No leads found.</p>
            <?php else: ?>
                <div class="table-wrap table-wrap--leads-mobile">
                    <?php $dashMetaLeadsLocClass = ($userRoleId === ROLE_SUPERADMIN || $userRoleId === ROLE_ADMIN) ? ' data--meta-leads--with-loc' : ''; ?>
                    <table class="data data--meta-leads<?= $dashMetaLeadsLocClass ?>">
                        <thead>
                            <tr>
                                <?php if ($userRoleId === ROLE_SUPERADMIN || $userRoleId === ROLE_ADMIN): ?>
                                    <th class="lead-list-col lead-list-col--loc">Location</th>
                                <?php endif; ?>
                                <th class="lead-list-col lead-list-col--name">Name</th>
                                <th class="lead-list-col lead-list-col--phone">Number</th>
                                <th class="lead-list-col lead-list-col--status">Status</th>
                                <th class="lead-list-col lead-list-col--date">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dashLeadsRows as $row):
                                $cellPhone = (string) ($row['lead_phone_number'] ?? '');
                                $cellWa = leads_whatsapp_chat_url($cellPhone);
                                $leadDetailParams = $dashLeadsListParams;
                                unset($leadDetailParams['lead_page']);
                                $leadDetailParams['id'] = (int) ($row['id'] ?? 0);
                                ?>
                                <tr>
                                    <?php if ($userRoleId === ROLE_SUPERADMIN || $userRoleId === ROLE_ADMIN): ?>
                                        <td class="lead-list-col lead-list-col--loc" data-label="Location"><?= e((string) ($row['branch_name'] ?? '')) ?></td>
                                    <?php endif; ?>
                                    <td class="lead-list-col lead-list-col--name" data-label="Name"><a class="link--underlined js-dash-lead-open" href="leads.php?<?= e(http_build_query($leadDetailParams)) ?>" data-lead-id="<?= (int) ($row['id'] ?? 0) ?>"><?= e((string) ($row['lead_name'] ?? '')) ?></a></td>
                                    <td class="lead-list-col lead-list-col--phone" data-label="Number">
                                        <?php if ($cellWa !== null): ?>
                                            <a class="link--underlined" href="<?= e($cellWa) ?>" target="_blank" rel="noopener noreferrer"><?= e($cellPhone) ?></a>
                                        <?php elseif ($cellPhone !== ''): ?>
                                            <?= e($cellPhone) ?>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <?php $rowStatusKey = strtolower(trim((string) ($row['status_key'] ?? ''))); ?>
                                    <td class="lead-list-col lead-list-col--status<?= $rowStatusKey === 'converted' ? ' lead-status--converted' : '' ?>" data-label="Status"><?= e((string) ($row['status_with_source'] ?? $row['status_label'] ?? '—')) ?></td>
                                    <td class="lead-list-col lead-list-col--date" data-label="Date">
                                        <span class="lead-list-date lead-list-date--full"><?= e(leads_format_date_ist_dm((string) ($row['Created_Datetime'] ?? ''))) ?></span>
                                        <span class="lead-list-date lead-list-date--short"><?= e(leads_format_date_ist_dd_mmm((string) ($row['Created_Datetime'] ?? ''))) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($dashLeadsTotal > $dashLeadsPerPage): ?>
                    <nav class="leads-pagination" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem 0.85rem;padding:1rem 1.25rem 1.15rem;margin:0;justify-content:center">
                        <?php if ($dashLeadsPage > 1): ?>
                            <a class="btn btn--ghost" href="dashboard.php?<?= e(http_build_query(array_merge($dashLeadsListParams, ['lead_page' => $dashLeadsPage - 1]))) ?>">Previous</a>
                        <?php endif; ?>
                        <span style="font-size:.9rem;color:var(--muted, #64748b)">Page <?= (int) $dashLeadsPage ?> of <?= (int) $dashLeadsTotalPages ?></span>
                        <?php if ($dashLeadsPage < $dashLeadsTotalPages): ?>
                            <a class="btn btn--ghost" href="dashboard.php?<?= e(http_build_query(array_merge($dashLeadsListParams, ['lead_page' => $dashLeadsPage + 1]))) ?>">Next</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
        </div>
        <script>
        (function () {
            var section = document.getElementById('dashboard-leads-section');
            if (!section) return;
            var listView = document.getElementById('dash-leads-list-view');
            var detailView = document.getElementById('dash-leads-detail-view');
            if (!listView || !detailView) return;

            function showList() {
                detailView.style.display = 'none';
                detailView.innerHTML = '';
                listView.style.display = '';
                if (history.state && history.state.dashLead) {
                    history.replaceState(null, '', window.location.pathname + window.location.search);
                }
            }

            function bindDetailUi() {
                var statusEl = document.getElementById('dash_lead_status');
                var followupWrap = document.getElementById('dash_followup_wrap');
                var followupEl = document.getElementById('dash_followup_datetime');
                var amountWrap = document.getElementById('dash_amount_wrap');
                var amountEl = document.getElementById('dash_amount');
                var form = document.getElementById('dash-lead-detail-form');

                if (statusEl && followupWrap && amountWrap) {
                    function selectedStatusKey() {
                        var selectedOpt = statusEl.options[statusEl.selectedIndex];
                        return selectedOpt ? String(selectedOpt.getAttribute('data-status-key') || '').toLowerCase() : '';
                    }
                    function followUpTomorrow4PmIstValue() {
                        var todayStr = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });
                        var tm = /^(\d{4})-(\d{2})-(\d{2})$/.exec(todayStr);
                        if (!tm) return '';
                        var y = parseInt(tm[1], 10), mo = parseInt(tm[2], 10), da = parseInt(tm[3], 10);
                        var next = new Date(Date.UTC(y, mo - 1, da + 1));
                        function pad2(n) { return n < 10 ? '0' + n : String(n); }
                        return next.getUTCFullYear() + '-' + pad2(next.getUTCMonth() + 1) + '-' + pad2(next.getUTCDate()) + 'T16:00';
                    }
                    var prevStatusKey = selectedStatusKey();
                    function sync(fromUserChange) {
                        var statusKey = selectedStatusKey();
                        if (fromUserChange && followupEl && statusKey === 'follow_up' && prevStatusKey !== 'follow_up') {
                            followupEl.value = followUpTomorrow4PmIstValue();
                        }
                        followupWrap.style.display = (statusKey === 'follow_up') ? '' : 'none';
                        var isConverted = (statusKey === 'converted');
                        amountWrap.style.display = isConverted ? '' : 'none';
                        if (amountEl) amountEl.disabled = !isConverted;
                        prevStatusKey = statusKey;
                    }
                    statusEl.addEventListener('change', function () { sync(true); });
                    sync(false);
                }

                if (form) {
                    form.addEventListener('submit', function (e) {
                        e.preventDefault();
                        var fd = new FormData(form);
                        fd.append('save_lead', '1');
                        detailView.setAttribute('aria-busy', 'true');
                        fetch(form.getAttribute('action') || 'dashboard_lead_detail.php', {
                            method: 'POST',
                            body: fd,
                            credentials: 'same-origin',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                        }).then(function (r) { return r.json(); }).then(function (data) {
                            detailView.removeAttribute('aria-busy');
                            if (!data || typeof data.html !== 'string') {
                                detailView.innerHTML = '<p class="alert alert--error" style="margin:1rem 1.25rem">Could not save lead.</p><p style="padding:0 1.25rem 1.25rem;margin:0"><button type="button" class="btn btn--ghost js-dash-lead-back">Back</button></p>';
                                return;
                            }
                            detailView.innerHTML = data.html;
                            bindDetailUi();
                        }).catch(function () {
                            detailView.removeAttribute('aria-busy');
                            detailView.innerHTML = '<p class="alert alert--error" style="margin:1rem 1.25rem">Could not save lead.</p><p style="padding:0 1.25rem 1.25rem;margin:0"><button type="button" class="btn btn--ghost js-dash-lead-back">Back</button></p>';
                        });
                    });
                }
            }

            function openLead(id, push) {
                id = parseInt(String(id || '0'), 10);
                if (!(id > 0)) return;
                detailView.innerHTML = '<p class="main__meta" style="margin:1rem 1.25rem">Loading…</p>';
                detailView.style.display = '';
                listView.style.display = 'none';
                detailView.setAttribute('aria-busy', 'true');
                if (push !== false) {
                    history.pushState({ dashLead: id }, '', '#lead-' + id);
                }
                fetch('dashboard_lead_detail.php?id=' + encodeURIComponent(String(id)), {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                }).then(function (r) { return r.json(); }).then(function (data) {
                    detailView.removeAttribute('aria-busy');
                    if (!data || typeof data.html !== 'string') {
                        detailView.innerHTML = '<p class="alert alert--error" style="margin:1rem 1.25rem">Could not load lead.</p><p style="padding:0 1.25rem 1.25rem;margin:0"><button type="button" class="btn btn--ghost js-dash-lead-back">Back</button></p>';
                        return;
                    }
                    detailView.innerHTML = data.html;
                    bindDetailUi();
                    try { section.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (e) {}
                }).catch(function () {
                    detailView.removeAttribute('aria-busy');
                    detailView.innerHTML = '<p class="alert alert--error" style="margin:1rem 1.25rem">Could not load lead.</p><p style="padding:0 1.25rem 1.25rem;margin:0"><button type="button" class="btn btn--ghost js-dash-lead-back">Back</button></p>';
                });
            }

            section.addEventListener('click', function (e) {
                var openLink = e.target.closest('.js-dash-lead-open');
                if (openLink) {
                    e.preventDefault();
                    openLead(openLink.getAttribute('data-lead-id'), true);
                    return;
                }
                var backBtn = e.target.closest('.js-dash-lead-back');
                if (backBtn) {
                    e.preventDefault();
                    showList();
                    try { section.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (err) {}
                }
            });

            window.addEventListener('popstate', function () {
                if (history.state && history.state.dashLead) {
                    openLead(history.state.dashLead, false);
                } else if (detailView.style.display !== 'none') {
                    showList();
                }
            });

            var hashMatch = /^#lead-(\d+)$/.exec(String(window.location.hash || ''));
            if (hashMatch) {
                openLead(hashMatch[1], false);
            }
        })();
        </script>
    </div>
</div>
<?php endif; ?>

<?php if ($selectedItemId <= 0 && $canShowInvoiceCancellationRequest): ?>
<?= $invoiceCancellationRequestMarkup ?>
<?php endif; ?>

<details class="card card--spaced-top" open>
    <summary class="card__head card__toggle">
        <span class="card__toggle-inner">
            <span>Gift cards</span>
            <span class="card__chevron" aria-hidden="true">▼</span>
        </span>
    </summary>
    <div class="card__body">
        <?php if ($selectedItemId > 0): ?>
            <?php if ($giftDetail === null): ?>
                <p class="empty">Gift details not found.</p>
                <p style="padding:0 1.25rem 1.25rem;margin:0"><a class="btn btn--ghost" href="dashboard.php">Back</a></p>
            <?php else: ?>
                <div style="padding:1.25rem">
                    <p style="margin-top:0"><a class="btn btn--ghost" href="dashboard.php">Back</a></p>
                    <table class="data">
                        <tbody>
                            <tr>
                                <th>Order ID</th>
                                <td>
                                    <?= (int) ($giftDetail['order_id'] ?? 0) ?>
                                    <a class="link--underlined" href="gift_card_download.php?gift=<?= (int) ($giftDetail['order_item_id'] ?? 0) ?>" target="_blank" rel="noopener noreferrer" style="margin-left:0.65rem">Download PDF</a>
                                </td>
                            </tr>
                            <tr><th>Gift Code</th><td><?= e(extract_gift_code((string) ($giftDetail['gift_card_code'] ?? ''))) ?></td></tr>
                            <tr><th>Recipient Name</th><td><?= e((string) ($giftDetail['recipient_name'] ?? '')) ?></td></tr>
                            <tr><th>Recipient Mobile</th><td><?= e((string) ($giftDetail['recipient_mobile'] ?? '')) ?></td></tr>
                            <tr><th>Recipient Email</th><td><?= e((string) ($giftDetail['recipient_email'] ?? '')) ?></td></tr>
                            <tr><th>Message</th><td><?= e((string) ($giftDetail['message'] ?? '')) ?></td></tr>
                            <tr><th>Buyer Name</th><td><?= e((string) ($giftDetail['sender_name'] ?? '')) ?></td></tr>
                            <tr><th>Buyer Phone</th><td><?= e((string) ($giftDetail['buyer_phone'] ?? '')) ?></td></tr>
                            <tr><th>Location</th><td><?= e((string) ($giftDetail['location'] ?? '')) ?></td></tr>
                            <tr><th>Razorpay Transaction</th><td>
                                <?php $rzpTxn = trim((string) ($giftDetail['transaction_id'] ?? '')); ?>
                                <?= e($rzpTxn) ?>
                                <?php if ($rzpTxn !== ''): ?>
                                    <button type="button" class="btn btn--ghost js-rzp-check-status"
                                            data-payment-id="<?= e($rzpTxn) ?>"
                                            style="margin-left:0.5rem;padding:0.35rem 0.7rem">Check Status</button>
                                <?php endif; ?>
                            </td></tr>
                            <tr><th>Amount</th><td><?= e(format_amount($giftDetail['amount'] ?? null)) ?></td></tr>
                            <tr><th>Order Date</th><td><?= e(format_purchase_date($giftDetail['post_date'] ?? null)) ?></td></tr>
                        </tbody>
                    </table>
                    <p style="margin-top:0.75rem;margin-bottom:0"><a class="btn btn--ghost" href="dashboard.php">Back</a></p>
                </div>
            <?php endif; ?>
        <?php elseif (count($giftRows) === 0): ?>
            <p class="empty">No gift cards yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data data--dashboard-gift-codes">
                    <thead>
                        <tr>
                            <th>Location</th>
                            <th>Buyer name</th>
                            <th>Amount</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($giftRows as $gr): ?>
                            <tr>
                                <td><?= e((string) ($gr['location'] ?? '')) ?></td>
                                <td>
                                    <a class="link--underlined" href="dashboard.php?gift=<?= (int) ($gr['order_item_id'] ?? 0) ?>">
                                        <?= e((string) ($gr['sender_name'] ?? '')) ?>
                                    </a>
                                </td>
                                <td><?= e(format_amount($gr['amount'] ?? null)) ?></td>
                                <td><?= e(format_purchase_date($gr['post_date'] ?? null)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="main__meta" style="padding:0 1.25rem 1rem;margin:0">(Showing latest 5 sale data.)</p>
        <?php endif; ?>
    </div>
</details>

<div id="rzp-status-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:2000;align-items:center;justify-content:center;padding:1rem">
    <div style="background:#fff;border-radius:10px;max-width:640px;width:100%;max-height:80vh;overflow:auto;border:1px solid #d6dde6">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:0.8rem 1rem;border-bottom:1px solid #d6dde6">
            <strong>Razorpay Payment Status</strong>
            <button type="button" id="rzp-status-close" class="btn btn--ghost" style="padding:0.3rem 0.65rem">Close</button>
        </div>
        <div id="rzp-status-content" style="padding:1rem"></div>
    </div>
</div>

<script>
(function () {
    var el = document.getElementById('invoice_no');
    if (el) {
        el.addEventListener('input', function () {
            this.value = this.value.replace(/['"%&()#:<>?\[\]]/g, '');
        });
    }

    var lsKey = <?= json_encode(ALLUREONE_LS_DINGG_BEARER) ?>;
    var csrf = <?= json_encode(csrf_token()) ?>;
    var form = document.getElementById('invoice-search-form');
    var out = document.getElementById('invoice-search-results');
    var statusEl = document.getElementById('invoice-search-status');
    var termEl = el;

    function escapeHtml(s) {
        var d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    if (form && out) {
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var term = termEl ? String(termEl.value || '').trim() : '';
            if (!term) {
                out.innerHTML = '<p class="alert alert--error" style="margin-top:1rem;margin-bottom:0">Please enter an invoice number.</p>';
                return;
            }
            if (statusEl) {
                statusEl.style.display = '';
                statusEl.textContent = 'Searching…';
            }
            out.innerHTML = '';
            fetch('invoice_search_api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ term: term, _csrf: csrf }),
                credentials: 'same-origin'
            })
                .then(function (r) {
                    return r.text().then(function (text) {
                        var j = null;
                        try {
                            j = JSON.parse(text);
                        } catch (e) {}
                        return { httpOk: r.ok, j: j, raw: text };
                    });
                })
                .then(function (x) {
                    if (statusEl) {
                        statusEl.style.display = 'none';
                        statusEl.textContent = '';
                    }
                    if (!x.j || x.j.ok !== true) {
                        var msg = (x.j && x.j.error) ? String(x.j.error) : 'Could not search invoices.';
                        var det = (x.j && x.j.error_detail) ? String(x.j.error_detail) : '';
                        var logoutHint =
                            x.j && x.j.auth_expired
                                ? ' <a class="link--underlined" href="logout.php">Log out</a>'
                                : '';
                        out.innerHTML =
                            '<p class="alert alert--error" style="margin-top:1rem;margin-bottom:0">' +
                            escapeHtml(msg) +
                            logoutHint +
                            '</p>' +
                            (det !== ''
                                ? '<p class="main__meta" style="margin-top:0.5rem;font-size:0.85rem">' + escapeHtml(det) + '</p>'
                                : '');
                        return;
                    }
                    out.innerHTML = x.j.html || '';
                })
                .catch(function () {
                    if (statusEl) {
                        statusEl.style.display = 'none';
                        statusEl.textContent = '';
                    }
                    out.innerHTML = '<p class="alert alert--error" style="margin-top:1rem;margin-bottom:0">Network error.</p>';
                });
        });

        out.addEventListener('click', function (ev) {
            var t = ev.target;
            if (t && t.classList && t.classList.contains('invoice-search-reset')) {
                out.innerHTML = '';
                if (termEl) termEl.value = '';
            }
        });

        out.addEventListener(
            'submit',
            function (ev) {
                var f = ev.target;
                if (f && f.classList && f.classList.contains('invoice-cancel-form')) {
                    if (ev.defaultPrevented) {
                        return;
                    }
                    if (f.dataset.submitting === '1') {
                        ev.preventDefault();
                        return;
                    }
                    f.dataset.submitting = '1';

                    var inp = f.querySelector('.invoice-cancel-dingg-bearer');
                    if (inp) {
                        try {
                            inp.value = localStorage.getItem(lsKey) || '';
                        } catch (err) {}
                    }
                    var submitBtn = f.querySelector('.invoice-cancel-submit');
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        submitBtn.textContent = 'Submitting...';
                    }
                }
            },
            false
        );
    }

    var rzpModal = document.getElementById('rzp-status-modal');
    var rzpClose = document.getElementById('rzp-status-close');
    var rzpContent = document.getElementById('rzp-status-content');

    function showRzpModal(html) {
        if (!rzpModal || !rzpContent) return;
        rzpContent.innerHTML = html;
        rzpModal.style.display = 'flex';
    }

    function hideRzpModal() {
        if (!rzpModal || !rzpContent) return;
        rzpModal.style.display = 'none';
        rzpContent.innerHTML = '';
    }

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = String(s || '');
        return d.innerHTML;
    }

    if (rzpClose) {
        rzpClose.addEventListener('click', hideRzpModal);
    }
    if (rzpModal) {
        rzpModal.addEventListener('click', function (ev) {
            if (ev.target === rzpModal) hideRzpModal();
        });
    }

    document.addEventListener('click', function (ev) {
        var t = ev.target;
        if (!(t && t.classList && t.classList.contains('js-rzp-check-status'))) {
            return;
        }
        var paymentId = String(t.getAttribute('data-payment-id') || '').trim();
        if (!paymentId) return;
        t.disabled = true;
        var oldText = t.textContent;
        t.textContent = 'Checking...';

        fetch('razorpay_payment_status_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ payment_id: paymentId, _csrf: csrf })
        })
            .then(function (r) {
                return r.text().then(function (text) {
                    var j = null;
                    try { j = JSON.parse(text); } catch (e) {}
                    return { j: j, raw: text };
                });
            })
            .then(function (j) {
                if (!j || !j.j || j.j.ok !== true || !j.j.data) {
                    var em = (j && j.j && j.j.error) ? j.j.error : '';
                    if (!em && j && j.raw) {
                        em = String(j.raw).trim().slice(0, 300);
                    }
                    if (!em) em = 'Could not fetch Razorpay status.';
                    showRzpModal('<p class="alert alert--error" style="margin:0">' + esc(em) + '</p>');
                    return;
                }
                var d = j.j.data;
                var statusHtml = esc(d.payment_status);
                if (String(d.payment_status || '').toLowerCase() === 'captured') {
                    statusHtml = '<span style="color:#166534;font-weight:600">Successful (captured)</span>';
                } else if (d.has_error) {
                    statusHtml = '<span style="color:#b91c1c;font-weight:600">' + esc(d.payment_status || 'error') + '</span>';
                }
                var rows =
                    '<table class="data"><tbody>' +
                    '<tr><th>Payment Id</th><td>' + esc(d.payment_id) + '</td></tr>' +
                    '<tr><th>Order Id</th><td>' + esc(d.order_id) + '</td></tr>' +
                    '<tr><th>Payment Status</th><td>' + statusHtml + '</td></tr>' +
                    '<tr><th>Amount</th><td>' + esc(d.amount) + '</td></tr>' +
                    '<tr><th>Contact</th><td>' + esc(d.contact) + '</td></tr>' +
                    '<tr><th>Email</th><td>' + esc(d.email) + '</td></tr>' +
                    '<tr><th>Payment Method</th><td>' + esc(d.payment_method) + '</td></tr>';
                if (d.has_error) {
                    rows +=
                        '<tr><th>Error</th><td>' + esc(d.error_description) + '</td></tr>' +
                        '<tr><th>Error Reason</th><td>' + esc(d.error_reason) + '</td></tr>' +
                        '<tr><th>Error Step</th><td>' + esc(d.error_step) + '</td></tr>';
                }
                rows += '</tbody></table>';
                showRzpModal(rows);
            })
            .catch(function () {
                showRzpModal('<p class="alert alert--error" style="margin:0">Network error while checking payment status.</p>');
            })
            .finally(function () {
                t.disabled = false;
                t.textContent = oldText;
            });
    });
})();
</script>
<?php if ($canDailySale): ?>
<script>
(function () {
    var card = document.getElementById('daily-sale-card');
    if (!card) {
        return;
    }
    var statusEl = document.getElementById('daily-sale-status');
    var wrapEl = document.getElementById('daily-sale-table-wrap');
    var bodyEl = document.getElementById('daily-sale-body');
    var dateEl = document.getElementById('daily-sale-date');
    var viewBtn = document.getElementById('daily-sale-view');
    var monthView = document.getElementById('daily-sale-month-view');
    var monthHeading = document.getElementById('daily-sale-month-heading');
    var monthBody = document.getElementById('daily-sale-month-body');
    var monthBack = document.getElementById('daily-sale-month-back');
    var dateRow = document.querySelector('.daily-sale-date-row');
    var apiUrl = <?= json_encode(allureone_url('daily_sale_api.php'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var loading = false;
    var monthLoading = false;
    var loadedDate = '';
    var viewMode = 'branch'; // branch | month
    var savedBranchHtml = '';

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = String(s == null ? '' : s);
        return d.innerHTML;
    }

    function selectedDate() {
        var v = dateEl ? String(dateEl.value || '').trim() : '';
        if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) {
            return '';
        }
        return v;
    }

    function formatAmount(val) {
        if (val === null || val === undefined || val === '') {
            return '—';
        }
        var n = Number(val);
        if (!isFinite(n)) {
            return '—';
        }
        return Math.round(n).toLocaleString('en-IN', { maximumFractionDigits: 0 });
    }

    function formatDisplayDate(ymd) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(String(ymd || ''))) {
            return String(ymd || '');
        }
        var parts = String(ymd).split('-');
        var d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
        if (isNaN(d.getTime())) {
            return String(ymd);
        }
        return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function setStatus(html, withSpinner) {
        if (!statusEl) {
            return;
        }
        if (!html) {
            statusEl.classList.remove('is-visible');
            statusEl.innerHTML = '';
            return;
        }
        statusEl.classList.add('is-visible');
        statusEl.innerHTML = (withSpinner ? '<span class="daily-sale-spinner" aria-hidden="true"></span>' : '') + '<span>' + html + '</span>';
    }

    function showBranchView() {
        viewMode = 'branch';
        if (monthView) {
            monthView.hidden = true;
        }
        if (dateRow) {
            dateRow.style.display = '';
        }
        if (wrapEl) {
            wrapEl.hidden = !(bodyEl && bodyEl.innerHTML);
        }
        if (bodyEl && savedBranchHtml) {
            bodyEl.innerHTML = savedBranchHtml;
            if (wrapEl) {
                wrapEl.hidden = false;
            }
        }
        setStatus('', false);
    }

    function showMonthView() {
        viewMode = 'month';
        if (wrapEl) {
            wrapEl.hidden = true;
        }
        if (dateRow) {
            dateRow.style.display = 'none';
        }
        if (monthView) {
            monthView.hidden = false;
        }
    }

    function hideTable() {
        if (bodyEl) {
            bodyEl.innerHTML = '';
        }
        if (wrapEl) {
            wrapEl.hidden = true;
        }
        if (monthBody) {
            monthBody.innerHTML = '';
        }
        if (monthView) {
            monthView.hidden = true;
        }
        if (dateRow) {
            dateRow.style.display = '';
        }
        savedBranchHtml = '';
        loadedDate = '';
        viewMode = 'branch';
        setStatus('', false);
    }

    function openMonthView(branchId, branchName) {
        var date = selectedDate();
        if (!date || !branchId) {
            return;
        }
        if (monthLoading || loading) {
            return;
        }
        if (bodyEl) {
            savedBranchHtml = bodyEl.innerHTML;
        }
        monthLoading = true;
        showMonthView();
        if (monthHeading) {
            monthHeading.textContent = String(branchName || 'Branch') + ' — monthly sale';
        }
        if (monthBody) {
            monthBody.innerHTML = '';
        }
        setStatus('Loading month sale…', true);

        fetchJson(apiUrl + '?action=month&branch_id=' + encodeURIComponent(String(branchId)) + '&date=' + encodeURIComponent(date))
            .then(function (j) {
                var rows = Array.isArray(j.rows) ? j.rows : [];
                var label = String(j.branch_name || branchName || 'Branch');
                var monthLabel = String(j.month_label || '');
                if (monthHeading) {
                    monthHeading.textContent = monthLabel ? (label + ' — ' + monthLabel) : (label + ' — monthly sale');
                }
                if (!monthBody) {
                    return;
                }
                if (rows.length === 0) {
                    monthBody.innerHTML = '<tr><td colspan="4">No sale data for this month.</td></tr>';
                    setStatus('', false);
                    return;
                }
                var html = '';
                var totalSale = 0;
                var totalMembership = 0;
                var totalServices = 0;
                var hasSale = false;
                var hasMembership = false;
                var hasServices = false;
                for (var i = 0; i < rows.length; i++) {
                    var row = rows[i] || {};
                    if (row.total_sale !== null && row.total_sale !== undefined && row.total_sale !== '') {
                        totalSale += Number(row.total_sale) || 0;
                        hasSale = true;
                    }
                    if (row.membership !== null && row.membership !== undefined && row.membership !== '') {
                        totalMembership += Number(row.membership) || 0;
                        hasMembership = true;
                    }
                    if (row.services !== null && row.services !== undefined && row.services !== '') {
                        totalServices += Number(row.services) || 0;
                        hasServices = true;
                    }
                    html += '<tr>' +
                        '<td>' + esc(formatDisplayDate(row.date)) + '</td>' +
                        '<td>' + esc(formatAmount(row.total_sale)) + '</td>' +
                        '<td>' + esc(formatAmount(row.membership)) + '</td>' +
                        '<td>' + esc(formatAmount(row.services)) + '</td>' +
                        '</tr>';
                }
                html += '<tr>' +
                    '<th scope="row">TOTAL</th>' +
                    '<th>' + esc(hasSale ? formatAmount(totalSale) : '—') + '</th>' +
                    '<th>' + esc(hasMembership ? formatAmount(totalMembership) : '—') + '</th>' +
                    '<th>' + esc(hasServices ? formatAmount(totalServices) : '—') + '</th>' +
                    '</tr>';
                monthBody.innerHTML = html;
                setStatus('', false);
            })
            .catch(function (err) {
                if (monthBody) {
                    monthBody.innerHTML = '';
                }
                setStatus(esc((err && err.message) ? String(err.message) : 'Could not load month sale.'), false);
            })
            .finally(function () {
                monthLoading = false;
            });
    }

    function appendRow(row) {
        if (!bodyEl) {
            return;
        }
        var branchId = Number(row.branch_id || 0);
        var branchName = String(row.branch_name || '');
        var nameCell = esc(branchName);
        if (branchId > 0) {
            nameCell = '<a href="#" class="link--underlined daily-sale-branch-link" data-branch-id="' + esc(String(branchId)) + '" data-branch-name="' + esc(branchName) + '">' + esc(branchName) + '</a>';
        }
        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td>' + nameCell + '</td>' +
            '<td>' + esc(formatAmount(row.total_sale)) + '</td>' +
            '<td>' + esc(formatAmount(row.membership)) + '</td>' +
            '<td>' + esc(formatAmount(row.services)) + '</td>';
        bodyEl.appendChild(tr);
        if (wrapEl && viewMode === 'branch') {
            wrapEl.hidden = false;
        }
    }

    function totalSaleSortValue(row) {
        if (!row || row.total_sale === null || row.total_sale === undefined || row.total_sale === '') {
            return null;
        }
        var n = Number(row.total_sale);
        return isFinite(n) ? n : null;
    }

    function sortDailySaleRowsByTotalDesc(rows) {
        return (rows || []).slice().sort(function (a, b) {
            var aVal = totalSaleSortValue(a);
            var bVal = totalSaleSortValue(b);
            if (aVal === null && bVal === null) {
                return String((a && a.branch_name) || '').localeCompare(String((b && b.branch_name) || ''));
            }
            if (aVal === null) {
                return 1;
            }
            if (bVal === null) {
                return -1;
            }
            if (bVal !== aVal) {
                return bVal - aVal;
            }
            return String((a && a.branch_name) || '').localeCompare(String((b && b.branch_name) || ''));
        });
    }

    function renderDailySaleRows(rows) {
        if (!bodyEl) {
            return;
        }
        bodyEl.innerHTML = '';
        var sorted = sortDailySaleRowsByTotalDesc(rows);
        for (var i = 0; i < sorted.length; i++) {
            appendRow(sorted[i] || {});
        }
    }

    function fetchJson(url) {
        return fetch(url, { credentials: 'same-origin' }).then(function (r) {
            return r.text().then(function (text) {
                var j = null;
                try {
                    j = text ? JSON.parse(text) : null;
                } catch (e) {
                    throw new Error('Invalid response' + (r.status ? ' (HTTP ' + r.status + ')' : ''));
                }
                if (!r.ok || !j || j.ok !== true) {
                    throw new Error((j && j.error) ? String(j.error) : ('Request failed' + (r.status ? ' (HTTP ' + r.status + ')' : '')));
                }
                return j;
            });
        });
    }

    function loadDailySale() {
        if (loading || monthLoading) {
            return;
        }
        var date = selectedDate();
        if (!date) {
            setStatus('Please select a date.', false);
            return;
        }
        loading = true;
        viewMode = 'branch';
        savedBranchHtml = '';
        if (viewBtn) {
            viewBtn.disabled = true;
        }
        if (bodyEl) {
            bodyEl.innerHTML = '';
        }
        if (wrapEl) {
            wrapEl.hidden = true;
        }
        if (monthView) {
            monthView.hidden = true;
        }
        if (dateRow) {
            dateRow.style.display = '';
        }
        if (monthBody) {
            monthBody.innerHTML = '';
        }
        setStatus('Loading branches…', true);

        fetchJson(apiUrl + '?action=branches&date=' + encodeURIComponent(date))
            .then(function (j) {
                var branches = Array.isArray(j.branches) ? j.branches : [];
                var fetchDate = j.date || date;
                if (branches.length === 0) {
                    setStatus('No branches to display.', false);
                    return Promise.resolve();
                }

                var i = 0;
                var loadedRows = [];
                function next() {
                    if (i >= branches.length) {
                        renderDailySaleRows(loadedRows);
                        setStatus('', false);
                        loadedDate = fetchDate;
                        if (bodyEl) {
                            savedBranchHtml = bodyEl.innerHTML;
                        }
                        return Promise.resolve();
                    }
                    var b = branches[i] || {};
                    var idx = i + 1;
                    i += 1;
                    setStatus('Loading ' + esc(String(idx)) + ' of ' + esc(String(branches.length)) + ': ' + esc(String(b.branch_name || '')), true);
                    var url = apiUrl + '?action=fetch&branch_id=' + encodeURIComponent(String(b.branch_id || '')) + '&date=' + encodeURIComponent(fetchDate);
                    return fetchJson(url).then(function (res) {
                        loadedRows.push(res.row || {
                            branch_id: b.branch_id || 0,
                            branch_name: b.branch_name || '',
                            total_sale: null,
                            services: null,
                            membership: null
                        });
                        return next();
                    }).catch(function () {
                        loadedRows.push({
                            branch_id: b.branch_id || 0,
                            branch_name: b.branch_name || '',
                            total_sale: null,
                            services: null,
                            membership: null
                        });
                        return next();
                    });
                }
                return next();
            })
            .catch(function (err) {
                setStatus(esc((err && err.message) ? String(err.message) : 'Could not load daily sale data.'), false);
            })
            .finally(function () {
                loading = false;
                if (viewBtn) {
                    viewBtn.disabled = false;
                }
            });
    }

    if (bodyEl) {
        bodyEl.addEventListener('click', function (e) {
            var t = e.target;
            if (!t || !t.closest) {
                return;
            }
            var link = t.closest('.daily-sale-branch-link');
            if (!link) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            openMonthView(Number(link.getAttribute('data-branch-id') || 0), link.getAttribute('data-branch-name') || '');
        });
    }
    if (monthBack) {
        monthBack.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            showBranchView();
        });
    }

    if (dateEl) {
        dateEl.addEventListener('change', function () {
            hideTable();
        });
        dateEl.addEventListener('input', function () {
            hideTable();
        });
    }
    if (viewBtn) {
        viewBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (!card.open) {
                card.open = true;
            }
            loadDailySale();
        });
    }
    card.addEventListener('toggle', function () {
        if (!card.open) {
            return;
        }
        var date = selectedDate();
        if (!date) {
            return;
        }
        if (viewMode === 'month') {
            return;
        }
        // First expand (or after date change): load selected date (yesterday before 12:00 IST, else today).
        if (loadedDate !== date && !loading) {
            loadDailySale();
        }
    });
})();
</script>
<?php endif; ?>
<?php
$invoiceReviewApiDebug = $GLOBALS['allureone_review_invoice_api_debug'] ?? null;
if (is_array($invoiceReviewApiDebug) && $selectedReviewRow !== null):
?>
<script>
console.log('Cancellation review invoice API response', <?= json_encode($invoiceReviewApiDebug, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>);
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
