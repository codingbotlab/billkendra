<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params(['lifetime'=>31536000,'httponly'=>true,'secure'=>$secure,'samesite'=>'Lax','path'=>'/']);
    session_start();
}
date_default_timezone_set('Asia/Kolkata');

$configFile = dirname(__DIR__) . '/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    exit('BillKendra setup required: create config.php from config.example.php and add your Hostinger database credentials.');
}
require_once $configFile;

foreach (['BK_DB_HOST','BK_DB_NAME','BK_DB_USER','BK_DB_PASS'] as $key) {
    if (!defined($key)) { http_response_code(503); exit('Database configuration is incomplete.'); }
}
mysqli_report(MYSQLI_REPORT_OFF);
$db = new mysqli(BK_DB_HOST, BK_DB_USER, BK_DB_PASS, BK_DB_NAME);
if ($db->connect_errno) { http_response_code(503); exit('Database connection failed. Check config.php database details.'); }
$db->set_charset('utf8mb4');

function bk_db(): mysqli { global $db; return $db; }
function bk_e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function bk_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function bk_verify_csrf(): bool {
    return isset($_POST['csrf_token'], $_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token']);
}
function bk_redirect(string $path): never { header('Location: ' . $path); exit; }
function bk_user(): ?array { return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null; }
function bk_require_login(): array {
    $user = bk_user();
    if (!$user) bk_redirect('/login.php');
    // Super Admin view-as mode uses the already-authenticated admin session; do not bind it to the customer's device session.
    $bkImpersonating = !empty($_SESSION['bk_impersonation']['admin_user']) && is_array($_SESSION['bk_impersonation']['admin_user']);
    if (!$bkImpersonating && function_exists('bk_device_require_current')) bk_device_require_current();
    if (!$bkImpersonating && function_exists('bk_is_staff_session') && bk_is_staff_session()) {
        bk_staff_refresh_session();
        bk_staff_force_scope();
        $module = bk_module_for_page(basename((string)($_SERVER['PHP_SELF'] ?? '')));
        $action = bk_staff_request_action();
        if (!bk_staff_can($module, $action)) {
            http_response_code(403);
            exit('Access denied. Your staff role does not have permission for this action.');
        }
    }
    return $user;
}
function bk_auth_schema(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS bk_users (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(120) NOT NULL,
      email VARCHAR(190) NOT NULL UNIQUE,
      phone VARCHAR(25) DEFAULT NULL,
      password_hash VARCHAR(255) NOT NULL,
      role ENUM('admin','user') NOT NULL DEFAULT 'user',
      status ENUM('active','blocked') NOT NULL DEFAULT 'active',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      last_login_at DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_businesses (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      business_name VARCHAR(180) NOT NULL,
      business_type VARCHAR(80) DEFAULT NULL,
      phone VARCHAR(25) DEFAULT NULL,
      email VARCHAR(190) DEFAULT NULL,
      gstin VARCHAR(15) DEFAULT NULL,
      address VARCHAR(255) DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_business_user (user_id),
      CONSTRAINT fk_bk_business_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_companies (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      company_name VARCHAR(180) NOT NULL,
      gstin VARCHAR(15) DEFAULT NULL,
      phone VARCHAR(25) DEFAULT NULL,
      email VARCHAR(190) DEFAULT NULL,
      address VARCHAR(255) DEFAULT NULL,
      state VARCHAR(100) DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME DEFAULT NULL,
      INDEX idx_company_user (user_id),
      CONSTRAINT fk_bk_company_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_branches (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      business_id BIGINT UNSIGNED NOT NULL,
      branch_name VARCHAR(180) NOT NULL,
      gstin VARCHAR(15) DEFAULT NULL,
      phone VARCHAR(25) DEFAULT NULL,
      email VARCHAR(190) DEFAULT NULL,
      address VARCHAR(255) DEFAULT NULL,
      state VARCHAR(100) DEFAULT NULL,
      legacy_company_id BIGINT UNSIGNED DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME DEFAULT NULL,
      UNIQUE KEY uq_branch_legacy (legacy_company_id),
      INDEX idx_branch_user_business (user_id,business_id),
      CONSTRAINT fk_bk_branch_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE,
      CONSTRAINT fk_bk_branch_business FOREIGN KEY (business_id) REFERENCES bk_businesses(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Preserve legacy Company Master entries as branches under the user's first business.
    $db->query("INSERT IGNORE INTO bk_branches (user_id,business_id,branch_name,gstin,phone,email,address,state,legacy_company_id)
      SELECT c.user_id,b.id,c.company_name,c.gstin,c.phone,c.email,c.address,c.state,c.id
      FROM bk_companies c JOIN bk_businesses b ON b.user_id=c.user_id
      WHERE b.id=(SELECT MIN(b2.id) FROM bk_businesses b2 WHERE b2.user_id=c.user_id)");
    // Every existing business gets a default branch if it has none.
    $db->query("INSERT INTO bk_branches (user_id,business_id,branch_name,gstin,phone,email,address)
      SELECT b.user_id,b.id,CONCAT(b.business_name,' - Main Branch'),b.gstin,b.phone,b.email,b.address
      FROM bk_businesses b
      WHERE NOT EXISTS (SELECT 1 FROM bk_branches br WHERE br.business_id=b.id)");
    $db->query("CREATE TABLE IF NOT EXISTS bk_suppliers (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      business_id BIGINT UNSIGNED NOT NULL,
      branch_id BIGINT UNSIGNED NOT NULL,
      supplier_name VARCHAR(180) NOT NULL,
      contact_person VARCHAR(120) DEFAULT NULL,
      phone VARCHAR(25) DEFAULT NULL,
      email VARCHAR(190) DEFAULT NULL,
      gstin VARCHAR(15) DEFAULT NULL,
      address VARCHAR(255) DEFAULT NULL,
      state VARCHAR(100) DEFAULT NULL,
      opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME DEFAULT NULL,
      INDEX idx_supplier_scope (user_id,business_id,branch_id),
      CONSTRAINT fk_bk_supplier_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE,
      CONSTRAINT fk_bk_supplier_business FOREIGN KEY (business_id) REFERENCES bk_businesses(id) ON DELETE CASCADE,
      CONSTRAINT fk_bk_supplier_branch FOREIGN KEY (branch_id) REFERENCES bk_branches(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_purchases (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      business_id BIGINT UNSIGNED NOT NULL,
      branch_id BIGINT UNSIGNED NOT NULL,
      supplier_id BIGINT UNSIGNED NOT NULL,
      invoice_no VARCHAR(100) NOT NULL,
      invoice_date DATE NOT NULL,
      subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
      tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,
      grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,
      notes TEXT DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_purchase_scope (user_id,business_id,branch_id,invoice_date),
      CONSTRAINT fk_bk_purchase_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE,
      CONSTRAINT fk_bk_purchase_business FOREIGN KEY (business_id) REFERENCES bk_businesses(id) ON DELETE CASCADE,
      CONSTRAINT fk_bk_purchase_branch FOREIGN KEY (branch_id) REFERENCES bk_branches(id) ON DELETE CASCADE,
      CONSTRAINT fk_bk_purchase_supplier FOREIGN KEY (supplier_id) REFERENCES bk_suppliers(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_purchase_items (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      purchase_id BIGINT UNSIGNED NOT NULL,
      product_name VARCHAR(180) NOT NULL,
      sku VARCHAR(100) DEFAULT NULL,
      barcode VARCHAR(100) DEFAULT NULL,
      hsn VARCHAR(20) DEFAULT NULL,
      category VARCHAR(100) DEFAULT NULL,
      brand VARCHAR(100) DEFAULT NULL,
      color VARCHAR(80) DEFAULT NULL,
      size VARCHAR(50) DEFAULT NULL,
      unit VARCHAR(30) DEFAULT 'Pcs',
      qty DECIMAL(14,3) NOT NULL DEFAULT 0,
      purchase_rate DECIMAL(14,2) NOT NULL DEFAULT 0,
      sale_rate DECIMAL(14,2) NOT NULL DEFAULT 0,
      mrp DECIMAL(14,2) NOT NULL DEFAULT 0,
      gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
      line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
      INDEX idx_purchase_item (purchase_id),
      CONSTRAINT fk_bk_purchase_item_purchase FOREIGN KEY (purchase_id) REFERENCES bk_purchases(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Separate supplier invoice details from BillKendra's own purchase voucher number/date.
    $purchaseCols = [
      'our_invoice_no' => "ALTER TABLE bk_purchases ADD COLUMN our_invoice_no VARCHAR(100) DEFAULT NULL AFTER invoice_date",
      'our_invoice_date' => "ALTER TABLE bk_purchases ADD COLUMN our_invoice_date DATE DEFAULT NULL AFTER our_invoice_no"
    ];
    foreach ($purchaseCols as $col => $sql) {
      $exists = $db->query("SHOW COLUMNS FROM bk_purchases LIKE '".$db->real_escape_string($col)."'");
      if ($exists && $exists->num_rows === 0) $db->query($sql);
    }
    $db->query("CREATE TABLE IF NOT EXISTS bk_purchase_returns (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,supplier_id BIGINT UNSIGNED NOT NULL,purchase_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(100) NOT NULL,return_date DATE NOT NULL,subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,reason VARCHAR(255) DEFAULT NULL,notes TEXT DEFAULT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_return_scope(user_id,business_id,branch_id,return_date),INDEX idx_return_purchase(purchase_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_purchase_return_items (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,return_id BIGINT UNSIGNED NOT NULL,purchase_item_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(180) NOT NULL,sku VARCHAR(100) DEFAULT NULL,qty DECIMAL(14,3) NOT NULL DEFAULT 0,purchase_rate DECIMAL(14,2) NOT NULL DEFAULT 0,gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0,line_total DECIMAL(14,2) NOT NULL DEFAULT 0,INDEX idx_return_item(return_id),INDEX idx_return_source(purchase_item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Store optional business-specific item attributes without breaking existing purchase records.
    $extraColumn = $db->query("SHOW COLUMNS FROM bk_purchase_items LIKE 'extra_details'");
    if ($extraColumn && $extraColumn->num_rows === 0) { $db->query("ALTER TABLE bk_purchase_items ADD COLUMN extra_details TEXT DEFAULT NULL AFTER gst_percent"); }




}
bk_auth_schema($db);
require_once __DIR__ . '/access-control.php';
bk_access_schema($db);
require_once __DIR__ . '/device-sessions.php';
bk_device_schema($db);

// Persistent owner login: a random, revocable, hashed device token; password is never stored in a cookie.
$db->query("CREATE TABLE IF NOT EXISTS bk_remember_tokens (
 selector CHAR(24) NOT NULL PRIMARY KEY,
 token_hash CHAR(64) NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 expires_at DATETIME NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_remember_user(user_id),
 INDEX idx_remember_expiry(expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

function bk_remember_login(int $userId): void {
    $selector=bin2hex(random_bytes(12));
    $validator=bin2hex(random_bytes(32));
    $hash=hash('sha256',$validator);
    $expires=time()+31536000;
    $db=bk_db();
    $q=$db->prepare('INSERT INTO bk_remember_tokens(selector,token_hash,user_id,expires_at) VALUES(?,?,?,FROM_UNIXTIME(?))');
    $q->bind_param('ssii',$selector,$hash,$userId,$expires);
    $q->execute();$q->close();
    $secure=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
    setcookie('bk_remember',$selector.':'.$validator,['expires'=>$expires,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
}
function bk_restore_remembered_login(): void {
    if (bk_user() || empty($_COOKIE['bk_remember'])) return;
    $parts=explode(':',(string)$_COOKIE['bk_remember'],2);
    if(count($parts)!==2 || !preg_match('/^[a-f0-9]{24}$/',$parts[0]) || !preg_match('/^[a-f0-9]{64}$/',$parts[1])) return;
    [$selector,$validator]=$parts;
    $db=bk_db();
    $q=$db->prepare("SELECT t.token_hash,t.user_id,u.name,u.email,u.role,u.status FROM bk_remember_tokens t JOIN bk_users u ON u.id=t.user_id WHERE t.selector=? AND t.expires_at>NOW() LIMIT 1");
    $q->bind_param('s',$selector);$q->execute();$row=$q->get_result()->fetch_assoc();$q->close();
    if(!$row || $row['status']!=='active' || !hash_equals((string)$row['token_hash'],hash('sha256',$validator))){
        setcookie('bk_remember','',['expires'=>time()-3600,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Lax']);return;
    }
    session_regenerate_id(true);
    $_SESSION['user']=['id'=>(int)$row['user_id'],'name'=>$row['name'],'email'=>$row['email'],'role'=>$row['role']];
    if (!function_exists('bk_device_current_valid') || !bk_device_current_valid((int)$row['user_id'])) { unset($_SESSION['user']); setcookie('bk_remember','',['expires'=>time()-3600,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Lax']); return; }
    // Rotate the validator after every successful restoration.
    $next=bin2hex(random_bytes(32));$nextHash=hash('sha256',$next);
    $up=$db->prepare('UPDATE bk_remember_tokens SET token_hash=? WHERE selector=?');
    $up->bind_param('ss',$nextHash,$selector);$up->execute();$up->close();
    $secure=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
    setcookie('bk_remember',$selector.':'.$next,['expires'=>time()+31536000,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
}
bk_restore_remembered_login();

/**
 * Replace visible escaped line-break sequences in HTML text nodes only.
 * Keep script/style/code payloads intact.
 */
function bk_clean_visible_escaped_newlines(string $html): string {
    $headers = strtolower(implode(';', headers_list()));
    if (str_contains($headers, 'application/json') || str_contains($headers, 'text/csv')) {
        return $html;
    }

    // Keep the HTML tags in place and replace only their inner payload with a token.
    // This protects code blocks while still letting cleanup reach text after </style> or </script>.
    $protected = [];
    $html = preg_replace_callback(
        '~(<(script|style|pre|textarea|code)\b[^>]*>)(.*?)(</\2\s*>)~is',
        static function (array $match) use (&$protected): string {
            $token = "\x1A" . count($protected) . "\x1A";
            $protected[$token] = $match[3];
            return $match[1] . $token . $match[4];
        },
        $html
    ) ?? $html;

    $html = preg_replace_callback(
        '/(?<=>)[^<>]*(?=<)/s',
        static function (array $match): string {
            return str_replace(
                ["\\r\\n", "\\n", "\\r"],
                ["\n", "\n", "\n"],
                $match[0]
            );
        },
        $html
    ) ?? $html;

    $html = $protected ? strtr($html, $protected) : $html;

    // Render configured 728x90 and 320x50 Adsterra banners in that order on eligible BillKendra pages.
    // Keep authentication, payment, admin, PIMS and print flows ad-free.
    $adPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
    $adBase = basename($adPath);
    $adExcluded = str_starts_with($adPath, '/admin/')
        || str_starts_with($adPath, '/pims/')
        || in_array($adBase, [
            'login.php','register.php','forgot-password.php','logout.php',
            'checkout.php','payment-verify.php','razorpay-webhook.php',
            'purchase_invoice.php','sale_exchange_invoice.php','pass-admin.php',
            'print-settings.php','sales_diag.php','analytics-track.php'
        ], true)
        || str_contains($adPath, 'print');
    $isHtml = stripos($headers, 'application/json') === false
        && stripos($headers, 'text/csv') === false
        && (stripos($html, '<body') !== false);

    // Load Google AdSense Auto ads once on eligible HTML pages.
    // Existing pages with their own AdSense loader are left unchanged.
    if (!$adExcluded && $isHtml && stripos($html, 'adsbygoogle.js?client=ca-pub-2855937003549868') === false) {
        $adsenseTag = '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>';
        $headClose = strripos($html, '</head>');
        if ($headClose !== false) {
            $html = substr($html, 0, $headClose) . $adsenseTag . "\n" . substr($html, $headClose);
        }
    }
    if (!$adExcluded && $isHtml && stripos($html, 'id="bk-global-ad-728x90"') === false && stripos($html, 'id="bk-global-ad-320x50"') === false) {
        $adDb = $GLOBALS['db'] ?? null;
        if ($adDb instanceof mysqli && !$adDb->connect_errno) {
            $adMarkup = '';
            foreach (['728x90','320x50'] as $adSize) {
                $adKeys = ['adunit_'.$adSize.'_1_active','adunit_'.$adSize.'_1_pc','adunit_'.$adSize.'_1_mobile','adunit_'.$adSize.'_1_code'];
                $adValues = [];
                $adStmt = $adDb->prepare("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key IN (?,?,?,?)");
                if ($adStmt) {
                    $adStmt->bind_param('ssss', $adKeys[0],$adKeys[1],$adKeys[2],$adKeys[3]);
                    if ($adStmt->execute()) {
                        $adResult = $adStmt->get_result();
                        while ($adRow = $adResult->fetch_assoc()) $adValues[$adRow['setting_key']] = (string)$adRow['setting_value'];
                    }
                    $adStmt->close();
                }
                $adCode = trim($adValues[$adKeys[3]] ?? '');
                $adActive = ($adValues[$adKeys[0]] ?? '0') === '1';
                $adPc = ($adValues[$adKeys[1]] ?? '0') === '1';
                $adMobile = ($adValues[$adKeys[2]] ?? '0') === '1';
                if (!$adActive || $adCode === '' || stripos($adCode, 'bauval.org') !== false || (!$adPc && !$adMobile)) continue;
                $adId = 'bk-global-ad-'.$adSize;
                $adHeight = $adSize === '728x90' ? '90px' : '50px';
                $adWidth = $adSize === '728x90' ? '728px' : '320px';
                $adStyle = '<style>#'.$adId.'{width:100%;max-width:'.$adWidth.';min-height:'.$adHeight.';margin:0 auto 10px;display:flex;justify-content:center;align-items:center;overflow:hidden}#'.$adId.' iframe{max-width:100%}@media(max-width:767px){#'.$adId.'{'.($adMobile ? 'display:flex' : 'display:none').';max-width:100%;min-height:'.($adMobile ? $adHeight : '0').' }}@media(min-width:768px){#'.$adId.'{'.($adPc ? 'display:flex' : 'display:none').'}} </style>';
                $adMarkup .= $adStyle.'<div id="'.$adId.'" aria-label="Advertisement">'.$adCode.'</div>'."\n";
            }
            if ($adMarkup !== '') {
                // Put 728x90 first, then 320x50, directly below shared navigation.
                $navOpen = stripos($html, 'id="bk-main-nav"');
                $insertAt = false;
                if ($navOpen !== false) {
                    $navClose = stripos($html, '</nav>', $navOpen);
                    if ($navClose !== false) $insertAt = $navClose + strlen('</nav>');
                }
                if ($insertAt === false) {
                    $bodyOpen = stripos($html, '<body');
                    if ($bodyOpen !== false) {
                        $bodyEnd = strpos($html, '>', $bodyOpen);
                        if ($bodyEnd !== false) $insertAt = $bodyEnd + 1;
                    }
                }
                if ($insertAt !== false) $html = substr($html, 0, $insertAt)."\n".$adMarkup.substr($html, $insertAt);
            }
        }
    }

    // Render the Native Banner immediately before the page footer on eligible pages.
    if (!$adExcluded && $isHtml && stripos($html, 'id="bk-global-ad-nativebanner"') === false) {
        $nativeDb = $GLOBALS['db'] ?? null;
        if ($nativeDb instanceof mysqli && !$nativeDb->connect_errno) {
            $nativeKeys = ['adunit_nativebanner_1_active','adunit_nativebanner_1_pc','adunit_nativebanner_1_mobile','adunit_nativebanner_1_code'];
            $nativeValues = [];
            $nativeStmt = $nativeDb->prepare("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key IN (?,?,?,?)");
            if ($nativeStmt) {
                $nativeStmt->bind_param('ssss', $nativeKeys[0],$nativeKeys[1],$nativeKeys[2],$nativeKeys[3]);
                if ($nativeStmt->execute()) {
                    $nativeResult = $nativeStmt->get_result();
                    while ($nativeRow = $nativeResult->fetch_assoc()) $nativeValues[$nativeRow['setting_key']] = (string)$nativeRow['setting_value'];
                }
                $nativeStmt->close();
            }
            $nativeCode = trim($nativeValues[$nativeKeys[3]] ?? '');
            $nativeActive = ($nativeValues[$nativeKeys[0]] ?? '0') === '1';
            $nativePc = ($nativeValues[$nativeKeys[1]] ?? '0') === '1';
            $nativeMobile = ($nativeValues[$nativeKeys[2]] ?? '0') === '1';
            if ($nativeActive && $nativeCode !== '' && stripos($nativeCode, 'bauval.org') === false && ($nativePc || $nativeMobile)) {
                $nativeStyle = '<style>#bk-global-ad-nativebanner{width:100%;max-width:100%;min-height:100px;margin:18px auto;display:flex;justify-content:center;align-items:center;overflow:hidden}#bk-global-ad-nativebanner iframe{max-width:100%}@media(max-width:767px){#bk-global-ad-nativebanner{'.($nativeMobile?'display:flex':'display:none').'}}@media(min-width:768px){#bk-global-ad-nativebanner{'.($nativePc?'display:flex':'display:none').'}} </style>';
                $nativeMarkup = $nativeStyle.'<div id="bk-global-ad-nativebanner" aria-label="Advertisement">'.$nativeCode.'</div>';
                // Insert before the footer element (not merely before its closing tag).
                $footerOpen = strripos($html, '<footer');
                if ($footerOpen !== false) $html = substr($html, 0, $footerOpen).$nativeMarkup."\n".substr($html, $footerOpen);
                else {
                    $bodyClose = strripos($html, '</body>');
                    if ($bodyClose !== false) $html = substr($html, 0, $bodyClose).$nativeMarkup."\n".substr($html, $bodyClose);
                }
            }
        }
    }

    // Track every BillKendra PHP page through the shared output pipeline.
    // Admin reporting pages are intentionally excluded to avoid counting the operator's own traffic.
    $requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
    $skipAnalytics = str_starts_with($requestPath, '/admin/')
        || str_starts_with($requestPath, '/pims/')
        || $requestPath === '/analytics-track.php';

    if (!$skipAnalytics && stripos($html, '/includes/analytics.js') === false) {
        $tag = '<script src="/includes/analytics.js?v=20261229-3" defer></script>';
        $bodyPosition = strripos($html, '</body>');
        $htmlPosition = strripos($html, '</html>');
        if ($bodyPosition !== false) {
            $html = substr($html, 0, $bodyPosition) . $tag . "\n" . substr($html, $bodyPosition);
        } elseif ($htmlPosition !== false) {
            $html = substr($html, 0, $htmlPosition) . $tag . "\n" . substr($html, $htmlPosition);
        }
    }

    return $html;
}
ob_start('bk_clean_visible_escaped_newlines');
