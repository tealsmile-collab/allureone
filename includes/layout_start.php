<?php
declare(strict_types=1);
/** @var string $pageTitle */
/** @var string $activeNav */
require_once __DIR__ . '/app_client.php';
require_once __DIR__ . '/work_branch.php';
$config = require __DIR__ . '/../config.php';
$appName = $config['app']['name'];
$user = current_user();
$isAccountsRole = is_accounts_role($user);
$isFranchiseOfficerRole = is_franchise_officer_role($user);
$isAuditAdminRole = is_audit_admin_role($user);
$isInvoiceCancellationEnabled = is_invoice_cancellation_enabled($user);
$userRoleId = (int) ($user['role_id'] ?? 0);
$isBranchOwnerRole = is_branch_owner_role($user);
$isHrManagerRole = is_hr_manager_role($user);
$isAppointmentStaffRole = ($userRoleId === ROLE_THERAPIST || $userRoleId === ROLE_HOUSEKEEPING);
$canAppointments = can_access_appointments($user);
$canSaleRecord = can_access_sale_record($user);
$canMetaConfig = can_access_meta_config($user);
$canGoogleAdsView = can_access_google_ads_view($user);
$canMetaAds = can_access_meta_ads($user);
$canCrmSegments = can_access_crm_segments($user);
$canHr = can_access_hr($user);
$canHrAttendance = can_access_hr_attendance($user);
$canBranchVisits = can_access_branch_visits($user);
$homeHref = allureone_home_path_for_user($user);
$appCssPath = __DIR__ . '/../assets/css/app.css';
$appCssVer = is_file($appCssPath) ? (string) filemtime($appCssPath) : '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · <?= e($appName) ?></title>
    <link rel="stylesheet" href="assets/css/app.css?v=<?= e($appCssVer) ?>">
    <style>
    .sidebar .sidebar__section-title,
    .sidebar__nav .sidebar__section-title,
    p.sidebar__section-title {
      color: #ffffff !important;
    }
    </style>
    <?php pwa_render_head_tags(); ?>
</head>
<body class="app" data-dingg-ls-key="<?= e(ALLUREONE_LS_DINGG_BEARER) ?>">
    <?php
    if (!empty($_SESSION['dingg_bearer_bootstrap'])) {
        $bootTok = (string) $_SESSION['dingg_bearer_bootstrap'];
        unset($_SESSION['dingg_bearer_bootstrap']);
        ?>
        <script>
        (function () {
            try {
                localStorage.setItem(<?= json_encode(ALLUREONE_LS_DINGG_BEARER) ?>, <?= json_encode($bootTok, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
            } catch (e) {}
        })();
        </script>
        <?php
    }
    ?>
    <aside class="sidebar" id="appSidebar">
        <button type="button" class="sidebar__close-btn" id="mobileMenuClose" aria-label="Close menu">×</button>
        <a class="sidebar__brand" href="<?= e($homeHref) ?>"><?= e($appName) ?></a>
        <nav class="sidebar__nav">
            <?php if ($canSaleRecord && !$isBranchOwnerRole && $userRoleId !== ROLE_SUPERADMIN && $userRoleId !== ROLE_ADMIN): ?>
                <a class="sidebar__link<?= ($activeNav === 'sale_record') ? ' is-active' : '' ?>" href="sale_record.php">Sale Record</a>
            <?php endif; ?>
            <?php $isAdminMenuRole = ($userRoleId === ROLE_SUPERADMIN || $userRoleId === ROLE_ADMIN); ?>
            <?php if ($isHrManagerRole): ?>
                <p class="sidebar__section-title" style="color:#ffffff !important">HR</p>
                <a class="sidebar__link<?= ($activeNav === 'hr_attendance') ? ' is-active' : '' ?>" href="hr_attendance.php">Attendance</a>
                <a class="sidebar__link<?= ($activeNav === 'hr_employees') ? ' is-active' : '' ?>" href="hr_employees.php">Employee List</a>
                <a class="sidebar__link" href="logout.php">Logout</a>
            <?php elseif ($isBranchOwnerRole): ?>
                <a class="sidebar__link<?= ($activeNav === 'owner_dashboard') ? ' is-active' : '' ?>" href="owner_dashboard.php">New Dashboard</a>
                <?php if (can_access_expense($user)): ?>
                    <a class="sidebar__link<?= ($activeNav === 'expense') ? ' is-active' : '' ?>" href="expense.php">Expense</a>
                <?php endif; ?>
                <a class="sidebar__link<?= ($activeNav === 'leads') ? ' is-active' : '' ?>" href="leads.php">Leads</a>
                <a class="sidebar__link<?= ($activeNav === 'crm') ? ' is-active' : '' ?>" href="crm.php">CRM</a>
                <a class="sidebar__link<?= ($activeNav === 'gift_codes') ? ' is-active' : '' ?>" href="gift_codes.php">Gift Card Sale</a>
                <a class="sidebar__link<?= ($activeNav === 'sales_target') ? ' is-active' : '' ?>" href="sales_target.php">Sales target</a>
                <?php if ($canHrAttendance): ?>
                    <p class="sidebar__section-title" style="color:#ffffff !important">HR</p>
                    <a class="sidebar__link<?= ($activeNav === 'hr_attendance') ? ' is-active' : '' ?>" href="hr_attendance.php">Attendance</a>
                <?php endif; ?>
                <a class="sidebar__link<?= ($activeNav === 'sop') ? ' is-active' : '' ?>" href="sop.php">SOP</a>
                <a class="sidebar__link" href="logout.php">Logout</a>
            <?php else: ?>
            <?php if (!$isAccountsRole && !$isFranchiseOfficerRole && !$isAppointmentStaffRole): ?>
                <a class="sidebar__link<?= ($activeNav === 'dashboard') ? ' is-active' : '' ?>" href="dashboard.php">Dashboard</a>
                <?php if ($userRoleId === ROLE_SUPERADMIN || $userRoleId === ROLE_ADMIN): ?>
                    <a class="sidebar__link<?= ($activeNav === 'owner_dashboard') ? ' is-active' : '' ?>" href="owner_dashboard.php">New Dashboard</a>
                <?php endif; ?>
                <?php if ($isAuditAdminRole && $canBranchVisits): ?>
                    <a class="sidebar__link<?= ($activeNav === 'visits') ? ' is-active' : '' ?>" href="visits.php">Visits</a>
                <?php endif; ?>
                <?php if ($isInvoiceCancellationEnabled && !$isAuditAdminRole): ?>
                    <a class="sidebar__link<?= ($activeNav === 'invoice_cancellation') ? ' is-active' : '' ?>" href="invoice_cancellation.php">Invoice Cancellation</a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($canAppointments && !$isAdminMenuRole): ?>
                <a class="sidebar__link<?= ($activeNav === 'appointments') ? ' is-active' : '' ?>" href="appointment.php">Appointments</a>
            <?php endif; ?>
            <?php if (can_access_expense($user) && !$isAdminMenuRole): ?>
                <a class="sidebar__link<?= ($activeNav === 'expense') ? ' is-active' : '' ?>" href="expense.php">Expense</a>
            <?php endif; ?>
            <?php if ($userRoleId === ROLE_SUPERADMIN): ?>
                <a class="sidebar__link<?= ($activeNav === 'invoice') ? ' is-active' : '' ?>" href="invoice.php">Invoice</a>
            <?php endif; ?>
            <?php if ($user && !$isAccountsRole && !$isFranchiseOfficerRole && !$isAppointmentStaffRole && !$isAuditAdminRole && ((int) ($user['role_id'] ?? 0) === ROLE_SUPERADMIN || (int) ($user['role_id'] ?? 0) === ROLE_ADMIN)): ?>
                <a class="sidebar__link<?= ($activeNav === 'franchise_leads') ? ' is-active' : '' ?>" href="Franchise-leads.php">Franchise Leads</a>
            <?php endif; ?>
            <?php if ($isFranchiseOfficerRole): ?>
                <a class="sidebar__link<?= ($activeNav === 'franchise_leads') ? ' is-active' : '' ?>" href="Franchise-leads.php">Franchise Leads</a>
            <?php endif; ?>
            <?php if ($user && !$isAccountsRole && !$isFranchiseOfficerRole && !$isAppointmentStaffRole && !$isAuditAdminRole && ((int) ($user['role_id'] ?? 0) === ROLE_SUPERADMIN || (int) ($user['role_id'] ?? 0) === ROLE_ADMIN || (int) ($user['role_id'] ?? 0) === ROLE_MANAGER)): ?>
                <a class="sidebar__link<?= ($activeNav === 'leads') ? ' is-active' : '' ?>" href="leads.php">Leads</a>
                <a class="sidebar__link<?= ($activeNav === 'crm') ? ' is-active' : '' ?>" href="crm.php">CRM</a>
            <?php endif; ?>
            <?php if ($canMetaConfig): ?>
                <a class="sidebar__link<?= ($activeNav === 'meta_config') ? ' is-active' : '' ?>" href="meta-leads-config.php">Meta Config</a>
            <?php endif; ?>
            <?php if ($canGoogleAdsView): ?>
                <a class="sidebar__link<?= ($activeNav === 'google_ads_view') ? ' is-active' : '' ?>" href="google-ads-view.php">Google Ads View</a>
            <?php endif; ?>
            <?php if ($canMetaAds): ?>
                <a class="sidebar__link<?= ($activeNav === 'meta_ads') ? ' is-active' : '' ?>" href="Meta.php">Meta Ads</a>
            <?php endif; ?>
            <?php if (!$isFranchiseOfficerRole && !$isAppointmentStaffRole): ?>
                <a class="sidebar__link<?= ($activeNav === 'gift_codes') ? ' is-active' : '' ?>" href="gift_codes.php">Gift Card Sale</a>
                <a class="sidebar__link<?= ($activeNav === 'utility') ? ' is-active' : '' ?>" href="utility.php">Utility</a>
            <?php endif; ?>
            <?php if ($user && !$isAccountsRole && !$isFranchiseOfficerRole && !$isAppointmentStaffRole && !$isAuditAdminRole && in_array($userRoleId, [ROLE_SUPERADMIN, ROLE_ADMIN, ROLE_MANAGER], true)): ?>
                <a class="sidebar__link<?= ($activeNav === 'sales_target') ? ' is-active' : '' ?>" href="sales_target.php">Sales target</a>
            <?php endif; ?>
            <?php if ($canBranchVisits && !$isAuditAdminRole): ?>
                <a class="sidebar__link<?= ($activeNav === 'visits') ? ' is-active' : '' ?>" href="visits.php">Visits</a>
            <?php endif; ?>
            <?php if ($user && !$isAccountsRole && !$isFranchiseOfficerRole && !$isAppointmentStaffRole && ((int) ($user['role_id'] ?? 0) === ROLE_SUPERADMIN)): ?>
                <a class="sidebar__link<?= ($activeNav === 'branch') ? ' is-active' : '' ?>" href="branch_master.php">Branch Master</a>
                <a class="sidebar__link<?= ($activeNav === 'user') ? ' is-active' : '' ?>" href="user_master.php">User Master</a>
            <?php endif; ?>
            <?php if ($canCrmSegments): ?>
                <a class="sidebar__link<?= ($activeNav === 'crm_setup') ? ' is-active' : '' ?>" href="crmsetup.php">CRM Segments</a>
            <?php endif; ?>
            <?php if ($user && !$isAccountsRole && !$isFranchiseOfficerRole && !$isAppointmentStaffRole && (((int) ($user['role_id'] ?? 0) === ROLE_SUPERADMIN) || ((int) ($user['role_id'] ?? 0) === ROLE_ADMIN))): ?>
                <a class="sidebar__link<?= ($activeNav === 'announcements') ? ' is-active' : '' ?>" href="Announcement.php">Announcements</a>
            <?php endif; ?>
            <?php if ($canHrAttendance || $canHr): ?>
                <p class="sidebar__section-title" style="color:#ffffff !important">HR</p>
                <?php if ($canHrAttendance): ?>
                <a class="sidebar__link<?= ($activeNav === 'hr_attendance') ? ' is-active' : '' ?>" href="hr_attendance.php">Attendance</a>
                <?php endif; ?>
                <?php if ($canHr): ?>
                <a class="sidebar__link<?= ($activeNav === 'hr_employees') ? ' is-active' : '' ?>" href="hr_employees.php">Employee List</a>
                <?php endif; ?>
            <?php endif; ?>
            <a class="sidebar__link<?= ($activeNav === 'sop') ? ' is-active' : '' ?>" href="sop.php">SOP</a>
            <?php if ($isAdminMenuRole): ?>
                <?php if ($canAppointments): ?>
                    <a class="sidebar__link<?= ($activeNav === 'appointments') ? ' is-active' : '' ?>" href="appointment.php">Appointments</a>
                <?php endif; ?>
                <?php if (can_access_expense($user)): ?>
                    <a class="sidebar__link<?= ($activeNav === 'expense') ? ' is-active' : '' ?>" href="expense.php">Expense</a>
                <?php endif; ?>
                <?php if ($canSaleRecord): ?>
                    <a class="sidebar__link<?= ($activeNav === 'sale_record') ? ' is-active' : '' ?>" href="sale_record.php">Sale Record</a>
                <?php endif; ?>
            <?php endif; ?>
            <a class="sidebar__link" href="logout.php">Logout</a>
            <?php endif; ?>
            <?php if ($user && trim((string) ($user['full_name'] ?? '')) !== ''): ?>
                <p class="sidebar__user-line"><?= e((string) $user['full_name']) ?> · <?= e((string) ($user['loginname'] ?? '')) ?></p>
            <?php endif; ?>
        </nav>
    </aside>
    <main class="main">
        <header class="main__header">
            <button class="menu-toggle" type="button" id="menuToggle" aria-expanded="true" aria-controls="appSidebar" aria-label="Toggle menu" title="Toggle menu">
                <span class="menu-toggle__icon" aria-hidden="true"></span>
            </button>
            <?php
            $workBranchNav = in_array($activeNav, ['leads', 'crm', 'expense'], true);
            $workBranchChoices = $workBranchNav ? work_branch_options($user) : [];
            $workBranchAllowsAll = $workBranchNav && work_branch_allows_all($user);
            $workBranchSelected = ($workBranchNav && (count($workBranchChoices) > 1 || $workBranchAllowsAll))
                ? work_branch_current_id($user)
                : 0;
            $workBranchReturn = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            if (!in_array($workBranchReturn, ['leads.php', 'crm.php', 'expense.php'], true)) {
                $workBranchReturn = $activeNav . '.php';
            }
            $workBranchReturnQs = '';
            if ($workBranchNav) {
                $workBranchQs = [];
                parse_str((string) ($_SERVER['QUERY_STRING'] ?? ''), $workBranchQs);
                // Keep page filters; drop location / paging / detail keys (location comes from header).
                unset(
                    $workBranchQs['f_branch'],
                    $workBranchQs['page'],
                    $workBranchQs['id'],
                    $workBranchQs['edit'],
                    $workBranchQs['gift'],
                    $workBranchQs['crm_summary'],
                    $workBranchQs['export']
                );
                if ($workBranchQs !== []) {
                    $workBranchReturnQs = http_build_query($workBranchQs);
                }
            }
            ?>
            <?php if ($workBranchNav && (count($workBranchChoices) > 1 || $workBranchAllowsAll)): ?>
                <form class="work-branch" method="post" action="work_branch.php">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="return" value="<?= e($workBranchReturn) ?>">
                    <?php if ($workBranchReturnQs !== ''): ?>
                        <input type="hidden" name="return_qs" value="<?= e($workBranchReturnQs) ?>">
                    <?php endif; ?>
                    <div class="work-branch__control">
                        <span class="work-branch__pin" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
                                <path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                                <circle cx="12" cy="10" r="2.25" fill="currentColor"/>
                            </svg>
                        </span>
                        <label class="work-branch__kicker" for="workBranchSelect">Location</label>
                        <select class="work-branch__select" id="workBranchSelect" name="work_branch_id" onchange="this.form.submit()">
                            <?php if ($workBranchAllowsAll): ?>
                                <option value="0"<?= $workBranchSelected <= 0 ? ' selected' : '' ?>>All Location</option>
                            <?php elseif ($workBranchSelected <= 0): ?>
                                <option value="">Select location</option>
                            <?php endif; ?>
                            <?php foreach ($workBranchChoices as $workBranchId => $workBranchLabel): ?>
                                <option value="<?= (int) $workBranchId ?>"<?= (int) $workBranchId === $workBranchSelected ? ' selected' : '' ?>><?= e($workBranchLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <noscript><button class="btn btn--ghost" type="submit">Apply</button></noscript>
                </form>
            <?php endif; ?>
            <a href="<?= e($homeHref) ?>" class="main__header-logo-link" aria-label="<?= e($appName) ?> home">
                <img src="assets/images/allure-logo-small.png" alt="<?= e($appName) ?>" class="main__header-logo" loading="eager" decoding="async">
            </a>
        </header>
        <div class="main__body">
        <?php
        if (!empty($_SESSION['dingg_auth_expired_notice'])) {
            $dinggAuthBanner = (string) $_SESSION['dingg_auth_expired_notice'];
            unset($_SESSION['dingg_auth_expired_notice']);
            ?>
            <div class="alert alert--error" role="alert" style="margin:0 0 1rem">
                <?= e($dinggAuthBanner) ?>
                <a href="logout.php" class="link--underlined" style="margin-left:0.35rem">Log out</a>
            </div>
            <?php
        }
        ?>
