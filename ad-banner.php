<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
if ($path !== '/ad-banner.php') { http_response_code(404); exit; }
$db = bk_db();

foreach (['320x50','728x90'] as $size) {
    $keys = ['adunit_'.$size.'_1_active','adunit_'.$size.'_1_pc','adunit_'.$size.'_1_mobile','adunit_'.$size.'_1_code'];
    $values = [];
    $stmt = $db->prepare("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key IN (?,?,?,?)");
    if ($stmt) {
        $stmt->bind_param('ssss', $keys[0],$keys[1],$keys[2],$keys[3]);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) $values[$row['setting_key']] = (string)$row['setting_value'];
        }
        $stmt->close();
    }
    $active = ($values[$keys[0]] ?? '0') === '1';
    $pc = ($values[$keys[1]] ?? '0') === '1';
    $mobile = ($values[$keys[2]] ?? '0') === '1';
    $code = trim($values[$keys[3]] ?? '');
    // The 320x50 code was saved with a stale rendered 728x90 about:blank iframe.
    // Remove copied rendered iframe/empty script so Adsterra's own script creates the correctly sized iframe.
    if ($size === '320x50' && $code !== '') {
        $code = preg_replace('~<iframe\\b[^>]*>\\s*</iframe>~is', '', $code) ?? $code;
        $code = preg_replace('~<script\\b[^>]*>\\s*</script>~is', '', $code) ?? $code;
    }
    if (!$active || $code === '' || stripos($code, 'bauval.org') !== false || (!$pc && !$mobile)) continue;
    $height = $size === '728x90' ? '90px' : '50px';
    $width = $size === '320x50' ? '320px' : '728px';
    $id = 'bk-global-ad-'.$size;
    echo '<style>#'.$id.'{width:100%;max-width:'.$width.';min-height:'.$height.';margin:0 auto 10px;text-align:center;overflow:hidden}#'.$id.' iframe{display:block;margin:0 auto;max-width:100%}#'.$id.' img{display:block;margin:0 auto;max-width:100%}@media(max-width:767px){#'.$id.'{display:'.($mobile?'block':'none').';max-width:100%;min-height:'.($mobile?$height:'0').'}}@media(min-width:768px){#'.$id.'{display:'.($pc?'block':'none').'}}</style>';
    echo '<div id="'.$id.'" aria-label="Advertisement">'.$code.'</div>';
}

$nativeKeys = ['adunit_nativebanner_1_active','adunit_nativebanner_1_pc','adunit_nativebanner_1_mobile','adunit_nativebanner_1_code'];
$nativeValues = [];
$nativeStmt = $db->prepare("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key IN (?,?,?,?)");
if ($nativeStmt) {
    $nativeStmt->bind_param('ssss', $nativeKeys[0],$nativeKeys[1],$nativeKeys[2],$nativeKeys[3]);
    if ($nativeStmt->execute()) {
        $nativeResult = $nativeStmt->get_result();
        while ($nativeRow = $nativeResult->fetch_assoc()) $nativeValues[$nativeRow['setting_key']] = (string)$nativeRow['setting_value'];
    }
    $nativeStmt->close();
}
$nativeActive = ($nativeValues[$nativeKeys[0]] ?? '0') === '1';
$nativePc = ($nativeValues[$nativeKeys[1]] ?? '0') === '1';
$nativeMobile = ($nativeValues[$nativeKeys[2]] ?? '0') === '1';
$nativeCode = trim($nativeValues[$nativeKeys[3]] ?? '');
if ($nativeActive && $nativeCode !== '' && stripos($nativeCode, 'bauval.org') === false && ($nativePc || $nativeMobile)) {
    echo '<style>#bk-global-ad-nativebanner{width:100%;max-width:100%;min-height:100px;margin:18px auto;display:flex;justify-content:center;align-items:center;overflow:hidden}#bk-global-ad-nativebanner iframe{max-width:100%}@media(max-width:767px){#bk-global-ad-nativebanner{display:'.($nativeMobile?'flex':'none').'}}@media(min-width:768px){#bk-global-ad-nativebanner{display:'.($nativePc?'flex':'none').'}}</style>';
    echo '<div id="bk-global-ad-nativebanner" aria-label="Advertisement">'.$nativeCode.'</div>';
}
