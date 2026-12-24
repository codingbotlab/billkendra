<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/subscriptions.php';
require_once __DIR__ . '/includes/support.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

try {
    $db = bk_db();
    bk_subscription_schema($db);
    bk_support_schema($db);
    $plans = [];
    $discounts = bk_subscription_discounts($db);
    $result = $db->query("SELECT code,name,description,monthly_price_paise,max_products,max_staff,max_branches,max_devices,monthly_invoices,features_json
        FROM bk_plan_catalog WHERE is_active=1 ORDER BY sort_order,id");
    if (!$result) {
        throw new RuntimeException('Could not load plan catalogue.');
    }
    while ($row = $result->fetch_assoc()) {
        $features = json_decode((string)($row['features_json'] ?? '[]'), true);
        if (!is_array($features)) $features = [];
        $features[] = 'Barcode label printing and product barcode management';
        $features = array_values(array_unique($features));
        $plans[] = [
            'code' => (string)$row['code'],
            'name' => (string)$row['name'],
            'description' => (string)($row['description'] ?? ''),
            'monthly_price_paise' => (int)$row['monthly_price_paise'],
            'max_products' => (int)$row['max_products'],
            'max_staff' => (int)$row['max_staff'],
            'max_branches' => (int)$row['max_branches'],
            'max_devices' => (int)($row['max_devices'] ?? 1),
            'monthly_invoices' => (int)$row['monthly_invoices'],
            'features' => array_values(array_filter(array_map(
                static fn($item): string => trim((string)$item),
                $features
            ), static fn(string $item): bool => $item !== ''))
        ];
    }
    echo json_encode(['ok'=>true,'plans'=>$plans,'discounts'=>['half_yearly'=>(int)($discounts['half_yearly']??0),'yearly'=>(int)($discounts['yearly']??0)]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    error_log('BillKendra public plan catalogue: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok'=>false,'plans'=>[]], JSON_UNESCAPED_UNICODE);
}
