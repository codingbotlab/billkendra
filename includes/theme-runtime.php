<?php
// Per-user theme tokens. Included inside <head> after bootstrap.php.
if (function_exists('bk_user') && function_exists('bk_is_super_admin') && bk_is_super_admin() && ($bkThemeUser = bk_user())) {
    $bkThemeDb = bk_db();
    $bkThemeDb->query("CREATE TABLE IF NOT EXISTS bk_user_themes (
      user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
      settings_json TEXT NOT NULL,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      CONSTRAINT fk_bk_theme_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $bkThemeSettings = [];
    $bkThemeStmt = $bkThemeDb->prepare('SELECT settings_json FROM bk_user_themes WHERE user_id=? LIMIT 1');
    if ($bkThemeStmt) {
        $bkThemeUid = (int)$bkThemeUser['id'];
        $bkThemeStmt->bind_param('i', $bkThemeUid);
        if ($bkThemeStmt->execute()) {
            $bkThemeRow = $bkThemeStmt->get_result()->fetch_assoc();
            if ($bkThemeRow) {
                $decoded = json_decode((string)$bkThemeRow['settings_json'], true);
                if (is_array($decoded)) $bkThemeSettings = $decoded;
            }
        }
        $bkThemeStmt->close();
    }
    $bkThemeDefaults = ['mode'=>'light','primary'=>'#475569','accent'=>'#94a3b8','page'=>'#f8fafc','surface'=>'#ffffff','text'=>'#0f172a','sidebar'=>'#1e293b','font'=>'system','fontSize'=>'13','density'=>'comfortable','radius'=>'8'];
    $bkThemeSettings = array_merge($bkThemeDefaults, $bkThemeSettings);
    $hex = static function($v,$fallback){ return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/',$v) ? $v : $fallback; };
    $primary=$hex($bkThemeSettings['primary'],$bkThemeDefaults['primary']);
    $accent=$hex($bkThemeSettings['accent'],$bkThemeDefaults['accent']);
    $page=$hex($bkThemeSettings['page'],$bkThemeDefaults['page']);
    $surface=$hex($bkThemeSettings['surface'],$bkThemeDefaults['surface']);
    $text=$hex($bkThemeSettings['text'],$bkThemeDefaults['text']);
    $sidebar=$hex($bkThemeSettings['sidebar'],$bkThemeDefaults['sidebar']);
    $fonts=['system'=>'system-ui, -apple-system, BlinkMacSystemFont, Segoe UI, sans-serif','inter'=>'Inter, system-ui, sans-serif','arial'=>'Arial, Helvetica, sans-serif','roboto'=>'Roboto, Arial, sans-serif','georgia'=>'Georgia, serif'];
    $font=$fonts[$bkThemeSettings['font']]??$fonts['system'];
    $fontSize=in_array((string)$bkThemeSettings['fontSize'],['12','13','14','15','16'],true)?(string)$bkThemeSettings['fontSize']:'13';
    $density=in_array($bkThemeSettings['density'],['compact','comfortable','spacious'],true)?$bkThemeSettings['density']:'comfortable';
    $radius=in_array((string)$bkThemeSettings['radius'],['0','4','8','12','16'],true)?(string)$bkThemeSettings['radius']:'8';
    echo '<style id="bk-user-theme">:root{--bk-primary:'.$primary.';--bk-accent:'.$accent.';--bk-page:'.$page.';--bk-surface:'.$surface.';--bk-text:'.$text.';--bk-sidebar:'.$sidebar.';--bk-font:'.$font.';--bk-font-size:'.$fontSize.'px;--bk-radius:'.$radius.'px}body{font-family:var(--bk-font)!important;font-size:var(--bk-font-size)!important;background:var(--bk-page)!important;color:var(--bk-text)!important}main,.wrap,.page,.container,.container-fluid{color:var(--bk-text)}.panel,.stat,.stat-card,.card,.customer-card,.invoice-card,.settings-drawer,.tablewrap{background:var(--bk-surface)!important;border-radius:var(--bk-radius)!important}button,.btn,.action{border-radius:var(--bk-radius)!important}.btn:not(.secondary),.btn.primary,.save-bill{background:var(--bk-primary)!important;border-color:var(--bk-primary)!important}.menu.active,.nav a.active{color:var(--bk-primary)!important}.top,.appbar{background:var(--bk-sidebar)!important}.menubar,.nav{font-family:var(--bk-font)!important;background:var(--bk-surface)!important;border-color:#dfe7e1!important}.submenu{background:var(--bk-surface)!important;border-color:#dfe7e1!important}th{background:color-mix(in srgb,var(--bk-primary) 9%,var(--bk-surface))!important;color:var(--bk-text)!important}a:not(.btn){color:inherit}input:focus,select:focus,textarea:focus{outline:2px solid color-mix(in srgb,var(--bk-accent) 55%,transparent)!important;outline-offset:1px}table tbody tr:hover{background:color-mix(in srgb,var(--bk-accent) 7%,var(--bk-surface))!important}.sidebar,.side-nav{background:var(--bk-sidebar)!important}.panel,.stat,.stat-card{padding:'.($density==='compact'?'10px':($density==='spacious'?'22px':'16px')).'!important}input,select,textarea{font-size:var(--bk-font-size)!important;border-radius:calc(var(--bk-radius) / 2)!important}</style>';
    if (($bkThemeSettings['mode'] ?? 'light') === 'dark') {
      echo '<style id="bk-dark-mode">:root{color-scheme:dark;--bk-page:#18212b;--bk-surface:#24313e;--bk-text:#edf2f7;--bk-sidebar:#111923}body{background:#18212b!important;color:#edf2f7!important}.panel,.stat,.stat-card,.card,.customer-card,.invoice-card,.settings-drawer,.tablewrap,.modal-content,.dropdown-menu{background:#24313e!important;color:#edf2f7!important;border-color:#3b4a59!important}.menubar,.nav{background:#202c38!important;color:#edf2f7!important;border-color:#3b4a59!important}.menubar a,.nav a,.submenu a{color:#dce5ee!important}.submenu{background:#24313e!important;border-color:#3b4a59!important}th{background:#303f4e!important;color:#edf2f7!important;border-color:#465665!important}td,tr{border-color:#3b4a59!important}tbody tr:hover{background:#2c3b49!important}input,select,textarea{background:#1c2834!important;color:#edf2f7!important;border-color:#4b5b6b!important}input::placeholder,textarea::placeholder{color:#aab7c4!important}.btn.secondary{background:#3a4a59!important;color:#edf2f7!important;border-color:#526273!important}.alert{background:#2c3b49!important;color:#edf2f7!important;border-color:#465665!important}.muted,.hint,.sub,.text-muted{color:#b5c0ca!important}.empty{color:#c6d0d9!important}hr{border-color:#465665!important}#bk-dark-mode{color-scheme:dark}</style>';
    }

}

    // Shared QuickBill-inspired blue palette. Color-only; preserve existing font, size, spacing and density settings.
    echo '<style id="bk-quickbill-blue-theme">
    :root{--bk-primary:#2457a7;--bk-accent:#4285d4;--bk-page:#eaf2fc;--bk-surface:#ffffff;--bk-text:#20324b;--bk-sidebar:#17365f}
    body{background:#eaf2fc!important;color:#20324b!important}
    .top,.appbar,.sidebar,.side-nav{background:#17365f!important;color:#fff!important}
    .top a,.appbar a,.sidebar a,.side-nav a{color:#fff!important}
    .bk-main-nav,.nav,.menubar{background:#dceafb!important;border-color:#9bbbe5!important;color:#17365f!important}
    .bk-main-nav a,.nav a,.menubar a{color:#17365f!important}
    .bk-main-nav .bk-submenu,.submenu,.dropdown-menu{background:#edf5ff!important;border-color:#9bbbe5!important;color:#17365f!important}
    .bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-nav-parent:hover,.bk-main-nav .bk-nav-link:hover,.nav a:hover,.menubar a:hover,.submenu a:hover{background:#c8def8!important;color:#123f7a!important}
    .bk-main-nav .is-active,.nav a.active,.menu.active{background:#c8def8!important;color:#174f91!important}
    .panel,.stat,.stat-card,.card,.customer-card,.invoice-card,.settings-drawer,.tablewrap,.table-wrap,.table-responsive,.table-container{border-color:#b7cdea!important}
    button,.btn,.action,.save-bill{background:#d8e9fc!important;border-color:#8eb3e2!important;color:#173f70!important}
    .btn:not(.secondary),.btn.primary,.save-bill{background:#2457a7!important;border-color:#2457a7!important;color:#fff!important}
    .btn.secondary{background:#e4effc!important;border-color:#a9c5e8!important;color:#234b7b!important}
    input,select,textarea{background:#fff!important;color:#20324b!important;border-color:#a9c4e5!important}
    input:focus,select:focus,textarea:focus{outline-color:#4285d4!important}
    th{background:#dceafb!important;color:#17365f!important;border-color:#b7cdea!important}
    td,tr{border-color:#d7e5f5!important}
    table tbody tr:hover{background:#edf5ff!important}
    .bk-nav-toggle{background:#dceafb!important;border-color:#9bbbe5!important;color:#17365f!important}
    .bk-main-nav .bk-submenu{box-shadow:0 8px 22px #17365f22}
    </style>';

?>