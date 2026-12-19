<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login();
$businessId=(int)($_SESSION['bk_business_id']??0);
$branchId=(int)($_SESSION['bk_branch_id']??0);
$sections = [
 ['id'=>'getting-started','title'=>'Getting Started','intro'=>'Set up the workspace before entering transactions.','steps'=>[
  'Sign in with your account email and password. A Staff member can use the separate credentials created by the account Admin.',
  'On the first login, complete Business Setup. Enter the business name, business type, phone, GSTIN (when applicable) and address.',
  'Open Masters → Business Master to review or update business details. Open Branch Master to add another store or location.',
  'Select the correct Business and Branch on transaction screens. Bills, purchases, expenses and stock are recorded against the selected location.'
 ]],
 ['id'=>'masters','title'=>'Masters: Business, Branch, Supplier and Customer','intro'=>'Keep master records clean before creating day-to-day transactions.','steps'=>[
  'Business Master: create or edit each business. A new business is automatically given a main branch.',
  'Branch Master: add more locations under the correct business. Enter branch address and GSTIN details where relevant.',
  'Supplier Master: add supplier name and contact details under the correct Business and Branch. Select this supplier while creating a purchase.',
  'Customer Master: add customer name and mobile number. POS bills can also create or sync customer details into Customer Master.',
  'Before saving a transaction, check the selected Business and Branch so the record is stored in the intended location.'
 ]],
 ['id'=>'purchase','title'=>'Purchase Invoice','intro'=>'Use Purchase to record incoming stock and supplier invoices.','steps'=>[
  'Open Purchase → Purchase Invoice and choose Add Purchase.',
  'Select the supplier, supplier invoice date and supplier invoice number. Add notes when needed.',
  'Enter product rows. Available fields include product name, SKU, barcode, HSN, category, brand, colour, size, unit, quantity, purchase rate, sale rate, GST and MRP. Additional product information can include fabric, pattern, rack, design number and stock levels.',
  'Purchase rate is entered before GST. Review the automatically calculated GST and invoice total before saving.',
  'For bulk entry, paste Excel rows or choose a CSV file. The import columns follow the visible-column setup in Purchase Settings; keep Product Name visible.',
  'After saving, the purchase is recorded and its product quantities contribute to branch stock. Product Master is populated from purchase items.'
 ]],
 ['id'=>'inventory','title'=>'Inventory and Stock','intro'=>'Review available quantity, low-stock items and stock movements.','steps'=>[
  'Open Inventory → Product Master to review purchased product variants and their details.',
  'Stock Summary groups matching product variants and displays available quantity, stock value, purchase rate and variant details.',
  'Low Stock shows products that have reached or fallen below the configured minimum/reorder level. Set those levels in the product details during purchase or product setup.',
  'Stock Movement Ledger shows purchase, purchase return, sale and sale return movements for the selected date range.',
  'Stock is calculated from recorded purchases, purchase returns, sale invoices and sale returns. Check the source invoice if an item quantity looks incorrect.'
 ]],
 ['id'=>'sales','title'=>'Sales POS and Sale Invoice','intro'=>'Create customer bills and take payment at the point of sale.','steps'=>[
  'Open Sales → Sale POS. Check the active Business and Branch at the top.',
  'Search by product name, size, colour, SKU, barcode, brand or HSN. Select a result to add it to Current Bill.',
  'Enter the customer name and mobile number. Choose Cash, Card or UPI as the payment mode.',
  'Review quantities, line discount and bill discount. The POS uses the product MRP as the billing rate; GST is treated as included in the displayed MRP.',
  'Select Save Bill. After the invoice is saved, the invoice page opens and the browser print dialog is triggered automatically.',
  'Open Sales → Sale Invoice Register to find and view saved invoices. Customer bill history is also reflected in Customer Master.',
  'Use Clear Bill only when you deliberately want to remove the current unsaved cart.'
 ]],
 ['id'=>'returns','title'=>'Sales Return and Purchase Return','intro'=>'Record returned goods against the original transaction.','steps'=>[
  'For a customer return, open Sales → Sale Return and select the original sale invoice.',
  'Choose the product rows and enter the quantity being returned. Do not exceed the remaining returnable quantity.',
  'For goods returned to a supplier, open Purchase → Purchase Return Invoice and select the original purchase invoice.',
  'Select the products and return quantities, then save the return with its date and reason where requested.',
  'Returns affect the stock calculations. Review the return register and Stock Movement Ledger after saving.'
 ]],
 ['id'=>'accounts','title'=>'Expenses and Accounts','intro'=>'Record operating expenses and review account summaries.','steps'=>[
  'Open Accounts → Expense Categories and create categories such as Rent, Salary, Electricity, Transport or Repairs.',
  'Open Expense Register → Add Expense. Enter date, expense name, category, amount, payment mode and optional reference/notes.',
  'Use the date, category and payment-mode filters to review expenses for the selected branch.',
  'Customer Ledger Summary, Supplier Ledger Summary and Party Ledger Summary are available under Accounts. These are period summaries based on recorded bills and returns.',
  'Transaction Day Book combines sale, purchase, sale return, purchase return and expense entries for the selected period.'
 ]],
 ['id'=>'staff','title'=>'Staff, Attendance and Payroll','intro'=>'Maintain employee records and, when needed, give staff a separate login.','steps'=>[
  'Open Staff → Staff Master and add the employee name, mobile, email, designation, salary, joining date and status.',
  'Open Staff → Attendance to record attendance date, status and optional in/out times.',
  'Use Leave Management to record leave type, dates, days and reason. Use Staff Advance to record an advance.',
  'Open Payroll to save the monthly salary calculation: Basic + Allowances − Deductions − Advance Adjustment.',
  'Only the account Admin can open Roles & Permissions. Select a staff member, choose a role preset or Custom, set a unique login email and password, then enable Staff Login.',
  'Set module-level View, Add, Edit, Delete and Menu Show/Hide permissions. Save the settings. An enabled staff member signs in from the normal BillKendra login page.',
  'Disabling Staff Login or marking the staff member Inactive prevents further Staff sign-in. Changes to a role are refreshed on subsequent requests.'
 ]],
 ['id'=>'reports','title'=>'Reports','intro'=>'Use report filters to review a date range for a selected Business and Branch.','steps'=>[
  'Open Reports and select Sales, Purchase, Returns, Expenses or GST Summary.',
  'Choose Business, Branch, From Date and To Date, then select Apply Filters.',
  'Use Customer Ledger Summary, Supplier Ledger Summary or Party Ledger Summary under Accounts for party-wise summaries.',
  'Use Transaction Day Book for a combined chronological list of sales, purchases, returns and expenses.',
  'Use Print Report to print the report shown on screen. GST Summary is a record summary of amounts saved in BillKendra; verify figures and applicable tax treatment before statutory filing.'
 ]],
 ['id'=>'printing','title'=>'Print Settings and Invoice Layout','intro'=>'Choose a preset or configure a bill layout.','steps'=>[
  'Open Settings → Print Settings.',
  'Choose one of the ready-made presets or select a custom layout. Presets include A4, A5, A4 Half Paper (A5), Letter, Legal, thermal 80mm and 58mm formats.',
  'Choose paper size, orientation, margins and font size. Set the columns you want to show on the invoice. Product Name and Amount are required.',
  'Enter Terms & Conditions to print them below the invoice totals. Review the live preview and save the settings.',
  'When a POS bill is saved, the invoice page opens and starts the browser print dialog. The printer and browser may also have their own paper-size and scaling settings; check both when the output is misaligned.'
 ]],
 ['id'=>'appearance','title'=>'Themes and Appearance','intro'=>'Personalise the workspace colours and typography.','steps'=>[
  'Open Settings → Themes & Appearance.',
  'Choose a preset such as Classic Green, Office Blue, Dark Slate or Warm Sand.',
  'Adjust primary/accent colours, page and panel backgrounds, text/sidebar colours, font and density options.',
  'Review the preview and save to apply the theme across supported account pages.'
 ]],
 ['id'=>'customer-supplier-workflow','title'=>'Customer and Supplier Workflows','intro'=>'Keep party details consistent so bills and purchases are easy to trace.','steps'=>[
  'Create supplier records in Masters → Supplier Master before entering regular purchases. Keep the supplier name and contact number consistent to avoid duplicate records.',
  'When recording a purchase, select the correct supplier. Use the supplier invoice date and invoice number printed on the supplier document.',
  'Create customer records in Masters → Customer Master, or enter a customer name and mobile number in POS. The saved bill is reflected in customer history.',
  'Before creating a return, locate the original invoice. Returns should be linked to the original transaction so the returned quantity can be checked.',
  'Use Customer Ledger Summary and Supplier Ledger Summary to review the selected period. Open the source invoice when you need to verify an individual transaction.'
 ]],
 ['id'=>'barcode-search','title'=>'Barcode Scanner and Product Search','intro'=>'Find the correct product variant quickly at the POS counter.','steps'=>[
  'Open Sales → Sale POS and use the single Product Search field. You do not need to switch between separate category and product panels.',
  'Search using product name, SKU, barcode, HSN, brand, colour or size. Enter a partial value to narrow the matching products.',
  'For a USB or Bluetooth scanner that types scanned codes like a keyboard, click the Product Search field first and scan the barcode. Confirm the matching product and variant before adding it to the bill.',
  'If a scan does not find a product, check that the barcode was saved correctly in the purchase/product record and that the scanner is typing into the search field.',
  'For clothing, confirm both colour and size on the selected result. Similar product names can have multiple variants.'
 ]],
 ['id'=>'bulk-import','title'=>'Bulk Product Entry through Purchase Import','intro'=>'Use the purchase import workflow when many product rows need to be entered together.','steps'=>[
  'Open Purchase → Purchase Invoice and start a new purchase. Enter the supplier, invoice date and invoice number before importing product rows.',
  'Prepare the spreadsheet with one product variant per row. Keep product name, quantity and purchase rate accurate; include SKU and barcode when available.',
  'Use the supported columns for SKU, barcode, HSN, category, brand, colour, size, unit, quantity, purchase rate, sale rate, MRP and GST. Clothing-specific details such as fabric, pattern or design can be included where the form provides those fields.',
  'Check the imported rows before saving. Correct blank names, duplicate barcodes, wrong sizes/colours and quantities before posting the invoice.',
  'Review the saved purchase and Product Master afterwards. Confirm that the expected variants and quantities appear under the same Business and Branch.'
 ]],
 ['id'=>'multi-branch','title'=>'Business and Branch-wise Working','intro'=>'Choose the correct business location before saving records.','steps'=>[
  'Use Business Master for separate legal/business records and Branch Master for locations belonging to a business.',
  'A branch is part of its selected business. Add branches under the correct business instead of creating duplicate businesses for every store.',
  'Before entering a purchase, sale, expense or return, verify the Business and Branch shown on the page.',
  'Review stock and reports branch by branch when checking a particular store. A transaction saved under another branch may not appear in the current branch filter.',
  'Staff accounts can be restricted to assigned business and branch access. Ask the account Admin to correct the assignment if a staff member sees the wrong workspace.'
 ]],
 ['id'=>'daily-workflow','title'=>'Suggested Daily Shop Workflow','intro'=>'A simple routine helps keep stock and transaction records accurate.','steps'=>[
  'At opening, confirm the active Business and Branch and check Low Stock for items that may need replenishment.',
  'When goods arrive, record the supplier purchase invoice first. Verify product variants and quantities before saving.',
  'During the day, create each customer bill from POS and choose the payment mode actually received: Cash, Card or UPI.',
  'Record returns against their original invoices. Enter operating expenses in Expense Register with the correct category and payment mode.',
  'At closing, review Sale Invoice Register, Purchase Register, Expense Register and Transaction Day Book for missing or incorrect entries.',
  'Use Stock Summary and the relevant ledger/report filters to investigate differences. Correct the original transaction where possible rather than entering an unrelated adjustment.'
 ]],
 ['id'=>'troubleshooting','title'=>'Common Questions and Troubleshooting','intro'=>'Quick checks for common issues.','steps'=>[
  'A menu item is missing: ask the account Admin to check your role permissions, especially View and Menu Show/Hide.',
  'A page says Access denied: the signed-in Staff role does not have the required View/Add/Edit/Delete permission. Contact the account Admin.',
  'A product is not available in POS: check whether it was saved in a purchase for the same Business and Branch and whether any available stock remains.',
  'A bill did not print: open the saved invoice from Sale Invoice Register and use the browser print command. Check the selected printer, paper size, margins and scaling.',
  'A report is empty: confirm the Business, Branch and date range and make sure the underlying invoices or expenses have been saved.',
  'A staff member cannot sign in: check that Staff Login is enabled, the email is correct, the password is current and the staff status is Active.'
 ]]
];
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php';?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>User Manual | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link rel="stylesheet" href="/assets/css/responsive.css?v=3"><style>
*{box-sizing:border-box}body{margin:0;background:var(--bk-page,#f3f6f3);color:var(--bk-text,#243129);font:13px system-ui,Arial}.top{background:var(--bk-sidebar,#172b25);color:#fff;padding:14px 22px;display:flex;align-items:center;justify-content:space-between}.top a{color:#fff;text-decoration:none;font-weight:750}.wrap{width:min(1480px,100%);margin:auto;padding:20px}.hero{background:var(--bk-surface,#fff);border:1px solid #e1e8e2;border-radius:9px;padding:20px;margin-bottom:15px}.hero h1{margin:0 0 6px;font-size:23px}.muted{color:#77847b;font-size:12px}.layout{display:grid;grid-template-columns:245px minmax(0,1fr);gap:15px;align-items:start}.side,.article{background:var(--bk-surface,#fff);border:1px solid #e1e8e2;border-radius:8px}.side{padding:12px;position:sticky;top:12px;max-height:calc(100vh - 24px);overflow:auto}.side label{display:block;font-weight:750;font-size:11px;margin:2px 0 7px}.side input{width:100%;padding:9px;border:1px solid #dce4dd;border-radius:5px;margin-bottom:10px}.side a{display:block;color:inherit;text-decoration:none;padding:8px 9px;border-radius:5px;font-size:12px}.side a:hover{background:#eef5ef;color:#176b4b}.article{padding:20px;margin-bottom:12px;scroll-margin-top:12px}.article h2{font-size:17px;margin:0 0 6px}.article p{margin:6px 0 12px;color:#748178}.article ol{margin:0;padding-left:22px}.article li{padding:0 0 9px 4px;line-height:1.55}.article li:last-child{padding-bottom:0}.tip{background:#f2f7f2;border-left:3px solid #438260;padding:10px 12px;border-radius:4px;margin-top:13px;color:#3f5748;font-size:12px}.no-result{display:none;padding:25px;text-align:center;color:#7b887e}.backtop{display:inline-flex;margin-top:14px;text-decoration:none;color:#176b4b;font-weight:700;font-size:12px}@media(max-width:850px){.wrap{padding:12px}.layout{grid-template-columns:1fr}.side{position:static;max-height:none}.side nav{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:2px}.article{padding:15px}}@media(max-width:480px){.side nav{grid-template-columns:1fr 1fr}.hero h1{font-size:20px}}
</style></head><body>
<header class="top"><a href="/dashboard.php">BillKendra · User Manual</a><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></header><?php require __DIR__.'/includes/main-nav.php';?>
<main class="wrap" id="top"><section class="hero"><h1><i class="bi bi-book"></i> BillKendra User Manual</h1><div class="muted">Step-by-step help for setting up your business and using billing, inventory, accounts, staff and reports.</div></section>
<div class="layout"><aside class="side"><label for="manualSearch">Search this manual</label><input id="manualSearch" type="search" placeholder="Search topics…"><nav><?php foreach($sections as $section):?><a href="#<?=bk_e($section['id'])?>"><?=bk_e($section['title'])?></a><?php endforeach;?></nav></aside><div id="manualContent">
<?php foreach($sections as $section):?><section class="article manual-section" id="<?=bk_e($section['id'])?>" data-search="<?=bk_e(strtolower($section['title'].' '.$section['intro'].' '.implode(' ',$section['steps'])))?>"><h2><?=bk_e($section['title'])?></h2><p><?=bk_e($section['intro'])?></p><ol><?php foreach($section['steps'] as $step):?><li><?=bk_e($step)?></li><?php endforeach;?></ol><?php if($section['id']==='getting-started'):?><div class="tip">Recommended order: Business Setup → Branch → Supplier and Customer Masters → Purchase → Inventory → POS Billing → Reports.</div><?php elseif($section['id']==='printing'):?><div class="tip">Tip: A4 Half Paper is an A5 portrait preset. For thermal printers, select the matching 80mm or 58mm preset and also verify the printer driver settings.</div><?php endif;?><a class="backtop" href="#top">Back to top ↑</a></section><?php endforeach;?><div class="no-result" id="manualNoResult">No matching manual topics found.</div></div></div>
</main><script>
(function(){const search=document.getElementById('manualSearch');const sections=[...document.querySelectorAll('.manual-section')];const empty=document.getElementById('manualNoResult');if(!search)return;search.addEventListener('input',function(){const q=search.value.trim().toLowerCase();let shown=0;sections.forEach(function(section){const match=!q||section.dataset.search.includes(q);section.style.display=match?'':'none';if(match)shown++;});empty.style.display=shown?'none':'block';});})();
</script><script src="/assets/js/mobile-nav.js?v=1" defer></script><script src="/assets/js/mobile-cards.js?v=1" defer></script></body></html>
