<?php
declare(strict_types=1);

/**
 * BillKendra's own billing calculation engine.
 *
 * Amounts are calculated in integer-paise precision at document line boundaries.
 * Sales default to tax-inclusive pricing to preserve existing BillKendra invoices;
 * purchase rates are explicitly treated as pre-GST because Purchase.php labels
 * them "Purchase Rate (before GST)".
 */

if (!function_exists('bk_calc_money')) {
    function bk_calc_money(float $value): float {
        return round($value, 2, PHP_ROUND_HALF_UP);
    }
}

if (!function_exists('bk_calc_clamp_percent')) {
    function bk_calc_clamp_percent($value): float {
        return max(0.0, min(100.0, (float)$value));
    }
}

if (!function_exists('bk_calc_round_total')) {
    function bk_calc_round_total(float $amount, string $method = 'none', float $nearest = 0.0): array {
        $amount = bk_calc_money($amount);
        $nearest = max(0.0, (float)$nearest);
        $method = strtolower(trim($method));
        if ($nearest <= 0.0 || !in_array($method, ['normal', 'up', 'down'], true)) {
            return ['before' => $amount, 'round_off' => 0.0, 'after' => $amount];
        }

        $units = $amount / $nearest;
        if ($method === 'up') {
            $rounded = ceil($units - 0.000000001) * $nearest;
        } elseif ($method === 'down') {
            $rounded = floor($units + 0.000000001) * $nearest;
        } else {
            $rounded = round($units, 0, PHP_ROUND_HALF_UP) * $nearest;
        }
        $after = bk_calc_money($rounded);
        return ['before' => $amount, 'round_off' => bk_calc_money($after - $amount), 'after' => $after];
    }
}

if (!function_exists('bk_calculate_sales_document')) {
    /**
     * $items: qty, rate, gst_percent, discount_percent, tax_mode (optional).
     * $options: bill_discount_amount, bill_discount_percent, tax_mode,
     *           round_off_method, round_off_nearest.
     */
    function bk_calculate_sales_document(array $items, array $options = []): array {
        $defaultTaxMode = strtolower((string)($options['tax_mode'] ?? 'inclusive'));
        if (!in_array($defaultTaxMode, ['inclusive', 'exclusive'], true)) $defaultTaxMode = 'inclusive';

        $prepared = [];
        $subtotalRaw = 0.0;
        $itemDiscountRaw = 0.0;
        foreach ($items as $index => $item) {
            $qty = max(0.0, (float)($item['qty'] ?? 0));
            $rate = max(0.0, (float)($item['rate'] ?? 0));
            if ($qty <= 0.0) continue;

            $gst = bk_calc_clamp_percent($item['gst_percent'] ?? $item['gst'] ?? 0);
            $discountPercent = bk_calc_clamp_percent($item['discount_percent'] ?? 0);
            $base = $qty * $rate;
            $itemDiscount = $base * $discountPercent / 100.0;
            $netBeforeBillDiscount = max(0.0, $base - $itemDiscount);
            $subtotalRaw += $base;
            $itemDiscountRaw += $itemDiscount;

            $mode = strtolower((string)($item['tax_mode'] ?? $defaultTaxMode));
            if (!in_array($mode, ['inclusive', 'exclusive'], true)) $mode = $defaultTaxMode;
            $prepared[] = [
                'source_index' => $index,
                'qty' => $qty,
                'rate' => $rate,
                'gst_percent' => $gst,
                'discount_percent' => $discountPercent,
                'base_raw' => $base,
                'item_discount_raw' => $itemDiscount,
                'net_raw' => $netBeforeBillDiscount,
                'tax_mode' => $mode,
            ];
        }

        $remainingAfterItemDiscount = max(0.0, $subtotalRaw - $itemDiscountRaw);
        $billDiscount = max(0.0, (float)($options['bill_discount_amount'] ?? 0));
        $billDiscountPercent = bk_calc_clamp_percent($options['bill_discount_percent'] ?? 0);
        if ($billDiscountPercent > 0.0) {
            $billDiscount += $remainingAfterItemDiscount * $billDiscountPercent / 100.0;
        }
        $billDiscount = min($billDiscount, $remainingAfterItemDiscount);
        $billDiscount = bk_calc_money($billDiscount);

        $remainingPaise = (int)round(max(0.0, $remainingAfterItemDiscount - $billDiscount) * 100, 0, PHP_ROUND_HALF_UP);
        $allocatedPaise = 0;
        $lineCount = count($prepared);
        $subtotal = bk_calc_money($subtotalRaw);
        $itemDiscountTotal = bk_calc_money($itemDiscountRaw);
        $taxableTotal = 0.0;
        $taxTotal = 0.0;
        $lineTotalSum = 0.0;

        foreach ($prepared as $position => &$line) {
            if ($position === $lineCount - 1) {
                $lineNetPaise = max(0, $remainingPaise - $allocatedPaise);
            } else {
                $shareRaw = $remainingAfterItemDiscount > 0.0
                    ? $billDiscount * ($line['net_raw'] / $remainingAfterItemDiscount)
                    : 0.0;
                $lineNetPaise = max(0, (int)round(($line['net_raw'] - $shareRaw) * 100, 0, PHP_ROUND_HALF_UP));
                $allocatedPaise += $lineNetPaise;
            }
            $lineGross = $lineNetPaise / 100.0;
            $gst = $line['gst_percent'];

            if ($line['tax_mode'] === 'exclusive') {
                $taxable = bk_calc_money($lineGross);
                $taxAmount = bk_calc_money($taxable * $gst / 100.0);
                $lineTotal = bk_calc_money($taxable + $taxAmount);
            } else {
                $lineTotal = bk_calc_money($lineGross);
                $taxAmount = $gst > 0.0
                    ? bk_calc_money($lineTotal * $gst / (100.0 + $gst))
                    : 0.0;
                $taxable = bk_calc_money($lineTotal - $taxAmount);
            }

            $line['item_discount'] = bk_calc_money($line['item_discount_raw']);
            $line['bill_discount_share'] = bk_calc_money(max(0.0, $line['net_raw'] - $lineGross));
            $line['taxable_amount'] = $taxable;
            $line['tax_amount'] = $taxAmount;
            $line['line_total'] = $lineTotal;
            $line['base_amount'] = bk_calc_money($line['base_raw']);

            $taxableTotal += $taxable;
            $taxTotal += $taxAmount;
            $lineTotalSum += $lineTotal;

            unset($line['base_raw'], $line['item_discount_raw'], $line['net_raw']);
        }
        unset($line);

        $rounding = bk_calc_round_total(
            bk_calc_money($lineTotalSum),
            (string)($options['round_off_method'] ?? 'none'),
            (float)($options['round_off_nearest'] ?? 0)
        );

        return [
            'lines' => $prepared,
            'subtotal' => $subtotal,
            'item_discount_total' => $itemDiscountTotal,
            'bill_discount_total' => $billDiscount,
            'discount_total' => bk_calc_money($itemDiscountTotal + $billDiscount),
            'taxable_total' => bk_calc_money($taxableTotal),
            'tax_total' => bk_calc_money($taxTotal),
            'grand_before_round' => $rounding['before'],
            'round_off' => $rounding['round_off'],
            'grand_total' => $rounding['after'],
        ];
    }
}

if (!function_exists('bk_calculate_purchase_line')) {
    /**
     * Purchase Rate is pre-GST. Discount is an invoice-line amount, not per unit.
     * For intra-state invoices CGST/SGST are used; for inter-state invoices IGST.
     * If component rates are blank, GST% from the item master is the fallback.
     */
    function bk_calculate_purchase_line(array $item, string $taxType = 'intra'): array {
        $qty = max(0.0, (float)($item['qty'] ?? 0));
        $rate = max(0.0, (float)($item['purchase_rate'] ?? 0));
        $gst = bk_calc_clamp_percent($item['gst_percent'] ?? 0);
        $gross = $qty * $rate;
        $discount = min($gross, max(0.0, (float)($item['discount_amount'] ?? 0)));
        $taxable = bk_calc_money(max(0.0, $gross - $discount));

        $taxType = strtolower(trim($taxType));
        if (!in_array($taxType, ['intra', 'inter'], true)) $taxType = 'intra';

        if ($taxType === 'inter') {
            $cgstPercent = 0.0;
            $sgstPercent = 0.0;
            $igstInput = bk_calc_clamp_percent($item['igst_percent'] ?? 0);
            $igstPercent = $igstInput > 0.0 ? $igstInput : $gst;
        } else {
            $cgstInput = bk_calc_clamp_percent($item['cgst_percent'] ?? 0);
            $sgstInput = bk_calc_clamp_percent($item['sgst_percent'] ?? 0);
            $cgstPercent = $cgstInput > 0.0 ? $cgstInput : ($gst / 2.0);
            $sgstPercent = $sgstInput > 0.0 ? $sgstInput : ($cgstInput > 0.0 ? $cgstInput : ($gst / 2.0));
            $igstPercent = 0.0;
        }

        $cgstAmount = bk_calc_money($taxable * $cgstPercent / 100.0);
        $sgstAmount = bk_calc_money($taxable * $sgstPercent / 100.0);
        $igstAmount = bk_calc_money($taxable * $igstPercent / 100.0);
        $taxTotal = bk_calc_money($cgstAmount + $sgstAmount + $igstAmount);
        $lineTotal = bk_calc_money($taxable + $taxTotal);

        return [
            'qty' => $qty,
            'purchase_rate' => $rate,
            'gross_amount' => bk_calc_money($gross),
            'discount_amount' => bk_calc_money($discount),
            'taxable_amount' => $taxable,
            'cgst_percent' => $cgstPercent,
            'cgst_amount' => $cgstAmount,
            'sgst_percent' => $sgstPercent,
            'sgst_amount' => $sgstAmount,
            'igst_percent' => $igstPercent,
            'igst_amount' => $igstAmount,
            'tax_total' => $taxTotal,
            'line_total' => $lineTotal,
        ];
    }
}

if (!function_exists('bk_calculate_payment_settlement')) {
    /**
     * $payments is a list of ['mode' => 'Cash|Card|UPI|Cheque|Bank', 'amount' => number].
     */
    function bk_calculate_payment_settlement(float $grandTotal, array $payments, float $cashTendered = 0.0): array {
        $grandTotal = bk_calc_money(max(0.0, $grandTotal));
        $paidTotal = 0.0;
        $cashAllocated = 0.0;
        $clean = [];
        foreach ($payments as $payment) {
            $mode = trim((string)($payment['mode'] ?? ''));
            $amount = bk_calc_money(max(0.0, (float)($payment['amount'] ?? 0)));
            if ($mode === '' || $amount <= 0.0) continue;
            $clean[] = ['mode' => $mode, 'amount' => $amount];
            $paidTotal += $amount;
            if (strcasecmp($mode, 'Cash') === 0) $cashAllocated += $amount;
        }
        $paidTotal = bk_calc_money($paidTotal);
        $cashAllocated = bk_calc_money($cashAllocated);
        $cashTendered = bk_calc_money(max(0.0, $cashTendered));
        return [
            'payments' => $clean,
            'paid_total' => $paidTotal,
            'balance_due' => bk_calc_money(max(0.0, $grandTotal - $paidTotal)),
            'overpaid_total' => bk_calc_money(max(0.0, $paidTotal - $grandTotal)),
            'cash_tendered' => $cashTendered,
            'cash_allocated' => $cashAllocated,
            'change_due' => bk_calc_money(max(0.0, $cashTendered - $cashAllocated)),
        ];
    }
}
