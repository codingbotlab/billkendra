<?php
// Shared BillKendra ad placements for public devotional pages.
// Only standard banner and native banner units are rendered here.
$devotionalBannerHtml = '';
$devotionalNativeHtml = '';

$devotionalPassConfig = dirname(__DIR__) . '/tools/includes/pass.php';
if (is_file($devotionalPassConfig)) {
    @include_once $devotionalPassConfig;
}

if (function_exists('mysqli_connect') && defined('BK_DB_HOST') && defined('BK_DB_NAME') && defined('BK_DB_USER') && defined('BK_DB_PASS')) {
    mysqli_report(MYSQLI_REPORT_OFF);
    $devotionalDb = @new mysqli(BK_DB_HOST, BK_DB_USER, BK_DB_PASS, BK_DB_NAME);
    if (!$devotionalDb->connect_errno) {
        $devotionalDb->set_charset('utf8mb4');

        foreach (['728x90', '320x50'] as $adSize) {
            $keys = [
                'adunit_' . $adSize . '_1_active',
                'adunit_' . $adSize . '_1_pc',
                'adunit_' . $adSize . '_1_mobile',
                'adunit_' . $adSize . '_1_code'
            ];
            $values = [];
            $stmt = $devotionalDb->prepare("SELECT setting_key, setting_value FROM bk_subscription_settings WHERE setting_key IN (?,?,?,?)");
            if ($stmt) {
                $stmt->bind_param('ssss', $keys[0], $keys[1], $keys[2], $keys[3]);
                if ($stmt->execute()) {
                    $result = $stmt->get_result();
                    if ($result) {
                        while ($row = $result->fetch_assoc()) $values[$row['setting_key']] = (string)$row['setting_value'];
                        $result->free();
                    }
                }
                $stmt->close();
            }

            $code = trim($values[$keys[3]] ?? '');
            $active = ($values[$keys[0]] ?? '0') === '1';
            $showPc = ($values[$keys[1]] ?? '0') === '1';
            $showMobile = ($values[$keys[2]] ?? '0') === '1';
            if (!$active || $code === '' || stripos($code, 'bauval.org') !== false || (!$showPc && !$showMobile)) continue;

            $id = 'bk-devotional-ad-' . $adSize;
            $height = $adSize === '728x90' ? '90px' : '50px';
            $width = $adSize === '728x90' ? '728px' : '320px';
            $pcDisplay = $showPc ? 'flex' : 'none';
            $mobileDisplay = $showMobile ? 'flex' : 'none';
            $mobileHeight = $showMobile ? $height : '0';

            $devotionalBannerHtml .=
                '<style>#' . $id . '{width:100%;max-width:' . $width . ';min-height:' . $height . ';margin:0 auto 10px;display:flex;justify-content:center;align-items:center;overflow:hidden}' .
                '#' . $id . ' iframe{max-width:100%}' .
                '@media(max-width:767px){#' . $id . '{display:' . $mobileDisplay . ';min-height:' . $mobileHeight . ';max-width:100%}}' .
                '@media(min-width:768px){#' . $id . '{display:' . $pcDisplay . '}}</style>' .
                '<div id="' . $id . '" aria-label="Advertisement">' . $code . '</div>';
        }

        $nativeKeys = [
            'adunit_nativebanner_1_active',
            'adunit_nativebanner_1_pc',
            'adunit_nativebanner_1_mobile',
            'adunit_nativebanner_1_code'
        ];
        $nativeValues = [];
        $nativeStmt = $devotionalDb->prepare("SELECT setting_key, setting_value FROM bk_subscription_settings WHERE setting_key IN (?,?,?,?)");
        if ($nativeStmt) {
            $nativeStmt->bind_param('ssss', $nativeKeys[0], $nativeKeys[1], $nativeKeys[2], $nativeKeys[3]);
            if ($nativeStmt->execute()) {
                $nativeResult = $nativeStmt->get_result();
                if ($nativeResult) {
                    while ($row = $nativeResult->fetch_assoc()) $nativeValues[$row['setting_key']] = (string)$row['setting_value'];
                    $nativeResult->free();
                }
            }
            $nativeStmt->close();
        }

        $nativeCode = trim($nativeValues[$nativeKeys[3]] ?? '');
        $nativeActive = ($nativeValues[$nativeKeys[0]] ?? '0') === '1';
        $nativePc = ($nativeValues[$nativeKeys[1]] ?? '0') === '1';
        $nativeMobile = ($nativeValues[$nativeKeys[2]] ?? '0') === '1';
        if ($nativeActive && $nativeCode !== '' && stripos($nativeCode, 'bauval.org') === false && ($nativePc || $nativeMobile)) {
            $pcDisplay = $nativePc ? 'flex' : 'none';
            $mobileDisplay = $nativeMobile ? 'flex' : 'none';
            $devotionalNativeHtml =
                '<style>#bk-devotional-ad-nativebanner{width:100%;max-width:100%;min-height:100px;margin:18px auto;display:flex;justify-content:center;align-items:center;overflow:hidden}' .
                '#bk-devotional-ad-nativebanner iframe{max-width:100%}' .
                '@media(max-width:767px){#bk-devotional-ad-nativebanner{display:' . $mobileDisplay . '}}' .
                '@media(min-width:768px){#bk-devotional-ad-nativebanner{display:' . $pcDisplay . '}}</style>' .
                '<div id="bk-devotional-ad-nativebanner" aria-label="Advertisement">' . $nativeCode . '</div>';
        }
        $devotionalDb->close();
    }
}
