<?php
require_once __DIR__ . '/subscriptions.php';
// One shared navigation for every authenticated BillKendra screen.
$bkNavPage = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$bkNavBusiness = isset($businessId) ? (int)$businessId : (int)($_SESSION['bk_business_id'] ?? 0);
$bkNavBranch = isset($branchId) ? (int)$branchId : (int)($_SESSION['bk_branch_id'] ?? 0);
$bkNavContext = $bkNavBusiness > 0 ? '?business_id='.$bkNavBusiness.($bkNavBranch > 0 ? '&branch_id='.$bkNavBranch : '') : '';
$bkNavBusinessContext = $bkNavBusiness > 0 ? '?business_id='.$bkNavBusiness : '';
$bkNavCanPage = static fn(string $page): bool => bk_staff_can(bk_module_for_page($page),'view') && bk_staff_can(bk_module_for_page($page),'menu');
$bkNavActive = static function(string $page, ?string $queryKey=null, ?string $queryValue=null) use ($bkNavPage): string {
    if ($bkNavPage !== $page) return '';
    if ($queryKey !== null) {
        $queryDefaults = ['type'=>'sales','tab'=>'attendance','view'=>'summary'];
        $currentValue = (string)($_GET[$queryKey] ?? ($queryDefaults[$queryKey] ?? ''));
        if ($currentValue !== (string)$queryValue) return '';
    }
    return ' is-active';
};
$bkNavTypes = ['sales','purchase','sale-returns','purchase-returns','expenses','gst','parties','daybook'];
$bkNavReportType = (string)($_GET['type'] ?? 'sales');
$bkNavGroup = '';
if ($bkNavPage === 'businesses.php' || $bkNavPage === 'create_company.php' || $bkNavPage === 'company-data.php') $bkNavGroup='company';
elseif ($bkNavPage === 'branches.php' || $bkNavPage === 'suppliers.php' || $bkNavPage === 'customers.php' || $bkNavPage === 'credit_customers.php') $bkNavGroup='masters';
elseif ($bkNavPage === 'products.php' || $bkNavPage === 'item-master.php' || $bkNavPage === 'item-master-multiple.php' || $bkNavPage === 'master-catalogue.php' || $bkNavPage === 'uom-creation.php') $bkNavGroup='masters';
elseif ($bkNavPage === 'purchase.php') $bkNavGroup='purchase';
elseif ($bkNavPage === 'purchase_return.php' || $bkNavPage === 'purchase_return_products.php') $bkNavGroup='purchase-returns';
elseif ($bkNavPage === 'sales.php' || $bkNavPage === 'sale_invoices.php') $bkNavGroup='sales';
elseif ($bkNavPage === 'sale_return.php' || $bkNavPage === 'sale_exchanges.php' || $bkNavPage === 'sale_exchange_invoice.php') $bkNavGroup='exchanges';
elseif ($bkNavPage === 'barcode-qr.php') $bkNavGroup='inventory';
elseif ($bkNavPage === 'inventory.php' || $bkNavPage === 'stock-audit.php') $bkNavGroup='inventory';
elseif ($bkNavPage === 'expenses.php') $bkNavGroup='expenses';
elseif ($bkNavPage === 'expense-categories.php') $bkNavGroup='expenses';
elseif ($bkNavPage === 'reports.php' && in_array($bkNavReportType,['parties','customer-ledger','supplier-ledger','daybook'],true)) $bkNavGroup='ledgers';
elseif ($bkNavPage === 'staff.php' || $bkNavPage === 'staff_management.php') $bkNavGroup='staff';
elseif (in_array($bkNavPage,['support.php','help-assistant.php','new-ticket.php','my-requests.php','feedback.php','user-manual.php','about.php'],true)) $bkNavGroup='help';
elseif ($bkNavPage === 'reports.php') $bkNavGroup='reports';
elseif ($bkNavPage === 'user-manual.php' || $bkNavPage === 'about.php') $bkNavGroup='help';
elseif ($bkNavPage === 'pos-settings.php') $bkNavGroup=((string)($_GET['profile'] ?? 'sales')==='exchange'?'exchanges':'sales');
elseif ($bkNavPage === 'barcode-settings.php') $bkNavGroup='inventory';
elseif ($bkNavPage === 'themes.php' || $bkNavPage === 'print-settings.php' || $bkNavPage === 'subscription.php' || $bkNavPage === 'devices.php') $bkNavGroup='settings';
$bkNavGroupHas = static function(array $pages) use ($bkNavCanPage): bool {
    foreach ($pages as $page) if ($bkNavCanPage($page)) return true;
    return false;
};
?>
<link rel="stylesheet" href="/assets/css/sky-green-app.css?v=7">
<style id="bk-shared-nav-css">
.bk-nav-toggle{display:none;align-items:center;gap:8px;border:1px solid #d5dfd7;background:var(--bk-surface,#fff);color:var(--bk-text,#26372c);border-radius:5px;padding:9px 12px;margin:7px 12px;font-family:inherit;font-size:13px;font-weight:650;cursor:pointer}
.bk-main-nav{position:relative;z-index:90;display:flex;align-items:stretch;gap:3px;flex-wrap:wrap;padding:0 18px;min-height:44px;background:var(--bk-surface,#fff);border-bottom:1px solid #dfe7e1;color:var(--bk-text,#26372c);font:600 13px var(--bk-font,system-ui,Arial)}
.bk-main-nav a{display:flex;align-items:center;gap:7px;min-height:43px;padding:0 12px;color:inherit;text-decoration:none;white-space:nowrap;border-radius:4px}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover,.bk-main-nav .bk-submenu a:hover{background:color-mix(in srgb,var(--bk-accent,#2f9b72) 10%,var(--bk-surface,#fff));color:var(--bk-primary,#176b4b)}
.bk-main-nav .bk-nav-group{position:relative;display:flex;align-items:stretch}
.bk-main-nav .bk-nav-parent{cursor:pointer}
.bk-main-nav .bk-nav-parent .bi-chevron-down{font-size:9px;margin-left:1px}
.bk-main-nav .bk-submenu{display:none;position:absolute;z-index:120;top:100%;left:0;min-width:220px;padding:5px;background:var(--bk-surface,#fff);border:1px solid #dfe7e1;border-radius:6px;box-shadow:0 8px 22px #14251b20}
.bk-main-nav .bk-submenu a{min-height:36px;padding:8px 11px;font-size:12px;border-radius:4px}
.bk-main-nav .bk-nav-group:hover>.bk-submenu,.bk-main-nav .bk-nav-group:focus-within>.bk-submenu{display:block}
.bk-main-nav .bk-nav-group.bk-sub-open>.bk-submenu{display:block}
/* Nested QuickBill-style transaction menus open to the right on desktop. */
.bk-main-nav .bk-nav-group.bk-nav-nested{display:block;position:relative;width:100%}
.bk-main-nav .bk-nav-group.bk-nav-nested>.bk-nav-parent{width:100%;justify-content:flex-start}
.bk-main-nav .bk-nav-group.bk-nav-nested>.bk-submenu{top:0;left:100%;margin-left:1px}
@media(max-width:820px){.bk-main-nav .bk-nav-group.bk-nav-nested>.bk-submenu{top:auto;left:auto;margin-left:12px;width:auto}}
.bk-main-nav .is-active{color:var(--bk-primary,#176b4b)!important;background:color-mix(in srgb,var(--bk-primary,#176b4b) 9%,var(--bk-surface,#fff));font-weight:750}
.bk-main-nav .bk-nav-parent.is-active{background:color-mix(in srgb,var(--bk-primary,#176b4b) 8%,var(--bk-surface,#fff))}
.bk-main-nav .bk-menu-divider{height:1px;background:#e7ede8;margin:4px 6px}
.bk-main-nav .bk-nav-disabled{display:flex;align-items:center;gap:7px;min-height:36px;padding:8px 11px;font-size:12px;color:var(--bk-muted,#8a948e);white-space:nowrap;cursor:not-allowed;opacity:.78}
.bk-main-nav .bk-nav-disabled small{margin-left:auto;font-size:9px;font-weight:600;color:var(--bk-muted,#8a948e);text-transform:uppercase;letter-spacing:.3px}
.bk-main-nav .bk-nav-nested>.bk-submenu .bk-nav-disabled{min-width:220px}

.bk-main-nav .bk-mobile-install-group{display:flex}
.bk-main-nav .bk-mobile-install-app{display:flex;width:100%;align-items:center;gap:7px;min-height:38px;padding:8px 11px;border:0;border-radius:4px;background:transparent;color:inherit;text-align:left;font:600 12px var(--bk-font,system-ui,Arial);cursor:pointer}
.bk-main-nav .bk-mobile-install-app:hover{background:color-mix(in srgb,var(--bk-accent,#2f9b72) 10%,var(--bk-surface,#fff));color:var(--bk-primary,#176b4b)}

.bk-main-nav .bk-nav-sale-shortcut{margin-left:auto;background:var(--bk-primary,#176b4b);color:#fff!important;font-weight:750;border-radius:4px;min-height:34px;align-self:center;padding:0 15px}
.bk-main-nav .bk-nav-sale-shortcut:hover{filter:brightness(.93);background:var(--bk-primary,#176b4b);color:#fff!important}
@media(max-width:820px){.bk-main-nav .bk-nav-sale-shortcut{margin:5px 0 0;align-self:stretch;justify-content:flex-start;min-height:42px}}
@media(max-width:820px){
 .bk-nav-toggle{display:flex}
 .bk-main-nav{display:none;flex-direction:column;align-items:stretch;gap:0;padding:5px 10px 10px;min-height:0;border-bottom:1px solid #dfe7e1}
 .bk-main-nav.bk-open{display:flex}
 .bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent{width:100%;min-height:42px;padding:10px 11px;justify-content:flex-start}
 .bk-main-nav .bk-nav-group{display:flex;flex-direction:column;align-items:stretch}
 .bk-main-nav .bk-submenu{display:none;position:static;min-width:0;width:auto;margin:0 0 5px 12px;padding:4px 8px;border:0;border-left:2px solid var(--bk-accent,#2f9b72);border-radius:0;box-shadow:none}
 .bk-main-nav .bk-nav-group.bk-sub-open>.bk-submenu{display:block}
 .bk-main-nav .bk-submenu a{white-space:normal;min-height:38px}
 .bk-main-nav .bk-mobile-install-group{display:flex}
 .bk-main-nav .bk-mobile-install-app{display:flex}
}

/* Classic Windows/C# desktop-style menu across all authenticated pages */
.bk-main-nav{
 background:linear-gradient(180deg,#dcefe7 0%,#c5e1d5 48%,#b7d8ca 100%)!important;
 border:1px solid #8eae9f!important;border-left:0!important;border-right:0!important;
 box-shadow:inset 0 1px #f7fffb,0 2px 4px #315b4930!important;
 gap:2px!important;padding:3px 12px!important;min-height:46px!important;
 font-family:Tahoma,"Segoe UI",Arial,sans-serif!important;font-size:13px!important;
}
.bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent{
 min-height:36px!important;margin:2px 0!important;padding:0 12px!important;
 border:1px solid transparent!important;border-radius:3px!important;
 color:#183f31!important;font-weight:700!important;text-shadow:0 1px #ffffff90;
}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover,
.bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-mobile-install-app:hover{
 background:linear-gradient(180deg,#fafffc,#d5eee2)!important;
 border:1px solid #78a991!important;color:#123e2d!important;
 box-shadow:inset 0 1px #fff,0 1px 2px #244b3825!important;
}
.bk-main-nav .is-active,.bk-main-nav .bk-nav-parent.is-active{
 background:linear-gradient(180deg,#b9ddca,#a5d0ba)!important;
 border:1px solid #6d9f86!important;color:#123c2b!important;
 box-shadow:inset 0 1px #eafff2!important;
}
.bk-main-nav .bk-submenu{
 min-width:238px!important;padding:4px!important;margin-top:1px!important;
 background:linear-gradient(180deg,#f4f8f5,#e7f0eb)!important;
 border:1px solid #789b89!important;border-radius:3px!important;
 box-shadow:2px 4px 10px #173b2b38,inset 0 1px #fff!important;
}
.bk-main-nav .bk-submenu a,.bk-main-nav .bk-mobile-install-app{
 min-height:34px!important;padding:7px 10px!important;border:1px solid transparent!important;
 border-radius:2px!important;color:#263d32!important;font:600 12px Tahoma,"Segoe UI",Arial,sans-serif!important;
}
.bk-main-nav .bk-menu-divider{background:#b7cbbf!important;margin:4px 7px!important}
.bk-nav-toggle{
 background:linear-gradient(180deg,#f5fbf7,#d8eae0)!important;
 border:1px solid #86a995!important;border-radius:3px!important;
 color:#183f31!important;font-family:Tahoma,"Segoe UI",Arial,sans-serif!important;
 box-shadow:inset 0 1px #fff,0 1px 2px #244b3825!important;
}
@media(max-width:820px){
 .bk-main-nav{background:linear-gradient(180deg,#dcefe7,#bfdccc)!important;border-top:1px solid #8eae9f!important}
 .bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent{min-height:42px!important;margin:1px 0!important}
 .bk-main-nav .bk-submenu{background:#edf5f0!important;border:1px solid #a2bcae!important;border-left:3px solid #4d9474!important;box-shadow:inset 0 1px #fff!important}
}

/* Dark Sky Green classic desktop menu */
.bk-main-nav{
 background:linear-gradient(180deg,#477f68 0%,#356d57 52%,#285b47 100%)!important;
 border-color:#214b3b!important;color:#f4fff8!important;
 box-shadow:inset 0 1px #79a88f,0 2px 5px #173d2d55!important;
}
.bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent{
 color:#f5fff8!important;text-shadow:0 1px #173d2d!important;
}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover{
 background:linear-gradient(180deg,#75a98e,#568d72)!important;
 border-color:#b3d9c2!important;color:#fff!important;
}
.bk-main-nav .is-active,.bk-main-nav .bk-nav-parent.is-active{
 background:linear-gradient(180deg,#a9d4b9,#83b99a)!important;
 border-color:#d1efdc!important;color:#173d2c!important;
 text-shadow:0 1px #eafff1!important;
}
.bk-main-nav .bk-submenu{
 background:linear-gradient(180deg,#356c55,#285841)!important;
 border-color:#1b4835!important;box-shadow:2px 5px 12px #102c205c,inset 0 1px #65977c!important;
}
.bk-main-nav .bk-submenu a,.bk-main-nav .bk-mobile-install-app{
 color:#f3fff7!important;
}
.bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-mobile-install-app:hover{
 background:linear-gradient(180deg,#8fbea2,#70a989)!important;
 border-color:#c2e4ce!important;color:#153d2b!important;
}
.bk-main-nav .bk-menu-divider{background:#719783!important}
.bk-nav-toggle{
 background:linear-gradient(180deg,#477f68,#285b47)!important;
 border-color:#214b3b!important;color:#fff!important;
}
@media(max-width:820px){
 .bk-main-nav{background:linear-gradient(180deg,#477f68,#285b47)!important;border-color:#214b3b!important}
 .bk-main-nav .bk-submenu{background:#285841!important;border-color:#719783!important;border-left-color:#b0d9bf!important}
}

/* Main navigation bar: force every menu label and icon to white */
.bk-main-nav,
.bk-main-nav a,
.bk-main-nav a i,
.bk-main-nav .bk-nav-link,
.bk-main-nav .bk-nav-parent,
.bk-main-nav .bk-nav-parent i,
.bk-main-nav .bk-nav-sale-shortcut{
 color:#fff!important;
}
.bk-main-nav .is-active,
.bk-main-nav .bk-nav-parent.is-active{
 color:#fff!important;
}

/* Main menu and dropdowns: matching sky-blue palette */
.bk-main-nav,.bk-main-nav .bk-submenu,.bk-main-nav .bk-mobile-install-app,.bk-nav-toggle{
  background:#cfe7f4!important;
  background-color:#cfe7f4!important;
  color:#000!important;
}
.bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent,
.bk-main-nav>.bk-nav-link i,.bk-main-nav .bk-nav-parent i,
.bk-main-nav .bk-submenu a,.bk-main-nav .bk-submenu a i,
.bk-nav-toggle i{color:#000!important}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover,
.bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-mobile-install-app:hover,
.bk-main-nav .is-active,.bk-main-nav .bk-nav-parent.is-active{
  background:#b9dced!important;color:#000!important;
}
@media(max-width:820px){
 .bk-main-nav,.bk-main-nav .bk-submenu{background:#cfe7f4!important}
}


/* Global Sky Blue menu override */
.bk-main-nav,.bk-main-nav .bk-submenu,.bk-main-nav .bk-mobile-install-app,.bk-nav-toggle{
 background:#cfe7f4!important;background-color:#cfe7f4!important;color:#000!important;
 border-color:#9fc5da!important;
}
.bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent,
.bk-main-nav>.bk-nav-link i,.bk-main-nav .bk-nav-parent i,
.bk-main-nav .bk-submenu a,.bk-main-nav .bk-submenu a i,
.bk-nav-toggle i{color:#000!important}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover,
.bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-mobile-install-app:hover,
.bk-main-nav .is-active,.bk-main-nav .bk-nav-parent.is-active{
 background:#b9dced!important;color:#000!important;
}
@media(max-width:820px){.bk-main-nav,.bk-main-nav .bk-submenu{background:#cfe7f4!important}}


/* Final menu palette: Sky Blue on desktop, dropdown and mobile */
.bk-nav-toggle,.bk-main-nav,.bk-main-nav .bk-submenu,
.bk-main-nav .bk-mobile-install-app{
 background:#cfe7f4!important;
 background-image:none!important;
 color:#000!important;
 border-color:#9fc5da!important;
}
.bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent,
.bk-main-nav>.bk-nav-link i,.bk-main-nav .bk-nav-parent i,
.bk-main-nav .bk-submenu a,.bk-main-nav .bk-submenu a i,
.bk-main-nav .bk-mobile-install-app i,.bk-nav-toggle i{
 color:#000!important;
}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover,
.bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-mobile-install-app:hover,
.bk-main-nav .is-active,.bk-main-nav .bk-nav-parent.is-active{
 background:#b9dced!important;
 color:#000!important;
}
@media(max-width:820px){
 .bk-main-nav,.bk-main-nav .bk-submenu{background:#cfe7f4!important}
}


/* Split-screen launcher follows Super Admin's global tile ON/OFF settings */
.bk-split-launcher{display:none}
@media(min-width:821px){
 body:has(> .bk-main-nav){padding-left:264px!important}
 .bk-split-launcher{display:block;position:fixed;z-index:950;left:0;top:0;bottom:0;width:264px;overflow-y:auto;overflow-x:hidden;padding:5px 4px 12px;background:#dceef7;border-right:2px solid #8fb5c9;box-shadow:2px 0 9px #27495b20}
 .bk-split-brand{height:85px;display:flex;align-items:center;justify-content:center;margin-bottom:8px;background:#c5e2f1;border:1px solid #9fc5da;border-radius:4px;color:#174f70;font:800 17px Tahoma,"Segoe UI",Arial;letter-spacing:.7px}
 .bk-split-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));grid-auto-rows:82px;gap:5px}
 .bk-split-tile{display:flex;flex-direction:column;justify-content:center;align-items:center;gap:7px;min-width:0;padding:6px 3px;border:1px solid #a9c9da;border-radius:4px;background:linear-gradient(180deg,#fafdff,#e4f1f8);color:#173e54;text-align:center;text-decoration:none;font:700 11px Tahoma,"Segoe UI",Arial;box-shadow:inset 0 1px #fff,0 1px 2px #294e6020}
 .bk-split-tile i{font-size:25px;line-height:1;color:#167b70}
 .bk-split-tile:hover{background:linear-gradient(180deg,#d5ebf6,#c1dfef);border-color:#5796b6;color:#123c53}
 .bk-split-tile.is-active{background:linear-gradient(180deg,#c8e8dc,#a9d8c5);border-color:#5c9b80;color:#124c38}
 .bk-split-tile.is-active i{color:#167b70}
 body:has(> .bk-main-nav)>.bk-main-nav{display:none!important}
}
@media(max-width:820px){.bk-split-launcher{display:none!important}}


/* Keep the configurable main menu visible on desktop as well as mobile. */
@media(min-width:821px){body:has(> .bk-main-nav)>.bk-main-nav{display:flex!important}}

/* QuickBill-like nested COMPANY menu flyouts */
.bk-main-nav .bk-nav-group.bk-nav-nested{display:block;position:relative;width:100%}
.bk-main-nav .bk-nav-group.bk-nav-nested>.bk-nav-parent{width:100%;display:flex;min-height:34px;padding:7px 10px}
.bk-main-nav .bk-nav-group.bk-nav-nested>.bk-submenu{top:-5px;left:calc(100% - 1px);margin:0;}
.bk-main-nav .bk-menu-disabled{display:flex;align-items:center;gap:8px;min-height:34px;padding:7px 10px;border:1px solid transparent;color:#52616b!important;opacity:.62;font:600 12px Tahoma,"Segoe UI",Arial,sans-serif;white-space:nowrap;cursor:not-allowed}
.bk-main-nav .bk-nav-group.bk-nav-nested>.bk-submenu .bk-nav-group.bk-nav-nested>.bk-submenu{top:-5px;left:calc(100% - 1px);margin:0}
@media(max-width:820px){.bk-main-nav .bk-menu-disabled{white-space:normal}.bk-main-nav .bk-nav-group.bk-nav-nested>.bk-submenu .bk-nav-group.bk-nav-nested>.bk-submenu{position:static;width:auto;margin:0 0 5px 12px}}
.bk-main-nav .bk-menu-placeholder{display:flex;align-items:center;gap:8px;padding:9px 11px;color:inherit;opacity:.7;font-size:12px;white-space:nowrap}
@media(max-width:820px){.bk-main-nav .bk-nav-group.bk-nav-nested>.bk-submenu{position:static;width:auto;margin:0 0 5px 12px}}
</style>
<button type="button" class="bk-nav-toggle" aria-expanded="false" aria-controls="bk-main-nav"><i class="bi bi-list"></i> Menu</button>
<?php if(!empty($_SESSION['bk_impersonation']['admin_user']) && is_array($_SESSION['bk_impersonation']['admin_user'])): ?><div style="display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;padding:9px 12px;background:#fff3d9;color:#714d08;border-bottom:1px solid #ead39d;font:700 12px system-ui,Arial"> <i class="bi bi-eye"></i> View as user: <?=bk_e(bk_user()['email']??'Customer')?> <form method="post" action="/admin/view-as.php" style="margin:0"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="stop"><button type="submit" style="border:0;border-radius:5px;padding:6px 10px;background:#714d08;color:#fff;font-weight:800;cursor:pointer">Exit View As</button></form></div><?php endif; ?>

<?php
// Desktop split-screen launcher: use the same global visibility settings as Super Admin.
$bkSplitDb = bk_db();
$bkSplitDb->query("CREATE TABLE IF NOT EXISTS bk_app_tile_settings (tile_key VARCHAR(60) NOT NULL PRIMARY KEY,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$bkSplitEnabled=[];
$bkSplitResult=$bkSplitDb->query("SELECT tile_key,is_enabled FROM bk_app_tile_settings");
if($bkSplitResult){while($r=$bkSplitResult->fetch_assoc())$bkSplitEnabled[(string)$r['tile_key']]=(int)$r['is_enabled'];}
$bkSubmenuConfig=[];
$bkSplitDb->query("CREATE TABLE IF NOT EXISTS bk_app_submenu_settings (item_key VARCHAR(60) NOT NULL PRIMARY KEY,parent_key VARCHAR(40) NOT NULL,item_label VARCHAR(80) NOT NULL,sort_order INT NOT NULL DEFAULT 0,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$bkSubResult=$bkSplitDb->query("SELECT item_key,parent_key,item_label,sort_order,is_enabled FROM bk_app_submenu_settings ORDER BY parent_key,sort_order,item_key");
if($bkSubResult){while($sr=$bkSubResult->fetch_assoc())$bkSubmenuConfig[(string)$sr['item_key']]=['parent'=>(string)$sr['parent_key'],'label'=>(string)$sr['item_label'],'order'=>(int)$sr['sort_order'],'enabled'=>(int)$sr['is_enabled']];}
$bkMenuConfig=[];
$bkSplitDb->query("CREATE TABLE IF NOT EXISTS bk_app_menu_settings (item_key VARCHAR(40) NOT NULL PRIMARY KEY,item_label VARCHAR(60) NOT NULL,sort_order INT NOT NULL DEFAULT 0,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$bkMenuResult=$bkSplitDb->query("SELECT item_key,item_label,sort_order,is_enabled FROM bk_app_menu_settings ORDER BY sort_order,item_key");
if($bkMenuResult){while($mr=$bkMenuResult->fetch_assoc())$bkMenuConfig[(string)$mr['item_key']]=['label'=>(string)$mr['item_label'],'order'=>(int)$mr['sort_order'],'enabled'=>(int)$mr['is_enabled']];}
$bkSplitTiles=[
['dashboard','Dashboard','grid-1x2','/dashboard.php','dashboard.php',null,null],
['businesses','Business Master','building','/businesses.php','businesses.php',null,null],
['branches','Branch Master','diagram-3','/branches.php?add=1&business_id='.$bkNavBusiness,'branches.php',null,null],
['suppliers','Supplier Master','truck','/suppliers.php?add=1&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'suppliers.php',null,null],
['customers','Customer Master','people','/customers.php'.$bkNavContext,'customers.php',null,null],
['new_purchase','Purchase','bag','/purchase.php'.$bkNavContext,'purchase.php',null,null],

['purchase_register','Purchase Invoice','receipt','/purchase.php'.$bkNavContext,'purchase.php','add',''],
['products','Items','box-seam','/products.php'.$bkNavContext,'products.php',null,null],
['purchase_report','Purchase Report','bar-chart-line','/reports.php?type=purchase&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'reports.php','type','purchase'],
['purchase_return_invoice','Purchase Return','arrow-return-left','/purchase_return.php'.$bkNavContext,'purchase_return.php',null,null],
['purchase_return_invoice','Add Purchase Return','plus-circle','/purchase_return.php?add=1&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'purchase_return.php','add','1'],
['purchase_return_invoice','Purchase Return Invoice','receipt','/purchase_return.php'.$bkNavContext,'purchase_return.php','add',''],
['purchase_return_products','Purchase Return Product List','box-seam','/purchase_return_products.php'.$bkNavContext,'purchase_return_products.php',null,null],
['purchase_return_report','Purchase Return Report','bar-chart-line','/reports.php?type=purchase-returns&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'reports.php','type','purchase-returns'],
['sale_pos','Sale POS','calculator','/sales.php'.$bkNavContext,'sales.php',null,null],
['sale_register','Sale Register','receipt','/sale_invoices.php'.$bkNavContext,'sale_invoices.php',null,null],
['sales_report','Sales Report','bar-chart-line','/reports.php?type=sales&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'reports.php','type','sales'],
['exchange_pos','Exchange POS','arrow-left-right','/sale_return.php'.$bkNavContext,'sale_return.php',null,null],
['sale_exchanges','Sale Exchanges','arrow-left-right','/sale_exchanges.php'.$bkNavContext,'sale_exchanges.php',null,null],
['exchange_report','Exchange Report','clipboard-data','/reports.php?type=exchanges&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'reports.php','type','exchanges'],
['expenses_add','Add Expense','plus-circle','/expenses.php?add=1&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'expenses.php','add','1'],
['expenses','Expense Register','wallet2','/expenses.php'.$bkNavContext,'expenses.php',null,null],
['expense_categories','Expense Categories','tags','/expense-categories.php'.$bkNavContext,'expense-categories.php',null,null],
['expense_report','Expense Report','pie-chart','/reports.php?type=expenses&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'reports.php','type','expenses'],
['inventory','Stock Summary','boxes','/inventory.php?view=summary&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'inventory.php','view','summary'],
['stock_audit','Stock Verification','clipboard-check','/stock-audit.php'.$bkNavContext,'stock-audit.php',null,null],
['barcode_qr','Barcode Print','upc','/barcode-qr.php'.$bkNavContext,'barcode-qr.php',null,null],
['barcode_settings','Barcode Settings','sliders','/barcode-settings.php'.$bkNavBusinessContext,'barcode-settings.php',null,null],
['customer_ledger','Customer Ledger','person-lines-fill','/reports.php?type=customer-ledger&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'reports.php','type','customer-ledger'],
['supplier_ledger','Supplier Ledger','truck','/reports.php?type=supplier-ledger&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'reports.php','type','supplier-ledger'],
['party_report','Party Report','people','/reports.php?type=parties&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'reports.php','type','parties'],
['staff','Staff Master','person-badge','/staff.php'.$bkNavContext,'staff.php',null,null],
['staff_attendance','Staff Attendance','calendar-check','/staff_management.php?tab=attendance&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'staff_management.php','tab','attendance'],
['staff_leave','Staff Leave','calendar2-week','/staff_management.php?tab=leave&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'staff_management.php','tab','leave'],
['staff_advance','Staff Advance','cash-stack','/staff_management.php?tab=advance&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'staff_management.php','tab','advance'],
['staff_salary','Staff Salary','currency-rupee','/staff_management.php?tab=salary&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'staff_management.php','tab','salary'],
['staff_access','Staff Access','shield-lock','/staff_management.php?tab=access&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'staff_management.php','tab','access'],
['gst_report','GST Report','file-earmark-spreadsheet','/reports.php?type=gst&business_id='.$bkNavBusiness.'&branch_id='.$bkNavBranch,'reports.php','type','gst'],
['themes','Themes & Appearance','palette','/themes.php','themes.php',null,null],
['print_settings','Print Settings','printer','/print-settings.php','print-settings.php',null,null],
['subscription','Subscription','credit-card','/subscription.php','subscription.php',null,null],
['devices','My Devices','laptop','/devices.php','devices.php',null,null],
['help_assistant','Help Assistant','robot','/help-assistant.php','help-assistant.php',null,null],
['new_ticket','New Ticket','chat-square-text','/new-ticket.php','new-ticket.php',null,null],
['my_requests','My Requests','ticket-detailed','/my-requests.php','my-requests.php',null,null],
['feedback','Feedback','chat-left-dots','/feedback.php','feedback.php',null,null],
['user_manual','User Manual','book','/user-manual.php','user-manual.php',null,null],
['about','About BillKendra','info-circle','/about.php','about.php',null,null]
];
?>
<aside class="bk-split-launcher" aria-label="BillKendra shortcuts">
 <div class="bk-split-brand">BILLKENDRA</div>
 <div class="bk-split-grid">
 <?php $bkSplitRendered=[]; foreach($bkSplitTiles as $t):
   [$key,$label,$icon,$href,$page,$qk,$qv]=$t;
   if(isset($bkSplitRendered[$key])) continue; $bkSplitRendered[$key]=true;
   $allowed=$bkNavCanPage($page);
   if($qk!==null && (string)($_GET[$qk]??(['type'=>'sales','tab'=>'attendance','view'=>'summary'][$qk]??''))===$qv) { /* active state only */ }
   $isMasterTile=in_array($key,['businesses','branches','suppliers','customers'],true);
   $tileEnabled=$isMasterTile ? (int)($bkSplitEnabled['masters']??1)===1 : (int)($bkSplitEnabled[$key]??($key==='dashboard'?0:1))===1;
   if(!$allowed || !$tileEnabled) continue;
   $shortcut=$key==='sale_pos'?'F8':($key==='new_purchase'?'F9':'');
 ?>
 <a class="bk-split-tile<?=($bkNavPage===$page && ($qk===null || (string)($_GET[$qk]??'')===$qv))?' is-active':''?>" href="<?=bk_e($href)?>">
  <?php if($shortcut!==''):?><small class="bk-key-hint"><?=bk_e($shortcut)?></small><?php endif;?>
  <i class="bi bi-<?=bk_e($icon)?>"></i><span><?=bk_e($label)?></span>
 </a>
 <?php endforeach;?>
 </div>
</aside>

<nav class="bk-main-nav" id="bk-main-nav" aria-label="Main menu">
 <?php if($bkNavCanPage('dashboard.php') && (int)($bkSplitEnabled['dashboard']??0)===1):?><a class="bk-nav-link<?=$bkNavActive('dashboard.php')?>" href="/dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a><?php endif;?>

 <?php if($bkNavCanPage('businesses.php') || $bkNavCanPage('create_company.php') || $bkNavCanPage('company-data.php')):?>
 <div class="bk-nav-group"><a class="bk-nav-parent<?=$bkNavGroup==='company'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-building"></i> COMPANY <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
  <?php if($bkNavCanPage('businesses.php')):?><a class="<?=$bkNavActive('businesses.php')?>" href="/businesses.php?mode=select"><i class="bi bi-check-circle-fill" style="color:#259b50"></i> Select Company <span style="margin-left:auto">F3</span></a><?php endif;?>
  <?php if($bkNavCanPage('create_company.php')):?><a class="<?=$bkNavActive('create_company.php')?>" href="/create_company.php"><i class="bi bi-plus-circle-fill" style="color:#25a84b"></i> Create Company</a><?php endif;?>
  <?php if($bkNavCanPage('businesses.php')):?><a href="/businesses.php?mode=alter"><i class="bi bi-pencil-fill" style="color:#299d55"></i> Alter Company</a><a href="/businesses.php?mode=delete"><i class="bi bi-x-octagon-fill" style="color:#d43b45"></i> Delete Company</a><?php endif;?>
  <div class="bk-nav-group bk-nav-nested"><a class="bk-nav-parent" href="#" aria-haspopup="true"><i class="bi bi-key-fill" style="color:#d4a51c"></i> Security Control <i class="bi bi-chevron-right" style="margin-left:auto"></i></a><div class="bk-submenu">
   <?php if($bkNavCanPage('staff.php') || $bkNavCanPage('staff_management.php')):?><a href="/staff.php"><i class="bi bi-shield-lock"></i> User Rights / Staff Access</a><?php endif;?>
  </div></div>
  <div class="bk-nav-group bk-nav-nested"><a class="bk-nav-parent" href="#" aria-haspopup="true"><i class="bi bi-database"></i> Data <i class="bi bi-chevron-right" style="margin-left:auto"></i></a><div class="bk-submenu">
   <a href="/company-data.php?action=backup"><i class="bi bi-cloud-download"></i> Backup Data</a>
   <a href="/company-data.php?action=restore"><i class="bi bi-cloud-upload"></i> Restore Data</a>
  </div></div>
  <div class="bk-menu-divider"></div><a href="/logout.php"><i class="bi bi-box-arrow-left" style="color:#299d55"></i> Exit</a>
 </div></div><?php endif;?>
 <?php $masters=['branches.php','products.php','item-master.php','suppliers.php','customers.php','credit_customers.php','master-catalogue.php','reports.php'];if($bkNavGroupHas($masters)):?>
 <div class="bk-nav-group"><a class="bk-nav-parent<?=$bkNavGroup==='masters'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-database"></i> MASTERS <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
  <div class="bk-nav-group bk-nav-nested">
   <a class="bk-nav-parent" href="#" aria-haspopup="true"><i class="bi bi-journal-bookmark"></i> Accounting <i class="bi bi-chevron-right" style="margin-left:auto"></i></a>
   <div class="bk-submenu">
    <?php if($bkNavCanPage('customers.php')):?>
     <a class="<?=$bkNavActive('customers.php')?>" href="/customers.php<?=$bkNavContext?>"><i class="bi bi-person"></i> Retail Customer</a>
    <?php endif;?>
    <?php if($bkNavCanPage('credit_customers.php')):?>
     <a class="<?=$bkNavActive('credit_customers.php')?>" href="/credit_customers.php<?=$bkNavContext?>"><i class="bi bi-person-check"></i> Credit Customer</a>
    <?php endif;?>
    <?php if($bkNavCanPage('suppliers.php')):?><a class="<?=$bkNavActive('suppliers.php')?>" href="/suppliers.php?add=1&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-truck"></i> Supplier</a><?php endif;?>
    <?php if($bkNavCanPage('branches.php')):?><a class="<?=$bkNavActive('branches.php')?>" href="/branches.php?add=1&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-diagram-3"></i> Branch/Store</a><?php endif;?>
    <a href="/ledgers.php?add=1&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-journal-text"></i> Ledger</a>
    <a href="/groups.php?add=1&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-collection"></i> Groups</a>
   </div>
  </div>
  <div class="bk-nav-group bk-nav-nested">
   <a class="bk-nav-parent" href="#" aria-haspopup="true"><i class="bi bi-box-seam"></i> Item <i class="bi bi-chevron-right" style="margin-left:auto"></i></a>
   <div class="bk-submenu">
    <?php if($bkNavCanPage('products.php')):?>
     <a class="<?=$bkNavActive('item-master.php')?>" href="/item-master.php<?=$bkNavBusinessContext?>"><i class="bi bi-box-seam"></i> Item Master</a>
     <a href="/service-item.php?business_id=<?=$bkNavBusiness?>"><i class="bi bi-wrench"></i> Service Item</a>
     <a class="<?=$bkNavActive('item-master-multiple.php')?>" href="/item-master-multiple.php<?=$bkNavBusinessContext?>"><i class="bi bi-boxes"></i> Item Master-Multiple</a>
     <a href="/uom-creation.php?business_id=<?=$bkNavBusiness?>"><i class="bi bi-rulers"></i> UOM Creation</a><a href="/master-catalogue.php?type=uom&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-list-ul"></i> UOM Catalogue</a>
     <a href="/master-catalogue.php?type=gst&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-percent"></i> GST Catalogue</a>
    <?php endif;?>
    <div class="bk-nav-group bk-nav-nested">
     <a class="bk-nav-parent" href="#" aria-haspopup="true"><i class="bi bi-percent"></i> Discounts / Factors <i class="bi bi-chevron-right" style="margin-left:auto"></i></a>
     <div class="bk-submenu">
      <a href="/master-catalogue.php?type=discount&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-percent"></i> Discount</a>
      <a href="/master-catalogue.php?type=bill-discount&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-receipt"></i> Bill Level Discount</a>
      <a href="/master-catalogue.php?type=sales-factor&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-calculator"></i> Sales Price Factor</a>
      <span class="bk-menu-disabled" title="Discount/promo deactivation master is not available yet."><i class="bi bi-toggle-off"></i> Deactivate Discount/Promo</span>
      <a href="/master-catalogue.php?type=item-factor&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-tags"></i> Item Price Factor</a>
      <a href="/master-catalogue.php?type=bill-offer&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-gift"></i> Bill Level Offers</a>
     </div>
    </div>
    <a class="<?=$bkNavActive('products.php')?>" href="/products.php<?=$bkNavContext?>" title="Minimum Stock and Reorder Level are editable in Item Master."><i class="bi bi-arrow-repeat"></i> Item Reorder Level</a>
    <span class="bk-menu-disabled" title="Product import window is not available yet."><i class="bi bi-file-earmark-spreadsheet"></i> Item Master-Import</span>
   </div>
  </div>
  <div class="bk-nav-group bk-nav-nested">
   <a class="bk-nav-parent" href="#" aria-haspopup="true"><i class="bi bi-tags"></i> Item Classifications <i class="bi bi-chevron-right" style="margin-left:auto"></i></a>
   <div class="bk-submenu">
    <?php if($bkNavCanPage('products.php')):?><a href="/master-catalogue.php?type=category&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-box"></i> Product</a><a href="/master-catalogue.php?type=brand&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-bookmark"></i> Brand</a><?php endif;?>
   </div>
  </div>
  <a href="/master-catalogue.php?type=payment&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-wallet2"></i> Payment Modes</a>
  <a href="/master-catalogue.php?type=lookup&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-search"></i> Lookup</a>
  <a href="/master-catalogue.php?type=voucher&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-receipt"></i> Voucher Types</a>
  <a href="/master-catalogue.php?type=addons&amp;business_id=<?=$bkNavBusiness?>"><i class="bi bi-plus-slash-minus"></i> Addons/Deductions</a>
  <span class="bk-menu-disabled" title="Walk-In Entry time-slot and visitor-count register is not available yet."><i class="bi bi-person-walking"></i> Walk-In Entry</span>
 </div></div><?php endif;?>

 <?php
$bkTransactionPages=['purchase.php','purchase_return.php','purchase_return_products.php','sales.php','sale_invoices.php','sale_return.php','sale_exchanges.php','sale_exchange_invoice.php','pos-settings.php','expenses.php','expense-categories.php'];
if($bkNavGroupHas($bkTransactionPages)):
?>
 <div class="bk-nav-group">
  <a class="bk-nav-parent<?=$bkNavGroup==='purchase'||$bkNavGroup==='purchase-returns'||$bkNavGroup==='sales'||$bkNavGroup==='exchanges'||$bkNavGroup==='expenses'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-arrow-left-right"></i> TRANSACTION <i class="bi bi-chevron-down"></i></a>
  <div class="bk-submenu">
<?php $purchasePages=['purchase.php'];if($bkNavGroupHas($purchasePages)):?>
 <div class="bk-nav-group bk-nav-nested"><a class="bk-nav-parent<?=$bkNavGroup==='purchase'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-bag"></i> Purchase <i class="bi bi-chevron-right" style="margin-left:auto"></i></a><div class="bk-submenu">
  <?php if($bkNavCanPage('purchase.php')):?><a class="<?=$bkNavActive('purchase.php','add','')?>" href="/purchase.php<?=$bkNavContext?>"><i class="bi bi-receipt"></i> Purchase Invoice</a><?php endif;?>
  <a class="<?=$bkNavActive('reports.php','type','purchase')?>" href="/reports.php?type=purchase&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-bar-chart-line"></i> Purchase Report</a>
 </div></div><?php endif;?>

 <?php $purchaseReturnPages=['purchase_return.php','purchase_return_products.php'];if($bkNavGroupHas($purchaseReturnPages)):?>
 <div class="bk-nav-group bk-nav-nested"><a class="bk-nav-parent<?=$bkNavGroup==='purchase-returns'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-arrow-return-left"></i> Purchase Return <i class="bi bi-chevron-right" style="margin-left:auto"></i></a><div class="bk-submenu">
  <?php if($bkNavCanPage('purchase_return.php')):?><a class="<?=$bkNavActive('purchase_return.php','add','')?>" href="/purchase_return.php<?=$bkNavContext?>"><i class="bi bi-receipt"></i> Purchase Return Invoice</a><?php endif;?>
  <?php if($bkNavCanPage('purchase_return_products.php')):?><a class="<?=$bkNavActive('purchase_return_products.php')?>" href="/purchase_return_products.php<?=$bkNavContext?>"><i class="bi bi-box-seam"></i> Purchase Return Product List</a><?php endif;?>
  <a class="<?=$bkNavActive('reports.php','type','purchase-returns')?>" href="/reports.php?type=purchase-returns&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-bar-chart-line"></i> Purchase Return Report</a>
 </div></div><?php endif;?>

 <?php $salesPages=['sales.php','sale_invoices.php'];if($bkNavGroupHas($salesPages)):?>
 <div class="bk-nav-group bk-nav-nested"><a class="bk-nav-parent<?=$bkNavGroup==='sales'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-receipt-cutoff"></i> Sales <i class="bi bi-chevron-right" style="margin-left:auto"></i></a><div class="bk-submenu">
  <?php if($bkNavCanPage('sales.php')):?><a class="<?=$bkNavActive('sales.php')?>" href="/sales.php<?=$bkNavContext?>"><i class="bi bi-calculator"></i> Sale POS</a><?php endif;?>
  <?php if($bkNavCanPage('sale_invoices.php')):?><a class="<?=$bkNavActive('sale_invoices.php')?>" href="/sale_invoices.php<?=$bkNavContext?>"><i class="bi bi-receipt"></i> Sale Register</a><?php endif;?>
  <a class="<?=$bkNavActive('reports.php','type','sales')?>" href="/reports.php?type=sales&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-bar-chart-line"></i> Sales Report</a>
 </div></div><?php endif;?>

 <?php $exchangePages=['sale_return.php','sale_exchanges.php','sale_exchange_invoice.php','pos-settings.php'];if($bkNavGroupHas($exchangePages)):?>
 <div class="bk-nav-group bk-nav-nested"><a class="bk-nav-parent<?=$bkNavGroup==='exchanges'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-arrow-left-right"></i> Exchange <i class="bi bi-chevron-right" style="margin-left:auto"></i></a><div class="bk-submenu">
  <?php if($bkNavCanPage('sale_return.php')):?><a class="<?=$bkNavActive('sale_return.php')?>" href="/sale_return.php<?=$bkNavContext?>"><i class="bi bi-calculator"></i> Exchange POS</a><?php endif;?>
  <?php if($bkNavCanPage('sale_exchanges.php')):?><a class="<?=$bkNavActive('sale_exchanges.php')?>" href="/sale_exchanges.php<?=$bkNavContext?>"><i class="bi bi-journal-text"></i> Exchange Register</a><?php endif;?>
  <a class="<?=$bkNavActive('reports.php','type','exchanges')?>" href="/reports.php?type=exchanges&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-bar-chart-line"></i> Exchange Report</a>
  <?php if($bkNavCanPage('pos-settings.php')):?><a class="<?=$bkNavActive('pos-settings.php')?>" href="/exchange-pos-settings.php<?=$bkNavContext?>"><i class="bi bi-sliders"></i> Exchange POS Settings</a><?php endif;?>
 </div></div><?php endif;?>

 <?php $expensePages=['expenses.php','expense-categories.php'];if($bkNavGroupHas($expensePages)):?>
 <div class="bk-nav-group bk-nav-nested"><a class="bk-nav-parent<?=$bkNavGroup==='expenses'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-wallet2"></i> Expenses <i class="bi bi-chevron-right" style="margin-left:auto"></i></a><div class="bk-submenu">
  <?php if($bkNavCanPage('expenses.php')):?><a class="<?=$bkNavActive('expenses.php','add','1')?>" href="/expenses.php?add=1&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-plus-circle"></i> Add Expense</a><a class="<?=$bkNavActive('expenses.php','add','')?>" href="/expenses.php<?=$bkNavContext?>"><i class="bi bi-journal-text"></i> Expense Register</a><?php endif;?>
  <?php if($bkNavCanPage('expense-categories.php')):?><a class="<?=$bkNavActive('expense-categories.php')?>" href="/expense-categories.php<?=$bkNavContext?>"><i class="bi bi-tags"></i> Expense Categories</a><?php endif;?>
  <a class="<?=$bkNavActive('reports.php','type','expenses')?>" href="/reports.php?type=expenses&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-bar-chart-line"></i> Expense Report</a>
 </div></div><?php endif;?>

  <div class="bk-menu-divider"></div>
  <span class="bk-nav-disabled"><i class="bi bi-arrow-return-left"></i> Sales Return <small>Coming soon</small></span>
  <span class="bk-nav-disabled"><i class="bi bi-truck"></i> Delivery Note <small>Coming soon</small></span>
  <div class="bk-nav-group bk-nav-nested">
   <a class="bk-nav-parent" href="#" aria-haspopup="true"><i class="bi bi-journal-text"></i> Accounting <i class="bi bi-chevron-right" style="margin-left:auto"></i></a>
   <div class="bk-submenu">
    <span class="bk-nav-disabled"><i class="bi bi-cash-stack"></i> Receipt (F6) <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-cash"></i> Payment (F5) <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-safe"></i> Deposit Cash (F4) <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-wallet2"></i> Withdraw Cash <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-bank"></i> Bank Transfer <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-arrow-left-right"></i> Cash Transfer <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-journal"></i> Journal (F7) <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-card-list"></i> Tender Summary <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-calculator"></i> Till Closure <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-receipt"></i> Credit Note <small>Coming soon</small></span>
    <span class="bk-nav-disabled"><i class="bi bi-receipt-cutoff"></i> Debit Note <small>Coming soon</small></span>
   </div>
  </div>
  <span class="bk-nav-disabled"><i class="bi bi-arrow-left-right"></i> Stock Journal <small>Coming soon</small></span>
  <span class="bk-nav-disabled"><i class="bi bi-files"></i> Multi Vouchers <small>Coming soon</small></span>
  <span class="bk-nav-disabled"><i class="bi bi-printer"></i> Doc / Label Designer <small>Coming soon</small></span>
  <span class="bk-nav-disabled"><i class="bi bi-check2-square"></i> Delivery Note Closure <small>Coming soon</small></span>
  </div></div><?php endif; ?>

 <?php $inventoryPages=['inventory.php','stock-audit.php','barcode-qr.php','barcode-settings.php'];if($bkNavGroupHas($inventoryPages)):?>
 <div class="bk-nav-group"><a class="bk-nav-parent<?=$bkNavGroup==='inventory'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-boxes"></i> Inventory <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
  <?php if($bkNavCanPage('inventory.php')):?><a class="<?=$bkNavActive('inventory.php','view','summary')?>" href="/inventory.php?view=summary&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-grid"></i> Stock Summary</a><?php endif;?>
  <?php if($bkNavCanPage('stock-audit.php')):?><a class="<?=$bkNavActive('stock-audit.php')?>" href="/stock-audit.php<?=$bkNavContext?>"><i class="bi bi-upc-scan"></i> Stock Verification</a><?php endif;?>
  <?php if($bkNavCanPage('barcode-qr.php')):?><a class="<?=$bkNavActive('barcode-qr.php')?>" href="/barcode-qr.php<?=$bkNavContext?>"><i class="bi bi-upc"></i> Barcode Print</a><?php endif;?>
  <?php if($bkNavCanPage('barcode-settings.php')):?><a class="<?=$bkNavActive('barcode-settings.php')?>" href="/barcode-settings.php<?=$bkNavBusinessContext?>"><i class="bi bi-gear"></i> Barcode Settings</a><?php endif;?>
 </div></div><?php endif;?>

 <?php $ledgerPages=['reports.php'];if($bkNavGroupHas($ledgerPages)):?>
 <div class="bk-nav-group"><a class="bk-nav-parent<?=$bkNavGroup==='ledgers'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-journal-bookmark"></i> Ledgers <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
  <a class="<?=$bkNavActive('reports.php','type','customer-ledger')?>" href="/reports.php?type=customer-ledger&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-person-lines-fill"></i> Customer Ledger Summary</a>
  <a class="<?=$bkNavActive('reports.php','type','supplier-ledger')?>" href="/reports.php?type=supplier-ledger&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-truck"></i> Supplier Ledger Summary</a>
  <a class="<?=$bkNavActive('reports.php','type','parties')?>" href="/reports.php?type=parties&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-journal-text"></i> Party Ledger Summary</a>
 </div></div><?php endif;?>

 <?php $staffPages=['staff.php','staff_management.php'];if($bkNavGroupHas($staffPages)):?>
 <div class="bk-nav-group"><a class="bk-nav-parent<?=$bkNavGroup==='staff'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-person-badge"></i> Staff <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
  <?php if($bkNavCanPage('staff.php')):?><a class="<?=$bkNavActive('staff.php')?>" href="/staff.php<?=$bkNavContext?>"><i class="bi bi-people"></i> Staff Master</a><?php endif;?>
  <?php if($bkNavCanPage('staff_management.php')):?>
   <a class="<?=$bkNavActive('staff_management.php','tab','attendance')?>" href="/staff_management.php?tab=attendance&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-calendar-check"></i> Attendance</a>
   <a class="<?=$bkNavActive('staff_management.php','tab','leave')?>" href="/staff_management.php?tab=leave&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-calendar2-minus"></i> Leave Management</a>
   <a class="<?=$bkNavActive('staff_management.php','tab','advance')?>" href="/staff_management.php?tab=advance&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-cash-coin"></i> Staff Advance</a>
   <a class="<?=$bkNavActive('staff_management.php','tab','salary')?>" href="/staff_management.php?tab=salary&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-wallet"></i> Payroll</a>
   <?php if(bk_staff_is_admin()):?><a class="<?=$bkNavActive('staff_management.php','tab','access')?>" href="/staff_management.php?tab=access&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-shield-lock"></i> Roles &amp; Permissions</a><?php endif;?>
  <?php endif;?>
 </div></div><?php endif;?>

 <?php $reportPages=['reports.php'];if($bkNavGroupHas($reportPages)):?>
 <div class="bk-nav-group"><a class="bk-nav-parent<?=$bkNavGroup==='reports'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-bar-chart-line"></i> Reports <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
  <a class="<?=$bkNavActive('reports.php','type','gst')?>" href="/reports.php?type=gst&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-file-earmark-spreadsheet"></i> GST Summary</a>
  <a class="<?=$bkNavActive('reports.php','type','gstr1')?>" href="/reports.php?type=gstr1&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-file-earmark-arrow-up"></i> GSTR-1</a>
  <a class="<?=$bkNavActive('reports.php','type','gstr2b')?>" href="/reports.php?type=gstr2b&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-file-earmark-arrow-down"></i> GSTR-2B Reconciliation</a>
  <a class="<?=$bkNavActive('reports.php','type','gstr3b')?>" href="/reports.php?type=gstr3b&amp;business_id=<?=$bkNavBusiness?>&amp;branch_id=<?=$bkNavBranch?>"><i class="bi bi-calculator"></i> GSTR-3B</a>
 </div></div><?php endif;?>



 <?php $settingsPages=['print-settings.php','subscription.php','devices.php'];if($bkNavGroupHas($settingsPages)):?>
 <div class="bk-nav-group"><a class="bk-nav-parent<?=$bkNavGroup==='settings'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-gear"></i> Settings <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
  <?php if(bk_is_super_admin()):?><a class="<?=$bkNavActive('themes.php')?>" href="/themes.php"><i class="bi bi-palette"></i> Themes &amp; Appearance</a><?php endif;?>
  <?php if($bkNavCanPage('print-settings.php')):?><a class="<?=$bkNavActive('print-settings.php')?>" href="/print-settings.php"><i class="bi bi-printer"></i> Print Settings</a><?php endif;?>

  <?php if(!bk_is_staff_session()):?><a class="<?=$bkNavActive('subscription.php')?>" href="/subscription.php"><i class="bi bi-credit-card"></i> Plan &amp; Billing</a><?php endif;?>
  <?php if(!bk_is_staff_session()):?><a class="<?=$bkNavActive('devices.php')?>" href="/devices.php"><i class="bi bi-pc-display"></i> Manage Devices</a><?php endif;?>
 </div></div><?php endif;?>


 <?php $helpPages=['user-manual.php','about.php','support.php'];if($bkNavGroupHas($helpPages)):?>
 <div class="bk-nav-group"><a class="bk-nav-parent<?=$bkNavGroup==='help'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-question-circle"></i> Help <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
  <?php if($bkNavCanPage('support.php')):?>
   <a class="bk-support-menu-link <?=$bkNavActive('help-assistant.php')?>" href="/help-assistant.php"><i class="bi bi-robot"></i> Help Assistant</a>
   <a class="<?=$bkNavActive('new-ticket.php')?>" href="/new-ticket.php"><i class="bi bi-plus-circle"></i> New Ticket</a>
   <a class="<?=$bkNavActive('my-requests.php')?>" href="/my-requests.php"><i class="bi bi-ticket-detailed"></i> My Requests <?php if(isset($bkSupportUnreadCount)&&(int)$bkSupportUnreadCount>0):?><span class="bk-support-unread"><?= (int)$bkSupportUnreadCount ?></span><?php endif;?></a>
   <a class="<?=$bkNavActive('feedback.php')?>" href="/feedback.php"><i class="bi bi-chat-square-text"></i> Feedback</a>
  <?php endif;?>
  <?php if($bkNavCanPage('user-manual.php')):?><a class="<?=$bkNavActive('user-manual.php')?>" href="/user-manual.php"><i class="bi bi-book"></i> User Manual</a><?php endif;?>
  <?php if($bkNavCanPage('about.php')):?><a class="<?=$bkNavActive('about.php')?>" href="/about.php"><i class="bi bi-info-circle"></i> About BillKendra</a><?php endif;?>
 </div></div><?php endif;?>
 <div class="bk-nav-group bk-mobile-install-group"><a class="bk-nav-parent" href="#" aria-haspopup="true"><i class="bi bi-grid"></i> App <i class="bi bi-chevron-down"></i></a><div class="bk-submenu"><button type="button" id="bk-install-app" class="bk-mobile-install-app" aria-label="Install BillKendra app"><i class="bi bi-download"></i> Install App</button></div></div>
<?php if(bk_is_super_admin()):?><a class="bk-nav-link<?=$bkNavPage==='index.php' && str_contains((string)($_SERVER['REQUEST_URI']??''),'/admin/')?' is-active':''?>" href="/admin/"><i class="bi bi-shield-lock"></i> Super Admin</a><?php endif;?>
</nav>

<?php
$bkQuickbillUser = function_exists('bk_user') ? bk_user() : [];
$bkQuickbillUserLabel = is_array($bkQuickbillUser) ? (string)($bkQuickbillUser['name'] ?? $bkQuickbillUser['full_name'] ?? $bkQuickbillUser['email'] ?? 'User') : 'User';
?>
<?php
$bkFinancialYearStart=(int)date('Y');
if((int)date('n')<4)$bkFinancialYearStart--;
$bkFinancialPeriod='01/04/'.$bkFinancialYearStart.' to 31/03/'.($bkFinancialYearStart+1);
?>
<div class="bk-quickbill-statusbar" role="status" aria-label="Application status">
 <span class="status-item">Type: WEB</span>
 <span class="status-item"><i class="bi bi-calendar3"></i> Date: <?=bk_e(date('d/m/Y'))?></span>
 <span class="status-item">Period: <?=bk_e($bkFinancialPeriod)?></span>
 <span class="status-item"><i class="bi bi-person"></i> User: <?=bk_e($bkQuickbillUserLabel)?></span>
 <span class="status-spacer"></span>
 <strong>BILLKENDRA WEB</strong>
</div>

<style id="bk-quickbill-menu-css">
/* QuickBill-inspired classic desktop menu hierarchy */
.bk-main-nav .bk-qb-group{position:relative;display:flex;align-items:stretch}
.bk-main-nav .bk-qb-group>.bk-nav-parent{font-family:Tahoma,"Segoe UI",Arial,sans-serif;font-size:13px;font-weight:700;letter-spacing:.1px}
.bk-main-nav .bk-qb-group>.bk-submenu{min-width:250px;padding:5px;background:#f4f7f9;border:1px solid #8299a8;border-radius:2px;box-shadow:2px 4px 10px #24374638}
.bk-main-nav .bk-qb-group>.bk-submenu>.bk-nav-group{position:relative;display:block;width:100%}
.bk-main-nav .bk-qb-group>.bk-submenu>.bk-nav-group>.bk-nav-parent{display:flex;align-items:center;justify-content:space-between;width:100%;min-height:34px;padding:7px 10px;color:#172b3a;background:transparent;border:0;border-radius:2px;text-align:left;font:600 12px Tahoma,"Segoe UI",Arial,sans-serif}
.bk-main-nav .bk-qb-group>.bk-submenu>.bk-nav-group>.bk-submenu{display:none;position:absolute;left:100%;top:0;min-width:235px;margin:0;padding:4px;background:#f4f7f9;border:1px solid #8299a8;box-shadow:2px 4px 10px #24374638}
.bk-main-nav .bk-qb-group>.bk-submenu>.bk-nav-group:hover>.bk-submenu,
.bk-main-nav .bk-qb-group>.bk-submenu>.bk-nav-group:focus-within>.bk-submenu,
.bk-main-nav .bk-qb-group>.bk-submenu>.bk-nav-group.bk-sub-open>.bk-submenu{display:block}
.bk-main-nav .bk-qb-group>.bk-submenu a{display:flex;align-items:center;gap:8px;min-height:32px;padding:6px 10px;color:#172b3a;font:12px Tahoma,"Segoe UI",Arial,sans-serif}
.bk-main-nav .bk-qb-group>.bk-submenu a:hover,
.bk-main-nav .bk-qb-group>.bk-submenu>.bk-nav-group>.bk-nav-parent:hover{background:#dcecf6;color:#102c40}
.bk-main-nav .bk-qb-group>.bk-submenu>.bk-nav-group>.bk-nav-parent .bi-chevron-down{transform:rotate(-90deg)}
@media(max-width:820px){
 .bk-main-nav .bk-qb-group{display:flex;flex-direction:column;align-items:stretch}
 .bk-main-nav .bk-qb-group>.bk-submenu{position:static;min-width:0;width:auto;margin:0 0 5px 10px;border:0;border-left:2px solid #8fb9d1;box-shadow:none}
 .bk-main-nav .bk-qb-group>.bk-submenu>.bk-nav-group>.bk-submenu{position:static;min-width:0;width:auto;margin:0 0 4px 12px;border:0;border-left:2px solid #a6c5d8;box-shadow:none}
}
</style>

<script>
/* Group existing BillKendra modules into QuickBill's six classic top-level menus.
   Existing URLs, permission checks, business/branch context and submenu settings remain intact. */
(function(){
 var nav=document.getElementById('bk-main-nav'); if(!nav || nav.dataset.bkQuickbillGrouped)return;
 nav.dataset.bkQuickbillGrouped='1';
 function label(el){var p=el.querySelector(':scope > .bk-nav-parent');return p?p.textContent.replace(/\\s+/g,' ').trim():'';}
 function find(prefix){var wanted=String(prefix).toLocaleLowerCase();return Array.from(nav.querySelectorAll(':scope > .bk-nav-group')).find(function(el){return label(el).toLocaleLowerCase().startsWith(wanted);});}
 function makeGroup(title,icon){
  var g=document.createElement('div');g.className='bk-nav-group bk-qb-group';
  var a=document.createElement('a');a.href='#';a.className='bk-nav-parent';a.setAttribute('aria-haspopup','true');
  a.innerHTML='<i class="bi '+icon+'"></i> '+title+' <i class="bi bi-chevron-down"></i>';
  var menu=document.createElement('div');menu.className='bk-submenu';
  g.appendChild(a);g.appendChild(menu);return g;
 }
 var groups={
  company:makeGroup('COMPANY','bi-building'),
  masters:makeGroup('MASTERS','bi-database'),
  transaction:makeGroup('TRANSACTION','bi-arrow-left-right'),
  reports:makeGroup('REPORTS','bi-bar-chart-line'),
  system:makeGroup('SYSTEM','bi-gear'),
  help:makeGroup('HELP','bi-question-circle')
 };
 var dashboard=Array.from(nav.children).find(function(el){return el.matches('a.bk-nav-link')&&el.textContent.trim().indexOf('Dashboard')===0;});
 // Move the existing COMPANY submenu into the single QuickBill-style COMPANY group.
 var oldCompany=find('COMPANY');
 if(oldCompany){
  var cm=oldCompany.querySelector(':scope > .bk-submenu');
  if(cm)Array.from(cm.children).forEach(function(item){groups.company.querySelector(':scope > .bk-submenu').appendChild(item);});
  oldCompany.remove();
 }
 var oldMasters=find('Masters');
 if(oldMasters){
  var sm=oldMasters.querySelector(':scope > .bk-submenu');
  Array.from(sm.querySelectorAll(':scope > a')).forEach(function(a){
   if(/Business Master/.test(a.textContent))groups.company.querySelector(':scope > .bk-submenu').appendChild(a);
  });
  Array.from(sm.children).forEach(function(item){groups.masters.querySelector(':scope > .bk-submenu').appendChild(item);});
  oldMasters.remove();
 }
 var map=[
  ['Purchase',groups.transaction],['Purchase Return',groups.transaction],['Sales',groups.transaction],['Exchange',groups.transaction],['Expenses',groups.transaction],
  ['Inventory',groups.masters],['Ledgers',groups.reports],['Reports',groups.reports],
  ['Staff',groups.system],['Settings',groups.system],['App',groups.system]
 ];
 map.forEach(function(pair){var el=find(pair[0]);if(el)pair[1].querySelector(':scope > .bk-submenu').appendChild(el);});
 var help=find('Help');if(help){
  var hm=help.querySelector(':scope > .bk-submenu');
  Array.from(hm.children).forEach(function(item){groups.help.querySelector(':scope > .bk-submenu').appendChild(item);});
  help.remove();
 }
 var superAdmin=Array.from(nav.children).find(function(el){return el.matches('a.bk-nav-link')&&el.textContent.trim().indexOf('Super Admin')===0;});
 // Rebuild the top bar in a fixed DOM order (not merely CSS flex order).
 // COMPANY must always be first and MASTERS second on desktop and mobile.
 var ordered=[groups.company,groups.masters,groups.transaction,groups.reports,groups.system,groups.help];
 if(dashboard)dashboard.remove();
 if(superAdmin)groups.system.querySelector(':scope > .bk-submenu').appendChild(superAdmin);
 ordered.forEach(function(g,index){
  g.dataset.menuOrder=String(index+1);
  g.style.order=String(index+1);
  if(g.querySelector('.bk-submenu .is-active')){
   var topParent=g.querySelector(':scope > .bk-nav-parent');
   if(topParent)topParent.classList.add('is-active');
  }
 });
 nav.replaceChildren.apply(nav,ordered);
})();
</script>

<style>.bk-support-unread{display:inline-flex;align-items:center;justify-content:center;min-width:17px;height:17px;padding:0 5px;border-radius:20px;background:#c33e35;color:#fff;font:800 10px system-ui,Arial}
/* Low-vision main navigation: larger labels/icons and consistent white-on-dark contrast */
.bk-main-nav{
 font-size:15px!important;gap:4px!important;padding:5px 14px!important;min-height:52px!important;
 background:linear-gradient(180deg,#356f55,#214f3b)!important;
 border-color:#173e2d!important;
}
.bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent{
 min-height:42px!important;padding:0 14px!important;
 color:#fff!important;font-size:15px!important;font-weight:750!important;
 text-shadow:0 1px 2px #102d20!important;
}
.bk-main-nav>.bk-nav-link i,.bk-main-nav .bk-nav-parent i{color:#fff!important;font-size:17px!important}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover{
 background:#477f61!important;border-color:#a9d5b8!important;color:#fff!important;
}
.bk-main-nav .is-active,.bk-main-nav .bk-nav-parent.is-active{
 background:#17452f!important;border:1px solid #b4ddc2!important;color:#fff!important;
}
.bk-main-nav .bk-submenu{
 min-width:255px!important;background:#214f3b!important;border:1px solid #9ac5a9!important;
}
.bk-main-nav .bk-submenu a,.bk-main-nav .bk-mobile-install-app{
 min-height:42px!important;padding:9px 12px!important;font-size:14px!important;
 color:#fff!important;
}
.bk-main-nav .bk-submenu a i,.bk-main-nav .bk-mobile-install-app i{color:#fff!important;font-size:16px!important}
.bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-mobile-install-app:hover{
 background:#477f61!important;border-color:#b4ddc2!important;color:#fff!important;
}
.bk-main-nav .bk-nav-sale-shortcut{background:#126b50!important;color:#fff!important}
.bk-nav-toggle{font-size:15px!important;min-height:44px!important;padding:10px 14px!important;background:#214f3b!important;color:#fff!important;border-color:#173e2d!important}
.bk-nav-toggle i{font-size:18px!important;color:#fff!important}
@media(max-width:820px){
 .bk-main-nav{padding:8px 12px!important}
 .bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent{min-height:46px!important;font-size:16px!important}
 .bk-main-nav .bk-submenu{background:#214f3b!important;border-color:#9ac5a9!important}
 .bk-main-nav .bk-submenu a{min-height:44px!important;font-size:15px!important}
}

/* Main menu matches the site palette: #8eafa1 with black labels and icons */
.bk-main-nav{
 background:#8eafa1!important;
 color:#000!important;
 border-top:1px solid #587968!important;
 border-bottom:1px solid #587968!important;
 box-shadow:inset 0 1px #dce9e1,0 2px 4px #315b4930!important;
}
.bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent,
.bk-main-nav>.bk-nav-link i,.bk-main-nav .bk-nav-parent i{
 color:#000!important;
 text-shadow:none!important;
}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover{
 background:#b5cbbf!important;border-color:#587968!important;color:#000!important;
}
.bk-main-nav .is-active,.bk-main-nav .bk-nav-parent.is-active{
 background:#dce9e1!important;border:1px solid #587968!important;color:#000!important;
 text-shadow:none!important;
}
.bk-main-nav .bk-submenu{
 background:#8eafa1!important;border:1px solid #587968!important;
 box-shadow:2px 4px 10px #173b2b38,inset 0 1px #dce9e1!important;
}
.bk-main-nav .bk-submenu a,.bk-main-nav .bk-mobile-install-app,
.bk-main-nav .bk-submenu a i,.bk-main-nav .bk-mobile-install-app i{
 color:#000!important;
}
.bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-mobile-install-app:hover{
 background:#dce9e1!important;border-color:#587968!important;color:#000!important;
}
.bk-main-nav .bk-menu-divider{background:#587968!important}
.bk-nav-toggle{
 background:#8eafa1!important;border:1px solid #587968!important;color:#000!important;
 box-shadow:inset 0 1px #dce9e1,0 1px 2px #244b3825!important;
}
.bk-nav-toggle i{color:#000!important}
@media(max-width:820px){
 .bk-main-nav{background:#8eafa1!important;border-color:#587968!important}
 .bk-main-nav .bk-submenu{background:#8eafa1!important;border-color:#587968!important;border-left:3px solid #587968!important}
}

/* Main menu background requested by user */
.bk-main-nav,
.bk-main-nav .bk-submenu,
.bk-main-nav .bk-mobile-install-app,
.bk-nav-toggle{
 background:#cfe5d9!important;
}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover,
.bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-mobile-install-app:hover,
.bk-main-nav .is-active,.bk-main-nav .bk-nav-parent.is-active{
 background:#e4f1e9!important;
}

/* Highest-priority final override: menu + dropdown sky blue */
html body .bk-main-nav,
html body .bk-main-nav .bk-submenu,
html body .bk-main-nav .bk-mobile-install-app,
html body .bk-nav-toggle{
 background:#cfe7f4!important;
 background-image:none!important;
 background-color:#cfe7f4!important;
 color:#000!important;
 border-color:#9fc5da!important;
}
html body .bk-main-nav a,
html body .bk-main-nav a *,
html body .bk-main-nav .bk-nav-parent,
html body .bk-main-nav .bk-nav-parent *,
html body .bk-nav-toggle,
html body .bk-nav-toggle *{
 color:#000!important;
 text-shadow:none!important;
}
html body .bk-main-nav>.bk-nav-link:hover,
html body .bk-main-nav .bk-nav-parent:hover,
html body .bk-main-nav .bk-submenu a:hover,
html body .bk-main-nav .bk-mobile-install-app:hover,
html body .bk-main-nav .is-active,
html body .bk-main-nav .bk-nav-parent.is-active{
 background:#b9dced!important;
 background-image:none!important;
 color:#000!important;
}
@media(max-width:820px){
 html body .bk-main-nav,
 html body .bk-main-nav .bk-submenu{
  background:#cfe7f4!important;
  background-image:none!important;
 }
}


/* BillKendra common top header: one consistent appearance across authenticated pages */
body > header,
body > header.top,
body > header:not(.bk-main-nav),
body > .top{
 min-height:58px!important;height:58px!important;width:100%!important;
 box-sizing:border-box!important;display:flex!important;align-items:center!important;
 gap:14px!important;padding:0 22px!important;margin:0!important;
 background:#c5e2f1!important;color:#172b20!important;
 border:0!important;border-bottom:1px solid #9fc5da!important;
 box-shadow:0 1px 3px rgba(25,65,85,.10)!important;
 font-family:Inter,system-ui,"Segoe UI",Arial,sans-serif!important;
}
body > header a,body > header.top a,body > .top a{
 color:#172b20!important;text-decoration:none!important;
}
body > header .logo,body > header.top .logo,body > .top .logo{
 display:inline-flex!important;align-items:center!important;
 color:#172b20!important;font-size:21px!important;font-weight:800!important;
 letter-spacing:.1px!important;white-space:nowrap!important;
}
body > header .logo b,body > header.top .logo b,body > .top .logo b{
 color:#176b4b!important;
}
body > header .right,body > header.top .right,body > .top .right,
body > header a[href="/logout.php"],body > header.top a[href="/logout.php"]{
 margin-left:auto!important;color:#172b20!important;font-size:14px!important;
 font-weight:650!important;white-space:nowrap!important;
}
@media(max-width:600px){
 body > header,body > header.top,body > header:not(.bk-main-nav),body > .top{
  min-height:54px!important;height:54px!important;padding:0 12px!important;gap:8px!important;
 }
 body > header .logo,body > header.top .logo,body > .top .logo{font-size:18px!important}
}


/* One shared header + menu bar across every authenticated app module */
html body .bk-nav-toggle{
 background:#cfe7f4!important;color:#000!important;border:1px solid #9fc5da!important;
}
html body .bk-main-nav{
 width:100%!important;box-sizing:border-box!important;
 min-height:48px!important;padding:0 18px!important;
 display:flex!important;align-items:stretch!important;flex-wrap:wrap!important;
 gap:3px!important;background:#cfe7f4!important;
 background-image:none!important;color:#000!important;
 border:0!important;border-bottom:1px solid #9fc5da!important;
 box-shadow:0 2px 4px rgba(25,65,85,.08)!important;
}
html body .bk-main-nav>.bk-nav-link,
html body .bk-main-nav .bk-nav-parent{
 min-height:47px!important;padding:0 13px!important;
 display:flex!important;align-items:center!important;
 color:#000!important;font-size:15px!important;font-weight:650!important;
}
html body .bk-main-nav .bk-submenu{
 background:#cfe7f4!important;border:1px solid #9fc5da!important;
 border-radius:0 0 6px 6px!important;box-shadow:0 6px 16px rgba(25,65,85,.14)!important;
}
html body .bk-main-nav .bk-submenu a{
 min-height:40px!important;color:#000!important;font-size:14px!important;
}
html body .bk-main-nav>.bk-nav-link:hover,
html body .bk-main-nav .bk-nav-parent:hover,
html body .bk-main-nav .bk-submenu a:hover,
html body .bk-main-nav .is-active,
html body .bk-main-nav .bk-nav-parent.is-active{
 background:#b9dced!important;color:#000!important;
}
@media(max-width:820px){
 html body .bk-main-nav{padding:7px 10px!important;gap:4px!important}
 html body .bk-main-nav>.bk-nav-link,
 html body .bk-main-nav .bk-nav-parent{
  min-height:44px!important;padding:0 11px!important;font-size:15px!important;
 }
 html body .bk-main-nav .bk-submenu{background:#cfe7f4!important}
}


/* Main BillKendra app: permanent split workspace with a fixed shortcut rail */
@media(min-width:821px){
 body:has(> .bk-main-nav){padding-left:238px!important}
 body:has(> .bk-main-nav)>.bk-main-nav{
  position:fixed!important;left:0!important;top:58px!important;bottom:0!important;
  width:238px!important;height:calc(100vh - 58px)!important;max-height:none!important;
  overflow-y:auto!important;overflow-x:hidden!important;display:flex!important;
  flex-direction:column!important;align-items:stretch!important;flex-wrap:nowrap!important;
  gap:3px!important;padding:12px 10px 18px!important;
  border:0!important;border-right:1px solid #9fc5da!important;
  box-shadow:2px 0 9px #27495b18!important;z-index:900!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-link,
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-group,
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-group>.bk-nav-parent{
  width:100%!important;min-width:0!important;min-height:42px!important;
  justify-content:flex-start!important;align-self:stretch!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-group{display:flex!important;flex-direction:column!important;align-items:stretch!important}
 body:has(> .bk-main-nav)>.bk-main-nav .bk-submenu{
  display:block!important;position:static!important;min-width:0!important;width:auto!important;
  margin:0 0 5px 13px!important;padding:3px 5px!important;
  border:0!important;border-left:2px solid #8fb9d1!important;border-radius:0!important;
  box-shadow:none!important;background:#eaf5fb!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav .bk-submenu a{
  min-height:36px!important;white-space:normal!important;padding:8px 9px!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav .bk-nav-sale-shortcut{margin:5px 0 0!important;align-self:stretch!important}
 body:has(> .bk-main-nav)>.bk-nav-toggle{display:none!important}
 body:has(> .bk-main-nav)>main,
 body:has(> .bk-main-nav)>.page,
 body:has(> .bk-main-nav)>.wrap,
 body:has(> .bk-main-nav)>.container,
 body:has(> .bk-main-nav)>.container-fluid,
 body:has(> .bk-main-nav)>.content-wrapper,
 body:has(> .bk-main-nav)>.page-wrapper,
 body:has(> .bk-main-nav)>.app-content{
  width:auto!important;max-width:none!important;margin-left:0!important;
 }
}
@media(max-width:820px){
 body:has(> .bk-main-nav){padding-left:0!important}
 body:has(> .bk-main-nav)>.bk-main-nav{
  position:relative!important;top:auto!important;left:auto!important;bottom:auto!important;
  width:auto!important;height:auto!important;max-height:42vh!important;overflow-y:auto!important;
 }
}


/* Icon-tile shortcut launcher inspired by classic billing software */
@media(min-width:821px){
 body:has(> .bk-main-nav){padding-left:264px!important}
 body:has(> .bk-main-nav)>.bk-main-nav{
  position:fixed!important;left:0!important;top:58px!important;bottom:0!important;
  width:264px!important;height:calc(100vh - 58px)!important;
  display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;
  grid-auto-rows:88px!important;align-content:start!important;align-items:stretch!important;
  gap:5px!important;padding:10px!important;overflow-y:auto!important;overflow-x:hidden!important;
  background:#dceef7!important;border-right:2px solid #8fb5c9!important;
  box-shadow:2px 0 9px #27495b20!important;z-index:900!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav:before{
  content:"BILLKENDRA";grid-column:1/-1;display:flex;align-items:center;justify-content:center;
  min-height:48px;margin-bottom:3px;padding:5px;background:#c5e2f1;
  border:1px solid #9fc5da;border-radius:4px;color:#174f70;
  font:800 17px Tahoma,"Segoe UI",Arial,sans-serif;letter-spacing:.7px;
  box-shadow:inset 0 1px #fff;
 }
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-link,
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-group>.bk-nav-parent,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-submenu a,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-mobile-install-app{
  display:flex!important;flex-direction:column!important;justify-content:center!important;
  align-items:center!important;gap:7px!important;width:100%!important;min-width:0!important;
  min-height:82px!important;height:82px!important;padding:7px 4px!important;
  margin:0!important;border:1px solid #a9c9da!important;border-radius:4px!important;
  background:linear-gradient(180deg,#fafdff 0%,#e4f1f8 100%)!important;
  color:#173e54!important;text-align:center!important;white-space:normal!important;
  font:700 11px Tahoma,"Segoe UI",Arial,sans-serif!important;
  box-shadow:inset 0 1px #fff,0 1px 2px #294e6020!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-group,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-submenu{display:contents!important}
 body:has(> .bk-main-nav)>.bk-main-nav .bk-nav-parent .bi-chevron-down{display:none!important}
 body:has(> .bk-main-nav)>.bk-main-nav a i,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-mobile-install-app i{
  display:block!important;font-size:25px!important;line-height:1!important;color:#167b70!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav .bk-submenu a{font-size:10px!important}
 body:has(> .bk-main-nav)>.bk-main-nav a:hover,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-mobile-install-app:hover{
  background:linear-gradient(180deg,#d5ebf6,#c1dfef)!important;
  border-color:#5796b6!important;color:#123c53!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav a.is-active,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-nav-parent.is-active{
  background:linear-gradient(180deg,#c8e8dc,#a9d8c5)!important;
  border-color:#5c9b80!important;color:#124c38!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav .bk-nav-sale-shortcut{margin:0!important}
 body:has(> .bk-main-nav)>.bk-main-nav .bk-menu-divider{display:none!important}
 body:has(> .bk-main-nav)>.bk-nav-toggle{display:none!important}
}
@media(max-width:820px){
 body:has(> .bk-main-nav)>.bk-main-nav{max-height:48vh!important}
}

/* Keep the common menu as a horizontal bar directly below the shared page header.
   The left desktop shortcut launcher remains separate. */
@media(min-width:821px){
 body:has(> .bk-main-nav){padding-left:264px!important}
 body:has(> .bk-main-nav)>.bk-main-nav{
  position:relative!important;inset:auto!important;
  display:flex!important;flex-direction:row!important;flex-wrap:wrap!important;
  align-items:stretch!important;align-content:center!important;
  width:100%!important;height:auto!important;min-height:48px!important;max-height:none!important;
  overflow:visible!important;grid-template-columns:none!important;grid-auto-rows:auto!important;
  gap:3px!important;padding:0 12px!important;margin:0!important;
  background:#cfe7f4!important;border:0!important;border-bottom:1px solid #9fc5da!important;
  box-shadow:0 2px 4px rgba(25,65,85,.08)!important;z-index:900!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav:before{display:none!important;content:none!important}
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-link,
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-group>.bk-nav-parent{
  display:flex!important;flex-direction:row!important;align-items:center!important;
  justify-content:center!important;width:auto!important;height:auto!important;min-height:47px!important;
  margin:0!important;padding:0 12px!important;border:0!important;border-radius:4px!important;
  background:transparent!important;color:#000!important;font:650 14px system-ui,Arial,sans-serif!important;
  white-space:nowrap!important;box-shadow:none!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav>.bk-nav-group{display:flex!important;flex-direction:row!important;align-items:stretch!important;width:auto!important}
 body:has(> .bk-main-nav)>.bk-main-nav .bk-submenu{display:none!important;position:absolute!important;top:100%!important;left:0!important;min-width:220px!important;width:auto!important;margin:0!important;padding:5px!important;background:#cfe7f4!important;border:1px solid #9fc5da!important;border-radius:0 0 6px 6px!important;box-shadow:0 6px 16px rgba(25,65,85,.14)!important}
 body:has(> .bk-main-nav)>.bk-main-nav .bk-nav-group{position:relative!important}
 body:has(> .bk-main-nav)>.bk-main-nav .bk-nav-group:hover>.bk-submenu,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-nav-group:focus-within>.bk-submenu,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-nav-group.bk-sub-open>.bk-submenu{display:block!important}
 body:has(> .bk-main-nav)>.bk-main-nav .bk-submenu a,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-mobile-install-app{
  display:flex!important;flex-direction:row!important;align-items:center!important;justify-content:flex-start!important;
  width:100%!important;height:auto!important;min-height:38px!important;margin:0!important;padding:8px 11px!important;
  border:0!important;border-radius:4px!important;background:transparent!important;color:#000!important;
  font:600 13px system-ui,Arial,sans-serif!important;text-align:left!important;white-space:nowrap!important;box-shadow:none!important;
 }
 body:has(> .bk-main-nav)>.bk-main-nav a i,
 body:has(> .bk-main-nav)>.bk-main-nav .bk-mobile-install-app i{font-size:16px!important;line-height:1!important}
 body:has(> .bk-main-nav)>.bk-nav-toggle{display:none!important}
}
@media(max-width:820px){
 body:has(> .bk-main-nav)>.bk-main-nav{position:relative!important;inset:auto!important;width:auto!important;height:auto!important}
}


/* Final nested QuickBill fly-outs: the second-level menu opens beside its parent row. */
@media(min-width:821px){
 html body .bk-main-nav{overflow:visible!important}
 html body .bk-main-nav>.bk-qb-group{position:relative!important;overflow:visible!important}
 html body .bk-main-nav>.bk-qb-group>.bk-submenu{
  display:none!important;position:absolute!important;top:100%!important;left:0!important;right:auto!important;
  z-index:1500!important;min-width:250px!important;width:max-content!important;max-width:min(340px,calc(100vw - 280px))!important;
  overflow:visible!important;
 }
 html body .bk-main-nav>.bk-qb-group.bk-sub-open>.bk-submenu,
 html body .bk-main-nav>.bk-qb-group:hover>.bk-submenu,
 html body .bk-main-nav>.bk-qb-group:focus-within>.bk-submenu{display:block!important}
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group{
  position:relative!important;display:block!important;width:100%!important;overflow:visible!important;
 }
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group>.bk-nav-parent{
  display:flex!important;align-items:center!important;justify-content:space-between!important;width:100%!important;
  min-height:36px!important;padding:8px 11px!important;white-space:nowrap!important;
 }
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group>.bk-submenu{
  display:none!important;position:absolute!important;top:0!important;left:calc(100% - 1px)!important;right:auto!important;
  z-index:1600!important;min-width:235px!important;width:max-content!important;
  max-width:min(340px,calc(100vw - 280px))!important;margin:0!important;padding:5px!important;
  overflow:visible!important;background:#cfe7f4!important;border:1px solid #9fc5da!important;
  border-radius:0 0 6px 6px!important;box-shadow:0 6px 16px rgba(25,65,85,.18)!important;
 }
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group:hover>.bk-submenu,
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group:focus-within>.bk-submenu,
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group.bk-sub-open>.bk-submenu{display:block!important}
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group>.bk-nav-parent .bi-chevron-down{transform:rotate(-90deg)!important}
 html body .bk-main-nav .bk-submenu a{white-space:nowrap!important}
}
@media(max-width:820px){
 html body .bk-main-nav>.bk-qb-group{display:flex!important;flex-direction:column!important;align-items:stretch!important;position:relative!important}
 html body .bk-main-nav>.bk-qb-group>.bk-submenu{
  display:none!important;position:static!important;top:auto!important;left:auto!important;right:auto!important;
  width:auto!important;min-width:0!important;max-width:none!important;margin:0 0 6px 10px!important;
  padding:5px 8px!important;border:0!important;border-left:2px solid #8fb9d1!important;
  border-radius:0!important;box-shadow:none!important;background:#eaf5fb!important;
 }
 html body .bk-main-nav>.bk-qb-group.bk-sub-open>.bk-submenu{display:block!important}
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group{
  display:flex!important;flex-direction:column!important;align-items:stretch!important;position:relative!important;width:100%!important;
 }
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group>.bk-nav-parent{
  display:flex!important;align-items:center!important;justify-content:space-between!important;width:100%!important;
  min-height:42px!important;padding:9px 10px!important;white-space:normal!important;
 }
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group>.bk-submenu{
  display:none!important;position:static!important;top:auto!important;left:auto!important;right:auto!important;
  width:auto!important;min-width:0!important;max-width:none!important;margin:0 0 5px 13px!important;
  padding:4px 7px!important;border:0!important;border-left:2px solid #a6c5d8!important;
  border-radius:0!important;box-shadow:none!important;background:#f1f7fb!important;
 }
 html body .bk-main-nav>.bk-qb-group>.bk-submenu>.bk-nav-group.bk-sub-open>.bk-submenu{display:block!important}
 html body .bk-main-nav>.bk-qb-group>.bk-submenu a{display:flex!important;min-height:40px!important;white-space:normal!important}
}


/* FINAL FIX: pin the real shared navigation directly from this always-loaded stylesheet.
   The previous fixed rule lived in quickbill-classic.css, which is not loaded on every page. */
@media (min-width:821px){
 body:has(> .bk-main-nav){padding-top:94px!important}
 body:has(> .bk-main-nav)>.bk-main-nav{
   position:fixed!important;top:48px!important;left:0!important;right:0!important;
   width:auto!important;height:46px!important;min-height:46px!important;max-height:46px!important;
   margin:0!important;z-index:5000!important;overflow:visible!important;
 }
 body:has(> .bk-main-nav)>.bk-nav-toggle{display:none!important}
 body:has(> .bk-main-nav) header.appbar,
 body:has(> .bk-main-nav) header.top,
 body:has(> .bk-main-nav) header:not(.bk-main-nav),
 body:has(> .bk-main-nav)>.top{
   position:fixed!important;top:0!important;left:0!important;right:0!important;
   width:auto!important;height:48px!important;min-height:48px!important;max-height:48px!important;
   margin:0!important;z-index:5001!important;
 }
}
@media (max-width:820px){
 body:has(> .bk-main-nav){padding-top:0!important}
 body:has(> .bk-main-nav)>.bk-main-nav{position:relative!important;top:auto!important;left:auto!important;right:auto!important}
}
</style>
<link rel="stylesheet" href="/assets/css/quickbill-classic.css?v=3">
<script>
(function(){
 var nav=document.getElementById('bk-main-nav');
 if(!nav)return;
 var config=<?=json_encode($bkMenuConfig,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;
 var subConfig=<?=json_encode($bkSubmenuConfig,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;
 var subDefaults={
 masters:{business_master:'Business Master',branch_master:'Branch Master',supplier_master:'Supplier Master',customer_master:'Customer Master'},
 purchase:{purchase_invoice:'Purchase Invoice',purchase_products:'Purchase Product List',purchase_report:'Purchase Report'},
 purchase_returns:{return_invoice:'Purchase Return Invoice',return_products:'Purchase Return Product List',return_report:'Purchase Return Report'},
 sales:{sale_pos:'Sale POS',sale_register:'Sale Register',sales_report:'Sales Report'},
 exchanges:{exchange_pos:'Exchange POS',exchange_register:'Exchange Register',exchange_report:'Exchange Report',exchange_settings:'Exchange POS Settings'},
 expenses:{expense_add:'Add Expense',expense_register:'Expense Register',expense_categories:'Expense Categories',expense_report:'Expense Report'},
 inventory:{stock_summary:'Stock Summary',stock_verification:'Stock Verification',barcode_print:'Barcode Print',barcode_settings:'Barcode Settings'},
 ledgers:{customer_ledger:'Customer Ledger Summary',supplier_ledger:'Supplier Ledger Summary',party_ledger:'Party Ledger Summary'},
 staff:{staff_master:'Staff Master',attendance:'Attendance',leave_management:'Leave Management',staff_advance:'Staff Advance',payroll:'Payroll',roles_permissions:'Roles & Permissions'},
 reports:{gst_summary:'GST Summary',gstr1:'GSTR-1',gstr2b:'GSTR-2B Reconciliation',gstr3b:'GSTR-3B'},settings:{themes:'Themes & Appearance',print_settings:'Print Settings',billing:'Plan & Billing',devices:'Manage Devices'},
 help:{help_assistant:'Help Assistant',new_ticket:'New Ticket',my_requests:'My Requests',feedback:'Feedback',user_manual:'User Manual',about:'About BillKendra'},
 app:{install_app:'Install App'}
 };
 var parentLabels={masters:'Masters',purchase:'Purchase',purchase_returns:'Purchase Return',sales:'Sales',exchanges:'Exchange',expenses:'Expenses',inventory:'Inventory',ledgers:'Ledgers',staff:'Staff',reports:'Reports',settings:'Settings',help:'Help',app:'App'};
 var allSubLinks={};
 Object.keys(subDefaults).forEach(function(defaultParent){
  var group=Array.from(nav.querySelectorAll('.bk-nav-group')).find(function(g){var p=g.querySelector(':scope > .bk-nav-parent');return p&&p.textContent.replace(/\\s+/g,' ').trim().startsWith(parentLabels[defaultParent]);});
  if(!group)return;
  var menu=group.querySelector(':scope > .bk-submenu');if(!menu)return;
  Array.from(menu.querySelectorAll(':scope > a, :scope > button')).forEach(function(link){
   var label=link.textContent.replace(/\\s+/g,' ').trim();
   Object.keys(subDefaults[defaultParent]).forEach(function(key){if(label.startsWith(subDefaults[defaultParent][key]))allSubLinks[key]=link;});
  });
 });
 Object.keys(subDefaults).forEach(function(defaultParent){
  Object.keys(subDefaults[defaultParent]).forEach(function(key){
   var el=allSubLinks[key],setting=subConfig[key];if(!el)return;
   var targetParent=setting&&setting.parent?String(setting.parent):defaultParent;
   var targetLabel=parentLabels[targetParent];
   var group=targetLabel?Array.from(nav.querySelectorAll('.bk-nav-group')).find(function(g){var p=g.querySelector(':scope > .bk-nav-parent');return p&&p.textContent.replace(/\\s+/g,' ').trim().startsWith(targetLabel);}):null;
   var menu=group&&group.querySelector(':scope > .bk-submenu');if(!menu)return;
   if(setting&&Number(setting.enabled)===0){el.style.display='none';return;}
   if(setting&&setting.label){var textNode=Array.from(el.childNodes).find(function(node){return node.nodeType===3&&node.nodeValue.trim()!=='';});if(textNode)textNode.nodeValue=textNode.nodeValue.replace(textNode.nodeValue.trim(),String(setting.label));}
   menu.appendChild(el);
  });
 });
 // Apply the saved submenu order after moving items to their selected parent.
 nav.querySelectorAll('.bk-nav-group > .bk-submenu').forEach(function(menu){
  var links=Array.from(menu.children).filter(function(el){return el.matches('a,button');});
  function keyOf(el){return Object.keys(allSubLinks).find(function(k){return allSubLinks[k]===el;})||'';}
  links.sort(function(a,b){
   var ak=keyOf(a),bk=keyOf(b);
   var ao=subConfig[ak]&&Number.isFinite(Number(subConfig[ak].order))?Number(subConfig[ak].order):9999;
   var bo=subConfig[bk]&&Number.isFinite(Number(subConfig[bk].order))?Number(subConfig[bk].order):9999;
   return ao-bo;
  });
  // Reorder only direct links in their existing slots. Do not append them after
  // nested groups (COMPANY relies on the QuickBill order: Select/Create/Alter/Delete,
  // then Security Control, Data, and Exit).
  var slots=Array.from(menu.children).filter(function(el){return el.matches('a,button');});
  var placeholders=slots.map(function(){return document.createComment('bk-menu-order-slot');});
  slots.forEach(function(slot,index){menu.replaceChild(placeholders[index],slot);});
  links.forEach(function(el,index){menu.replaceChild(el,placeholders[index]);});
 });
 var defaults={dashboard:'Dashboard',masters:'Masters',purchase:'Purchase',purchase_returns:'Purchase Return',sales:'Sales',exchanges:'Exchange',expenses:'Expenses',inventory:'Inventory',ledgers:'Ledgers',staff:'Staff',reports:'Reports',settings:'Settings',help:'Help',app:'App',super_admin:'Super Admin'};
 var elements={};
 Array.from(nav.children).forEach(function(el){
  var a=el.matches('a')?el:el.querySelector(':scope > .bk-nav-parent');
  if(!a)return;
  var node=Array.from(a.childNodes).find(function(n){return n.nodeType===3&&n.nodeValue.trim()!=='';});
  if(!node)return;
  var label=node.nodeValue.trim();
  Object.keys(defaults).forEach(function(key){if(defaults[key]===label)elements[key]=el;});
 });
 var ordered=Object.keys(defaults).sort(function(a,b){
  var ao=config[a]&&Number.isFinite(Number(config[a].order))?Number(config[a].order):Object.keys(defaults).indexOf(a);
  var bo=config[b]&&Number.isFinite(Number(config[b].order))?Number(config[b].order):Object.keys(defaults).indexOf(b);
  return ao-bo;
 });
 ordered.forEach(function(key){
  var el=elements[key],setting=config[key];
  if(!el)return;
  if(setting&&Number(setting.enabled)===0){el.style.display='none';return;}
  if(setting&&setting.label){
   var a=el.matches('a')?el:el.querySelector(':scope > .bk-nav-parent');
   var node=a&&Array.from(a.childNodes).find(function(n){return n.nodeType===3&&n.nodeValue.trim()!=='';});
   if(node)node.nodeValue=node.nodeValue.replace(node.nodeValue.trim(),String(setting.label));
  }
  nav.appendChild(el);
 });
})();
</script>
<script>
(function(){
 var nav=document.getElementById('bk-main-nav');
 if(!nav)return;
 var toggle=document.querySelector('.bk-nav-toggle[aria-controls="bk-main-nav"]');
 if(toggle&&!toggle.dataset.bkBound){
  toggle.dataset.bkBound='1';
  toggle.addEventListener('click',function(){var opened=nav.classList.toggle('bk-open');toggle.setAttribute('aria-expanded',opened?'true':'false');});
 }
 if(nav.dataset.bkMenuBound)return;
 nav.dataset.bkMenuBound='1';
 // Capture clicks before page-level handlers so module scripts cannot swallow menu clicks.
 document.addEventListener('click',function(e){
  var parent=e.target.closest&&e.target.closest('#bk-main-nav .bk-nav-parent');
  if(parent){
   e.preventDefault();
   e.stopPropagation();
   if(e.stopImmediatePropagation)e.stopImmediatePropagation();
   var group=parent.closest('.bk-nav-group');
   if(!group)return;
   var wasOpen=group.classList.contains('bk-sub-open');
   // Close only sibling fly-outs at this level. Keep all ancestors open so a nested menu
   // stays attached to its parent instead of disappearing as soon as it is tapped.
   var siblings=group.parentElement?Array.from(group.parentElement.children).filter(function(el){return el!==group&&el.classList&&el.classList.contains('bk-nav-group');}):[];
   siblings.forEach(function(sibling){
    sibling.classList.remove('bk-sub-open');
    sibling.querySelectorAll('.bk-nav-group.bk-sub-open').forEach(function(child){child.classList.remove('bk-sub-open');child.querySelector(':scope > .bk-nav-parent')?.setAttribute('aria-expanded','false');});
    sibling.querySelector(':scope > .bk-nav-parent')?.setAttribute('aria-expanded','false');
   });
   if(wasOpen){
    group.classList.remove('bk-sub-open');
    group.querySelectorAll('.bk-nav-group.bk-sub-open').forEach(function(child){child.classList.remove('bk-sub-open');child.querySelector(':scope > .bk-nav-parent')?.setAttribute('aria-expanded','false');});
    parent.setAttribute('aria-expanded','false');
   }else{
    group.classList.add('bk-sub-open');
    parent.setAttribute('aria-expanded','true');
   }
   return;
  }
  if(!nav.contains(e.target)){
   nav.querySelectorAll('.bk-nav-group.bk-sub-open').forEach(function(g){g.classList.remove('bk-sub-open');g.querySelector(':scope > .bk-nav-parent')?.setAttribute('aria-expanded','false');});
  }
 },true);
})();
</script>
<script>
// QuickBill-compatible keyboard shortcuts for available transaction screens.
(function(){
 document.addEventListener('keydown',function(e){
  if(e.altKey||e.ctrlKey||e.metaKey||e.repeat)return;
  var target=e.target;
  if(target && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName)))return;
  var href='';
  if(e.key==='F3'){
   href='/businesses.php?mode=select';
  }else if(e.key==='F8'){
   var sale=document.querySelector('.bk-split-launcher a.bk-split-tile[href^="/sales.php"], #bk-main-nav a[href^="/sales.php"]');
   if(sale)href=sale.href;
  }else if(e.key==='F9'){
   var purchase=document.querySelector('.bk-split-launcher a.bk-split-tile[href^="/purchase.php"], #bk-main-nav a[href^="/purchase.php"]');
   if(purchase)href=purchase.href;
  }
  if(href){e.preventDefault();window.location.assign(href);}
 });
})();

// Consistent module navigation: one Back action returns to the dashboard.
(function(){
  var currentPage = location.pathname.split('/').pop();
  if (!currentPage || currentPage === 'dashboard.php' || currentPage === 'index.php') return;
  if (history.state && history.state.bkModuleBackGuard) return;
  history.pushState({bkModuleBackGuard:true}, document.title, location.href);
  window.addEventListener('popstate', function(){
    window.location.replace('/dashboard.php');
  }, {once:true});
})();
</script>
<script src="/assets/js/mobile-cards.js?v=2" defer></script>
<script src="/assets/js/date-format.js?v=1" defer></script>
<script src="/assets/js/pwa.js?v=3" defer></script>
<script>
// Refresh unread support replies across BillKendra modules.
(function(){
 const links=[...document.querySelectorAll('.bk-support-menu-link')];
 if(!links.length)return;
 async function refreshUnread(){
  try{
   const response=await fetch('/support-unread.php',{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});
   if(!response.ok)return;
   const data=await response.json();
   if(!data||!data.ok)return;
   links.forEach(function(link){
    let badge=link.querySelector('.bk-support-unread');
    const count=Math.max(0,Number(data.unread)||0);
    if(count>0){
     if(!badge){badge=document.createElement('span');badge.className='bk-support-unread';link.appendChild(badge);}
     badge.textContent=count>99?'99+':String(count);
    }else if(badge){badge.remove();}
   });
  }catch(error){}
 }
 refreshUnread();
 window.addEventListener('focus',refreshUnread);
 document.addEventListener('visibilitychange',function(){if(!document.hidden)refreshUnread();});
 window.setInterval(refreshUnread,60000);
})();
</script>


<style id="bk-master-nested-side-flyout-fix">
/* Desktop: every nested menu (including Masters > Accounting / Item /
   Classifications and deeper descendants) opens to the RIGHT of its row. */
@media (min-width:821px) {
  html body #bk-main-nav,
  html body #bk-main-nav .bk-submenu,
  html body #bk-main-nav .bk-nav-group {
    overflow: visible !important;
  }

  html body #bk-main-nav .bk-nav-group.bk-nav-nested {
    position: relative !important;
    display: block !important;
    width: 100% !important;
    min-width: 0 !important;
  }

  html body #bk-main-nav .bk-nav-group.bk-nav-nested > .bk-nav-parent {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    width: 100% !important;
    min-height: 34px !important;
    padding: 7px 10px !important;
    white-space: nowrap !important;
    text-align: left !important;
  }

  html body #bk-main-nav .bk-nav-group.bk-nav-nested > .bk-submenu {
    display: none !important;
    position: absolute !important;
    top: 0 !important;
    left: calc(100% - 1px) !important;
    right: auto !important;
    z-index: 6500 !important;
    width: max-content !important;
    min-width: 238px !important;
    max-width: min(360px, calc(100vw - 280px)) !important;
    max-height: min(75vh, 620px) !important;
    overflow-y: auto !important;
    overflow-x: visible !important;
    margin: 0 !important;
    padding: 4px !important;
    background: #cfe7f4 !important;
    border: 1px solid #8fb5c9 !important;
    border-radius: 0 0 4px 4px !important;
    box-shadow: 2px 4px 12px rgba(20, 55, 75, .25) !important;
  }

  html body #bk-main-nav .bk-nav-group.bk-nav-nested:hover > .bk-submenu,
  html body #bk-main-nav .bk-nav-group.bk-nav-nested:focus-within > .bk-submenu,
  html body #bk-main-nav .bk-nav-group.bk-nav-nested.bk-sub-open > .bk-submenu {
    display: block !important;
  }

  html body #bk-main-nav .bk-nav-group.bk-nav-nested > .bk-submenu > a,
  html body #bk-main-nav .bk-nav-group.bk-nav-nested > .bk-submenu > .bk-nav-group > .bk-nav-parent {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-start !important;
    width: 100% !important;
    min-height: 34px !important;
    padding: 7px 10px !important;
    white-space: nowrap !important;
  }

  html body #bk-main-nav .bk-nav-group.bk-nav-nested > .bk-nav-parent > .bi-chevron-down {
    transform: rotate(-90deg) !important;
  }
}

/* Mobile/tablet: retain the accordion/indented layout instead of desktop flyouts. */
@media (max-width:820px) {
  html body #bk-main-nav .bk-nav-group.bk-nav-nested {
    position: relative !important;
    display: flex !important;
    flex-direction: column !important;
    align-items: stretch !important;
    width: 100% !important;
  }

  html body #bk-main-nav .bk-nav-group.bk-nav-nested > .bk-submenu {
    display: none !important;
    position: static !important;
    inset: auto !important;
    width: auto !important;
    min-width: 0 !important;
    max-width: none !important;
    max-height: none !important;
    margin: 0 0 5px 12px !important;
    padding: 4px 7px !important;
    border: 0 !important;
    border-left: 2px solid #8fb5c9 !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    overflow: visible !important;
    background: #eaf5fb !important;
  }

  html body #bk-main-nav .bk-nav-group.bk-nav-nested.bk-sub-open > .bk-submenu,
  html body #bk-main-nav .bk-nav-group.bk-nav-nested:focus-within > .bk-submenu {
    display: block !important;
  }
}
</style>
