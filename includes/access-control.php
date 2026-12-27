<?php
declare(strict_types=1);

/** Staff permission and login helpers. The business owner remains the account administrator. */
function bk_access_schema(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS bk_staff_access (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      business_id BIGINT UNSIGNED NOT NULL,
      branch_id BIGINT UNSIGNED NOT NULL,
      staff_id BIGINT UNSIGNED NOT NULL,
      login_email VARCHAR(190) DEFAULT NULL,
      access_role VARCHAR(40) NOT NULL DEFAULT 'Cashier',
      permissions LONGTEXT DEFAULT NULL,
      login_enabled TINYINT(1) NOT NULL DEFAULT 0,
      password_hash VARCHAR(255) DEFAULT NULL,
      UNIQUE KEY uq_staff_access(staff_id),
      INDEX idx_access_scope(user_id,business_id,branch_id),
      INDEX idx_staff_login_email(login_email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $cols = [];
    $rs = $db->query("SHOW COLUMNS FROM bk_staff_access");
    if ($rs) { while ($row = $rs->fetch_assoc()) $cols[$row['Field']] = true; $rs->close(); }
    if (!isset($cols['login_enabled'])) $db->query("ALTER TABLE bk_staff_access ADD COLUMN login_enabled TINYINT(1) NOT NULL DEFAULT 0");
    if (!isset($cols['password_hash'])) $db->query("ALTER TABLE bk_staff_access ADD COLUMN password_hash VARCHAR(255) DEFAULT NULL AFTER login_enabled");
    if (!isset($cols['permissions'])) $db->query("ALTER TABLE bk_staff_access ADD COLUMN permissions LONGTEXT DEFAULT NULL");
}

function bk_is_staff_session(): bool {
    return !empty($_SESSION['staff_session']) && is_array($_SESSION['staff_session']);
}

/** Refresh the staff role on every HTTP request so revoked access is effective immediately. */
function bk_staff_refresh_session(): bool {
    static $checked = false;
    if (!bk_is_staff_session()) return false;
    if ($checked) return true;
    $checked = true;
    $accessId = (int)($_SESSION['staff_session']['access_id'] ?? 0);
    $ownerId = (int)($_SESSION['staff_session']['user_id'] ?? 0);
    $staffId = (int)($_SESSION['staff_session']['staff_id'] ?? 0);
    $q = bk_db()->prepare("SELECT sa.access_role,sa.permissions,sa.login_enabled,sa.business_id,sa.branch_id,s.staff_name,s.status AS staff_status,u.status AS owner_status FROM bk_staff_access sa JOIN bk_staff s ON s.id=sa.staff_id AND s.user_id=sa.user_id JOIN bk_users u ON u.id=sa.user_id WHERE sa.id=? AND sa.user_id=? AND sa.staff_id=? LIMIT 1");
    if (!$q) { http_response_code(503); exit('Staff access could not be verified.'); }
    $q->bind_param('iii', $accessId, $ownerId, $staffId);
    $q->execute();
    $row = $q->get_result()->fetch_assoc();
    $q->close();
    if (!$row || (int)$row['login_enabled'] !== 1 || $row['staff_status'] !== 'Active' || $row['owner_status'] !== 'active') {
        $_SESSION = [];
        bk_redirect('/login.php');
    }
    $_SESSION['staff_session']['role'] = (string)$row['access_role'];
    $_SESSION['staff_session']['permissions'] = (string)$row['permissions'];
    $_SESSION['staff_session']['business_id'] = (int)$row['business_id'];
    $_SESSION['staff_session']['branch_id'] = (int)$row['branch_id'];
    if (isset($_SESSION['user']) && is_array($_SESSION['user'])) $_SESSION['user']['name'] = (string)$row['staff_name'];
    return true;
}

function bk_staff_is_admin(): bool {
    if (!bk_is_staff_session()) return true;
    bk_staff_refresh_session();
    return strcasecmp((string)($_SESSION['staff_session']['role'] ?? ''), 'Admin') === 0;
}

function bk_module_for_page(string $page): string {
    $map = [
      'dashboard.php'=>'dashboard',
      'businesses.php'=>'owner_only','branches.php'=>'owner_only','suppliers.php'=>'suppliers',
      'staff.php'=>'staff','staff_management.php'=>'staff',
      'purchase.php'=>'purchase','purchase_return.php'=>'purchase','purchase_return_products.php'=>'purchase',
      'products.php'=>'products','inventory.php'=>'inventory','reports.php'=>'reports',
      'sales.php'=>'sale','sale_invoices.php'=>'sale','sale_return.php'=>'sale','sale_exchanges.php'=>'sale','sale_exchange_invoice.php'=>'sale',
      'customers.php'=>'customers','credit_customers.php'=>'customers',
      'expenses.php'=>'expenses','expense-categories.php'=>'expenses',
      'themes.php'=>'settings','print-settings.php'=>'settings','pos-settings.php'=>'settings',
      'user-manual.php'=>'help','about.php'=>'help','support.php'=>'help','support-assistant.php'=>'help','support-attachment.php'=>'help','support-mark-read.php'=>'help','support-unread.php'=>'help'
    ];
    return $map[$page] ?? 'other';
}

function bk_staff_can(string $module, string $action = 'view'): bool {
    if (!bk_is_staff_session() || bk_staff_is_admin()) return true;
    $allowed = ['view','add','edit','delete','menu'];
    if (!in_array($action, $allowed, true)) return false;
    $raw = (string)($_SESSION['staff_session']['permissions'] ?? '');
    $permissions = json_decode($raw, true);
    if (!is_array($permissions)) $permissions = [];
    if ($module === 'suppliers' && !array_key_exists('suppliers', $permissions) && array_key_exists('company', $permissions)) return !empty($permissions['company'][$action]);
    if (array_key_exists($module, $permissions)) return !empty($permissions[$module][$action]);
    // Backfill permissions for new modules on role profiles created before the module existed.
    $role = strtolower((string)($_SESSION['staff_session']['role'] ?? ''));
    $legacyDefaults = [
      'manager' => ['inventory'=>['view','add','edit','menu'],'reports'=>['view','menu'],'help'=>['view','menu']],
      'accountant' => ['inventory'=>['view','menu'],'reports'=>['view','menu'],'help'=>['view','menu']],
      'storekeeper' => ['inventory'=>['view','add','edit','menu'],'help'=>['view','menu']],
      'cashier' => ['help'=>['view','menu']],
      'custom' => ['help'=>['view','menu']]
    ];
    return in_array($action, $legacyDefaults[$role][$module] ?? [], true);
}

function bk_staff_force_scope(): void {
    if (!bk_is_staff_session() || bk_staff_is_admin()) return;
    $businessId = (int)($_SESSION['staff_session']['business_id'] ?? 0);
    $branchId = (int)($_SESSION['staff_session']['branch_id'] ?? 0);
    if ($businessId > 0) {
        $_GET['business_id'] = (string)$businessId;
        $_POST['business_id'] = (string)$businessId;
        $_REQUEST['business_id'] = (string)$businessId;
        $_SESSION['bk_business_id'] = $businessId;
    }
    if ($branchId > 0) {
        $_GET['branch_id'] = (string)$branchId;
        $_POST['branch_id'] = (string)$branchId;
        $_REQUEST['branch_id'] = (string)$branchId;
        $_SESSION['bk_branch_id'] = $branchId;
    }
}

function bk_staff_request_action(): string {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = strtolower((string)($_POST['action'] ?? ''));
        if (str_contains($action, 'delete') || str_contains($action, 'remove') || isset($_POST['delete_id']) || isset($_POST['remove_id'])) return 'delete';
        if (str_contains($action, 'update') || str_contains($action, 'edit') || (int)($_POST['id'] ?? 0) > 0) return 'edit';
        return 'add';
    }
    if (isset($_GET['delete']) || isset($_GET['delete_id'])) return 'delete';
    if (isset($_GET['edit'])) return 'edit';
    if (isset($_GET['add'])) return 'add';
    return 'view';
}
