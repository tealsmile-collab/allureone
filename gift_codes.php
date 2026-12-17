<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/gift_helpers.php';
require_login();
require_not_franchise_officer_role();
require_not_hr_manager_role();

$user = current_user();
$userRoleId = (int) ($user['role_id'] ?? 0);
$userBranchId = (int) ($user['branch_id'] ?? 0);
$canGiftMonthlySummaryAll = in_array($userRoleId, [ROLE_SUPERADMIN, ROLE_ADMIN, ROLE_ACCOUNTS], true);
$canUndoDinggMovement = in_array($userRoleId, [ROLE_SUPERADMIN, ROLE_ADMIN], true);
$canGiftMonthlySummaryManager = ($userRoleId === ROLE_MANAGER || $userRoleId === ROLE_BRANCH_OWNER);
$showGiftMonthlySummary = $canGiftMonthlySummaryAll || $canGiftMonthlySummaryManager;
$summaryNowIst = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
$summaryCurYear = (int) $summaryNowIst->format('Y');
$summaryCurMonth = (int) $summaryNowIst->format('n');
$summaryYear = isset($_GET['summary_y']) ? (int) $_GET['summary_y'] : $summaryCurYear;
$summaryMonth = isset($_GET['summary_m']) ? (int) $_GET['summary_m'] : $summaryCurMonth;
if ($summaryYear < 2000 || $summaryYear > 2100) {
    $summaryYear = $summaryCurYear;
}
if ($summaryMonth < 1 || $summaryMonth > 12) {
    $summaryMonth = $summaryCurMonth;
}
$selectedItemId = isset($_GET['gift']) ? (int) $_GET['gift'] : 0;
$exportExcel = isset($_GET['export']) && trim((string) $_GET['export']) === 'excel';
if ($exportExcel) {
    $selectedItemId = 0;
}
$listPerPage = 20;
$listPage = max(1, (int) ($_GET['page'] ?? 1));
$listTotal = 0;
$listTotalPages = 1;
$filterLocation = isset($_GET['location']) ? trim((string) $_GET['location']) : '';
$filterValidity = isset($_GET['validity']) ? trim((string) $_GET['validity']) : 'all';
if (!in_array($filterValidity, ['all', 'active', 'expired', 'redeemed'], true)) {
    $filterValidity = 'all';
}
$branchLocality = '';
/** @var array<int, string> branch id => locality label */
$redeemedLocationBranches = [];
if ($userBranchId > 0) {
    try {
        $mainPdo = db();
        $bs = $mainPdo->prepare('SELECT locality FROM allureone_branch WHERE id = :id AND isActive = 1 LIMIT 1');
        $bs->execute(['id' => $userBranchId]);
        $branchRow = $bs->fetch();
        if ($branchRow !== false) {
            $branchLocality = trim((string) ($branchRow['locality'] ?? ''));
        }
    } catch (PDOException $e) {
        error_log('AllureOne gift_codes branch lookup: ' . $e->getMessage());
    }
}
try {
    $mainPdo = db();
    $rls = $mainPdo->query(
        'SELECT id, locality
         FROM allureone_branch
         WHERE isActive = 1
           AND locality IS NOT NULL
           AND TRIM(locality) <> \'\'
         ORDER BY locality ASC, id ASC'
    );
    foreach ($rls->fetchAll(PDO::FETCH_ASSOC) as $rlRow) {
        $branchId = (int) ($rlRow['id'] ?? 0);
        $loc = trim((string) ($rlRow['locality'] ?? ''));
        if ($branchId > 0 && $loc !== '') {
            $redeemedLocationBranches[$branchId] = $loc;
        }
    }
} catch (PDOException $e) {
    error_log('AllureOne gift_codes redeemed location options lookup: ' . $e->getMessage());
}

$giftRows = [];
$giftDetail = null;
$markRedeemedFlash = null;
$showMarkRedeemedDinggPopup = false;
$giftDebug = [
    'selected_item_id' => $selectedItemId,
    'branch_locality' => $branchLocality,
    'filter_by_locality' => gift_cards_filter_by_branch_locality_enabled(),
];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_redeemed'])) {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        $markRedeemedFlash = ['type' => 'error', 'text' => 'Invalid session. Please refresh and try again.'];
    } else {
        $markItemId = isset($_POST['mark_item_id']) ? (int) $_POST['mark_item_id'] : 0;
        $redeemedLocation = trim((string) ($_POST['redeemed_location'] ?? ''));
        if ((function_exists('mb_strlen') ? mb_strlen($redeemedLocation) : strlen($redeemedLocation)) > 255) {
            $redeemedLocation = substr($redeemedLocation, 0, 255);
        }
        if ($markItemId <= 0) {
            $markRedeemedFlash = ['type' => 'error', 'text' => 'Invalid gift selected.'];
        } elseif ($redeemedLocation === '') {
            $markRedeemedFlash = ['type' => 'error', 'text' => 'Select a redeemed location.'];
        } else {
            $syncItemData = gift_fetch_order_item_for_dingg_sync($markItemId);
            if ($syncItemData === null) {
                $markRedeemedFlash = ['type' => 'error', 'text' => 'Could not load gift code for Dingg sync.'];
            } else {
                $giftCodePriceForSync = gift_compute_code_price((int) round((float) ($syncItemData['amount'] ?? 0)));
                $dinggSync = gift_run_dingg_sync_for_redeem(
                    $redeemedLocation,
                    (string) ($syncItemData['gift_code'] ?? ''),
                    $giftCodePriceForSync
                );
                if (!($dinggSync['ok'] ?? false)) {
                    $markRedeemedFlash = ['type' => 'error', 'text' => (string) ($dinggSync['error'] ?? 'Dingg sync failed.')];
                } else {
            try {
                $pdoMark = wp_db();
                $wpPrefixMark = wp_table_prefix();
                $orderLookupSql = "SELECT oi.order_id
                    FROM wp_woocommerce_order_items oi
                    WHERE oi.order_item_id = :item_id
                      AND oi.order_item_type = 'line_item'
                      AND EXISTS (
                        SELECT 1
                        FROM wp_woocommerce_order_itemmeta oim
                        WHERE oim.order_item_id = oi.order_item_id
                          AND oim.meta_key = '_ywgc_gift_card_code'
                      )
                    LIMIT 1";
                $orderLookupSql = str_replace('wp_', $wpPrefixMark, $orderLookupSql);
                $lookupStmt = $pdoMark->prepare($orderLookupSql);
                $lookupStmt->execute(['item_id' => $markItemId]);
                $orderIdToMark = (int) ($lookupStmt->fetchColumn() ?: 0);
                if ($orderIdToMark <= 0) {
                    $markRedeemedFlash = ['type' => 'error', 'text' => 'Gift order not found.'];
                } else {
                    $updateSql = "UPDATE wp_posts
                        SET post_status = 'wc-completed'
                        WHERE ID = :order_id";
                    $updateSql = str_replace('wp_', $wpPrefixMark, $updateSql);
                    $updateStmt = $pdoMark->prepare($updateSql);
                    $updateStmt->execute(['order_id' => $orderIdToMark]);

                    $updateBalanceSql = "UPDATE wp_postmeta
                        SET meta_value = '0'
                        WHERE post_id IN (
                            SELECT post_id
                            FROM wp_postmeta
                            WHERE meta_key = '_ywgc_order_id'
                              AND meta_value = :order_id_meta
                        )
                          AND meta_key = '_ywgc_balance_total'";
                    $updateBalanceSql = str_replace('wp_', $wpPrefixMark, $updateBalanceSql);
                    $updateBalanceStmt = $pdoMark->prepare($updateBalanceSql);
                    $updateBalanceStmt->execute(['order_id_meta' => (string) $orderIdToMark]);

                    if ($redeemedLocation !== '') {
                        $currLocSql = "SELECT meta_value
                            FROM wp_postmeta
                            WHERE post_id = :order_id
                              AND meta_key IN ('billing_location', '_billing_location')
                            ORDER BY CASE meta_key WHEN 'billing_location' THEN 0 ELSE 1 END
                            LIMIT 1";
                        $currLocSql = str_replace('wp_', $wpPrefixMark, $currLocSql);
                        $currLocStmt = $pdoMark->prepare($currLocSql);
                        $currLocStmt->execute(['order_id' => $orderIdToMark]);
                        $currentLoc = trim((string) ($currLocStmt->fetchColumn() ?: ''));

                        if (strcasecmp($currentLoc, $redeemedLocation) !== 0) {
                            $updateLocSql = "UPDATE wp_postmeta
                                SET meta_value = :redeemed_location
                                WHERE post_id = :order_id
                                  AND meta_key IN ('_billing_location', 'billing_location')";
                            $updateLocSql = str_replace('wp_', $wpPrefixMark, $updateLocSql);
                            $updateLocStmt = $pdoMark->prepare($updateLocSql);
                            $updateLocStmt->execute([
                                'redeemed_location' => $redeemedLocation,
                                'order_id' => $orderIdToMark,
                            ]);
                        }
                    }

                    $flashText = 'Gift code marked as Redeemed.';
                    $dinggMessages = $dinggSync['messages'] ?? [];
                    if (is_array($dinggMessages) && $dinggMessages !== []) {
                        $flashText .= ' ' . implode(' ', $dinggMessages);
                    }
                    $markRedeemedFlash = ['type' => 'ok', 'text' => $flashText];
                    $showMarkRedeemedDinggPopup = true;
                    $selectedItemId = $markItemId;
                }
            } catch (PDOException $e) {
                error_log('AllureOne gift_codes mark redeemed failed: ' . $e->getMessage());
                $markRedeemedFlash = ['type' => 'error', 'text' => 'Could not mark gift as Redeemed.'];
            }
                }
            }
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['undo_dingg_movement'])) {
    if (!$canUndoDinggMovement) {
        $markRedeemedFlash = ['type' => 'error', 'text' => 'Access denied.'];
    } elseif (!csrf_validate($_POST['_csrf'] ?? null)) {
        $markRedeemedFlash = ['type' => 'error', 'text' => 'Invalid session. Please refresh and try again.'];
    } else {
        $undoItemId = isset($_POST['mark_item_id']) ? (int) $_POST['mark_item_id'] : 0;
        if ($undoItemId <= 0) {
            $markRedeemedFlash = ['type' => 'error', 'text' => 'Invalid gift selected.'];
        } else {
            try {
                $pdoUndo = wp_db();
                $wpPrefixUndo = wp_table_prefix();
                $undoLookupSql = "SELECT oi.order_id,
                        REPLACE(p.post_status, 'wc-', '') AS order_status,
                        (
                            SELECT pm.meta_value
                            FROM wp_postmeta pm
                            WHERE pm.post_id = oi.order_id
                              AND pm.meta_key IN ('billing_location', '_billing_location')
                            ORDER BY CASE pm.meta_key WHEN 'billing_location' THEN 0 ELSE 1 END
                            LIMIT 1
                        ) AS location,
                        (
                            SELECT oim.meta_value
                            FROM wp_woocommerce_order_itemmeta oim
                            WHERE oim.order_item_id = oi.order_item_id
                              AND oim.meta_key = '_ywgc_gift_card_code'
                            LIMIT 1
                        ) AS gift_card_code
                    FROM wp_woocommerce_order_items oi
                    JOIN wp_posts p ON p.ID = oi.order_id
                    WHERE oi.order_item_id = :item_id
                      AND oi.order_item_type = 'line_item'
                    LIMIT 1";
                $undoLookupSql = str_replace('wp_', $wpPrefixUndo, $undoLookupSql);
                $undoLookup = $pdoUndo->prepare($undoLookupSql);
                $undoLookup->execute(['item_id' => $undoItemId]);
                $undoRow = $undoLookup->fetch(PDO::FETCH_ASSOC);
                $undoOrderId = is_array($undoRow) ? (int) ($undoRow['order_id'] ?? 0) : 0;
                $undoStatus = is_array($undoRow) ? strtolower(trim((string) ($undoRow['order_status'] ?? ''))) : '';
                $undoLocation = is_array($undoRow) ? trim((string) ($undoRow['location'] ?? '')) : '';
                $undoCode = is_array($undoRow) ? extract_gift_code((string) ($undoRow['gift_card_code'] ?? '')) : '';
                if ($undoOrderId <= 0 || $undoCode === '') {
                    $markRedeemedFlash = ['type' => 'error', 'text' => 'Gift order not found.'];
                } elseif ($undoStatus !== 'completed') {
                    $markRedeemedFlash = ['type' => 'error', 'text' => 'This gift code has not been moved to Dingg.'];
                } else {
                    $undoBranchId = gift_branch_id_from_locality($undoLocation);
                    $undoSession = $undoBranchId > 0 ? gift_branch_session_key($undoBranchId) : '';
                    if ($undoSession === '') {
                        $markRedeemedFlash = ['type' => 'error', 'text' => 'Dingg session key is not configured for this gift location.'];
                    } else {
                        $foundCard = gift_find_dingg_gift_card_by_code($undoSession, $undoCode);
                        if (!($foundCard['ok'] ?? false)) {
                            $markRedeemedFlash = ['type' => 'error', 'text' => (string) ($foundCard['error'] ?? 'Could not load gift cards from Dingg.')];
                        } elseif ((int) ($foundCard['id'] ?? 0) <= 0) {
                            $reopenSql = "UPDATE {$wpPrefixUndo}posts
                                SET post_status = 'wc-processing'
                                WHERE ID = :order_id
                                  AND post_status = 'wc-completed'";
                            $reopenStmt = $pdoUndo->prepare($reopenSql);
                            $reopenStmt->execute(['order_id' => $undoOrderId]);
                            $markRedeemedFlash = ['type' => 'ok', 'text' => 'Gift code was not found in Dingg. Order status set to processing.'];
                            $selectedItemId = $undoItemId;
                        } elseif ($foundCard['used'] ?? false) {
                            $markRedeemedFlash = ['type' => 'error', 'text' => 'This gift card has already been used in Dingg and was not removed.'];
                        } else {
                            $deleted = gift_delete_dingg_gift_codes($undoSession, [(int) $foundCard['id']]);
                            if (!($deleted['ok'] ?? false)) {
                                $markRedeemedFlash = ['type' => 'error', 'text' => (string) ($deleted['error'] ?? 'Could not delete the gift card from Dingg.')];
                            } else {
                                $restored = gift_restore_woocommerce_after_dingg_undo($undoOrderId);
                                if (!($restored['ok'] ?? false)) {
                                    $markRedeemedFlash = ['type' => 'error', 'text' => (string) ($restored['error'] ?? 'Gift code was removed from Dingg, but the WooCommerce order could not be restored.')];
                                } else {
                                    $markRedeemedFlash = ['type' => 'ok', 'text' => 'Dingg movement undone. The gift code was removed from Dingg.'];
                                }
                                $selectedItemId = $undoItemId;
                            }
                        }
                    }
                }
                if ($markRedeemedFlash !== null && $selectedItemId <= 0) {
                    $selectedItemId = $undoItemId;
                }
            } catch (PDOException $e) {
                error_log('AllureOne gift_codes undo Dingg movement failed: ' . $e->getMessage());
                $markRedeemedFlash = ['type' => 'error', 'text' => 'Could not undo the Dingg movement.'];
                $selectedItemId = $undoItemId;
            }
        }
    }
}
try {
    $pdo = wp_db();
    $wpPrefix = wp_table_prefix();
    $giftDebug['wp_prefix'] = $wpPrefix;
    $cfg = require __DIR__ . '/config.php';
    $giftDebug['wp_db_host'] = (string) (($cfg['wordpress_db']['host'] ?? ''));
    $giftDebug['wp_db_name'] = (string) (($cfg['wordpress_db']['database'] ?? ''));
    $baseFromWhere = "FROM wp_woocommerce_order_items oi
        JOIN wp_woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
        JOIN wp_posts p ON p.ID = oi.order_id
        LEFT JOIN wp_postmeta pm ON p.ID = pm.post_id
        WHERE oi.order_item_type = 'line_item'
          AND oi.order_item_id IN (
              SELECT order_item_id
              FROM wp_woocommerce_order_itemmeta
              WHERE meta_key = '_ywgc_gift_card_code'
          )";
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
        " . $baseFromWhere;
    $baseFromWhere = str_replace('wp_', $wpPrefix, $baseFromWhere);
    $baseSelect = str_replace('wp_', $wpPrefix, $baseSelect);

    $baseParams = [];
    $listFromWhere = $baseFromWhere;
    $listSelect = $baseSelect;
    $listParams = [];
    $locationFilterValue = $filterLocation;
    if ($locationFilterValue === '' && $branchLocality !== '' && gift_cards_filter_by_branch_locality_enabled()) {
        $locationFilterValue = $branchLocality;
    }
    if ($locationFilterValue !== '') {
        $locationSql = "
          AND EXISTS (
              SELECT 1
              FROM wp_postmeta pmf
              WHERE pmf.post_id = oi.order_id
                AND pmf.meta_key = 'billing_location'
                AND LOWER(TRIM(pmf.meta_value)) = LOWER(TRIM(:filter_location))
          )";
        $listFromWhere .= $locationSql;
        $listSelect .= $locationSql;
        $listParams['filter_location'] = $locationFilterValue;
    }
    if ($filterValidity === 'active' || $filterValidity === 'expired' || $filterValidity === 'redeemed') {
        if ($filterValidity === 'redeemed') {
            $validitySql = "
          AND p.post_status = 'wc-completed'";
        } elseif ($filterValidity === 'active') {
            $validitySql = "
          AND DATE_ADD(DATE(p.post_date), INTERVAL " . GIFT_CARD_VALIDITY_MONTHS . " MONTH) >= :gift_validity_today
          AND p.post_status <> 'wc-completed'";
        } else {
            $validitySql = "
          AND DATE_ADD(DATE(p.post_date), INTERVAL " . GIFT_CARD_VALIDITY_MONTHS . " MONTH) < :gift_validity_today
          AND p.post_status <> 'wc-completed'";
        }
        $listFromWhere .= $validitySql;
        $listSelect .= $validitySql;
        if ($filterValidity !== 'redeemed') {
            $listParams['gift_validity_today'] = gift_card_validity_today_ymd();
        }
    }
    $listFromWhere = str_replace('wp_', $wpPrefix, $listFromWhere);
    $listSelect = str_replace('wp_', $wpPrefix, $listSelect);
    $giftDebug['base_params'] = $listParams;
    $giftDebug['filter_location'] = $filterLocation;
    $giftDebug['filter_validity'] = $filterValidity;

    if ($selectedItemId > 0) {
        $detailSql = $baseSelect . "
          AND oi.order_item_id = :item_id
        GROUP BY oi.order_item_id, oi.order_id, p.post_date, p.post_status
        ORDER BY p.post_date DESC
        LIMIT 1";
        $stmt = $pdo->prepare($detailSql);
        $detailParams = ['item_id' => $selectedItemId];
        $giftDebug['mode'] = 'detail';
        $giftDebug['sql'] = $detailSql;
        $giftDebug['params'] = $detailParams;
        $stmt->execute($detailParams);
        $giftDetail = $stmt->fetch() ?: null;
        $giftDebug['detail_found'] = $giftDetail !== null;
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
        if ($exportExcel) {
            set_time_limit(300);
            $exportSql = $listSelect . "
            GROUP BY oi.order_item_id, oi.order_id, p.post_date, p.post_status
            ORDER BY p.post_date DESC";
            $exportStmt = $pdo->prepare($exportSql);
            $exportStmt->execute($listParams);
            $exportRows = $exportStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $filename = 'gift-codes-' . date('Y-m-d') . '.csv';
            header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');

            $out = fopen('php://output', 'wb');
            if ($out === false) {
                http_response_code(500);
                echo 'Could not start export.';
                exit;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Order ID',
                'Gift Code',
                'Recipient Name',
                'Recipient Mobile',
                'Recipient Email',
                'Message',
                'Buyer Name',
                'Buyer Phone',
                'Location',
                'Order Status',
                'Razorpay Transaction',
                'Amount',
                'Order Date',
                'Expiry Date',
                'Redeemed Location',
            ], ',', '"', '\\');

            foreach ($exportRows as $er) {
                $orderStatusRaw = strtolower(trim((string) ($er['order_status'] ?? '')));
                $orderStatusDisplay = $orderStatusRaw === 'completed'
                    ? 'Redeemed'
                    : (string) ($er['order_status'] ?? '');
                $location = trim((string) ($er['location'] ?? ''));
                $rzpTxn = trim((string) ($er['transaction_id'] ?? ''));
                if ($rzpTxn === '') {
                    $rzpTxn = trim((string) ($er['razorpay_payment_id'] ?? ''));
                }
                $amountRaw = $er['amount'] ?? null;
                $amountExport = ($amountRaw === null || $amountRaw === '')
                    ? '0.00'
                    : number_format((float) $amountRaw, 2, '.', '');

                fputcsv($out, [
                    (int) ($er['order_id'] ?? 0),
                    extract_gift_code((string) ($er['gift_card_code'] ?? '')),
                    (string) ($er['recipient_name'] ?? ''),
                    (string) ($er['recipient_mobile'] ?? ''),
                    extract_email_value((string) ($er['recipient_email'] ?? '')),
                    (string) ($er['message'] ?? ''),
                    (string) ($er['sender_name'] ?? ''),
                    (string) ($er['buyer_phone'] ?? ''),
                    $location,
                    $orderStatusDisplay,
                    $rzpTxn,
                    $amountExport,
                    format_purchase_date($er['post_date'] ?? null),
                    gift_card_expiry_date_display($er['post_date'] ?? null),
                    $location,
                ], ',', '"', '\\');
            }
            fclose($out);
            exit;
        }

        $countSql = "SELECT COUNT(*)
            FROM (
                SELECT oi.order_item_id
                " . $listFromWhere . "
                GROUP BY oi.order_item_id
            ) t";
        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute($listParams);
        $listTotal = (int) ($countStmt->fetchColumn() ?: 0);
        $listTotalPages = max(1, (int) ceil($listTotal / $listPerPage));
        $listPage = min($listPage, $listTotalPages);
        $offset = ($listPage - 1) * $listPerPage;

        $listSql = $listSelect . "
            GROUP BY oi.order_item_id, oi.order_id, p.post_date, p.post_status
            ORDER BY p.post_date DESC
            LIMIT " . $listPerPage . " OFFSET " . $offset;
        $stmt = $pdo->prepare($listSql);
        $giftDebug['mode'] = 'list';
        $giftDebug['sql'] = $listSql;
        $giftDebug['params'] = $listParams;
        $giftDebug['list_total'] = $listTotal;
        $giftDebug['list_page'] = $listPage;
        $giftDebug['list_total_pages'] = $listTotalPages;
        $stmt->execute($listParams);
        $giftRows = $stmt->fetchAll();
        $giftDebug['row_count'] = count($giftRows);
    }
} catch (PDOException $e) {
    error_log('AllureOne gift_codes WP DB: ' . $e->getMessage());
    $giftDebug['error'] = [
        'message' => $e->getMessage(),
        'code' => $e->getCode(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ];
}

$giftMonthlySummary = [
    'rows' => [],
    'grand_total' => 0.0,
    'sale_count' => 0,
    'month_label' => '',
];
$giftMonthlySummaryError = '';
if ($showGiftMonthlySummary) {
    $summaryLocationFilter = null;
    if ($canGiftMonthlySummaryManager && !$canGiftMonthlySummaryAll) {
        if ($branchLocality === '') {
            $giftMonthlySummaryError = 'No branch linked to your account.';
        } else {
            $summaryLocationFilter = $branchLocality;
        }
    }
    if ($giftMonthlySummaryError === '') {
        $giftMonthlySummary = gift_fetch_monthly_location_summary($summaryYear, $summaryMonth, $summaryLocationFilter);
    }
}

$pageTitle = 'Gift Card Sale';
$activeNav = 'gift_codes';
$listQueryBase = [];
if ($filterLocation !== '') {
    $listQueryBase['location'] = $filterLocation;
}
if ($filterValidity !== 'all') {
    $listQueryBase['validity'] = $filterValidity;
}
if ($listPage > 1) {
    $listQueryBase['page'] = $listPage;
}
if ($showGiftMonthlySummary && ($summaryYear !== $summaryCurYear || $summaryMonth !== $summaryCurMonth)) {
    $listQueryBase['summary_y'] = $summaryYear;
    $listQueryBase['summary_m'] = $summaryMonth;
}
$filterLocationSelected = $filterLocation;
if ($filterLocationSelected === '' && $branchLocality !== '' && gift_cards_filter_by_branch_locality_enabled()) {
    $filterLocationSelected = $branchLocality;
}
$giftListBackHref = 'gift_codes.php' . ($listQueryBase !== [] ? '?' . http_build_query($listQueryBase) : '');
$giftDetailHref = static function (int $itemId) use ($listQueryBase): string {
    return 'gift_codes.php?' . http_build_query(array_merge($listQueryBase, ['gift' => $itemId]));
};
require __DIR__ . '/includes/layout_start.php';
?>

<?php if ($showGiftMonthlySummary): ?>
<details class="card" id="gift-monthly-summary-card" open style="margin-bottom:1.5rem">
    <summary class="card__head card__toggle">
        <span class="card__toggle-inner">
            <span>Monthly Gift Card Summary</span>
            <span class="card__chevron" aria-hidden="true">?</span>
        </span>
    </summary>
    <div class="card__body gift-monthly-summary-body">
        <form method="get" action="gift_codes.php" class="form form--inline-sales-period gift-monthly-summary-form">
            <?php if ($filterLocation !== ''): ?>
                <input type="hidden" name="location" value="<?= e($filterLocation) ?>">
            <?php endif; ?>
            <?php if ($filterValidity !== 'all'): ?>
                <input type="hidden" name="validity" value="<?= e($filterValidity) ?>">
            <?php endif; ?>
            <?php if ($listPage > 1): ?>
                <input type="hidden" name="page" value="<?= (int) $listPage ?>">
            <?php endif; ?>
            <div class="form__row form__row--month">
                <label for="gift_summary_m">Month</label>
                <select id="gift_summary_m" name="summary_m">
                    <?php
                    $summaryMonthNames = [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'];
                    foreach ($summaryMonthNames as $mi => $label) {
                        ?>
                        <option value="<?= $mi ?>"<?= $summaryMonth === $mi ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php
                    }
                    ?>
                </select>
            </div>
            <div class="form__row form__row--year">
                <label for="gift_summary_y">Year</label>
                <select id="gift_summary_y" name="summary_y">
                    <?php for ($yy = $summaryCurYear - 5; $yy <= $summaryCurYear + 1; $yy++): ?>
                        <option value="<?= $yy ?>"<?= $summaryYear === $yy ? ' selected' : '' ?>><?= $yy ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="form__row form__row--submit">
                <button class="btn btn--primary" type="submit">Apply</button>
            </div>
        </form>
        <?php if ($giftMonthlySummaryError !== ''): ?>
            <p class="empty" style="margin:0"><?= e($giftMonthlySummaryError) ?></p>
        <?php elseif (count($giftMonthlySummary['rows']) === 0): ?>
            <p class="empty" style="margin:0">No gift card sales for <?= e((string) ($giftMonthlySummary['month_label'] ?? '')) ?>.</p>
        <?php else: ?>
            <p class="main__meta gift-monthly-summary-meta">
                <?= e((string) ($giftMonthlySummary['month_label'] ?? '')) ?> ·
                Total sale: <strong><?= e(format_amount($giftMonthlySummary['grand_total'])) ?></strong>
                (<?= (int) ($giftMonthlySummary['sale_count'] ?? 0) ?> gift cards)
            </p>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Location</th>
                            <th>Gift cards</th>
                            <th>Total sale</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($giftMonthlySummary['rows'] as $summaryRow): ?>
                            <tr>
                                <td><?= e((string) ($summaryRow['location'] ?? '')) ?></td>
                                <td><?= (int) ($summaryRow['count'] ?? 0) ?></td>
                                <td><?= e(format_amount($summaryRow['total'] ?? 0)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</details>
<?php endif; ?>

<div class="card">
    <div class="card__head">
        <span>Recent gift codes</span>
    </div>
    <div class="card__body">
        <?php if ($selectedItemId <= 0): ?>
            <form method="get" action="gift_codes.php" class="form form--inline-sales-period" style="padding:1rem 1.25rem 0;display:flex;flex-wrap:wrap;gap:0.75rem 1rem;align-items:flex-end">
                <?php if ($showGiftMonthlySummary && ($summaryYear !== $summaryCurYear || $summaryMonth !== $summaryCurMonth)): ?>
                    <input type="hidden" name="summary_y" value="<?= (int) $summaryYear ?>">
                    <input type="hidden" name="summary_m" value="<?= (int) $summaryMonth ?>">
                <?php endif; ?>
                <div class="form__row" style="margin:0">
                    <label for="gift_filter_location">Location</label>
                    <select id="gift_filter_location" name="location" style="min-width:12rem">
                        <option value="">All locations</option>
                        <?php foreach ($redeemedLocationBranches as $locOpt): ?>
                            <option value="<?= e((string) $locOpt) ?>"<?= (strcasecmp($filterLocationSelected, (string) $locOpt) === 0) ? ' selected' : '' ?>><?= e((string) $locOpt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form__row" style="margin:0">
                    <label for="gift_filter_validity">Validity</label>
                    <select id="gift_filter_validity" name="validity" style="min-width:10rem">
                        <option value="all"<?= $filterValidity === 'all' ? ' selected' : '' ?>>All</option>
                        <option value="active"<?= $filterValidity === 'active' ? ' selected' : '' ?>>Active</option>
                        <option value="expired"<?= $filterValidity === 'expired' ? ' selected' : '' ?>>Expired</option>
                        <option value="redeemed"<?= $filterValidity === 'redeemed' ? ' selected' : '' ?>>Redeemed</option>
                    </select>
                </div>
                <div class="form__row form__row--submit" style="margin:0">
                    <button type="submit" class="btn btn--primary">Apply</button>
                    <?php
                    $giftExportQuery = $listQueryBase;
                    unset($giftExportQuery['page']);
                    $giftExportQuery['export'] = 'excel';
                    ?>
                    <a class="btn btn--ghost" href="gift_codes.php?<?= e(http_build_query($giftExportQuery)) ?>">Export Excel</a>
                </div>
            </form>
        <?php endif; ?>
        <?php if ($selectedItemId > 0): ?>
            <?php if (is_array($markRedeemedFlash)): ?>
                <p class="alert alert--<?= ($markRedeemedFlash['type'] ?? '') === 'ok' ? 'ok' : 'error' ?>" style="margin:1rem 1.25rem 0"><?= e((string) ($markRedeemedFlash['text'] ?? '')) ?></p>
            <?php endif; ?>
            <?php if ($giftDetail === null): ?>
                <p class="empty">Gift details not found.</p>
                <p style="padding:0 1.25rem 1.25rem;margin:0"><a class="btn btn--ghost" href="<?= e($giftListBackHref) ?>">Back</a></p>
            <?php else: ?>
                <div style="padding:1.25rem">
                    <?php $detailOrderStatus = strtolower(trim((string) ($giftDetail['order_status'] ?? ''))); ?>
                    <div style="margin-top:0;margin-bottom:0.75rem;display:flex;align-items:center;gap:0.6rem;flex-wrap:wrap">
                        <?php if ($detailOrderStatus !== 'completed'): ?>
                            <form id="mark_redeemed_form" method="post" action="<?= e($giftDetailHref((int) ($giftDetail['order_item_id'] ?? 0))) ?>" style="margin:0">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="mark_item_id" value="<?= (int) ($giftDetail['order_item_id'] ?? 0) ?>">
                                <button type="submit" class="btn btn--primary" name="mark_redeemed" value="1" onclick="return confirm('Move this gift code to Dingg?');">Move to Dingg</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($detailOrderStatus === 'completed' && $canUndoDinggMovement): ?>
                            <form method="post" action="<?= e($giftDetailHref((int) ($giftDetail['order_item_id'] ?? 0))) ?>" style="margin:0">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="mark_item_id" value="<?= (int) ($giftDetail['order_item_id'] ?? 0) ?>">
                                <button type="submit" class="btn btn--ghost" name="undo_dingg_movement" value="1" onclick="return confirm('Undo Dingg movement and delete this gift card from Dingg?');">Undo Dingg Movement</button>
                            </form>
                        <?php endif; ?>
                        <a class="btn btn--ghost" href="<?= e($giftListBackHref) ?>">Back</a>
                    </div>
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
                            <tr>
                                <th>Order Status</th>
                                <td>
                                    <?php if ($detailOrderStatus === 'completed'): ?>
                                        <span class="gift-order-status--redeemed">Redeemed</span>
                                    <?php else: ?>
                                        <?= e((string) ($giftDetail['order_status'] ?? '—')) ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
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
                            <?php $giftDetailExpired = gift_card_is_expired($giftDetail['post_date'] ?? null); ?>
                            <tr><th>Expiry Date</th><td><span<?= $giftDetailExpired ? ' class="gift-expiry-date--passed"' : '' ?>><?= e(gift_card_expiry_date_display($giftDetail['post_date'] ?? null)) ?></span></td></tr>
                            <tr>
                                <th>Redeemed Location</th>
                                <td>
                                    <?php $selectedRedeemedLoc = trim((string) ($giftDetail['location'] ?? '')); ?>
                                    <select name="redeemed_location" id="redeemed_location" form="mark_redeemed_form" style="min-width:16rem;max-width:100%"<?= $detailOrderStatus === 'completed' ? ' disabled' : '' ?>>
                                        <option value="">Select location</option>
                                        <?php foreach ($redeemedLocationBranches as $redeemedBranchId => $rlOpt): ?>
                                            <?php $isSel = (strcasecmp($selectedRedeemedLoc, $rlOpt) === 0); ?>
                                            <option value="<?= e((string) $rlOpt) ?>" data-branch-id="<?= (int) $redeemedBranchId ?>"<?= $isSel ? ' selected' : '' ?>><?= e((string) $rlOpt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p style="margin-top:0.75rem;margin-bottom:0"><a class="btn btn--ghost" href="<?= e($giftListBackHref) ?>">Back</a></p>
                </div>
            <?php endif; ?>
        <?php elseif (count($giftRows) === 0): ?>
            <p class="empty">No gift cards yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data data--gift-codes">
                    <thead>
                        <tr>
                            <th>Gift code</th>
                            <th>Location</th>
                            <th>Buyer name</th>
                            <th>Amount</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($giftRows as $gr): ?>
                            <?php
                            $itemId = (int) ($gr['order_item_id'] ?? 0);
                            $codeDisplay = e(extract_gift_code((string) ($gr['gift_card_code'] ?? '')));
                            $isCompletedOrder = strtolower(trim((string) ($gr['order_status'] ?? ''))) === 'completed';
                            ?>
                            <tr>
                                <td>
                                    <a class="link--underlined" href="<?= e($giftDetailHref($itemId)) ?>"><?= $codeDisplay ?></a>
                                    <?php if ($isCompletedOrder): ?>
                                        <span class="gift-code-completed-check" title="Completed" aria-label="Completed">?</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a class="link--underlined" href="<?= e($giftDetailHref($itemId)) ?>"><?= e((string) ($gr['location'] ?? '')) ?></a>
                                </td>
                                <td><?= e((string) ($gr['sender_name'] ?? '')) ?></td>
                                <td class="<?= $isCompletedOrder ? 'gift-code-amount--completed' : '' ?>"><?= e(format_amount($gr['amount'] ?? null)) ?></td>
                                <td><?= e(format_purchase_date($gr['post_date'] ?? null)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($listTotal > $listPerPage): ?>
                <nav class="leads-pagination" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem 0.85rem;padding:1rem 1.25rem 1.15rem;margin:0;justify-content:center">
                    <?php if ($listPage > 1): ?>
                        <a class="btn btn--ghost" href="gift_codes.php?<?= e(http_build_query(array_merge($listQueryBase, ['page' => $listPage - 1]))) ?>">Previous</a>
                    <?php endif; ?>
                    <span style="font-size:.9rem;color:var(--muted, #64748b)">Page <?= (int) $listPage ?> of <?= (int) $listTotalPages ?></span>
                    <?php if ($listPage < $listTotalPages): ?>
                        <a class="btn btn--ghost" href="gift_codes.php?<?= e(http_build_query(array_merge($listQueryBase, ['page' => $listPage + 1]))) ?>">Next</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div id="gift-dingg-redeemed-modal" class="gift-dingg-redeemed-modal" style="display:none" aria-hidden="true">
    <div class="gift-dingg-redeemed-modal__backdrop js-gift-dingg-redeemed-close" role="presentation"></div>
    <div class="gift-dingg-redeemed-modal__panel" role="dialog" aria-modal="true" aria-labelledby="gift-dingg-redeemed-modal-title">
        <div class="gift-dingg-redeemed-modal__head">
            <strong id="gift-dingg-redeemed-modal-title">Move to Dingg</strong>
            <button type="button" class="btn btn--ghost js-gift-dingg-redeemed-close" style="padding:0.3rem 0.65rem">Close</button>
        </div>
        <div class="gift-dingg-redeemed-modal__body">
            <p style="margin:0 0 0.75rem;font-weight:600">Gift Code created in Dingg</p>
            <p style="margin:0;color:var(--muted, #64748b)">Check link visit https://vendor.dingg.in/members/gift-card</p>
        </div>
    </div>
</div>
<style>
.gift-dingg-redeemed-modal { position: fixed; inset: 0; z-index: 2100; }
.gift-dingg-redeemed-modal__backdrop { position: absolute; inset: 0; background: rgba(0, 0, 0, 0.45); }
.gift-dingg-redeemed-modal__panel {
    position: relative;
    margin: 10vh auto 1rem;
    max-width: 480px;
    width: calc(100% - 2rem);
    background: #fff;
    border-radius: 10px;
    border: 1px solid #d6dde6;
    box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
}
.gift-dingg-redeemed-modal__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.8rem 1rem;
    border-bottom: 1px solid #d6dde6;
}
.gift-dingg-redeemed-modal__body { padding: 1rem 1.25rem 1.25rem; }
</style>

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
    var csrf = <?= json_encode(csrf_token()) ?>;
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
<script>
var giftCardSaleDebug = <?= json_encode($giftDebug, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
console.log('Gift Card Sale debug', giftCardSaleDebug);
if (giftCardSaleDebug && giftCardSaleDebug.error) {
    console.error('Gift Card Sale error details:', giftCardSaleDebug.error);
}
try {
    console.log('Gift Card Sale debug JSON:', JSON.stringify(giftCardSaleDebug));
} catch (e) {}
</script>
<?php if ($showMarkRedeemedDinggPopup): ?>
<script>
(function () {
    var modal = document.getElementById('gift-dingg-redeemed-modal');
    if (!modal) return;
    function showModal() {
        modal.style.display = 'block';
        modal.setAttribute('aria-hidden', 'false');
    }
    function hideModal() {
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }
    document.querySelectorAll('.js-gift-dingg-redeemed-close').forEach(function (btn) {
        btn.addEventListener('click', hideModal);
    });
    showModal();
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
