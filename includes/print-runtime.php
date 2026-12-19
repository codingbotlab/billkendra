<?php
// Loads account-specific invoice print preferences. No output; safe to include before HTML.
$bkPrintDefaults = [
    'preset'=>'a4-tax',
    'paper_size'=>'A4',
    'orientation'=>'portrait',
    'custom_width_mm'=>'210',
    'custom_height_mm'=>'297',
    'margin_mm'=>'10',
    'font_size'=>'10',
    'columns'=>['product','sku','qty','rate','discount','gst','amount']
];
$bkPrintSettings = $bkPrintDefaults;
if (isset($user['id'])) {
    $db = bk_db();
    $db->query("CREATE TABLE IF NOT EXISTS bk_user_print_settings (
        user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        settings_json TEXT NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_bk_print_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $stmt = $db->prepare('SELECT settings_json FROM bk_user_print_settings WHERE user_id=? LIMIT 1');
    if ($stmt) {
        $printUid = (int)$user['id'];
        $stmt->bind_param('i', $printUid);
        if ($stmt->execute()) {
            $row = $stmt->get_result()->fetch_assoc();
            if ($row) {
                $saved = json_decode((string)$row['settings_json'], true);
                if (is_array($saved)) $bkPrintSettings = array_merge($bkPrintDefaults, $saved);
            }
        }
        $stmt->close();
    }
}
$bkPrintPaperSizes = ['A4','A5','Letter','Legal','80mm','58mm','Custom'];
if (!in_array($bkPrintSettings['paper_size'], $bkPrintPaperSizes, true)) $bkPrintSettings['paper_size']='A4';
$bkPrintSettings['orientation'] = $bkPrintSettings['orientation']==='landscape' ? 'landscape' : 'portrait';
$bkPrintSettings['margin_mm'] = (string)max(0,min(25,(int)$bkPrintSettings['margin_mm']));
$bkPrintSettings['font_size'] = (string)max(7,min(16,(int)$bkPrintSettings['font_size']));
$bkPrintSettings['custom_width_mm'] = (string)max(50,min(500,(int)$bkPrintSettings['custom_width_mm']));
$bkPrintSettings['custom_height_mm'] = (string)max(80,min(600,(int)$bkPrintSettings['custom_height_mm']));
$bkAllowedPrintColumns = ['product','sku','barcode','hsn','qty','rate','discount','gst','amount'];
$bkPrintSettings['columns'] = array_values(array_intersect($bkAllowedPrintColumns, is_array($bkPrintSettings['columns']) ? $bkPrintSettings['columns'] : []));
if (!in_array('product',$bkPrintSettings['columns'],true)) array_unshift($bkPrintSettings['columns'],'product');
$bkPrintPageSize = match($bkPrintSettings['paper_size']) {
    'A5' => 'A5 '.$bkPrintSettings['orientation'],
    'Letter' => 'Letter '.$bkPrintSettings['orientation'],
    'Legal' => 'Legal '.$bkPrintSettings['orientation'],
    '80mm' => '80mm 297mm',
    '58mm' => '58mm 297mm',
    'Custom' => $bkPrintSettings['custom_width_mm'].'mm '.$bkPrintSettings['custom_height_mm'].'mm',
    default => 'A4 '.$bkPrintSettings['orientation']
};
$bkPrintWidth = match($bkPrintSettings['paper_size']) {
    'A5' => '148mm',
    'Letter' => '216mm',
    'Legal' => '216mm',
    '80mm' => '76mm',
    '58mm' => '54mm',
    'Custom' => $bkPrintSettings['custom_width_mm'].'mm',
    default => '210mm'
};
if ($bkPrintSettings['orientation']==='landscape' && in_array($bkPrintSettings['paper_size'],['A4','A5','Letter','Legal'],true)) {
    $bkPrintWidth = match($bkPrintSettings['paper_size']) {'A5'=>'210mm','Letter'=>'279mm','Legal'=>'356mm',default=>'297mm'};
}
if ($bkPrintSettings['paper_size']==='Custom') {
    $customW=(int)$bkPrintSettings['custom_width_mm'];
    $customH=(int)$bkPrintSettings['custom_height_mm'];
    if (($bkPrintSettings['orientation']==='landscape' && $customH>$customW) || ($bkPrintSettings['orientation']==='portrait' && $customW>$customH)) {
        [$customW,$customH]=[$customH,$customW];
    }
    $bkPrintPageSize=$customW.'mm '.$customH.'mm';
    $bkPrintWidth=$customW.'mm';
}
$bkPrintMaxWidth = $bkPrintSettings['paper_size']==='Custom'
    ? max(40,(int)$bkPrintSettings['custom_width_mm']-(2*(int)$bkPrintSettings['margin_mm'])).'mm'
    : $bkPrintWidth;
$bkPrintCss = '@page{size:'.$bkPrintPageSize.';margin:'.$bkPrintSettings['margin_mm'].'mm}'
    .'@media print{html,body{margin:0!important;padding:0!important;background:#fff!important;font-size:'.$bkPrintSettings['font_size'].'px!important}'
    .'.invoice{width:100%!important;max-width:'.$bkPrintMaxWidth.'!important;margin:0 auto!important;padding:0!important}'
    .'.invoice .tablewrap{overflow:visible!important}.invoice table{width:100%!important;min-width:0!important;table-layout:fixed!important;border-collapse:collapse!important}'
    .'.invoice th,.invoice td{font-size:'.$bkPrintSettings['font_size'].'px!important;padding:3px 2px!important;overflow-wrap:anywhere!important}'
    .'.invoice .totals{width:100%!important;max-width:260px;margin-left:auto}.invoice .no-print{display:none!important}'
    .'.invoice .print-col-hidden{display:none!important}.invoice .print-payment{font-weight:700}}';
