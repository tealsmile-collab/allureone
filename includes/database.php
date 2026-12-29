<?php
declare(strict_types=1);

/**
 * @return PDO
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = require __DIR__ . '/../config.php';
    $c = $config['db'];
    $pdo = allureone_connect_pdo_with_charset_fallback($c);
    allureone_ensure_user_permission_columns($pdo);
    allureone_ensure_roles($pdo);

    return $pdo;
}

function allureone_ensure_user_permission_columns(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM allureone_users LIKE 'GoogleAdsView'")->fetch();
        if (!$cols) {
            $pdo->exec('ALTER TABLE allureone_users ADD COLUMN GoogleAdsView TINYINT(1) NOT NULL DEFAULT 0 AFTER MetaConfig');
        }
        $cols = $pdo->query("SHOW COLUMNS FROM allureone_users LIKE 'CrmSegments'")->fetch();
        if (!$cols) {
            $pdo->exec('ALTER TABLE allureone_users ADD COLUMN CrmSegments TINYINT(1) NOT NULL DEFAULT 0 AFTER GoogleAdsView');
        }
        $cols = $pdo->query("SHOW COLUMNS FROM allureone_users LIKE 'MetaAds'")->fetch();
        if (!$cols) {
            $pdo->exec('ALTER TABLE allureone_users ADD COLUMN MetaAds TINYINT(1) NOT NULL DEFAULT 0 AFTER CrmSegments');
        }
        $cols = $pdo->query("SHOW COLUMNS FROM allureone_users LIKE 'BranchVisits'")->fetch();
        if (!$cols) {
            $pdo->exec('ALTER TABLE allureone_users ADD COLUMN BranchVisits TINYINT(1) NOT NULL DEFAULT 0 AFTER MetaAds');
        }
        $cols = $pdo->query("SHOW COLUMNS FROM allureone_branch LIKE 'MonthlyTarget'")->fetch();
        if (!$cols) {
            $pdo->exec('ALTER TABLE allureone_branch ADD COLUMN MonthlyTarget DECIMAL(20,2) NULL AFTER enableSaleRecord');
        }
        $cols = $pdo->query("SHOW COLUMNS FROM allureone_branch LIKE 'greythr_branch_id'")->fetch();
        if (!$cols) {
            $pdo->exec('ALTER TABLE allureone_branch ADD COLUMN greythr_branch_id INT NULL AFTER locality');
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS allureone_user_branch (
              user_id INT NOT NULL,
              branch_id INT NOT NULL,
              PRIMARY KEY (user_id, branch_id),
              KEY idx_user_branch_branch (branch_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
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
              KEY idx_branch_visits_branch (BranchId),
              KEY idx_branch_visits_user (UserId),
              KEY idx_branch_visits_date (VisitDate),
              KEY idx_branch_visits_month (VisitDate, UserId, BranchId)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS allureone_app_settings (
              setting_key VARCHAR(64) NOT NULL,
              setting_value MEDIUMTEXT NULL,
              UpdatedBy INT NULL,
              UpdatedDate DATETIME NULL,
              PRIMARY KEY (setting_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable $e) {
        error_log('AllureOne: could not ensure user permission columns: ' . $e->getMessage());
    }
}

function allureone_ensure_roles(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $roles = [
            [1, 'Superadmin'],
            [2, 'admin'],
            [3, 'manager'],
            [4, 'jr. manager'],
            [5, 'therapist'],
            [6, 'housekeeping'],
            [7, 'Accounts'],
            [8, 'Audit-Admin'],
            [9, 'Franchise Officer'],
            [10, 'Branch Owner'],
            [11, 'HR Manager'],
        ];
        $st = $pdo->prepare(
            'INSERT INTO allureone_roles (id, RoleName, isActive) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE RoleName = VALUES(RoleName), isActive = 1'
        );
        foreach ($roles as $role) {
            $st->execute($role);
        }
    } catch (Throwable $e) {
        error_log('AllureOne: could not ensure roles: ' . $e->getMessage());
    }
}

/**
 * @return PDO
 */
function wp_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = require __DIR__ . '/../config.php';
    $c = $config['wordpress_db'] ?? ($config['db'] ?? null);
    if (!is_array($c)) {
        throw new RuntimeException('Database config missing: define wordpress_db (or db) in config.php');
    }
    if (!isset($config['wordpress_db']) || !is_array($config['wordpress_db'])) {
        error_log('AllureOne: wordpress_db config missing; falling back to db config for wp_db().');
    }
    $pdo = allureone_connect_pdo_with_charset_fallback($c);

    return $pdo;
}

/**
 * @param array<string, mixed> $c
 */
function allureone_connect_pdo_with_charset_fallback(array $c): PDO
{
    $charset = trim((string) ($c['charset'] ?? 'utf8mb4'));
    if ($charset === '') {
        $charset = 'utf8mb4';
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        (string) ($c['host'] ?? ''),
        (string) ($c['database'] ?? ''),
        $charset
    );

    try {
        return new PDO($dsn, (string) ($c['user'] ?? ''), (string) ($c['password'] ?? ''), $options);
    } catch (PDOException $e) {
        $msg = strtolower($e->getMessage());
        $isUnknownCharset = ((int) $e->getCode() === 2019) || (strpos($msg, 'unknown character set') !== false);
        if (!$isUnknownCharset || strtolower($charset) === 'utf8') {
            throw $e;
        }

        $fallbackDsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            (string) ($c['host'] ?? ''),
            (string) ($c['database'] ?? ''),
            'utf8'
        );
        error_log('AllureOne DB charset fallback: retrying PDO with utf8 after unknown charset for configured charset=' . $charset);

        return new PDO($fallbackDsn, (string) ($c['user'] ?? ''), (string) ($c['password'] ?? ''), $options);
    }
}

function wp_table_prefix(): string
{
    $config = require __DIR__ . '/../config.php';
    $wpCfg = $config['wordpress_db'] ?? null;
    $prefix = is_array($wpCfg) ? trim((string) (($wpCfg['prefix'] ?? 'wp_'))) : 'wp_';

    return $prefix !== '' ? $prefix : 'wp_';
}
