<?php
// Shared authenticated navigation. Caller has already loaded bootstrap.php and required login.
$bkNavPage = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$bkNavBusiness = isset($businessId) ? (int)$businessId : (int)($_SESSION['bk_business_id'] ?? 0);
$bkNavBranch = isset($branchId) ? (int)$branchId : (int)($_SESSION['bk_branch_id'] ?? 0);
$bkNavContext = $bkNavBusiness > 0 ? '?business_id='.$bkNavBusiness.($bkNavBranch > 0 ? '&branch_id='.$bkNavBranch : '') : '';
$bkNavBusinessContext = $bkNavBusiness > 0 ? '?business_id='.$bkNavBusiness : '';
$bkNavMenus = [
  'company' => ['businesses.php','branches.php','suppliers.php'],
  'staff' => ['staff.php','staff_management.php'],
  'expense' => ['expenses.php','expense-categories.php'],
  'purchase' => ['purchase.php','products.php','purchase_return.php','purchase_return_products.php'],
  'sale' => ['sales.php','sale_invoices.php','sale_return.php','customers.php'],
  'settings' => ['themes.php','print-settings.php']
];
$bkNavGroup = '';
foreach ($bkNavMenus as $group=>$pages) if (in_array($bkNavPage,$pages,true)) $bkNavGroup=$group;
$bkNavActive = static fn(string $page): string => $bkNavPage===$page ? ' is-active' : '';
?>
<style id="bk-shared-nav-css">
.bk-nav-toggle{display:none;align-items:center;gap:8px;border:1px solid #d5dfd7;background:#fff;color:#26372c;border-radius:5px;padding:9px 12px;margin:7px 12px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer}
.bk-main-nav{position:relative;z-index:90;display:flex;align-items:stretch;gap:3px;flex-wrap:wrap;padding:0 18px;min-height:44px;background:var(--bk-surface,#fff);border-bottom:1px solid #dfe7e1;color:var(--bk-text,#26372c);font:600 13px var(--bk-font,system-ui,Arial)}
.bk-main-nav a{display:flex;align-items:center;gap:7px;min-height:43px;padding:0 13px;color:inherit;text-decoration:none;white-space:nowrap;border-radius:4px}
.bk-main-nav>.bk-nav-link:hover,.bk-main-nav .bk-nav-parent:hover,.bk-main-nav .bk-submenu a:hover{background:color-mix(in srgb,var(--bk-accent,#2f9b72) 10%,var(--bk-surface,#fff));color:var(--bk-primary,#176b4b)}
.bk-main-nav .bk-nav-group{position:relative;display:flex;align-items:stretch}
.bk-main-nav .bk-nav-parent{cursor:pointer}
.bk-main-nav .bk-submenu{display:none;position:absolute;z-index:120;top:100%;left:0;min-width:215px;padding:5px;background:var(--bk-surface,#fff);border:1px solid #dfe7e1;border-radius:6px;box-shadow:0 8px 22px #14251b20}
.bk-main-nav .bk-submenu a{min-height:36px;padding:8px 11px;font-size:12px;border-radius:4px}
.bk-main-nav .bk-nav-group:hover>.bk-submenu,.bk-main-nav .bk-nav-group:focus-within>.bk-submenu{display:block}
.bk-main-nav .is-active{color:var(--bk-primary,#176b4b)!important;background:color-mix(in srgb,var(--bk-primary,#176b4b) 9%,var(--bk-surface,#fff));font-weight:750}
.bk-main-nav .bk-nav-parent.is-active{background:color-mix(in srgb,var(--bk-primary,#176b4b) 8%,var(--bk-surface,#fff))}
@media(max-width:760px){
 .bk-nav-toggle{display:flex}
 .bk-main-nav{display:none;flex-direction:column;align-items:stretch;gap:0;padding:5px 10px 10px;min-height:0;border-bottom:1px solid #dfe7e1}
 .bk-main-nav.bk-open{display:flex}
 .bk-main-nav>.bk-nav-link,.bk-main-nav .bk-nav-parent{width:100%;min-height:42px;padding:10px 11px;justify-content:flex-start}
 .bk-main-nav .bk-nav-group{display:flex;flex-direction:column;align-items:stretch}
 .bk-main-nav .bk-submenu{display:none;position:static;min-width:0;width:auto;margin:0 0 5px 12px;padding:4px 8px;border:0;border-left:2px solid var(--bk-accent,#2f9b72);border-radius:0;box-shadow:none}
 .bk-main-nav .bk-nav-group.bk-sub-open>.bk-submenu{display:block}
 .bk-main-nav .bk-submenu a{white-space:normal;min-height:38px}
}
</style>
<button type="button" class="bk-nav-toggle" aria-expanded="false" aria-controls="bk-main-nav"><i class="bi bi-list"></i> Menu</button>
<?php
$bkNavCanPage = static fn(string $page): bool => bk_staff_can(bk_module_for_page($page),'view') && bk_staff_can(bk_module_for_page($page),'menu');
$bkNavCompany = ['businesses.php','branches.php','suppliers.php'];
$bkNavStaff = ['staff.php','staff_management.php'];
$bkNavExpense = ['expenses.php','expense-categories.php'];
$bkNavPurchase = ['purchase.php','products.php','purchase_return.php','purchase_return_products.php'];
$bkNavSale = ['sales.php','sale_invoices.php','sale_return.php','customers.php'];
$bkNavSettings = ['themes.php','print-settings.php'];
?>
<nav class="bk-main-nav" id="bk-main-nav" aria-label="Main menu">
 <?php if($bkNavCanPage('dashboard.php')): ?><a class="bk-nav-link<?=$bkNavActive('dashboard.php')?>" href="/dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a><?php endif;?>
 <?php if(count(array_filter($bkNavCompany,$bkNavCanPage))): ?><div class="bk-nav-group">
  <a class="bk-nav-parent<?=$bkNavGroup==='company'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-building"></i> Company <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
   <?php if($bkNavCanPage('businesses.php')):?><a class="<?=$bkNavActive('businesses.php')?>" href="/businesses.php"><i class="bi bi-building"></i> Business</a><?php endif;?>
   <?php if($bkNavCanPage('branches.php')):?><a class="<?=$bkNavActive('branches.php')?>" href="/branches.php<?=$bkNavBusinessContext?>"><i class="bi bi-diagram-3"></i> Branch</a><?php endif;?>
   <?php if($bkNavCanPage('suppliers.php')):?><a class="<?=$bkNavActive('suppliers.php')?>" href="/suppliers.php<?=$bkNavContext?>"><i class="bi bi-truck"></i> Suppliers</a><?php endif;?>
  </div></div><?php endif;?>
 <?php if(count(array_filter($bkNavStaff,$bkNavCanPage))): ?><div class="bk-nav-group">
  <a class="bk-nav-parent<?=$bkNavGroup==='staff'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-person-badge"></i> Staff <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
   <?php if($bkNavCanPage('staff.php')):?><a class="<?=$bkNavActive('staff.php')?>" href="/staff.php<?=$bkNavContext?>"><i class="bi bi-people"></i> Staff Master</a><?php endif;?>
   <?php if($bkNavCanPage('staff_management.php')):?><a class="<?=$bkNavActive('staff_management.php')?>" href="/staff_management.php<?=$bkNavContext?>"><i class="bi bi-calendar-check"></i> Attendance &amp; Payroll</a><?php endif;?>
  </div></div><?php endif;?>
 <?php if(count(array_filter($bkNavExpense,$bkNavCanPage))): ?><div class="bk-nav-group">
  <a class="bk-nav-parent<?=$bkNavGroup==='expense'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-wallet2"></i> Expenses <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
   <?php if($bkNavCanPage('expenses.php')):?><a class="<?=$bkNavActive('expenses.php')?>" href="/expenses.php<?=$bkNavContext?>"><i class="bi bi-receipt"></i> Expense Register</a><?php endif;?>
   <?php if($bkNavCanPage('expense-categories.php')):?><a class="<?=$bkNavActive('expense-categories.php')?>" href="/expense-categories.php<?=$bkNavContext?>"><i class="bi bi-tags"></i> Expense Categories</a><?php endif;?>
  </div></div><?php endif;?>
 <?php if(count(array_filter($bkNavPurchase,$bkNavCanPage))): ?><div class="bk-nav-group">
  <a class="bk-nav-parent<?=$bkNavGroup==='purchase'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-bag"></i> Purchase <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
   <?php if($bkNavCanPage('purchase.php')):?><a class="<?=$bkNavActive('purchase.php')?>" href="/purchase.php<?=$bkNavContext?>"><i class="bi bi-bag"></i> Purchase Invoice</a><?php endif;?>
   <?php if($bkNavCanPage('products.php')):?><a class="<?=$bkNavActive('products.php')?>" href="/products.php<?=$bkNavContext?>"><i class="bi bi-box-seam"></i> Purchase Product</a><?php endif;?>
   <?php if($bkNavCanPage('purchase_return.php')):?><a class="<?=$bkNavActive('purchase_return.php')?>" href="/purchase_return.php<?=$bkNavContext?>"><i class="bi bi-arrow-return-left"></i> Purchase Return Invoice</a><?php endif;?>
   <?php if($bkNavCanPage('purchase_return_products.php')):?><a class="<?=$bkNavActive('purchase_return_products.php')?>" href="/purchase_return_products.php<?=$bkNavContext?>"><i class="bi bi-box-arrow-up-right"></i> Purchase Return Product</a><?php endif;?>
  </div></div><?php endif;?>
 <?php if(count(array_filter($bkNavSale,$bkNavCanPage))): ?><div class="bk-nav-group">
  <a class="bk-nav-parent<?=$bkNavGroup==='sale'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-receipt"></i> Sale <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
   <?php if($bkNavCanPage('sales.php')):?><a class="<?=$bkNavActive('sales.php')?>" href="/sales.php<?=$bkNavContext?>"><i class="bi bi-calculator"></i> Sale POS</a><?php endif;?>
   <?php if($bkNavCanPage('sale_invoices.php')):?><a class="<?=$bkNavActive('sale_invoices.php')?>" href="/sale_invoices.php<?=$bkNavContext?>"><i class="bi bi-receipt"></i> Sale Invoice</a><?php endif;?>
   <?php if($bkNavCanPage('sale_return.php')):?><a class="<?=$bkNavActive('sale_return.php')?>" href="/sale_return.php<?=$bkNavContext?>"><i class="bi bi-arrow-return-left"></i> Sale Return</a><?php endif;?>
   <?php if($bkNavCanPage('customers.php')):?><a class="<?=$bkNavActive('customers.php')?>" href="/customers.php<?=$bkNavContext?>"><i class="bi bi-people"></i> Customer</a><?php endif;?>
  </div></div><?php endif;?>
 <?php if(count(array_filter($bkNavSettings,$bkNavCanPage))): ?><div class="bk-nav-group">
  <a class="bk-nav-parent<?=$bkNavGroup==='settings'?' is-active':''?>" href="#" aria-haspopup="true"><i class="bi bi-gear"></i> Settings <i class="bi bi-chevron-down"></i></a><div class="bk-submenu">
   <?php if($bkNavCanPage('themes.php')):?><a class="<?=$bkNavActive('themes.php')?>" href="/themes.php"><i class="bi bi-palette"></i> Themes</a><?php endif;?>
   <?php if($bkNavCanPage('print-settings.php')):?><a class="<?=$bkNavActive('print-settings.php')?>" href="/print-settings.php"><i class="bi bi-printer"></i> Print Settings</a><?php endif;?>
  </div></div><?php endif;?>
</nav>
<script>
(function(){
 const nav=document.getElementById('bk-main-nav');
 const toggle=document.querySelector('.bk-nav-toggle[aria-controls="bk-main-nav"]');
 if(!nav||!toggle||nav.dataset.ready)return;
 nav.dataset.ready='1';
 toggle.addEventListener('click',function(){const open=nav.classList.toggle('bk-open');toggle.setAttribute('aria-expanded',open?'true':'false');});
 nav.querySelectorAll('.bk-nav-parent').forEach(function(parent){
  parent.addEventListener('click',function(e){
   if(window.matchMedia('(max-width:760px)').matches){e.preventDefault();parent.closest('.bk-nav-group').classList.toggle('bk-sub-open');}
  });
 });
})();
</script>
