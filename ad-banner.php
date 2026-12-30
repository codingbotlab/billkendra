<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
if ($path !== '/ad-banner.php') { http_response_code(404); exit; }
$db = bk_db();
foreach (['728x90','320x50'] as $size) {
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
    if (!$active || $code === '' || (!$pc && !$mobile)) continue;
    $height = $size === '728x90' ? '90px' : '50px';
    $width = $size === '728x90' ? '728px' : '320px';
    $id = 'bk-global-ad-'.$size;
    echo '<style>#'.$id.'{width:100%;max-width:'.$width.';min-height:'.$height.';margin:0 auto 10px;display:flex;justify-content:center;align-items:center;overflow:hidden}#'.$id.' iframe{max-width:100%}@media(max-width:767px){#'.$id.'{display:'.($mobile?'flex':'none').';max-width:100%;min-height:'.($mobile?$height:'0').'}}@media(min-width:768px){#'.$id.'{display:'.($pc?'flex':'none').'}}</style>';
    echo '<div id="'.$id.'" aria-label="Advertisement">'.$code.'</div>';
}
?>
<style>
#bk-global-ad-728x90{width:100%;max-width:728px;min-height:90px;margin:0 auto 12px;display:flex;justify-content:center;align-items:center;overflow:hidden}
#bk-global-ad-728x90 iframe{max-width:100%}
@media(max-width:767px){#bk-global-ad-728x90{display:<?= $mobile ? 'flex' : 'none' ?>;max-width:100%;min-height:<?= $mobile ? '50px' : '0' ?>}}
@media(min-width:768px){#bk-global-ad-728x90{display:<?= $pc ? 'flex' : 'none' ?>}}
</style>
<div id="bk-global-ad-728x90" aria-label="Advertisement"><?= $code ?></div>
