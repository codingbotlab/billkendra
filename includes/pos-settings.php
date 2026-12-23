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
        'payment_cash' => 1,
        'payment_card' => 1,
        'payment_upi' => 1,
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
                if (is_array($saved)) $settings = array_merge($settings, $saved);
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
            }
        }
        $stmt->close();
    }
    foreach (bk_pos_settings_defaults() as $key => $default) {
        if (is_int($default)) $settings[$key] = !empty($settings[$key]) ? 1 : 0;
    }
    if (!in_array($settings['price_basis'], ['mrp', 'sale_rate'], true)) $settings['price_basis'] = 'mrp';
    if (!in_array($settings['default_payment_mode'], ['Cash', 'Card', 'UPI'], true)) $settings['default_payment_mode'] = 'Cash';
    $enabledModes = [];
    if ($settings['payment_cash']) $enabledModes[] = 'Cash';
    if ($settings['payment_upi']) $enabledModes[] = 'UPI';
    if ($settings['payment_card']) $enabledModes[] = 'Card';
    if (!in_array($settings['default_payment_mode'], $enabledModes, true)) $settings['default_payment_mode'] = $enabledModes[0] ?? 'Cash';
    if (!$settings['payment_cash'] && !$settings['payment_card'] && !$settings['payment_upi']) $settings['payment_cash'] = 1;
    if ($settings['require_customer_name']) $settings['show_customer_name'] = 1;
    if ($settings['require_customer_phone']) $settings['show_customer_phone'] = 1;
    if ($settings['require_billed_by_staff']) $settings['show_billed_by_staff'] = 1;
    if ($settings['require_sold_by_staff']) $settings['show_sold_by_staff'] = 1;
    return $settings;
}

function bk_pos_settings_save(mysqli $db, int $userId, int $businessId, array $settings): bool {
    $settings = array_merge(bk_pos_settings_defaults(), $settings);
    foreach (bk_pos_settings_defaults() as $key => $default) {
        if (is_int($default)) $settings[$key] = !empty($settings[$key]) ? 1 : 0;
    }
    if (!in_array($settings['price_basis'], ['mrp', 'sale_rate'], true)) $settings['price_basis'] = 'mrp';
    if (!in_array($settings['default_payment_mode'], ['Cash', 'Card', 'UPI'], true)) $settings['default_payment_mode'] = 'Cash';
    if (!$settings['payment_cash'] && !$settings['payment_card'] && !$settings['payment_upi']) $settings['payment_cash'] = 1;
    $enabledModes = [];
    if ($settings['payment_cash']) $enabledModes[] = 'Cash';
    if ($settings['payment_upi']) $enabledModes[] = 'UPI';
    if ($settings['payment_card']) $enabledModes[] = 'Card';
    if (!in_array($settings['default_payment_mode'], $enabledModes, true)) $settings['default_payment_mode'] = $enabledModes[0] ?? 'Cash';
    if ($settings['require_customer_name']) $settings['show_customer_name'] = 1;
    if ($settings['require_customer_phone']) $settings['show_customer_phone'] = 1;
    if ($settings['require_billed_by_staff']) $settings['show_billed_by_staff'] = 1;
    if ($settings['require_sold_by_staff']) $settings['show_sold_by_staff'] = 1;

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
