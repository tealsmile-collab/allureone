<?php
declare(strict_types=1);

const ROLE_SUPERADMIN = 1;
const ROLE_ADMIN = 2;
const ROLE_MANAGER = 3;
const ROLE_JR_MANAGER = 4;
const ROLE_THERAPIST = 5;
const ROLE_HOUSEKEEPING = 6;
const ROLE_ACCOUNTS = 7;
const ROLE_AUDIT_ADMIN = 8;
const ROLE_FRANCHISE_OFFICER = 9;
const ROLE_BRANCH_OWNER = 10;
const ROLE_HR_MANAGER = 11;

function allureone_home_path_for_role(int $roleId): string
{
    if ($roleId === ROLE_ACCOUNTS) {
        return 'gift_codes.php';
    }
    if ($roleId === ROLE_FRANCHISE_OFFICER) {
        return 'Franchise-leads.php';
    }
    if ($roleId === ROLE_THERAPIST || $roleId === ROLE_HOUSEKEEPING) {
        return 'appointment.php';
    }
    if ($roleId === ROLE_BRANCH_OWNER) {
        return 'owner_dashboard.php';
    }
    if ($roleId === ROLE_HR_MANAGER) {
        return 'hr_attendance.php';
    }

    return 'dashboard.php';
}

function allureone_home_path_for_user(?array $user = null): string
{
    $u = $user ?? current_user();
    if (is_array($u) && !empty($u['record_sale'])) {
        return 'sale_record.php';
    }

    return allureone_home_path_for_role((int) ($u['role_id'] ?? 0));
}

function can_access_sale_record(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);
    if ($roleId === ROLE_SUPERADMIN || $roleId === ROLE_ADMIN) {
        return true;
    }

    return !empty($u['record_sale']);
}

function require_sale_record_access(): void
{
    require_login();
    if (!can_access_sale_record()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied. Sale Record permission required.</p><p><a href="' . htmlspecialchars(allureone_home_path_for_user(), ENT_QUOTES, 'UTF-8') . '">Home</a></p></body></html>';
        exit;
    }
}

function can_access_meta_config(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);
    if ($roleId === ROLE_SUPERADMIN || $roleId === ROLE_ADMIN) {
        return true;
    }

    return !empty($u['meta_config']);
}

function require_meta_config_access(): void
{
    require_login();
    if (!can_access_meta_config()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied. Meta Config permission required.</p><p><a href="' . htmlspecialchars(allureone_home_path_for_user(), ENT_QUOTES, 'UTF-8') . '">Home</a></p></body></html>';
        exit;
    }
}

function can_access_google_ads_view(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);
    if ($roleId === ROLE_SUPERADMIN || $roleId === ROLE_ADMIN) {
        return true;
    }

    return !empty($u['google_ads_view']);
}

function require_google_ads_view_access(): void
{
    require_login();
    if (!can_access_google_ads_view()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied. Google Ads View permission required.</p><p><a href="' . htmlspecialchars(allureone_home_path_for_user(), ENT_QUOTES, 'UTF-8') . '">Home</a></p></body></html>';
        exit;
    }
}

function can_access_meta_ads(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);
    if ($roleId === ROLE_SUPERADMIN || $roleId === ROLE_ADMIN) {
        return true;
    }

    return !empty($u['meta_ads']);
}

function require_meta_ads_access(): void
{
    require_login();
    if (!can_access_meta_ads()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied. Meta Ads permission required.</p><p><a href="' . htmlspecialchars(allureone_home_path_for_user(), ENT_QUOTES, 'UTF-8') . '">Home</a></p></body></html>';
        exit;
    }
}

function can_access_crm_segments(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);
    if ($roleId === ROLE_SUPERADMIN || $roleId === ROLE_ADMIN) {
        return true;
    }

    return !empty($u['crm_segments']);
}

function require_crm_segments_access(): void
{
    require_login();
    if (!can_access_crm_segments()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied. CRM Segments permission required.</p><p><a href="' . htmlspecialchars(allureone_home_path_for_user(), ENT_QUOTES, 'UTF-8') . '">Home</a></p></body></html>';
        exit;
    }
}

function can_access_hr(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);

    return $roleId === ROLE_SUPERADMIN || $roleId === ROLE_ADMIN || $roleId === ROLE_HR_MANAGER;
}

/** Attendance page/menu — available to every logged-in user. */
function can_access_hr_attendance(?array $user = null): bool
{
    return is_array($user ?? current_user());
}

function require_hr_access(): void
{
    require_login();
    if (!can_access_hr()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied. HR Employee List is available to Admin, Superadmin, and HR Manager only.</p><p><a href="' . htmlspecialchars(allureone_home_path_for_user(), ENT_QUOTES, 'UTF-8') . '">Home</a></p></body></html>';
        exit;
    }
}

function require_hr_attendance_access(): void
{
    require_login();
    if (!can_access_hr_attendance()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied.</p><p><a href="' . htmlspecialchars(allureone_home_path_for_user(), ENT_QUOTES, 'UTF-8') . '">Home</a></p></body></html>';
        exit;
    }
}

function can_access_appointments(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);

    return in_array($roleId, [
        ROLE_SUPERADMIN,
        ROLE_ADMIN,
        ROLE_MANAGER,
        ROLE_JR_MANAGER,
        ROLE_THERAPIST,
        ROLE_HOUSEKEEPING,
    ], true);
}

function can_access_expense(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);
    if ($roleId === ROLE_AUDIT_ADMIN || $roleId === ROLE_HR_MANAGER) {
        return false;
    }

    return true;
}

function can_access_branch_visits(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);
    if ($roleId === ROLE_SUPERADMIN || $roleId === ROLE_ADMIN || $roleId === ROLE_AUDIT_ADMIN) {
        return true;
    }

    return !empty($u['branch_visits']);
}

function require_branch_visits_access(): void
{
    require_login();
    if (!can_access_branch_visits()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied. Branch Visits permission required.</p><p><a href="' . htmlspecialchars(allureone_home_path_for_user(), ENT_QUOTES, 'UTF-8') . '">Home</a></p></body></html>';
        exit;
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_validate(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['_csrf'])
        && hash_equals($_SESSION['_csrf'], $token);
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return [
        'id' => (int) $_SESSION['user_id'],
        'loginname' => (string) $_SESSION['loginname'],
        'full_name' => (string) $_SESSION['full_name'],
        'branch_id' => isset($_SESSION['branch_id']) ? (int) $_SESSION['branch_id'] : null,
        'role_id' => (int) $_SESSION['role_id'],
        'record_sale' => !empty($_SESSION['record_sale']),
        'meta_config' => !empty($_SESSION['meta_config']),
        'google_ads_view' => !empty($_SESSION['google_ads_view']),
        'meta_ads' => !empty($_SESSION['meta_ads']),
        'crm_segments' => !empty($_SESSION['crm_segments']),
        'branch_visits' => !empty($_SESSION['branch_visits']),
        'invoice_cancellation_disabled' => !empty($_SESSION['invoice_cancellation_disabled']),
    ];
}

function is_invoice_cancellation_enabled(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }

    return !((bool) ($u['invoice_cancellation_disabled'] ?? false));
}

function require_login(): void
{
    if (current_user() === null) {
        allureone_redirect('login.php');
    }
}

function require_superadmin(): void
{
    require_login();
    if (current_user()['role_id'] !== ROLE_SUPERADMIN) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied. Superadmin only.</p><p><a href="dashboard.php">Dashboard</a></p></body></html>';
        exit;
    }
}

function can_access_owner_dashboard(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }
    $roleId = (int) ($u['role_id'] ?? 0);

    return $roleId === ROLE_SUPERADMIN || $roleId === ROLE_ADMIN || $roleId === ROLE_BRANCH_OWNER;
}

function require_owner_dashboard_access(): void
{
    require_login();
    if (!can_access_owner_dashboard()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body><p>Access denied. Admin access required.</p><p><a href="' . htmlspecialchars(allureone_home_path_for_user(), ENT_QUOTES, 'UTF-8') . '">Home</a></p></body></html>';
        exit;
    }
}

function is_branch_owner_role(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }

    return (int) ($u['role_id'] ?? 0) === ROLE_BRANCH_OWNER;
}

function is_hr_manager_role(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }

    return (int) ($u['role_id'] ?? 0) === ROLE_HR_MANAGER;
}

function require_not_hr_manager_role(): void
{
    require_login();
    if (is_hr_manager_role()) {
        allureone_redirect('hr_attendance.php');
        exit;
    }
}

function is_accounts_role(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }

    return (int) ($u['role_id'] ?? 0) === ROLE_ACCOUNTS;
}

function require_not_accounts_role(): void
{
    require_login();
    if (is_accounts_role()) {
        allureone_redirect('gift_codes.php');
        exit;
    }
}

function is_franchise_officer_role(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }

    return (int) ($u['role_id'] ?? 0) === ROLE_FRANCHISE_OFFICER;
}

function is_audit_admin_role(?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!is_array($u)) {
        return false;
    }

    return (int) ($u['role_id'] ?? 0) === ROLE_AUDIT_ADMIN;
}

function require_not_franchise_officer_role(): void
{
    require_login();
    if (is_franchise_officer_role()) {
        allureone_redirect('Franchise-leads.php');
        exit;
    }
}

function login_user(array $row): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) ($row['id'] ?? 0);
    $_SESSION['loginname'] = (string) ($row['loginname'] ?? '');
    $full = $row['full_name'] ?? $row['FullName'] ?? '';
    $_SESSION['full_name'] = (string) $full;
    $branch = $row['branch_id'] ?? $row['BranchId'] ?? null;
    $_SESSION['branch_id'] = $branch !== null && $branch !== '' ? (int) $branch : null;
    unset($_SESSION['work_branch_id']);
    $role = $row['role_id'] ?? $row['RoleId'] ?? 0;
    $_SESSION['role_id'] = (int) $role;
    $recordSale = $row['record_sale'] ?? $row['RecordSale'] ?? 0;
    $_SESSION['record_sale'] = ((int) $recordSale === 1);
    $metaConfig = $row['meta_config'] ?? $row['MetaConfig'] ?? 0;
    $_SESSION['meta_config'] = ((int) $metaConfig === 1);
    $googleAdsView = $row['google_ads_view'] ?? $row['GoogleAdsView'] ?? 0;
    $_SESSION['google_ads_view'] = ((int) $googleAdsView === 1);
    $metaAds = $row['meta_ads'] ?? $row['MetaAds'] ?? 0;
    $_SESSION['meta_ads'] = ((int) $metaAds === 1);
    $crmSegments = $row['crm_segments'] ?? $row['CrmSegments'] ?? 0;
    $_SESSION['crm_segments'] = ((int) $crmSegments === 1);
    $branchVisits = $row['branch_visits'] ?? $row['BranchVisits'] ?? 0;
    $_SESSION['branch_visits'] = ((int) $branchVisits === 1);
}

/** Stable synthetic user id for Dingg-only login (no allureone_users row). */
function auth_user_id_from_mobile_key(string $mobileDigits): int
{
    $bin = hash('sha256', 'allureone_dingg:' . $mobileDigits, true);
    $parts = unpack('N', substr($bin, 0, 4));
    $n = is_array($parts) ? (int) reset($parts) : 0;

    return max(1, $n % 2147483646);
}

/** Superadmin when mobile is 8369676845 (stored as 918369676845 after normalization). */
function auth_role_id_for_dingg_mobile_digits(string $digitsOnly): int
{
    return $digitsOnly === '918369676845' ? ROLE_SUPERADMIN : 2;
}

function auth_mobile_digits_only(string $value): string
{
    return preg_replace('/\D+/', '', trim($value)) ?? '';
}

/**
 * Resolve active User Master mapping by mobile/email for Dingg login.
 *
 * @return array<string, mixed>|null
 */
function auth_find_active_user_by_mobile_or_email(string $loginInput): ?array
{
    $needle = trim($loginInput);
    if ($needle === '') {
        return null;
    }

    $rows = db()->query(
        'SELECT id, loginname, FullName, BranchId, RoleId, isactive, MobileNo, EmailId
         FROM allureone_users
         WHERE isactive = 1'
    )->fetchAll();

    $emailNeedle = strtolower($needle);
    $mobileNeedle = auth_mobile_digits_only($needle);
    $mobileNeedle10 = strlen($mobileNeedle) > 10 ? substr($mobileNeedle, -10) : $mobileNeedle;

    foreach ($rows as $row) {
        $email = strtolower(trim((string) ($row['EmailId'] ?? '')));
        if ($email !== '' && $email === $emailNeedle) {
            return $row;
        }

        $mobile = auth_mobile_digits_only((string) ($row['MobileNo'] ?? ''));
        if ($mobile === '') {
            continue;
        }
        $mobile10 = strlen($mobile) > 10 ? substr($mobile, -10) : $mobile;
        if ($mobile === $mobileNeedle || ($mobile10 !== '' && $mobile10 === $mobileNeedle10)) {
            return $row;
        }
    }

    return null;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
