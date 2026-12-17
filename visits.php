<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_branch_visits_access();
require_not_accounts_role();
require_not_franchise_officer_role();
require_not_hr_manager_role();

$user = current_user();
$pdo = db();
$userId = (int) ($user['id'] ?? 0);
$message = '';
$messageType = '';

/**
 * Ensure visits table and BranchVisits user flag exist.
 */
function branch_visits_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $userCols = $pdo->query(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allureone_users'"
    )->fetchAll(PDO::FETCH_COLUMN);
    $userColSet = is_array($userCols) ? array_flip(array_map('strval', $userCols)) : [];
    if (!isset($userColSet['BranchVisits'])) {
        $pdo->exec('ALTER TABLE allureone_users ADD COLUMN BranchVisits TINYINT(1) NOT NULL DEFAULT 0 AFTER MetaAds');
    }

    $exists = (int) $pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allureone_branch_visits'"
    )->fetchColumn();
    if ($exists === 0) {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS allureone_branch_visits (
              id INT NOT NULL AUTO_INCREMENT,
              BranchId INT NOT NULL,
              UserId INT NOT NULL,
              Remarks VARCHAR(200) NOT NULL,
              VisitDate DATE NOT NULL,
              CreatedBy INT NULL,
              CreatedDate DATETIME NOT NULL,
              PRIMARY KEY (id),
              UNIQUE KEY uq_branch_visits_user_branch_date (UserId, BranchId, VisitDate),
              KEY idx_branch_visits_branch (BranchId),
              KEY idx_branch_visits_user (UserId),
              KEY idx_branch_visits_date (VisitDate),
              KEY idx_branch_visits_month (VisitDate, UserId, BranchId),
              CONSTRAINT fk_branch_visits_branch FOREIGN KEY (BranchId) REFERENCES allureone_branch (id),
              CONSTRAINT fk_branch_visits_user FOREIGN KEY (UserId) REFERENCES allureone_users (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } else {
        // One visit per user per branch per calendar day.
        try {
            $oldIdx = (int) $pdo->query(
                "SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'allureone_branch_visits'
                   AND INDEX_NAME = 'uq_branch_visits_user_date'"
            )->fetchColumn();
            if ($oldIdx > 0) {
                $pdo->exec('ALTER TABLE allureone_branch_visits DROP INDEX uq_branch_visits_user_date');
            }
            $newIdx = (int) $pdo->query(
                "SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'allureone_branch_visits'
                   AND INDEX_NAME = 'uq_branch_visits_user_branch_date'"
            )->fetchColumn();
            if ($newIdx === 0) {
                $pdo->exec(
                    'ALTER TABLE allureone_branch_visits
                     ADD UNIQUE KEY uq_branch_visits_user_branch_date (UserId, BranchId, VisitDate)'
                );
            }
        } catch (Throwable $e) {
            error_log('Branch visits unique user/branch/date index: ' . $e->getMessage());
        }
    }
    $done = true;
}

function branch_visits_branch_label(array $b): string
{
    $loc = trim((string) ($b['locality'] ?? ''));
    $bn = trim((string) ($b['business_name'] ?? ''));
    if ($loc !== '') {
        return $loc;
    }
    if ($bn !== '') {
        return $bn;
    }

    return 'Branch #' . (int) ($b['id'] ?? 0);
}

/**
 * @param array<string, scalar|null> $extra
 */
function branch_visits_url(array $extra = []): string
{
    $qs = http_build_query($extra);

    return 'visits.php' . ($qs !== '' ? ('?' . $qs) : '');
}

branch_visits_ensure_schema($pdo);

$tab = isset($_GET['tab']) ? (string) $_GET['tab'] : 'log';
if (!in_array($tab, ['log', 'summary', 'branches'], true)) {
    $tab = 'log';
}

$monthRaw = isset($_GET['month']) ? trim((string) $_GET['month']) : date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $monthRaw)) {
    $monthRaw = date('Y-m');
}
$monthStart = $monthRaw . '-01';
$monthStartTs = strtotime($monthStart);
if ($monthStartTs === false) {
    $monthRaw = date('Y-m');
    $monthStart = $monthRaw . '-01';
    $monthStartTs = strtotime($monthStart) ?: time();
}
$monthEnd = date('Y-m-t', $monthStartTs);

$drillPersonId = isset($_GET['person']) ? (int) $_GET['person'] : 0;
$drillBranchId = isset($_GET['branch']) ? (int) $_GET['branch'] : 0;
$exportExcel = in_array($tab, ['summary', 'branches'], true)
    && isset($_GET['export'])
    && trim((string) $_GET['export']) === 'excel';
if ($tab === 'log') {
    $drillPersonId = 0;
    $drillBranchId = 0;
}
if ($tab === 'branches') {
    $drillPersonId = 0;
}
if ($tab === 'summary' && ($drillPersonId < 1 || $drillBranchId < 1)) {
    $drillPersonId = 0;
    $drillBranchId = 0;
}

$flash = [
    'saved' => ['Visit logged.', 'ok'],
    'duplicate_day' => ['A visit is already logged for this branch on this date. Only one visit per branch per day is allowed.', 'error'],
];
$mk = isset($_GET['msg']) ? (string) $_GET['msg'] : '';
if (isset($flash[$mk])) {
    [$message, $messageType] = $flash[$mk];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        $message = 'Invalid session. Please refresh and try again.';
        $messageType = 'error';
        $tab = 'log';
    } else {
        $branchId = isset($_POST['branch_id']) ? (int) $_POST['branch_id'] : 0;
        $remarks = isset($_POST['remarks']) ? trim((string) $_POST['remarks']) : '';
        $visitDateRaw = isset($_POST['visit_date']) ? trim((string) $_POST['visit_date']) : date('Y-m-d');
        $len = static function (string $s): int {
            return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
        };

        if ($branchId < 1) {
            $message = 'Please select a branch.';
            $messageType = 'error';
        } elseif ($remarks === '') {
            $message = 'Remarks are required.';
            $messageType = 'error';
        } elseif ($len($remarks) > 200) {
            $message = 'Remarks must be at most 200 characters.';
            $messageType = 'error';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $visitDateRaw) || strtotime($visitDateRaw) === false) {
            $message = 'Invalid visit date.';
            $messageType = 'error';
        } else {
            $chk = $pdo->prepare('SELECT id FROM allureone_branch WHERE id = :id AND isActive = 1 LIMIT 1');
            $chk->execute(['id' => $branchId]);
            if ($chk->fetch() === false) {
                $message = 'Branch not found or inactive.';
                $messageType = 'error';
            } else {
                try {
                    $dup = $pdo->prepare(
                        'SELECT id FROM allureone_branch_visits
                         WHERE UserId = :u AND BranchId = :b AND VisitDate = :vd
                         LIMIT 1'
                    );
                    $dup->execute(['u' => $userId, 'b' => $branchId, 'vd' => $visitDateRaw]);
                    if ($dup->fetch() !== false) {
                        header('Location: ' . branch_visits_url(['tab' => 'log', 'msg' => 'duplicate_day']));
                        exit;
                    }

                    $ins = $pdo->prepare(
                        'INSERT INTO allureone_branch_visits
                         (BranchId, UserId, Remarks, VisitDate, CreatedBy, CreatedDate)
                         VALUES (:b, :u, :r, :vd, :cb, :cd)'
                    );
                    $ins->execute([
                        'b' => $branchId,
                        'u' => $userId,
                        'r' => $remarks,
                        'vd' => $visitDateRaw,
                        'cb' => $userId,
                        'cd' => date('Y-m-d H:i:s'),
                    ]);
                    header('Location: ' . branch_visits_url(['tab' => 'log', 'msg' => 'saved']));
                    exit;
                } catch (PDOException $e) {
                    $sqlState = (string) ($e->errorInfo[0] ?? '');
                    $driverCode = (int) ($e->errorInfo[1] ?? 0);
                    // Duplicate key (unique UserId + BranchId + VisitDate).
                    if ($sqlState === '23000' || $driverCode === 1062) {
                        header('Location: ' . branch_visits_url(['tab' => 'log', 'msg' => 'duplicate_day']));
                        exit;
                    }
                    error_log('Branch visit save failed: ' . $e->getMessage());
                    $message = 'Could not save visit.';
                    $messageType = 'error';
                }
            }
        }
        $tab = 'log';
    }
}

$branches = $pdo->query(
    'SELECT id, business_name, locality
     FROM allureone_branch
     WHERE isActive = 1
     ORDER BY locality ASC, business_name ASC'
)->fetchAll(PDO::FETCH_ASSOC) ?: [];

$summaryPeople = [];
$summaryBranches = [];
$summaryCounts = [];
$summaryPersonTotals = [];
$branchTotals = [];
$branchTotalsGrand = 0;
$drillRows = [];
$drillPersonName = '';
$drillBranchName = '';

if ($tab === 'branches') {
    foreach ($branches as $b) {
        $bid = (int) ($b['id'] ?? 0);
        if ($bid < 1) {
            continue;
        }
        $branchTotals[$bid] = [
            'name' => branch_visits_branch_label($b),
            'count' => 0,
        ];
    }

    $btSt = $pdo->prepare(
        'SELECT v.BranchId, COUNT(*) AS visit_count, b.business_name, b.locality
         FROM allureone_branch_visits v
         INNER JOIN allureone_branch b ON b.id = v.BranchId
         WHERE v.VisitDate BETWEEN :d1 AND :d2
         GROUP BY v.BranchId, b.business_name, b.locality'
    );
    $btSt->execute(['d1' => $monthStart, 'd2' => $monthEnd]);
    foreach ($btSt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $bid = (int) ($row['BranchId'] ?? 0);
        if ($bid < 1) {
            continue;
        }
        $count = (int) ($row['visit_count'] ?? 0);
        if (!isset($branchTotals[$bid])) {
            $branchTotals[$bid] = [
                'name' => branch_visits_branch_label([
                    'id' => $bid,
                    'locality' => $row['locality'] ?? '',
                    'business_name' => $row['business_name'] ?? '',
                ]),
                'count' => 0,
            ];
        }
        $branchTotals[$bid]['count'] = $count;
        $branchTotalsGrand += $count;
    }

    uasort(
        $branchTotals,
        static function (array $a, array $b): int {
            $cmp = ((int) ($b['count'] ?? 0)) <=> ((int) ($a['count'] ?? 0));
            if ($cmp !== 0) {
                return $cmp;
            }

            return strnatcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        }
    );

    if ($drillBranchId > 0) {
        $drillBranchName = (string) ($branchTotals[$drillBranchId]['name'] ?? '');
        if ($drillBranchName === '') {
            $nameSt = $pdo->prepare(
                'SELECT business_name, locality FROM allureone_branch WHERE id = :bid LIMIT 1'
            );
            $nameSt->execute(['bid' => $drillBranchId]);
            $nameRow = $nameSt->fetch(PDO::FETCH_ASSOC);
            if (is_array($nameRow)) {
                $drillBranchName = branch_visits_branch_label([
                    'id' => $drillBranchId,
                    'locality' => $nameRow['locality'] ?? '',
                    'business_name' => $nameRow['business_name'] ?? '',
                ]);
            }
        }

        $drillSt = $pdo->prepare(
            'SELECT v.VisitDate, v.Remarks, v.CreatedDate,
                    COALESCE(NULLIF(TRIM(u.FullName), \'\'), u.loginname, CONCAT(\'User #\', v.UserId)) AS person_name
             FROM allureone_branch_visits v
             INNER JOIN allureone_users u ON u.id = v.UserId
             WHERE v.BranchId = :bid
               AND v.VisitDate BETWEEN :d1 AND :d2
             ORDER BY v.VisitDate DESC, v.CreatedDate DESC, v.id DESC'
        );
        $drillSt->execute([
            'bid' => $drillBranchId,
            'd1' => $monthStart,
            'd2' => $monthEnd,
        ]);
        $drillRows = $drillSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    if ($exportExcel) {
        $filename = 'visits-branch-totals-' . $monthRaw . '.csv';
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
        fputcsv($out, ['Branch', 'Total visits'], ',', '"', '\\');
        foreach ($branchTotals as $row) {
            fputcsv($out, [(string) ($row['name'] ?? ''), (int) ($row['count'] ?? 0)], ',', '"', '\\');
        }
        fputcsv($out, ['Total', $branchTotalsGrand], ',', '"', '\\');
        fclose($out);
        exit;
    }
}

if ($tab === 'summary') {
    // All people who can log visits (admins + BranchVisits flag), so names always appear.
    $peopleRows = $pdo->query(
        'SELECT id,
                COALESCE(NULLIF(TRIM(FullName), \'\'), loginname, CONCAT(\'User #\', id)) AS person_name
         FROM allureone_users
         WHERE isactive = 1
           AND (
             RoleId IN (' . (int) ROLE_SUPERADMIN . ', ' . (int) ROLE_ADMIN . ', ' . (int) ROLE_AUDIT_ADMIN . ')
             OR BranchVisits = 1
           )
         ORDER BY person_name ASC'
    )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($peopleRows as $prow) {
        $pid = (int) ($prow['id'] ?? 0);
        if ($pid < 1) {
            continue;
        }
        $summaryPeople[$pid] = (string) ($prow['person_name'] ?? ('User #' . $pid));
        $summaryPersonTotals[$pid] = 0;
    }

    // Branch columns for every active branch.
    foreach ($branches as $b) {
        $bid = (int) ($b['id'] ?? 0);
        if ($bid < 1) {
            continue;
        }
        $summaryBranches[$bid] = branch_visits_branch_label($b);
    }

    $sumSt = $pdo->prepare(
        'SELECT v.UserId, v.BranchId,
                COUNT(*) AS visit_count,
                COALESCE(NULLIF(TRIM(u.FullName), \'\'), u.loginname, CONCAT(\'User #\', v.UserId)) AS person_name,
                b.business_name, b.locality
         FROM allureone_branch_visits v
         INNER JOIN allureone_users u ON u.id = v.UserId
         INNER JOIN allureone_branch b ON b.id = v.BranchId
         WHERE v.VisitDate BETWEEN :d1 AND :d2
         GROUP BY v.UserId, v.BranchId, u.FullName, u.loginname, b.business_name, b.locality'
    );
    $sumSt->execute(['d1' => $monthStart, 'd2' => $monthEnd]);
    $sumRows = $sumSt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($sumRows as $row) {
        $pid = (int) ($row['UserId'] ?? 0);
        $bid = (int) ($row['BranchId'] ?? 0);
        if ($pid < 1 || $bid < 1) {
            continue;
        }
        // Include visitors who logged this month even if not in access list (e.g. flag removed).
        if (!isset($summaryPeople[$pid])) {
            $summaryPeople[$pid] = (string) ($row['person_name'] ?? ('User #' . $pid));
            $summaryPersonTotals[$pid] = 0;
        }
        if (!isset($summaryBranches[$bid])) {
            $summaryBranches[$bid] = branch_visits_branch_label([
                'id' => $bid,
                'locality' => $row['locality'] ?? '',
                'business_name' => $row['business_name'] ?? '',
            ]);
        }
        $count = (int) ($row['visit_count'] ?? 0);
        $summaryCounts[$bid][$pid] = $count;
        $summaryPersonTotals[$pid] = (int) ($summaryPersonTotals[$pid] ?? 0) + $count;
    }

    asort($summaryPeople, SORT_NATURAL | SORT_FLAG_CASE);
    asort($summaryBranches, SORT_NATURAL | SORT_FLAG_CASE);

    if ($drillPersonId > 0 && $drillBranchId > 0) {
        $drillPersonName = $summaryPeople[$drillPersonId] ?? '';
        $drillBranchName = $summaryBranches[$drillBranchId] ?? '';
        if ($drillPersonName === '' || $drillBranchName === '') {
            $nameSt = $pdo->prepare(
                'SELECT COALESCE(NULLIF(TRIM(u.FullName), \'\'), u.loginname, CONCAT(\'User #\', u.id)) AS person_name,
                        b.business_name, b.locality
                 FROM allureone_users u
                 CROSS JOIN allureone_branch b
                 WHERE u.id = :uid AND b.id = :bid
                 LIMIT 1'
            );
            $nameSt->execute(['uid' => $drillPersonId, 'bid' => $drillBranchId]);
            $nameRow = $nameSt->fetch(PDO::FETCH_ASSOC);
            if (is_array($nameRow)) {
                if ($drillPersonName === '') {
                    $drillPersonName = (string) ($nameRow['person_name'] ?? ('User #' . $drillPersonId));
                }
                if ($drillBranchName === '') {
                    $drillBranchName = branch_visits_branch_label([
                        'id' => $drillBranchId,
                        'locality' => $nameRow['locality'] ?? '',
                        'business_name' => $nameRow['business_name'] ?? '',
                    ]);
                }
            }
        }

        $drillSt = $pdo->prepare(
            'SELECT VisitDate, Remarks, CreatedDate
             FROM allureone_branch_visits
             WHERE UserId = :uid AND BranchId = :bid
               AND VisitDate BETWEEN :d1 AND :d2
             ORDER BY VisitDate DESC, CreatedDate DESC, id DESC'
        );
        $drillSt->execute([
            'uid' => $drillPersonId,
            'bid' => $drillBranchId,
            'd1' => $monthStart,
            'd2' => $monthEnd,
        ]);
        $drillRows = $drillSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    if ($exportExcel) {
        $filename = 'visits-summary-' . $monthRaw . '.csv';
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

        $header = ['Branch'];
        foreach ($summaryPeople as $pname) {
            $header[] = $pname;
        }
        $header[] = 'Row total';
        fputcsv($out, $header, ',', '"', '\\');

        foreach ($summaryBranches as $bid => $bname) {
            $row = [$bname];
            $rowTotal = 0;
            foreach ($summaryPeople as $pid => $_pname) {
                $count = (int) ($summaryCounts[$bid][$pid] ?? 0);
                $row[] = $count;
                $rowTotal += $count;
            }
            $row[] = $rowTotal;
            fputcsv($out, $row, ',', '"', '\\');
        }

        $totalRow = ['Total'];
        foreach ($summaryPeople as $pid => $_pname) {
            $totalRow[] = (int) ($summaryPersonTotals[$pid] ?? 0);
        }
        $grand = 0;
        foreach ($summaryPersonTotals as $t) {
            $grand += (int) $t;
        }
        $totalRow[] = $grand;
        fputcsv($out, $totalRow, ',', '"', '\\');
        fclose($out);
        exit;
    }
}

$pageTitle = 'Visits';
$activeNav = 'visits';
require __DIR__ . '/includes/layout_start.php';
?>

<?php if ($message !== ''): ?>
    <div class="alert alert--<?= $messageType === 'ok' ? 'ok' : 'error' ?>" style="margin-bottom:1rem"><?= e($message) ?></div>
<?php endif; ?>

<style>
.visits-tabs {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
  margin-bottom: 1rem;
}
.visits-tabs a {
  display: inline-flex;
  align-items: center;
  min-height: 36px;
  padding: 0.35rem 0.85rem;
  border: 1px solid #c5d0dc;
  border-radius: 8px;
  background: #fff;
  color: #12263a;
  text-decoration: none;
  font-weight: 600;
  font-size: 0.92rem;
}
.visits-tabs a.is-active {
  background: #244a73;
  border-color: #244a73;
  color: #fff;
}
.visits-month {
  display: flex;
  align-items: end;
  gap: 0.75rem;
  flex-wrap: wrap;
  margin-bottom: 1rem;
}
.visits-month__field {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
}
.visits-month__field > span {
  font-size: 0.85rem;
  font-weight: 600;
  color: #12263a;
}
.visits-month__picker {
  display: inline-flex;
  align-items: stretch;
  height: 42px;
  border: 1px solid #c5d3e3;
  border-radius: 10px;
  background: linear-gradient(180deg, #ffffff 0%, #f5f8fc 100%);
  box-shadow: 0 1px 2px rgba(16, 24, 40, 0.05);
  overflow: hidden;
}
.visits-month__nav {
  width: 2.35rem;
  border: 0;
  background: transparent;
  color: #244a73;
  font-size: 1.35rem;
  line-height: 1;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0;
}
.visits-month__nav:hover { background: #eaf1f8; }
.visits-month__nav:active { background: #dce7f2; }
.visits-month__display {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 0.55rem;
  min-width: 11.5rem;
  padding: 0 0.85rem;
  border-left: 1px solid #d7e1ec;
  border-right: 1px solid #d7e1ec;
  color: #12263a;
  font-weight: 600;
  font-size: 0.98rem;
  cursor: pointer;
  user-select: none;
  margin: 0;
}
.visits-month__display:hover { background: #f8fbff; }
.visits-month__icon {
  display: inline-flex;
  color: #244a73;
  flex: 0 0 auto;
}
.visits-month__label {
  white-space: nowrap;
}
.visits-month__input {
  position: absolute;
  inset: 0;
  opacity: 0;
  width: 100%;
  height: 100%;
  border: 0;
  cursor: pointer;
  font-size: 1rem;
}
.visits-month .btn {
  height: 42px;
  padding-left: 1.1rem;
  padding-right: 1.1rem;
}
.visits-summary-toolbar {
  display: flex;
  align-items: end;
  justify-content: space-between;
  gap: 0.75rem;
  flex-wrap: wrap;
  margin-bottom: 0.25rem;
}
.visits-summary-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  max-width: 100%;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  background: #fff;
}
.visits-summary-table {
  width: max-content;
  min-width: 100%;
  border-collapse: separate;
  border-spacing: 0;
}
.visits-summary-table th,
.visits-summary-table td {
  white-space: nowrap;
  vertical-align: middle;
}
.visits-summary-table thead th {
  position: sticky;
  top: 0;
  z-index: 1;
  background: #f8fafc;
}
.visits-summary-table th:first-child,
.visits-summary-table td:first-child {
  position: sticky;
  left: 0;
  z-index: 2;
  min-width: 9.5rem;
  max-width: 14rem;
  background: #fff;
  box-shadow: 1px 0 0 #e2e8f0;
}
.visits-summary-table thead th:first-child {
  z-index: 3;
  background: #f8fafc;
}
.visits-summary-table tbody tr:hover td {
  background: #f2f7fd;
}
.visits-summary-table tbody tr:hover td:first-child {
  background: #eef5fc;
}
.visits-summary-hint {
  margin: 0.45rem 0 0;
  font-size: 0.8rem;
  color: #64748b;
}
.visits-count-link {
  font-weight: 700;
  color: #244a73;
  text-decoration: none;
}
.visits-count-link:hover {
  text-decoration: underline;
}
.visits-remarks-count {
  font-size: 0.8rem;
  color: #64748b;
  margin-top: 0.25rem;
}
</style>

<nav class="visits-tabs" aria-label="Visits sections">
    <a class="<?= $tab === 'log' ? 'is-active' : '' ?>" href="<?= e(branch_visits_url(['tab' => 'log'])) ?>">Log visit</a>
    <a class="<?= $tab === 'summary' ? 'is-active' : '' ?>" href="<?= e(branch_visits_url(['tab' => 'summary', 'month' => $monthRaw])) ?>">Visits summary</a>
    <a class="<?= $tab === 'branches' ? 'is-active' : '' ?>" href="<?= e(branch_visits_url(['tab' => 'branches', 'month' => $monthRaw])) ?>">Total Branch Visits</a>
</nav>

<?php if ($tab === 'log'): ?>
<div class="card">
    <div class="card__head">Log branch visit</div>
    <div class="card__body" style="padding:1.25rem">
        <?php if ($branches === []): ?>
            <p class="empty">No active branches.</p>
        <?php else: ?>
            <form class="form" method="post" action="<?= e(branch_visits_url(['tab' => 'log'])) ?>" style="max-width:480px" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <div class="form__row">
                    <label for="visit_branch">Branch</label>
                    <select id="visit_branch" name="branch_id" required>
                        <option value="">Select branch</option>
                        <?php foreach ($branches as $b): ?>
                            <?php $bid = (int) ($b['id'] ?? 0); ?>
                            <option value="<?= $bid ?>"<?= (isset($_POST['branch_id']) && (int) $_POST['branch_id'] === $bid) ? ' selected' : '' ?>>
                                <?= e(branch_visits_branch_label($b)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form__row">
                    <label for="visit_date">Visit date</label>
                    <input id="visit_date" name="visit_date" type="date" required
                           value="<?= e(isset($_POST['visit_date']) ? (string) $_POST['visit_date'] : date('Y-m-d')) ?>">
                </div>
                <div class="form__row">
                    <label for="visit_remarks">Remarks <span class="hint">(required, max 200)</span></label>
                    <textarea id="visit_remarks" name="remarks" required maxlength="200" rows="4"
                              placeholder="Visit remarks"><?= isset($_POST['remarks']) ? e((string) $_POST['remarks']) : '' ?></textarea>
                    <div class="visits-remarks-count"><span id="remarksCount">0</span>/200</div>
                </div>
                <div class="form__actions">
                    <button class="btn btn--primary" type="submit">Save visit</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    var ta = document.getElementById('visit_remarks');
    var counter = document.getElementById('remarksCount');
    if (!ta || !counter) return;
    function sync() {
        counter.textContent = String((ta.value || '').length);
    }
    ta.addEventListener('input', sync);
    sync();
})();
</script>
<?php elseif ($tab === 'summary'): ?>
<div class="card">
    <div class="card__head">Visits summary</div>
    <div class="card__body" style="padding:1.25rem">
        <div class="visits-summary-toolbar">
            <form class="visits-month" method="get" action="visits.php" id="visitsMonthForm" style="margin-bottom:0">
                <input type="hidden" name="tab" value="summary">
                <div class="visits-month__field">
                    <span id="visitsMonthCaption">Month</span>
                    <div class="visits-month__picker" role="group" aria-labelledby="visitsMonthCaption">
                        <button type="button" class="visits-month__nav" id="visitsMonthPrev" aria-label="Previous month">‹</button>
                        <label class="visits-month__display" for="visits_month">
                            <span class="visits-month__icon" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="5" width="18" height="16" rx="2"></rect>
                                    <path d="M3 10h18"></path>
                                    <path d="M8 3v4"></path>
                                    <path d="M16 3v4"></path>
                                </svg>
                            </span>
                            <span class="visits-month__label" id="visitsMonthText"><?= e(date('F Y', $monthStartTs)) ?></span>
                            <input id="visits_month" class="visits-month__input" type="month" name="month" value="<?= e($monthRaw) ?>" required aria-label="Select month">
                        </label>
                        <button type="button" class="visits-month__nav" id="visitsMonthNext" aria-label="Next month">›</button>
                    </div>
                </div>
                <button class="btn btn--primary" type="submit">Apply</button>
            </form>
            <?php if ($summaryPeople !== [] && $summaryBranches !== []): ?>
                <a class="btn btn--ghost" href="<?= e(branch_visits_url([
                    'tab' => 'summary',
                    'month' => $monthRaw,
                    'export' => 'excel',
                ])) ?>">Export Excel</a>
            <?php endif; ?>
        </div>
        <script>
        (function () {
            var input = document.getElementById('visits_month');
            var label = document.getElementById('visitsMonthText');
            var prev = document.getElementById('visitsMonthPrev');
            var next = document.getElementById('visitsMonthNext');
            var form = document.getElementById('visitsMonthForm');
            if (!input || !label) return;

            function formatMonth(ym) {
                if (!/^\d{4}-\d{2}$/.test(String(ym || ''))) return String(ym || '');
                var d = new Date(String(ym) + '-01T12:00:00');
                if (isNaN(d.getTime())) return String(ym);
                return d.toLocaleString(undefined, { month: 'long', year: 'numeric' });
            }

            function syncLabel() {
                label.textContent = formatMonth(input.value);
            }

            function shiftMonth(delta) {
                var parts = String(input.value || '').split('-');
                if (parts.length !== 2) return;
                var y = parseInt(parts[0], 10);
                var m = parseInt(parts[1], 10) - 1 + delta;
                var d = new Date(y, m, 1, 12, 0, 0);
                var ym = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
                input.value = ym;
                syncLabel();
                if (form) form.submit();
            }

            input.addEventListener('change', function () {
                syncLabel();
                if (form) form.submit();
            });
            if (prev) prev.addEventListener('click', function () { shiftMonth(-1); });
            if (next) next.addEventListener('click', function () { shiftMonth(1); });
            syncLabel();
        })();
        </script>

        <?php if ($summaryPeople === []): ?>
            <p class="empty">No people with Visits access.</p>
        <?php elseif ($summaryBranches === []): ?>
            <p class="empty">No active branches.</p>
        <?php else: ?>
            <div class="visits-summary-wrap">
                <table class="data visits-summary-table">
                    <thead>
                        <tr>
                            <th>Branch</th>
                            <?php foreach ($summaryPeople as $pid => $pname): ?>
                                <th><?= e($pname) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summaryBranches as $bid => $bname): ?>
                            <tr>
                                <td><?= e($bname) ?></td>
                                <?php foreach ($summaryPeople as $pid => $_pname): ?>
                                    <?php $count = (int) ($summaryCounts[$bid][$pid] ?? 0); ?>
                                    <td>
                                        <?php if ($count > 0): ?>
                                            <a class="visits-count-link"
                                               href="<?= e(branch_visits_url([
                                                   'tab' => 'summary',
                                                   'month' => $monthRaw,
                                                   'person' => $pid,
                                                   'branch' => $bid,
                                               ])) ?>"><?= $count ?></a>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td><strong>Total</strong></td>
                            <?php foreach ($summaryPeople as $pid => $_pname): ?>
                                <td><strong><?= (int) ($summaryPersonTotals[$pid] ?? 0) ?></strong></td>
                            <?php endforeach; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="visits-summary-hint">Scroll horizontally to see all people. Branch column stays fixed.</p>
        <?php endif; ?>
    </div>
</div>

<?php if ($drillPersonId > 0 && $drillBranchId > 0): ?>
<div class="card" style="margin-top:1rem" id="visit-drilldown">
    <div class="card__head">
        <?= e($drillPersonName !== '' ? $drillPersonName : ('User #' . $drillPersonId)) ?>
        · <?= e($drillBranchName !== '' ? $drillBranchName : ('Branch #' . $drillBranchId)) ?>
        · <?= e(date('F Y', $monthStartTs)) ?>
    </div>
    <div class="card__body" style="padding:1.25rem">
        <p style="margin:0 0 0.75rem">
            <a href="<?= e(branch_visits_url(['tab' => 'summary', 'month' => $monthRaw])) ?>">? Back to summary</a>
        </p>
        <?php if ($drillRows === []): ?>
            <p class="empty">No visits for this person and branch in the selected month.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($drillRows as $row): ?>
                            <?php
                            $vd = (string) ($row['VisitDate'] ?? '');
                            $vdLabel = $vd !== '' && strtotime($vd) !== false ? date('d M Y', strtotime($vd)) : $vd;
                            ?>
                            <tr>
                                <td><?= e($vdLabel) ?></td>
                                <td><?= e((string) ($row['Remarks'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    var el = document.getElementById('visit-drilldown');
    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
})();
</script>
<?php endif; ?>

<?php else: ?>
<div class="card">
    <div class="card__head">Total Branch Visits</div>
    <div class="card__body" style="padding:1.25rem">
        <div class="visits-summary-toolbar">
            <form class="visits-month" method="get" action="visits.php" id="visitsBranchMonthForm" style="margin-bottom:0">
                <input type="hidden" name="tab" value="branches">
                <div class="visits-month__field">
                    <span id="visitsBranchMonthCaption">Month</span>
                    <div class="visits-month__picker" role="group" aria-labelledby="visitsBranchMonthCaption">
                        <button type="button" class="visits-month__nav" id="visitsBranchMonthPrev" aria-label="Previous month">‹</button>
                        <label class="visits-month__display" for="visits_branch_month">
                            <span class="visits-month__icon" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="5" width="18" height="16" rx="2"></rect>
                                    <path d="M3 10h18"></path>
                                    <path d="M8 3v4"></path>
                                    <path d="M16 3v4"></path>
                                </svg>
                            </span>
                            <span class="visits-month__label" id="visitsBranchMonthText"><?= e(date('F Y', $monthStartTs)) ?></span>
                            <input id="visits_branch_month" class="visits-month__input" type="month" name="month" value="<?= e($monthRaw) ?>" required aria-label="Select month">
                        </label>
                        <button type="button" class="visits-month__nav" id="visitsBranchMonthNext" aria-label="Next month">›</button>
                    </div>
                </div>
                <button class="btn btn--primary" type="submit">Apply</button>
            </form>
            <?php if ($branchTotals !== []): ?>
                <a class="btn btn--ghost" href="<?= e(branch_visits_url([
                    'tab' => 'branches',
                    'month' => $monthRaw,
                    'export' => 'excel',
                ])) ?>">Export Excel</a>
            <?php endif; ?>
        </div>
        <script>
        (function () {
            var input = document.getElementById('visits_branch_month');
            var label = document.getElementById('visitsBranchMonthText');
            var prev = document.getElementById('visitsBranchMonthPrev');
            var next = document.getElementById('visitsBranchMonthNext');
            var form = document.getElementById('visitsBranchMonthForm');
            if (!input || !label) return;

            function formatMonth(ym) {
                if (!/^\d{4}-\d{2}$/.test(String(ym || ''))) return String(ym || '');
                var d = new Date(String(ym) + '-01T12:00:00');
                if (isNaN(d.getTime())) return String(ym);
                return d.toLocaleString(undefined, { month: 'long', year: 'numeric' });
            }

            function syncLabel() {
                label.textContent = formatMonth(input.value);
            }

            function shiftMonth(delta) {
                var parts = String(input.value || '').split('-');
                if (parts.length !== 2) return;
                var y = parseInt(parts[0], 10);
                var m = parseInt(parts[1], 10) - 1 + delta;
                var d = new Date(y, m, 1, 12, 0, 0);
                var ym = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
                input.value = ym;
                syncLabel();
                if (form) form.submit();
            }

            input.addEventListener('change', function () {
                syncLabel();
                if (form) form.submit();
            });
            if (prev) prev.addEventListener('click', function () { shiftMonth(-1); });
            if (next) next.addEventListener('click', function () { shiftMonth(1); });
            syncLabel();
        })();
        </script>

        <?php if ($branchTotals === []): ?>
            <p class="empty">No active branches.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Branch</th>
                            <th>Total visits</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($branchTotals as $bid => $row): ?>
                            <?php $count = (int) ($row['count'] ?? 0); ?>
                            <tr>
                                <td><?= e((string) ($row['name'] ?? '')) ?></td>
                                <td>
                                    <?php if ($count > 0): ?>
                                        <a class="visits-count-link"
                                           href="<?= e(branch_visits_url([
                                               'tab' => 'branches',
                                               'month' => $monthRaw,
                                               'branch' => $bid,
                                           ])) ?>"><?= $count ?></a>
                                    <?php else: ?>
                                        0
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td><strong>Total</strong></td>
                            <td><strong><?= (int) $branchTotalsGrand ?></strong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($drillBranchId > 0): ?>
<div class="card" style="margin-top:1rem" id="visit-branch-drilldown">
    <div class="card__head">
        <?= e($drillBranchName !== '' ? $drillBranchName : ('Branch #' . $drillBranchId)) ?>
        · <?= e(date('F Y', $monthStartTs)) ?>
    </div>
    <div class="card__body" style="padding:1.25rem">
        <p style="margin:0 0 0.75rem">
            <a href="<?= e(branch_visits_url(['tab' => 'branches', 'month' => $monthRaw])) ?>">? Back to Total Branch Visits</a>
        </p>
        <?php if ($drillRows === []): ?>
            <p class="empty">No visits for this branch in the selected month.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Person</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($drillRows as $row): ?>
                            <?php
                            $vd = (string) ($row['VisitDate'] ?? '');
                            $vdLabel = $vd !== '' && strtotime($vd) !== false ? date('d M Y', strtotime($vd)) : $vd;
                            ?>
                            <tr>
                                <td><?= e($vdLabel) ?></td>
                                <td><?= e((string) ($row['person_name'] ?? '')) ?></td>
                                <td><?= e((string) ($row['Remarks'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    var el = document.getElementById('visit-branch-drilldown');
    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
})();
</script>
<?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
