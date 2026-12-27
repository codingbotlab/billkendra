<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/billing-calculations.php';

$checks = 0;
$assertNear = static function (float $actual, float $expected, string $label) use (&$checks): void {
    $checks++;
    if (abs($actual - $expected) > 0.011) {
        throw new RuntimeException($label . ': expected ' . $expected . ', got ' . $actual);
    }
};

$saleInclusive = bk_calculate_sales_document([
    ['qty' => 2, 'rate' => 118, 'gst_percent' => 18, 'discount_percent' => 0],
], ['tax_mode' => 'inclusive']);
$assertNear($saleInclusive['subtotal'], 236, 'Inclusive subtotal');
$assertNear($saleInclusive['taxable_total'], 200, 'Inclusive taxable');
$assertNear($saleInclusive['tax_total'], 36, 'Inclusive GST');
$assertNear($saleInclusive['grand_total'], 236, 'Inclusive grand total');

$saleExclusive = bk_calculate_sales_document([
    ['qty' => 2, 'rate' => 100, 'gst_percent' => 18, 'discount_percent' => 0, 'tax_mode' => 'exclusive'],
], ['tax_mode' => 'inclusive']);
$assertNear($saleExclusive['taxable_total'], 200, 'Exclusive taxable');
$assertNear($saleExclusive['tax_total'], 36, 'Exclusive GST');
$assertNear($saleExclusive['grand_total'], 236, 'Exclusive grand total');

$saleLegacyShape = bk_calculate_sales_document([
    ['qty' => 1, 'rate' => 118, 'gst' => 18, 'discount_percent' => 0],
], ['tax_mode' => 'inclusive']);
$assertNear($saleLegacyShape['tax_total'], 18, 'Sales POS legacy gst key is accepted');
$assertNear($saleLegacyShape['grand_total'], 118, 'Sales POS legacy GST total is preserved');

$saleFractional = bk_calculate_sales_document([
    ['qty' => 1.25, 'rate' => 100, 'gst_percent' => 0, 'discount_percent' => 0],
], ['tax_mode' => 'inclusive']);
$assertNear($saleFractional['grand_total'], 125, 'Fractional quantity');

$saleDiscounted = bk_calculate_sales_document([
    ['qty' => 1, 'rate' => 118, 'gst_percent' => 18, 'discount_percent' => 10],
    ['qty' => 1, 'rate' => 118, 'gst_percent' => 18, 'discount_percent' => 0],
], ['bill_discount_amount' => 10, 'tax_mode' => 'inclusive']);
$assertNear($saleDiscounted['discount_total'], 21.80, 'Item and bill discount');
$assertNear($saleDiscounted['grand_total'], 214.20, 'Discounted invoice total');
$assertNear($saleDiscounted['taxable_total'] + $saleDiscounted['tax_total'], $saleDiscounted['grand_total'], 'Discounted tax reconciliation');

$rounded = bk_calc_round_total(236.49, 'normal', 1.0);
$assertNear($rounded['after'], 236, 'Normal round off');
$assertNear($rounded['round_off'], -0.49, 'Round off delta');

$purchaseIntra = bk_calculate_purchase_line([
    'qty' => 2, 'purchase_rate' => 100, 'discount_amount' => 10,
    'gst_percent' => 18, 'cgst_percent' => 0, 'sgst_percent' => 0, 'igst_percent' => 0,
], 'intra');
$assertNear($purchaseIntra['taxable_amount'], 190, 'Purchase taxable uses purchase rate and discount');
$assertNear($purchaseIntra['cgst_amount'], 17.10, 'Purchase CGST');
$assertNear($purchaseIntra['sgst_amount'], 17.10, 'Purchase SGST');
$assertNear($purchaseIntra['line_total'], 224.20, 'Purchase invoice line total');

$partialPurchaseReturn = bk_calculate_purchase_line([
    'qty' => 2, 'purchase_rate' => 100, 'discount_amount' => 10,
    'gst_percent' => 18, 'cgst_percent' => 0, 'sgst_percent' => 0, 'igst_percent' => 0,
], 'intra');
$assertNear($partialPurchaseReturn['taxable_amount'], 190, 'Pro-rated purchase return discount');
$assertNear($partialPurchaseReturn['tax_total'], 34.20, 'Pro-rated purchase return GST');
$assertNear($partialPurchaseReturn['line_total'], 224.20, 'Pro-rated purchase return total');

$purchaseInter = bk_calculate_purchase_line([
    'qty' => 2, 'purchase_rate' => 100, 'discount_amount' => 10,
    'gst_percent' => 18, 'cgst_percent' => 0, 'sgst_percent' => 0, 'igst_percent' => 0,
], 'inter');
$assertNear($purchaseInter['igst_amount'], 34.20, 'Purchase IGST');
$assertNear($purchaseInter['line_total'], 224.20, 'Inter-state purchase line total');

$payment = bk_calculate_payment_settlement(224.20, [
    ['mode' => 'Cash', 'amount' => 200],
    ['mode' => 'UPI', 'amount' => 24.20],
], 250);
$assertNear($payment['paid_total'], 224.20, 'Split payment total');
$assertNear($payment['balance_due'], 0, 'Split payment balance');
$assertNear($payment['change_due'], 50, 'Cash change due');

echo 'OK ' . $checks . ' billing calculation assertions' . PHP_EOL;
