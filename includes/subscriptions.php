<?php
declare(strict_types=1);

/** Subscription, plan and payment helpers. Secrets must live in config.php, never in Git. */
function bk_subscription_schema(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS bk_plan_catalog (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      code VARCHAR(30) NOT NULL UNIQUE,
      name VARCHAR(80) NOT NULL,
      description VARCHAR(255) DEFAULT NULL,
      monthly_price_paise BIGINT UNSIGNED NOT NULL DEFAULT 0,
      max_products INT UNSIGNED NOT NULL DEFAULT 0,
      max_staff INT UNSIGNED NOT NULL DEFAULT 0,
      max_branches INT UNSIGNED NOT NULL DEFAULT 1,
      max_devices INT UNSIGNED NOT NULL DEFAULT 1,
      monthly_invoices INT UNSIGNED NOT NULL DEFAULT 0,
      features_json LONGTEXT DEFAULT NULL,
      is_active TINYINT(1) NOT NULL DEFAULT 1,
      sort_order INT NOT NULL DEFAULT 0,
      updated_at DATETIME DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_user_subscriptions (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      plan_id BIGINT UNSIGNED DEFAULT NULL,
      plan_code VARCHAR(30) NOT NULL DEFAULT 'free',
      plan_name VARCHAR(80) NOT NULL DEFAULT 'Free',
      billing_period VARCHAR(20) NOT NULL DEFAULT 'monthly',
      status VARCHAR(20) NOT NULL DEFAULT 'active',
      starts_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      ends_at DATETIME DEFAULT NULL,
      last_order_id BIGINT UNSIGNED DEFAULT NULL,
      updated_at DATETIME DEFAULT NULL,
      UNIQUE KEY uq_subscription_user(user_id),
      INDEX idx_subscription_status(status,ends_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_subscription_coupons (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      code VARCHAR(40) NOT NULL UNIQUE,
      discount_type VARCHAR(12) NOT NULL DEFAULT 'percent',
      discount_value DECIMAL(10,2) NOT NULL DEFAULT 0,
      max_uses INT UNSIGNED NOT NULL DEFAULT 0,
      used_count INT UNSIGNED NOT NULL DEFAULT 0,
      starts_at DATETIME DEFAULT NULL,
      expires_at DATETIME DEFAULT NULL,
      is_active TINYINT(1) NOT NULL DEFAULT 1,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $deviceColumn = $db->query("SHOW COLUMNS FROM bk_plan_catalog LIKE 'max_devices'");
    if ($deviceColumn && $deviceColumn->num_rows === 0) $db->query("ALTER TABLE bk_plan_catalog ADD COLUMN max_devices INT UNSIGNED NOT NULL DEFAULT 1 AFTER max_branches");
    // Automatic first-purchase welcome offer: ₹50 off once per account.
    $db->query("INSERT IGNORE INTO bk_subscription_coupons (code,discount_type,discount_value,max_uses,is_active) VALUES ('WELCOME50','fixed',50,0,1)");

    $db->query("CREATE TABLE IF NOT EXISTS bk_subscription_orders (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      plan_id BIGINT UNSIGNED NOT NULL,
      plan_code VARCHAR(30) NOT NULL,
      plan_name VARCHAR(80) NOT NULL,
      billing_period VARCHAR(20) NOT NULL,
      duration_months TINYINT UNSIGNED NOT NULL,
      original_amount_paise BIGINT UNSIGNED NOT NULL DEFAULT 0,
      discount_amount_paise BIGINT UNSIGNED NOT NULL DEFAULT 0,
      amount_paise BIGINT UNSIGNED NOT NULL DEFAULT 0,
      coupon_code VARCHAR(40) DEFAULT NULL,
      currency CHAR(3) NOT NULL DEFAULT 'INR',
      status VARCHAR(20) NOT NULL DEFAULT 'created',
      gateway VARCHAR(30) NOT NULL DEFAULT 'razorpay',
      gateway_mode VARCHAR(12) NOT NULL DEFAULT 'unknown',
      gateway_order_id VARCHAR(80) DEFAULT NULL,
      gateway_payment_id VARCHAR(80) DEFAULT NULL,
      receipt VARCHAR(50) NOT NULL,
      notes VARCHAR(255) DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      paid_at DATETIME DEFAULT NULL,
      UNIQUE KEY uq_subscription_receipt(receipt),
      UNIQUE KEY uq_subscription_gateway_order(gateway_order_id),
      UNIQUE KEY uq_subscription_gateway_payment(gateway_payment_id),
      INDEX idx_orders_user(user_id,created_at),
      INDEX idx_orders_status(status,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_subscription_payments (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      order_id BIGINT UNSIGNED NOT NULL,
      user_id BIGINT UNSIGNED NOT NULL,
      gateway VARCHAR(30) NOT NULL,
      gateway_mode VARCHAR(12) NOT NULL DEFAULT 'unknown',
      gateway_payment_id VARCHAR(80) DEFAULT NULL,
      amount_paise BIGINT UNSIGNED NOT NULL DEFAULT 0,
      currency CHAR(3) NOT NULL DEFAULT 'INR',
      status VARCHAR(20) NOT NULL DEFAULT 'pending',
      raw_json LONGTEXT DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_payment_order(order_id),
      UNIQUE KEY uq_payment_gateway_id(gateway_payment_id),
      INDEX idx_payments_status(status,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Track Test/Live mode separately so test transactions are never counted as real collections.
    $modeColumns = [
      'bk_subscription_orders' => "ALTER TABLE bk_subscription_orders ADD COLUMN gateway_mode VARCHAR(12) NOT NULL DEFAULT 'unknown' AFTER gateway",
      'bk_subscription_payments' => "ALTER TABLE bk_subscription_payments ADD COLUMN gateway_mode VARCHAR(12) NOT NULL DEFAULT 'unknown' AFTER gateway"
    ];
    foreach ($modeColumns as $table => $sql) {
      $column = $db->query("SHOW COLUMNS FROM `".$table."` LIKE 'gateway_mode'");
      if ($column && $column->num_rows === 0) $db->query($sql);
    }
    $db->query("CREATE TABLE IF NOT EXISTS bk_subscription_webhook_events (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      gateway_event_id VARCHAR(120) NOT NULL,
      event_type VARCHAR(100) NOT NULL,
      processed TINYINT(1) NOT NULL DEFAULT 0,
      received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_gateway_event(gateway_event_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_subscription_audit (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      admin_user_id BIGINT UNSIGNED DEFAULT NULL,
      target_user_id BIGINT UNSIGNED DEFAULT NULL,
      action VARCHAR(80) NOT NULL,
      details VARCHAR(500) DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_sub_audit(created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_subscription_settings (
      setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
      setting_value LONGTEXT NOT NULL,
      updated_at DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Purchase column configuration is a JSON document larger than VARCHAR(255).
    // Upgrade existing installations as well as creating the table with LONGTEXT.
    $settingsColumn = $db->query("SHOW COLUMNS FROM bk_subscription_settings LIKE 'setting_value'");
    if ($settingsColumn && ($settingsMeta = $settingsColumn->fetch_assoc()) && strtolower((string)($settingsMeta['Type'] ?? '')) !== 'longtext') {
        if (!$db->query("ALTER TABLE bk_subscription_settings MODIFY setting_value LONGTEXT NOT NULL")) {
            error_log('BillKendra subscription settings column upgrade failed: '.$db->error);
        }
    }
    $db->query("INSERT IGNORE INTO bk_subscription_settings (setting_key,setting_value) VALUES ('half_year_discount','10'),('yearly_discount','20')");

    $seeds = [
      ['free','Free','For a small business getting started',0,100,1,1,1,100,['POS billing','Purchase and basic stock','Customer and supplier records','Basic reports','1 staff login','1 branch','1 device (mobile, tablet or PC)','Limited bulk import']],
      ['pro','Pro','For growing shops and regular billing',49900,5000,5,2,5,0,['Everything in Free','Advanced sales and purchase reports','Stock movement and low-stock reports','Excel and CSV import/export','5 staff logins','2 branches','Up to 5 devices: mobile, tablet and PC','Priority email support']],
      ['business','Business','For multi-location business operations',99900,25000,20,5,10,0,['Everything in Pro','Advanced business reports','Multi-branch operations','20 staff logins','5 branches','Up to 10 devices: mobile, tablet and PC','Bulk data tools','Priority support']]
    ];
    $stmt = $db->prepare("INSERT IGNORE INTO bk_plan_catalog (code,name,description,monthly_price_paise,max_products,max_staff,max_branches,max_devices,monthly_invoices,features_json,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    if ($stmt) {
        foreach ($seeds as $i => $p) {
            $json = json_encode($p[9], JSON_UNESCAPED_UNICODE);
            $sort = $i + 1;
            $stmt->bind_param('sssiiiiiisi', $p[0],$p[1],$p[2],$p[3],$p[4],$p[5],$p[6],$p[7],$p[8],$json,$sort);
            $stmt->execute();
        }
        $stmt->close();
    }
    // Plan limits are administrator-managed. Never overwrite saved values on page load.
}

function bk_subscription_discounts(mysqli $db): array {
    $values = ['half_year_discount'=>10.0,'yearly_discount'=>20.0];
    $r = $db->query("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key IN ('half_year_discount','yearly_discount')");
    if ($r) while ($row = $r->fetch_assoc()) $values[$row['setting_key']] = max(0,min(90,(float)$row['setting_value']));
    return ['half_yearly'=>$values['half_year_discount'],'yearly'=>$values['yearly_discount']];
}

function bk_is_super_admin(): bool {
    if (function_exists('bk_is_staff_session') && bk_is_staff_session()) return false;
    $configured = defined('BK_SUPER_ADMIN_EMAIL') ? strtolower(trim((string)BK_SUPER_ADMIN_EMAIL)) : '';
    if ($configured === '' || !filter_var($configured, FILTER_VALIDATE_EMAIL)) return false;
    $user = function_exists('bk_user') ? bk_user() : null;
    $email = is_array($user) ? strtolower(trim((string)($user['email'] ?? ''))) : '';
    return $email !== '' && hash_equals($configured, $email) && (($user['role'] ?? '') === 'admin');
}

function bk_subscription_ensure_free(mysqli $db, int $userId): void {
    if ($userId < 1) return;
    $stmt = $db->prepare("INSERT INTO bk_user_subscriptions (user_id,plan_id,plan_code,plan_name,billing_period,status,starts_at)
      SELECT ?,id,'free','Free','monthly','active',NOW() FROM bk_plan_catalog WHERE code='free'
      ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)");
    if ($stmt) { $stmt->bind_param('i',$userId); $stmt->execute(); $stmt->close(); }
}

function bk_subscription_current(mysqli $db, int $userId): array {
    bk_subscription_ensure_free($db,$userId);
    $stmt = $db->prepare("SELECT s.*,p.name AS catalog_plan_name,p.description AS plan_description,p.monthly_price_paise,p.max_products,p.max_staff,p.max_branches,p.max_devices,p.monthly_invoices,p.features_json
      FROM bk_user_subscriptions s LEFT JOIN bk_plan_catalog p ON p.id=s.plan_id WHERE s.user_id=? LIMIT 1");
    if (!$stmt) return [];
    $stmt->bind_param('i',$userId); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$row) return [];
    if ($row['status']==='active' && !empty($row['ends_at']) && strtotime((string)$row['ends_at']) < time()) {
        $up=$db->prepare("UPDATE bk_user_subscriptions s JOIN bk_plan_catalog p ON p.code='free' SET s.plan_id=p.id,s.plan_code='free',s.plan_name='Free',s.billing_period='monthly',s.status='active',s.starts_at=NOW(),s.ends_at=NULL,s.last_order_id=NULL,s.updated_at=NOW() WHERE s.user_id=? AND s.status='active'");
        if($up){
            $up->bind_param('i',$userId);
            $updated=$up->execute();
            $up->close();
            if($updated) return bk_subscription_current($db,$userId);
        }
    }
    if (!empty($row['catalog_plan_name'])) $row['plan_name']=(string)$row['catalog_plan_name'];
    return $row;
}

function bk_subscription_limit_status(mysqli $db, int $userId, string $metric): array {
    $sub=bk_subscription_current($db,$userId);
    $map=['branches'=>'max_branches','staff'=>'max_staff','products'=>'max_products','invoices'=>'monthly_invoices'];
    if(!isset($map[$metric])) return ['allowed'=>true,'used'=>0,'limit'=>0,'plan'=>(string)($sub['plan_name']??'Free')];
    $limit=max(0,(int)($sub[$map[$metric]]??0));
    $used=0;
    if($metric==='branches'){
        $st=$db->prepare("SELECT COUNT(*) FROM bk_branches WHERE user_id=?");
    }elseif($metric==='staff'){
        $st=$db->prepare("SELECT COUNT(*) FROM bk_staff WHERE user_id=? AND status='Active'");
    }elseif($metric==='products'){
        $st=$db->prepare("SELECT COUNT(*) FROM bk_product_profiles WHERE user_id=?");
    }else{
        $st=$db->prepare("SELECT COUNT(*) FROM bk_sales WHERE user_id=? AND invoice_date>=DATE_FORMAT(CURDATE(),'%Y-%m-01')");
    }
    if($st){$st->bind_param('i',$userId);$st->execute();$st->bind_result($used);$st->fetch();$st->close();}
    return ['allowed'=>$limit===0 || (int)$used<$limit,'used'=>(int)$used,'limit'=>$limit,'plan'=>(string)($sub['plan_name']??'Free')];
}

function bk_subscription_activate(mysqli $db, int $userId, int $planId, string $planCode, string $planName, string $period, int $months, ?int $orderId): bool {
    $ends = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->modify('+' . max(1,$months) . ' months')->format('Y-m-d H:i:s');
    $stmt = $db->prepare("INSERT INTO bk_user_subscriptions (user_id,plan_id,plan_code,plan_name,billing_period,status,starts_at,ends_at,last_order_id,updated_at)
      VALUES (?,?,?,?,?,'active',NOW(),?,?,NOW())
      ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),plan_code=VALUES(plan_code),plan_name=VALUES(plan_name),billing_period=VALUES(billing_period),status='active',starts_at=NOW(),ends_at=VALUES(ends_at),last_order_id=VALUES(last_order_id),updated_at=NOW()");
    if(!$stmt) return false;
    $stmt->bind_param('iissssi', $userId,$planId,$planCode,$planName,$period,$ends,$orderId);
    $ok=$stmt->execute(); $stmt->close(); return $ok;
}

function bk_subscription_mark_paid(mysqli $db, array $order, string $paymentId, ?array $paymentData=null): bool {
    $orderId=(int)($order['id']??0);
    if($orderId<1 || $paymentId==='') return false;
    try {
        $db->begin_transaction();
        $lock=$db->prepare("SELECT * FROM bk_subscription_orders WHERE id=? FOR UPDATE");
        if(!$lock) throw new RuntimeException('Order lookup failed.');
        $lock->bind_param('i',$orderId); $lock->execute(); $fresh=$lock->get_result()->fetch_assoc(); $lock->close();
        if(!$fresh) throw new RuntimeException('Order not found.');
        if(!empty($fresh['gateway_payment_id']) && !hash_equals((string)$fresh['gateway_payment_id'],$paymentId)) {
            throw new RuntimeException('A different payment is already attached to this order.');
        }
        $wasPaid=((string)$fresh['status']==='paid');
        $up=$db->prepare("UPDATE bk_subscription_orders SET status='paid',gateway_payment_id=?,paid_at=COALESCE(paid_at,NOW()) WHERE id=?");
        if(!$up) throw new RuntimeException('Order update failed.');
        $up->bind_param('si',$paymentId,$orderId);
        if(!$up->execute()) throw new RuntimeException('Order update failed.');
        $up->close();

        $payJson=$paymentData ? json_encode($paymentData,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) : null;
        $pay=$db->prepare("INSERT INTO bk_subscription_payments (order_id,user_id,gateway,gateway_mode,gateway_payment_id,amount_paise,currency,status,raw_json)
          VALUES (?,?,?,?,?,?,?,'captured',?) ON DUPLICATE KEY UPDATE gateway_mode=VALUES(gateway_mode),gateway_payment_id=VALUES(gateway_payment_id),status='captured',raw_json=VALUES(raw_json)");
        if(!$pay) throw new RuntimeException('Payment record failed.');
        $gateway=(string)$fresh['gateway']; $gatewayMode=(string)($fresh['gateway_mode']??'unknown'); $amount=(int)$fresh['amount_paise']; $currency=(string)$fresh['currency']; $uid=(int)$fresh['user_id'];
        $pay->bind_param('iisssiss',$orderId,$uid,$gateway,$gatewayMode,$paymentId,$amount,$currency,$payJson);
        if(!$pay->execute()) throw new RuntimeException('Payment record failed.');
        $pay->close();

        // Always reconcile the subscription from the verified, locked order.
        // This repairs cases where a payment was recorded as paid but plan activation
        // did not complete in an earlier deployment or webhook retry.
        $act=bk_subscription_activate($db,(int)$fresh['user_id'],(int)$fresh['plan_id'],(string)$fresh['plan_code'],(string)$fresh['plan_name'],(string)$fresh['billing_period'],(int)$fresh['duration_months'],$orderId);
        if(!$act) throw new RuntimeException('Subscription activation failed.');

        if(!$wasPaid && !empty($fresh['coupon_code'])) {
            $cp=$db->prepare("UPDATE bk_subscription_coupons SET used_count=used_count+1 WHERE code=?");
            if($cp){$cp->bind_param('s',$fresh['coupon_code']);$cp->execute();$cp->close();}
        }
        if(!$wasPaid) {
            $audit=$db->prepare("INSERT INTO bk_subscription_audit (target_user_id,action,details) VALUES (?,'payment_captured',?)");
            if($audit){$details='Order #'.$orderId.'; payment '.$paymentId;$uid=(int)$fresh['user_id'];$audit->bind_param('is',$uid,$details);$audit->execute();$audit->close();}
        }
        $db->commit();
        return true;
    } catch(Throwable $e) {
        $db->rollback();
        error_log('BillKendra subscription activation failed: '.$e->getMessage());
        return false;
    }
}

/**
 * Read Razorpay secrets from the hosting environment first, then from the
 * private config.php constants used by existing Hostinger deployments.
 * A plain .env file is not read by PHP automatically and must never be committed.
 */
function bk_razorpay_credential(string $environmentKey, string $constantName): string {
    $value = getenv($environmentKey);
    if ($value === false || trim((string)$value) === '') {
        $value = $_SERVER[$environmentKey] ?? $_ENV[$environmentKey] ?? '';
    }
    if ((!is_string($value) || trim($value) === '') && defined($constantName)) {
        $value = constant($constantName);
    }
    $value = is_string($value) ? trim($value) : '';
    if ($value === '' || preg_match('/^(YOUR_|REPLACE_|CHANGE_ME)/i', $value)) return '';
    return $value;
}

function bk_razorpay_key_id(): string {
    return bk_razorpay_credential('RAZORPAY_KEY_ID', 'BK_RAZORPAY_KEY_ID');
}

function bk_razorpay_key_secret(): string {
    return bk_razorpay_credential('RAZORPAY_KEY_SECRET', 'BK_RAZORPAY_KEY_SECRET');
}

function bk_razorpay_webhook_secret(): string {
    return bk_razorpay_credential('RAZORPAY_WEBHOOK_SECRET', 'BK_RAZORPAY_WEBHOOK_SECRET');
}

function bk_razorpay_request(string $method, string $path, ?array $payload=null): array {
    $key = bk_razorpay_key_id();
    $secret = bk_razorpay_key_secret();
    if ($key === '' || $secret === '' || !function_exists('curl_init')) {
        return ['ok'=>false,'error'=>'Payment gateway is not configured on the server.'];
    }
    $ch = curl_init('https://api.razorpay.com/v1'. $path);
    if ($ch === false) return ['ok'=>false,'error'=>'Payment gateway connection could not be started.'];
    $headers = ['Content-Type: application/json'];
    curl_setopt_array($ch,[
      CURLOPT_RETURNTRANSFER=>true,
      CURLOPT_CUSTOMREQUEST=>strtoupper($method),
      CURLOPT_USERPWD=>$key.':'.$secret,
      CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,
      CURLOPT_HTTPHEADER=>$headers,
      CURLOPT_CONNECTTIMEOUT=>10,
      CURLOPT_TIMEOUT=>25
    ]);
    if ($payload !== null) {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        if ($json === false) { curl_close($ch); return ['ok'=>false,'error'=>'Payment order data could not be prepared.']; }
        curl_setopt($ch,CURLOPT_POSTFIELDS,$json);
    }
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    $data = is_string($body) ? json_decode($body,true) : null;
    if ($body === false || $status < 200 || $status >= 300 || !is_array($data)) {
        error_log('BillKendra Razorpay API error: HTTP '.$status.' '.$error);
        return ['ok'=>false,'error'=>'Payment gateway could not complete the request. Please retry or contact support.'];
    }
    return ['ok'=>true,'data'=>$data];
}
