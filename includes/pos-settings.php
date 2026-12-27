<?php
declare(strict_types=1);

/** Business-scoped Sales POS preferences. */
function bk_pos_settings_defaults(): array {
    return [
        'show_location_selector' => 1,
        'show_active_location' => 1,
        'show_invoice_date' => 1,
        'show_customer_name' => 1,
        'show_customer_phone' => 1,
        'show_billed_by_staff' => 1,
        'show_sold_by_staff' => 1,
        'show_payment_mode' => 1,
        'show_item_discount' => 1,
        'show_bill_discount' => 1,
        'show_notes' => 1,
        'show_clear_bill' => 1,
        'show_product_meta' => 1,
        'show_stock_in_search' => 1,
        'require_customer_name' => 0,
        'require_customer_phone' => 0,
        'require_billed_by_staff' => 0,
        'require_sold_by_staff' => 0,
        'enable_item_discount' => 1,
        'enable_bill_discount' => 1,
        'price_basis' => 'mrp',
        'default_payment_mode' => 'Cash',
        'tax_mode' => 'inclusive',
        'round_off_method' => 'normal',
        'round_off_nearest' => '0.00',
        'payment_cash' => 1,
        'payment_card' => 1,
        'payment_upi' => 1,

        // Exchange POS has its own independent copy of every POS preference.
        'exchange_show_location_selector' => 1,
        'exchange_show_active_location' => 1,
        'exchange_show_invoice_date' => 1,
        'exchange_show_customer_name' => 1,
        'exchange_show_customer_phone' => 1,
        'exchange_show_billed_by_staff' => 1,
        'exchange_show_sold_by_staff' => 1,
        'exchange_show_payment_mode' => 1,
        'exchange_show_item_discount' => 1,
        'exchange_show_bill_discount' => 1,
        'exchange_show_notes' => 1,
        'exchange_show_clear_bill' => 1,
        'exchange_show_product_meta' => 1,
        'exchange_show_stock_in_search' => 1,
        'exchange_require_customer_name' => 0,
        'exchange_require_customer_phone' => 0,
        'exchange_require_billed_by_staff' => 0,
        'exchange_require_sold_by_staff' => 0,
        'exchange_enable_item_discount' => 1,
        'exchange_enable_bill_discount' => 1,
        'exchange_price_basis' => 'mrp',
        'exchange_default_payment_mode' => 'Cash',
        'exchange_tax_mode' => 'inclusive',
        'exchange_round_off_method' => 'normal',
        'exchange_round_off_nearest' => '0.00',
        'exchange_payment_cash' => 1,
        'exchange_payment_card' => 1,
        'exchange_payment_upi' => 1,
    ];
}

function bk_pos_settings_schema(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS bk_pos_settings (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        business_id BIGINT UNSIGNED NOT NULL,
        settings_json LONGTEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_bk_pos_settings_user_business(user_id,business_id),
        INDEX idx_bk_pos_settings_business(business_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function bk_pos_settings_load(mysqli $db, int $userId, int $businessId): array {
    bk_pos_settings_schema($db);
    $settings = bk_pos_settings_defaults();
    $stmt = $db->prepare('SELECT settings_json FROM bk_pos_settings WHERE user_id=? AND business_id=? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('ii', $userId, $businessId);
        if ($stmt->execute()) {
            $row = $stmt->get_result()->fetch_assoc();
            if ($row) {
                $saved = json_decode((string)$row['settings_json'], true);
                if (is_array($saved)) {
                    $settings = array_merge($settings, $saved);
                    // Existing businesses keep their current POS behaviour until Exchange
                    // preferences are explicitly configured for the first time.
                    foreach (bk_pos_settings_defaults() as $key => $default) {
                        if (strpos($key, 'exchange_') === 0 && !array_key_exists($key, $saved)) {
                            $sourceKey = substr($key, 9);
                            if (array_key_exists($sourceKey, $settings)) $settings[$key] = $settings[$sourceKey];
                        }
                    }
                }
            } else {
                // Preserve the earlier Business Master preference for existing accounts.
                $column = $db->query("SHOW COLUMNS FROM bk_businesses LIKE 'require_customer_name'");
                if ($column && $column->num_rows > 0) {
                    $legacy = $db->prepare('SELECT require_customer_name FROM bk_businesses WHERE id=? AND user_id=? LIMIT 1');
                    if ($legacy) {
                        $legacy->bind_param('ii', $businessId, $userId);
                        if ($legacy->execute()) {
                            $legacyRow = $legacy->get_result()->fetch_assoc();
                            $settings['require_customer_name'] = (int)($legacyRow['require_customer_name'] ?? 0) === 1 ? 1 : 0;
                        }
                        $legacy->close();
                    }
                }
                // Also carry forward the legacy customer-name rule into Exchange POS.
                $settings['exchange_require_customer_name'] = $settings['require_customer_name'];
                if ($settings['exchange_require_customer_name']) $settings['exchange_show_customer_name'] = 1;
            }
        }
        $stmt->close();
    }
    foreach (bk_pos_settings_defaults() as $key => $default) {
        if (is_int($default)) $settings[$key] = !empty($settings[$key]) ? 1 : 0;
    }
    foreach (['', 'exchange_'] as $prefix) {
        $priceKey = $prefix . 'price_basis';
        $defaultModeKey = $prefix . 'default_payment_mode';
        $cashKey = $prefix . 'payment_cash';
        $upiKey = $prefix . 'payment_upi';
        $cardKey = $prefix . 'payment_card';
        $taxModeKey = $prefix . 'tax_mode';
        $roundMethodKey = $prefix . 'round_off_method';
        $roundNearestKey = $prefix . 'round_off_nearest';
        if (!in_array($settings[$taxModeKey] ?? 'inclusive', ['inclusive','exclusive'], true)) $settings[$taxModeKey] = 'inclusive';
        if (!in_array($settings[$roundMethodKey] ?? 'normal', ['none','normal','up','down'], true)) $settings[$roundMethodKey] = 'normal';
        $nearest = is_numeric($settings[$roundNearestKey] ?? null) ? (float)$settings[$roundNearestKey] : 0.0;
        $settings[$roundNearestKey] = number_format(max(0.0, min(1000.0, $nearest)), 2, '.', '');
        if (!in_array($settings[$priceKey], ['mrp', 'sale_rate'], true)) $settings[$priceKey] = 'mrp';
        if (!in_array($settings[$defaultModeKey], ['Cash', 'Card', 'UPI'], true)) $settings[$defaultModeKey] = 'Cash';
        if (!$settings[$cashKey] && !$settings[$cardKey] && !$settings[$upiKey]) $settings[$cashKey] = 1;
        $enabledModes = [];
        if ($settings[$cashKey]) $enabledModes[] = 'Cash';
        if ($settings[$upiKey]) $enabledModes[] = 'UPI';
        if ($settings[$cardKey]) $enabledModes[] = 'Card';
        if (!in_array($settings[$defaultModeKey], $enabledModes, true)) $settings[$defaultModeKey] = $enabledModes[0] ?? 'Cash';
        foreach (['customer_name','customer_phone','billed_by_staff','sold_by_staff'] as $field) {
            if (!empty($settings[$prefix . 'require_' . $field])) $settings[$prefix . 'show_' . $field] = 1;
        }
    }
    return $settings;
}

function bk_pos_settings_save(mysqli $db, int $userId, int $businessId, array $settings): bool {
    $settings = array_merge(bk_pos_settings_defaults(), $settings);
    foreach (bk_pos_settings_defaults() as $key => $default) {
        if (is_int($default)) $settings[$key] = !empty($settings[$key]) ? 1 : 0;
    }
    foreach (['', 'exchange_'] as $prefix) {
        $priceKey = $prefix . 'price_basis';
        $defaultModeKey = $prefix . 'default_payment_mode';
        $cashKey = $prefix . 'payment_cash';
        $upiKey = $prefix . 'payment_upi';
        $cardKey = $prefix . 'payment_card';
        $taxModeKey = $prefix . 'tax_mode';
        $roundMethodKey = $prefix . 'round_off_method';
        $roundNearestKey = $prefix . 'round_off_nearest';
        if (!in_array($settings[$taxModeKey] ?? 'inclusive', ['inclusive','exclusive'], true)) $settings[$taxModeKey] = 'inclusive';
        if (!in_array($settings[$roundMethodKey] ?? 'normal', ['none','normal','up','down'], true)) $settings[$roundMethodKey] = 'normal';
        $nearest = is_numeric($settings[$roundNearestKey] ?? null) ? (float)$settings[$roundNearestKey] : 0.0;
        $settings[$roundNearestKey] = number_format(max(0.0, min(1000.0, $nearest)), 2, '.', '');
        if (!in_array($settings[$priceKey], ['mrp', 'sale_rate'], true)) $settings[$priceKey] = 'mrp';
        if (!in_array($settings[$defaultModeKey], ['Cash', 'Card', 'UPI'], true)) $settings[$defaultModeKey] = 'Cash';
        if (!$settings[$cashKey] && !$settings[$cardKey] && !$settings[$upiKey]) $settings[$cashKey] = 1;
        $enabledModes = [];
        if ($settings[$cashKey]) $enabledModes[] = 'Cash';
        if ($settings[$upiKey]) $enabledModes[] = 'UPI';
        if ($settings[$cardKey]) $enabledModes[] = 'Card';
        if (!in_array($settings[$defaultModeKey], $enabledModes, true)) $settings[$defaultModeKey] = $enabledModes[0] ?? 'Cash';
        foreach (['customer_name','customer_phone','billed_by_staff','sold_by_staff'] as $field) {
            if (!empty($settings[$prefix . 'require_' . $field])) $settings[$prefix . 'show_' . $field] = 1;
        }
    }

    $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) return false;
    $stmt = $db->prepare('INSERT INTO bk_pos_settings(user_id,business_id,settings_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json)');
    if (!$stmt) return false;
    $stmt->bind_param('iis', $userId, $businessId, $json);
    $ok = $stmt->execute();
    $stmt->close();

    // Keep the legacy field in sync while older modules are phased out.
    try {
        $column = $db->query("SHOW COLUMNS FROM bk_businesses LIKE 'require_customer_name'");
        if ($column && $column->num_rows > 0) {
            $legacyValue = (int)$settings['require_customer_name'];
            $legacy = $db->prepare('UPDATE bk_businesses SET require_customer_name=? WHERE id=? AND user_id=?');
            if ($legacy) {
                $legacy->bind_param('iii', $legacyValue, $businessId, $userId);
                $legacy->execute();
                $legacy->close();
            }
        }
    } catch (Throwable $ignored) {}
    return $ok;
}


/** Super Admin controlled Sales POS defaults, applied after each business preference. */
function bk_pos_global_settings_load(mysqli $db): array {
    $defaults = bk_pos_settings_defaults();
    $salesDefaults = [];
    foreach ($defaults as $key => $value) {
        if (strpos($key, 'exchange_') !== 0) $salesDefaults[$key] = $value;
    }
    $result = $db->query("SELECT setting_value FROM bk_subscription_settings WHERE setting_key='sales_pos_global' LIMIT 1");
    if ($result && ($row = $result->fetch_assoc())) {
        $saved = json_decode((string)$row['setting_value'], true);
        if (is_array($saved)) $salesDefaults = array_merge($salesDefaults, $saved);
    }
    foreach ($salesDefaults as $key => $value) {
        if (is_int($defaults[$key] ?? null)) $salesDefaults[$key] = !empty($value) ? 1 : 0;
    }
    if (!$salesDefaults['payment_cash'] && !$salesDefaults['payment_card'] && !$salesDefaults['payment_upi']) $salesDefaults['payment_cash'] = 1;
    $enabled = [];
    if (!empty($salesDefaults['payment_cash'])) $enabled[] = 'Cash';
    if (!empty($salesDefaults['payment_upi'])) $enabled[] = 'UPI';
    if (!empty($salesDefaults['payment_card'])) $enabled[] = 'Card';
    if (!in_array($salesDefaults['default_payment_mode'], $enabled, true)) $salesDefaults['default_payment_mode'] = $enabled[0] ?? 'Cash';
    foreach (['customer_name','customer_phone','billed_by_staff','sold_by_staff'] as $field) {
        if (!empty($salesDefaults['require_'.$field])) $salesDefaults['show_'.$field] = 1;
    }
    if (!in_array($salesDefaults['price_basis'], ['mrp','sale_rate'], true)) $salesDefaults['price_basis'] = 'mrp';
    if (!in_array($salesDefaults['tax_mode'] ?? 'inclusive', ['inclusive','exclusive'], true)) $salesDefaults['tax_mode'] = 'inclusive';
    if (!in_array($salesDefaults['round_off_method'] ?? 'normal', ['none','normal','up','down'], true)) $salesDefaults['round_off_method'] = 'normal';
    $nearest = is_numeric($salesDefaults['round_off_nearest'] ?? null) ? (float)$salesDefaults['round_off_nearest'] : 0.0;
    $salesDefaults['round_off_nearest'] = number_format(max(0.0, min(1000.0, $nearest)), 2, '.', '');
    return $salesDefaults;
}
