<?php
declare(strict_types=1);

/**
 * BillKendra Sale Exchange schema.
 * Exchange bills are deliberately separate from bk_sales/bk_sale_items.
 */
function bk_sale_exchange_ensure_schema(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS bk_sale_exchanges (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        business_id BIGINT UNSIGNED NOT NULL,
        branch_id BIGINT UNSIGNED NOT NULL,
        billed_by_staff_id BIGINT UNSIGNED DEFAULT NULL,
        sale_id BIGINT UNSIGNED NOT NULL,
        exchange_no VARCHAR(100) NOT NULL,
        exchange_date DATE NOT NULL,
        original_invoice_no VARCHAR(100) NOT NULL,
        customer_name VARCHAR(180) DEFAULT NULL,
        customer_phone VARCHAR(30) DEFAULT NULL,
        return_subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
        return_tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,
        return_total DECIMAL(14,2) NOT NULL DEFAULT 0,
        replacement_subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
        replacement_tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,
        replacement_total DECIMAL(14,2) NOT NULL DEFAULT 0,
        difference_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
        replacement_discount_total DECIMAL(14,2) NOT NULL DEFAULT 0,
        replacement_bill_discount DECIMAL(14,2) NOT NULL DEFAULT 0,
        settlement_type VARCHAR(30) NOT NULL DEFAULT 'even',
        settlement_mode VARCHAR(30) DEFAULT NULL,
        refund_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
        credit_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
        reason VARCHAR(255) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_sale_exchange_no(user_id,business_id,branch_id,exchange_no),
        INDEX idx_sale_exchange_scope(user_id,business_id,branch_id,exchange_date),
        INDEX idx_sale_exchange_sale(sale_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $db->query("ALTER TABLE bk_sale_exchanges ADD COLUMN IF NOT EXISTS replacement_discount_total DECIMAL(14,2) NOT NULL DEFAULT 0");
    $db->query("ALTER TABLE bk_sale_exchanges ADD COLUMN IF NOT EXISTS replacement_bill_discount DECIMAL(14,2) NOT NULL DEFAULT 0");
    $db->query("ALTER TABLE bk_sale_exchanges ADD COLUMN IF NOT EXISTS billed_by_staff_id BIGINT UNSIGNED DEFAULT NULL");

    $db->query("CREATE TABLE IF NOT EXISTS bk_sale_exchange_return_items (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        exchange_id BIGINT UNSIGNED NOT NULL,
        sale_item_id BIGINT UNSIGNED NOT NULL,
        purchase_item_id BIGINT UNSIGNED NOT NULL,
        product_name VARCHAR(180) NOT NULL,
        sku VARCHAR(100) DEFAULT NULL,
        barcode VARCHAR(100) DEFAULT NULL,
        brand VARCHAR(160) DEFAULT NULL,
        qty DECIMAL(14,3) NOT NULL DEFAULT 0,
        sale_rate DECIMAL(14,2) NOT NULL DEFAULT 0,
        gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
        line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
        discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
        discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
        INDEX idx_exchange_return_header(exchange_id),
        INDEX idx_exchange_return_sale_item(sale_item_id),
        INDEX idx_exchange_return_purchase_item(purchase_item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $db->query("CREATE TABLE IF NOT EXISTS bk_sale_exchange_new_items (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        exchange_id BIGINT UNSIGNED NOT NULL,
        purchase_item_id BIGINT UNSIGNED NOT NULL,
        sold_by_staff_id BIGINT UNSIGNED DEFAULT NULL,
        product_name VARCHAR(180) NOT NULL,
        sku VARCHAR(100) DEFAULT NULL,
        barcode VARCHAR(100) DEFAULT NULL,
        brand VARCHAR(160) DEFAULT NULL,
        qty DECIMAL(14,3) NOT NULL DEFAULT 0,
        sale_rate DECIMAL(14,2) NOT NULL DEFAULT 0,
        gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
        line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
        discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
        item_discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
        bill_discount_share DECIMAL(14,2) NOT NULL DEFAULT 0,
        INDEX idx_exchange_new_header(exchange_id),
        INDEX idx_exchange_new_purchase_item(purchase_item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("ALTER TABLE bk_sale_exchange_return_items ADD COLUMN IF NOT EXISTS brand VARCHAR(160) DEFAULT NULL AFTER barcode");
    $db->query("ALTER TABLE bk_sale_exchange_return_items ADD COLUMN IF NOT EXISTS discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0");
    $db->query("ALTER TABLE bk_sale_exchange_return_items ADD COLUMN IF NOT EXISTS discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0");
    $db->query("ALTER TABLE bk_sale_exchange_new_items ADD COLUMN IF NOT EXISTS brand VARCHAR(160) DEFAULT NULL AFTER barcode");
    $db->query("ALTER TABLE bk_sale_exchange_new_items ADD COLUMN IF NOT EXISTS discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0");
    $db->query("ALTER TABLE bk_sale_exchange_new_items ADD COLUMN IF NOT EXISTS item_discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0");
    $db->query("ALTER TABLE bk_sale_exchange_new_items ADD COLUMN IF NOT EXISTS bill_discount_share DECIMAL(14,2) NOT NULL DEFAULT 0");
    $db->query("ALTER TABLE bk_sale_exchange_new_items ADD COLUMN IF NOT EXISTS sold_by_staff_id BIGINT UNSIGNED DEFAULT NULL");
}
