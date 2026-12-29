<?php
require_once __DIR__ . '/includes/pass.php';
$bkToolCatalog = [];
$bkOwnedTools = [];
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$bkSessionUser = isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
$bkSessionUserId = (int)($bkSessionUser['id'] ?? 0);
if ($bkSessionUserId > 0 && defined('BK_DB_HOST') && defined('BK_DB_NAME') && defined('BK_DB_USER') && defined('BK_DB_PASS')) {
    mysqli_report(MYSQLI_REPORT_OFF);
    $bkOwnedDb = @new mysqli(BK_DB_HOST, BK_DB_USER, BK_DB_PASS, BK_DB_NAME);
    if (!$bkOwnedDb->connect_errno) {
        $bkOwnedDb->set_charset('utf8mb4');
        $bkOwnedStmt = $bkOwnedDb->prepare("SELECT tool_slug FROM bk_tool_access WHERE user_id=? AND status='active' AND starts_at<=NOW() AND (expires_at IS NULL OR expires_at>NOW())");
        if ($bkOwnedStmt) {
            $bkOwnedStmt->bind_param('i', $bkSessionUserId);
            $bkOwnedStmt->execute();
            $bkOwnedResult = $bkOwnedStmt->get_result();
            while ($bkOwnedRow = $bkOwnedResult->fetch_assoc()) $bkOwnedTools[(string)$bkOwnedRow['tool_slug']] = true;
            $bkOwnedStmt->close();
        }
        $bkOwnedDb->close();
    }
}
if (defined('BK_DB_HOST') && defined('BK_DB_NAME') && defined('BK_DB_USER') && defined('BK_DB_PASS')) {
    mysqli_report(MYSQLI_REPORT_OFF);
    $bkToolDb = @new mysqli(BK_DB_HOST, BK_DB_USER, BK_DB_PASS, BK_DB_NAME);
    if (!$bkToolDb->connect_errno) {
        $bkToolDb->set_charset('utf8mb4');
        $bkToolRows = $bkToolDb->query("SELECT tool_slug,is_free,price_monthly_paise,price_6month_paise,price_yearly_paise FROM bk_tools_catalog");
        if ($bkToolRows) {
            while ($bkToolRow = $bkToolRows->fetch_assoc()) $bkToolCatalog[$bkToolRow['tool_slug']] = $bkToolRow;
            $bkToolRows->free();
        }
        $bkToolDb->close();
    }
}
function bk_tools_card_badge(string $url, array $catalog, array $owned): string {
    $path = (string)(parse_url($url, PHP_URL_PATH) ?? '');
    $slug = '';
    if (str_contains($path, '/extra-tool/')) {
        parse_str((string)(parse_url($url, PHP_URL_QUERY) ?? ''), $params);
        $slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($params['tool'] ?? '')));
    } else {
        $slug = preg_replace('/[^a-z0-9-]/', '', strtolower(basename(rtrim($path, '/'))));
    }
    if ($slug !== '' && isset($owned[$slug])) return '<span class="owned-badge">✓ OWNED</span>';
    if ($slug === '' || !isset($catalog[$slug]) || (int)$catalog[$slug]['is_free'] === 1) return '';
    $row = $catalog[$slug];
    $price = 0; $term = '';
    foreach ([['price_monthly_paise','/ month'],['price_6month_paise','/ 6 months'],['price_yearly_paise','/ year']] as [$field,$label]) {
        if ((int)$row[$field] > 0) { $price = (int)$row[$field]; $term = $label; break; }
    }
    $priceText = $price > 0 ? ' · ₹'.number_format($price / 100, 2, '.', '').' '.$term : '';
    return '<span class="paid-badge">PAID'.htmlspecialchars($priceText, ENT_QUOTES, 'UTF-8').'</span>';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#f7f8fc">
<title>Tools Center | BillKendra</title>
<meta name="description" content="Free online calculators and everyday business, text, file, date and developer tools from BillKendra.">
<style>
:root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#172033;background:#f7f8fc}
*{box-sizing:border-box}body{margin:0}.wrap{max-width:1180px;margin:auto;padding:30px 22px 60px}
.top{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:42px}
.brand{font-size:19px;font-weight:800;letter-spacing:-.5px}.brand .blue{color:#5368df}
.back{color:#46536b;text-decoration:none;font-size:14px;font-weight:600}.top-links{display:flex;align-items:center;gap:16px;flex-wrap:wrap}.pass-link{color:#5368df;text-decoration:none;font-size:13px;font-weight:800;padding:9px 12px;border:1px solid #dce2ff;border-radius:9px;background:#f3f5ff}
.hero{display:flex;justify-content:space-between;align-items:end;gap:24px;margin-bottom:26px}
.eyebrow{color:#5868d8;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:1.5px}
h1{font-size:clamp(32px,5vw,48px);letter-spacing:-1.8px;margin:9px 0 8px}
.sub{color:#667085;margin:0;line-height:1.6}.count{background:#edf0ff;color:#4c5ed0;padding:9px 13px;border-radius:30px;font-size:13px;font-weight:700;white-space:nowrap}
.searchbox{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid #e5e8f0;border-radius:13px;padding:0 15px;max-width:520px;margin:25px 0 20px;box-shadow:0 4px 16px #18264a08}
.searchbox span{color:#8992a5;font-size:20px}.searchbox input{border:0;outline:0;width:100%;padding:15px 0;font:inherit;background:transparent}
.filters{display:flex;gap:8px;overflow:auto;padding:2px 0 16px}
.filter{border:1px solid #e3e7ef;background:#fff;color:#586174;border-radius:30px;padding:9px 14px;font:600 13px inherit;white-space:nowrap;cursor:pointer}
.filter.active{background:#202b49;color:#fff;border-color:#202b49}
.filter-count{display:inline-grid;place-items:center;min-width:19px;height:19px;margin-left:6px;padding:0 5px;border-radius:20px;background:#eef0f5;color:#657087;font-size:11px;font-weight:800}
.filter.active .filter-count{background:#fff;color:#202b49}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px}
.card{background:#fff;border:1px solid #e8eaf1;border-radius:16px;padding:19px;min-height:178px;display:flex;flex-direction:column;transition:.18s}
.card:hover{transform:translateY(-2px);box-shadow:0 10px 28px #17264a0d;border-color:#d8ddf4}
.card[hidden]{display:none!important}
.icon{width:43px;height:43px;border-radius:12px;background:#f0f2ff;color:#5365d5;display:grid;place-items:center;font-size:20px;font-weight:800;margin-bottom:15px}
.card h2{font-size:16px;margin:0 0 6px}.card p{font-size:13px;line-height:1.5;color:#737d90;margin:0 0 17px;flex:1}
.meta{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap}.cat{font-size:11px;color:#8a93a4;font-weight:700}
.status{font-size:10px;color:#087443;background:#e9f8f1;border-radius:20px;padding:5px 8px;font-weight:700;text-decoration:none;white-space:nowrap}\n.owned-badge{display:inline-flex;align-items:center;border-radius:20px;padding:5px 8px;background:#e7f7ed;color:#087443;font-size:10px;font-weight:850;white-space:nowrap}\n.paid-badge{display:inline-flex;align-items:center;border-radius:20px;padding:5px 8px;background:#fff1d8;color:#89550b;font-size:10px;font-weight:850;white-space:nowrap}
.empty{display:none;color:#778196;padding:35px;text-align:center;grid-column:1/-1}
.footer{border-top:1px solid #e8eaf1;margin-top:42px;padding-top:20px;color:#8992a3;font-size:12px;display:flex;justify-content:space-between;gap:12px}
@media(max-width:800px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.hero{align-items:start;flex-direction:column}.top{margin-bottom:30px}}
@media(max-width:520px){.wrap{padding:20px 15px 40px}.grid{grid-template-columns:1fr}.card{min-height:150px}.count{align-self:flex-start}.footer{flex-direction:column}}
</style></head>
<body><div class="wrap">
<header class="top"><div class="brand">Bill<span class="blue">Kendra</span> <span style="color:#9aa2b2;font-weight:600">/ Tools</span></div><nav class="top-links"><a class="pass-link" href="/tools/my-tools.php">My Paid Tools ↗</a><a class="pass-link" href="/tools/pass.php">All Tools Pass ↗</a><a class="back" href="../">← Back to BillKendra</a></nav></header>
<main>
<section class="hero"><div><div class="eyebrow">Your everyday workspace</div><h1>Tools Center</h1><p class="sub">Simple, useful tools for business, office and everyday work — all in one place.</p></div><div class="count">61 live · 61 tools</div></section>
<label class="searchbox"><span>⌕</span><input id="toolSearch" type="search" placeholder="Search tools..." aria-label="Search tools"></label>
<nav class="filters" aria-label="Tool categories"><button class="filter active" type="button" data-category="All tools">All tools <span class="filter-count">61</span></button>
<button class="filter" type="button" data-category="Calculators">Calculators <span class="filter-count">11</span></button>
<button class="filter" type="button" data-category="Business">Business <span class="filter-count">10</span></button>
<button class="filter" type="button" data-category="Files">Files <span class="filter-count">10</span></button>
<button class="filter" type="button" data-category="Text">Text <span class="filter-count">10</span></button>
<button class="filter" type="button" data-category="Date &amp; Time">Date &amp; Time <span class="filter-count">10</span></button>
<button class="filter" type="button" data-category="Developer">Developer <span class="filter-count">10</span></button></nav>
<section class="grid" id="toolGrid"><article class="card" data-name="gst calculator calculate gst-inclusive and gst-exclusive amounts with cgst, sgst and igst breakup." data-category="Calculators"><div class="icon">%</div><h2>GST Calculator</h2><p>Calculate GST-inclusive and GST-exclusive amounts with CGST, SGST and IGST breakup.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/gst-calculator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/gst-calculator/">Open tool ↗</a></div></article>
<article class="card" data-name="discount calculator work out percentage or fixed discounts, final prices and total savings." data-category="Calculators"><div class="icon">◇</div><h2>Discount Calculator</h2><p>Work out percentage or fixed discounts, final prices and total savings.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/discount-calculator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/discount-calculator/">Open tool ↗</a></div></article>
<article class="card" data-name="profit &amp; margin calculator calculate profit or loss, profit margin, markup and totals by quantity." data-category="Business"><div class="icon">↗</div><h2>Profit &amp; Margin Calculator</h2><p>Calculate profit or loss, profit margin, markup and totals by quantity.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/profit-margin-calculator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/profit-margin-calculator/">Open tool ↗</a></div></article>
<article class="card" data-name="qr generator create and download qr codes for website links, text and contact details." data-category="Business"><div class="icon">▦</div><h2>QR Generator</h2><p>Create and download QR codes for website links, text and contact details.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/qr-generator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/qr-generator/">Open tool ↗</a></div></article>
<article class="card" data-name="barcode generator create printable code 128 barcodes for product labels and internal records." data-category="Business"><div class="icon">▥</div><h2>Barcode Generator</h2><p>Create printable Code 128 barcodes for product labels and internal records.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/barcode-generator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/barcode-generator/">Open tool ↗</a></div></article>
<article class="card" data-name="pdf tools merge pdfs, extract selected pages and optimize pdf files in your browser." data-category="Files"><div class="icon">▤</div><h2>PDF Tools</h2><p>Merge PDFs, extract selected pages and optimize PDF files in your browser.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/pdf-tools/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/pdf-tools/">Open tool ↗</a></div></article>
<article class="card" data-name="image tools resize, crop and compress images directly in your browser." data-category="Files"><div class="icon">▧</div><h2>Image Tools</h2><p>Resize, crop and compress images directly in your browser.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/image-tools/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/image-tools/">Open tool ↗</a></div></article>
<article class="card" data-name="word counter count words, characters, sentences and paragraphs with reading-time estimates." data-category="Text"><div class="icon">T</div><h2>Word Counter</h2><p>Count words, characters, sentences and paragraphs with reading-time estimates.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/word-counter/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/word-counter/">Open tool ↗</a></div></article>
<article class="card" data-name="text case converter convert text to uppercase, lowercase, title case and sentence case." data-category="Text"><div class="icon">T</div><h2>Text Case Converter</h2><p>Convert text to uppercase, lowercase, title case and sentence case.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/text-case-converter/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/text-case-converter/">Open tool ↗</a></div></article>
<article class="card" data-name="duplicate line remover remove repeated lines from lists while preserving the original order." data-category="Text"><div class="icon">T</div><h2>Duplicate Line Remover</h2><p>Remove repeated lines from lists while preserving the original order.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/duplicate-line-remover/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/duplicate-line-remover/">Open tool ↗</a></div></article>
<article class="card" data-name="text diff checker compare two text versions and find added, removed and unchanged lines." data-category="Text"><div class="icon">T</div><h2>Text Diff Checker</h2><p>Compare two text versions and find added, removed and unchanged lines.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/text-diff-checker/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/text-diff-checker/">Open tool ↗</a></div></article>
<article class="card" data-name="url slug generator create clean url slugs from page titles and phrases." data-category="Text"><div class="icon">T</div><h2>URL Slug Generator</h2><p>Create clean URL slugs from page titles and phrases.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/url-slug-generator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/url-slug-generator/">Open tool ↗</a></div></article>
<article class="card" data-name="age &amp; date calculator calculate age, date differences, and add or subtract days from a date." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Age &amp; Date Calculator</h2><p>Calculate age, date differences, and add or subtract days from a date.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/age-date-calculator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/age-date-calculator/">Open tool ↗</a></div></article>
<article class="card" data-name="time duration calculator calculate elapsed days, hours and minutes between two date-time values." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Time Duration Calculator</h2><p>Calculate elapsed days, hours and minutes between two date-time values.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/time-duration-calculator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/time-duration-calculator/">Open tool ↗</a></div></article>
<article class="card" data-name="date countdown count days remaining until a target date or days elapsed since it." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Date Countdown</h2><p>Count days remaining until a target date or days elapsed since it.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/date-countdown/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/date-countdown/">Open tool ↗</a></div></article>
<article class="card" data-name="working days calculator count working days between dates, excluding weekends and listed holidays." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Working Days Calculator</h2><p>Count working days between dates, excluding weekends and listed holidays.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/working-days-calculator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/working-days-calculator/">Open tool ↗</a></div></article>
<article class="card" data-name="unix timestamp converter convert unix timestamps to dates and local dates to timestamps." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Unix Timestamp Converter</h2><p>Convert Unix timestamps to dates and local dates to timestamps.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/unix-timestamp-converter/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/unix-timestamp-converter/">Open tool ↗</a></div></article>
<article class="card" data-name="unit converter convert length, weight, temperature, area, volume and speed units instantly." data-category="Calculators"><div class="icon">↗</div><h2>Unit Converter</h2><p>Convert length, weight, temperature, area, volume and speed units instantly.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/unit-converter/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/unit-converter/">Open tool ↗</a></div></article>
<article class="card" data-name="emi calculator estimate monthly loan emi, total interest and total repayment from amount, rate and tenure." data-category="Calculators"><div class="icon">↗</div><h2>EMI Calculator</h2><p>Estimate monthly loan EMI, total interest and total repayment from amount, rate and tenure.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/emi-calculator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/emi-calculator/">Open tool ↗</a></div></article>
<article class="card" data-name="percentage calculator calculate a percentage of a number, percentage ratios, and percentage increase or decrease." data-category="Calculators"><div class="icon">%</div><h2>Percentage Calculator</h2><p>Calculate a percentage of a number, percentage ratios, and percentage increase or decrease.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/percentage-calculator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/percentage-calculator/">Open tool ↗</a></div></article>
<article class="card" data-name="json formatter format, minify and validate json with instant syntax checks." data-category="Developer"><div class="icon">{}</div><h2>JSON Formatter</h2><p>Format, minify and validate JSON with instant syntax checks.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/json-formatter/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/json-formatter/">Open tool ↗</a></div></article>
<article class="card" data-name="base64 encoder &amp; decoder encode text to base64 or decode base64 into readable utf-8 text." data-category="Developer"><div class="icon">{}</div><h2>Base64 Encoder &amp; Decoder</h2><p>Encode text to Base64 or decode Base64 into readable UTF-8 text.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/base64-converter/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/base64-converter/">Open tool ↗</a></div></article>
<article class="card" data-name="url encoder &amp; decoder percent-encode text for urls or decode encoded url components." data-category="Developer"><div class="icon">{}</div><h2>URL Encoder &amp; Decoder</h2><p>Percent-encode text for URLs or decode encoded URL components.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/url-encoder-decoder/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/url-encoder-decoder/">Open tool ↗</a></div></article>
<article class="card" data-name="uuid generator generate random version 4 uuids for development and testing." data-category="Developer"><div class="icon">{}</div><h2>UUID Generator</h2><p>Generate random version 4 UUIDs for development and testing.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/uuid-generator/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/uuid-generator/">Open tool ↗</a></div></article>
<article class="card" data-name="html entity encoder &amp; decoder encode special html characters and decode html entities." data-category="Developer"><div class="icon">{}</div><h2>HTML Entity Encoder &amp; Decoder</h2><p>Encode special HTML characters and decode HTML entities.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/html-entity-converter/', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/html-entity-converter/">Open tool ↗</a></div></article>
<article class="card" data-name="sales tax calculator calculate tax amount and final price from a base amount and tax rate." data-category="Calculators"><div class="icon">%</div><h2>Sales Tax Calculator</h2><p>Calculate tax amount and final price from a base amount and tax rate.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=sales-tax-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=sales-tax-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="simple interest calculator calculate simple interest and total amount from principal, rate and time." data-category="Calculators"><div class="icon">%</div><h2>Simple Interest Calculator</h2><p>Calculate simple interest and total amount from principal, rate and time.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=simple-interest-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=simple-interest-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="compound interest calculator estimate compound interest with selectable compounding frequency." data-category="Calculators"><div class="icon">%</div><h2>Compound Interest Calculator</h2><p>Estimate compound interest with selectable compounding frequency.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=compound-interest-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=compound-interest-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="break-even calculator find the units and sales value needed to cover fixed and variable costs." data-category="Calculators"><div class="icon">↗</div><h2>Break-even Calculator</h2><p>Find the units and sales value needed to cover fixed and variable costs.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=break-even-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=break-even-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="average calculator calculate the average, sum, minimum and maximum of a list of numbers." data-category="Calculators"><div class="icon">↗</div><h2>Average Calculator</h2><p>Calculate the average, sum, minimum and maximum of a list of numbers.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=average-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=average-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="gstin format checker check the basic gstin character pattern locally; this is not government verification." data-category="Business"><div class="icon">{}</div><h2>GSTIN Format Checker</h2><p>Check the basic GSTIN character pattern locally; this is not government verification.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=gstin-format-checker', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=gstin-format-checker">Open tool ↗</a></div></article>
<article class="card" data-name="invoice number generator generate sequential invoice references with a prefix and date." data-category="Business"><div class="icon">T</div><h2>Invoice Number Generator</h2><p>Generate sequential invoice references with a prefix and date.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=invoice-number-generator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=invoice-number-generator">Open tool ↗</a></div></article>
<article class="card" data-name="stock reorder calculator estimate reorder quantity from current stock, daily usage and lead time." data-category="Business"><div class="icon">↗</div><h2>Stock Reorder Calculator</h2><p>Estimate reorder quantity from current stock, daily usage and lead time.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=stock-reorder-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=stock-reorder-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="markup calculator calculate selling price and markup from cost and markup percentage." data-category="Business"><div class="icon">%</div><h2>Markup Calculator</h2><p>Calculate selling price and markup from cost and markup percentage.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=markup-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=markup-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="cash denomination counter count cash totals by entering quantities for common indian currency notes and coins." data-category="Business"><div class="icon">↗</div><h2>Cash Denomination Counter</h2><p>Count cash totals by entering quantities for common Indian currency notes and coins.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=cash-denomination-counter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=cash-denomination-counter">Open tool ↗</a></div></article>
<article class="card" data-name="salary calculator estimate monthly and annual gross pay from basic pay and allowances." data-category="Business"><div class="icon">↗</div><h2>Salary Calculator</h2><p>Estimate monthly and annual gross pay from basic pay and allowances.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=salary-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=salary-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="business day sales target calculate the daily sales target needed to reach a monthly target." data-category="Business"><div class="icon">↗</div><h2>Business Day Sales Target</h2><p>Calculate the daily sales target needed to reach a monthly target.</p><div class="meta"><span class="cat">Business</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=business-day-sales-target', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=business-day-sales-target">Open tool ↗</a></div></article>
<article class="card" data-name="csv viewer open and preview csv text pasted into the tool; no upload required." data-category="Files"><div class="icon">▤</div><h2>CSV Viewer</h2><p>Open and preview CSV text pasted into the tool; no upload required.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=csv-viewer', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=csv-viewer">Open tool ↗</a></div></article>
<article class="card" data-name="csv to json converter convert csv rows into json objects using the first row as column names." data-category="Files"><div class="icon">{}</div><h2>CSV to JSON Converter</h2><p>Convert CSV rows into JSON objects using the first row as column names.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=csv-to-json-converter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=csv-to-json-converter">Open tool ↗</a></div></article>
<article class="card" data-name="json to csv converter convert an array of json objects into csv text." data-category="Files"><div class="icon">▤</div><h2>JSON to CSV Converter</h2><p>Convert an array of JSON objects into CSV text.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=json-to-csv-converter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=json-to-csv-converter">Open tool ↗</a></div></article>
<article class="card" data-name="image to base64 convert a selected image into a base64 data url in your browser." data-category="Files"><div class="icon">▧</div><h2>Image to Base64</h2><p>Convert a selected image into a Base64 data URL in your browser.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=image-to-base64', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=image-to-base64">Open tool ↗</a></div></article>
<article class="card" data-name="text to pdf create a simple downloadable pdf from text entered in the browser." data-category="Files"><div class="icon">▤</div><h2>Text to PDF</h2><p>Create a simple downloadable PDF from text entered in the browser.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=text-to-pdf', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=text-to-pdf">Open tool ↗</a></div></article>
<article class="card" data-name="file size converter convert file sizes between bytes, kb, mb and gb." data-category="Files"><div class="icon">▤</div><h2>File Size Converter</h2><p>Convert file sizes between bytes, KB, MB and GB.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=file-size-converter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=file-size-converter">Open tool ↗</a></div></article>
<article class="card" data-name="image dimension checker read an image's width, height and aspect ratio locally." data-category="Files"><div class="icon">▧</div><h2>Image Dimension Checker</h2><p>Read an image's width, height and aspect ratio locally.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=image-dimension-checker', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=image-dimension-checker">Open tool ↗</a></div></article>
<article class="card" data-name="image format converter convert images to png, jpeg or webp in your browser." data-category="Files"><div class="icon">▧</div><h2>Image Format Converter</h2><p>Convert images to PNG, JPEG or WebP in your browser.</p><div class="meta"><span class="cat">Files</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=image-format-converter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=image-format-converter">Open tool ↗</a></div></article>
<article class="card" data-name="text reverser reverse text by characters or by words." data-category="Text"><div class="icon">T</div><h2>Text Reverser</h2><p>Reverse text by characters or by words.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=text-reverser', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=text-reverser">Open tool ↗</a></div></article>
<article class="card" data-name="find &amp; replace find text and replace matches with another phrase." data-category="Text"><div class="icon">T</div><h2>Find &amp; Replace</h2><p>Find text and replace matches with another phrase.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=find-replace', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=find-replace">Open tool ↗</a></div></article>
<article class="card" data-name="line sorter sort lines alphabetically or numerically and remove blank lines if desired." data-category="Text"><div class="icon">T</div><h2>Line Sorter</h2><p>Sort lines alphabetically or numerically and remove blank lines if desired.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=line-sorter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=line-sorter">Open tool ↗</a></div></article>
<article class="card" data-name="whitespace cleaner trim lines and normalize repeated spaces and blank lines." data-category="Text"><div class="icon">T</div><h2>Whitespace Cleaner</h2><p>Trim lines and normalize repeated spaces and blank lines.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=whitespace-cleaner', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=whitespace-cleaner">Open tool ↗</a></div></article>
<article class="card" data-name="character frequency counter count how often each character appears in entered text." data-category="Text"><div class="icon">T</div><h2>Character Frequency Counter</h2><p>Count how often each character appears in entered text.</p><div class="meta"><span class="cat">Text</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=character-frequency-counter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=character-frequency-counter">Open tool ↗</a></div></article>
<article class="card" data-name="add or subtract dates add or subtract days, weeks or months from a chosen date." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Add or Subtract Dates</h2><p>Add or subtract days, weeks or months from a chosen date.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=add-subtract-dates', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=add-subtract-dates">Open tool ↗</a></div></article>
<article class="card" data-name="leap year checker check whether a year is a leap year and see the calendar rule." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Leap Year Checker</h2><p>Check whether a year is a leap year and see the calendar rule.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=leap-year-checker', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=leap-year-checker">Open tool ↗</a></div></article>
<article class="card" data-name="week number calculator find the iso week number and weekday for a date." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Week Number Calculator</h2><p>Find the ISO week number and weekday for a date.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=week-number-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=week-number-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="days until birthday calculate the days remaining until the next occurrence of a date." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Days Until Birthday</h2><p>Calculate the days remaining until the next occurrence of a date.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=days-until-birthday', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=days-until-birthday">Open tool ↗</a></div></article>
<article class="card" data-name="time calculator add or subtract hours and minutes from a starting time." data-category="Date &amp; Time"><div class="icon">▣</div><h2>Time Calculator</h2><p>Add or subtract hours and minutes from a starting time.</p><div class="meta"><span class="cat">Date &amp; Time</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=time-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=time-calculator">Open tool ↗</a></div></article>
<article class="card" data-name="regex tester test a regular expression against sample text in your browser." data-category="Developer"><div class="icon">{}</div><h2>Regex Tester</h2><p>Test a regular expression against sample text in your browser.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=regex-tester', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=regex-tester">Open tool ↗</a></div></article>
<article class="card" data-name="color converter convert hex colors to rgb and rgb values to hex." data-category="Developer"><div class="icon">{}</div><h2>Color Converter</h2><p>Convert HEX colors to RGB and RGB values to HEX.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=color-converter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=color-converter">Open tool ↗</a></div></article>
<article class="card" data-name="css minifier remove comments and compress whitespace from css text." data-category="Developer"><div class="icon">{}</div><h2>CSS Minifier</h2><p>Remove comments and compress whitespace from CSS text.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=css-minifier', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=css-minifier">Open tool ↗</a></div></article>
<article class="card" data-name="html formatter indent and format basic html markup for readability." data-category="Developer"><div class="icon">{}</div><h2>HTML Formatter</h2><p>Indent and format basic HTML markup for readability.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=html-formatter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=html-formatter">Open tool ↗</a></div></article>
<article class="card" data-name="sql formatter format common sql clauses onto readable lines." data-category="Developer"><div class="icon">{}</div><h2>SQL Formatter</h2><p>Format common SQL clauses onto readable lines.</p><div class="meta"><span class="cat">Developer</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=sql-formatter', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=sql-formatter">Open tool ↗</a></div></article><article class="card" data-name="loan emi calculator calculate monthly loan emi, total interest and total repayment from loan amount, annual rate and tenure." data-category="Calculators"><div class="icon">₹</div><h2>Loan EMI Calculator</h2><p>Calculate monthly loan EMI, total interest and total repayment from loan amount, annual rate and tenure.</p><div class="meta"><span class="cat">Calculators</span><?=bk_tools_card_badge('/tools/extra-tool/?tool=loan-emi-calculator', $bkToolCatalog, $bkOwnedTools)?><a class="status" href="/tools/extra-tool/?tool=loan-emi-calculator">Open tool ↗</a></div></article>
<div class="empty" id="emptyState">No tools found. Try another search.</div></section>
</main>
<footer class="footer"><span>© 2026 BillKendra Tools Center</span><span>More tools will be added gradually.</span></footer>
</div>
<script>
(function(){
 var search=document.getElementById('toolSearch');
 var buttons=Array.prototype.slice.call(document.querySelectorAll('.filter'));
 var cards=Array.prototype.slice.call(document.querySelectorAll('.card'));
 var empty=document.getElementById('emptyState');
 var category='All tools';
 function update(){
  var query=search.value.trim().toLowerCase(),visible=0;
  cards.forEach(function(card){
   var show=(category==='All tools'||card.getAttribute('data-category')===category)&&card.getAttribute('data-name').indexOf(query)!==-1;
   card.hidden=!show;if(show)visible++;
  });
  empty.style.display=visible?'none':'block';
 }
 search.addEventListener('input',update);
 buttons.forEach(function(button){button.addEventListener('click',function(){
  category=button.getAttribute('data-category');
  buttons.forEach(function(item){item.classList.toggle('active',item===button);});
  update();
 });});
})();
</script>
<!-- BillKendra Billing Solution toast -->
<style id="bk-billing-toast-style">
.bk-billing-toast{position:fixed;left:18px;bottom:18px;z-index:99999;display:flex;align-items:center;gap:10px;max-width:calc(100vw - 36px);padding:10px 12px;background:#17233d;color:#fff;border:1px solid rgba(255,255,255,.14);border-radius:14px;box-shadow:0 10px 30px rgba(15,23,42,.24);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
.bk-billing-toast a{display:flex;align-items:center;gap:10px;min-width:0;color:inherit;text-decoration:none}
.bk-billing-toast__mark{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border-radius:11px;background:#5368df;color:#fff;font-size:12px;font-weight:900;letter-spacing:-.4px}
.bk-billing-toast__copy{display:flex;flex-direction:column;gap:2px;min-width:0}
.bk-billing-toast__copy strong{font-size:13px;line-height:1.25;font-weight:800;white-space:nowrap}
.bk-billing-toast__copy small{font-size:11px;line-height:1.3;color:#c3cde0;white-space:nowrap}
.bk-billing-toast__close{display:grid;place-items:center;flex:0 0 26px;width:26px;height:26px;margin-left:2px;border:0;border-radius:8px;background:rgba(255,255,255,.1);color:#fff;font-size:18px;line-height:1;cursor:pointer}
.bk-billing-toast__close:hover{background:rgba(255,255,255,.2)}
@media(max-width:520px){.bk-billing-toast{left:10px;bottom:10px;max-width:calc(100vw - 20px);padding:9px 10px}.bk-billing-toast__mark{width:34px;height:34px;flex-basis:34px}.bk-billing-toast__copy strong{font-size:12px}.bk-billing-toast__copy small{font-size:10px}}
@media(prefers-reduced-motion:no-preference){.bk-billing-toast{animation:bk-toast-in .28s ease-out both}@keyframes bk-toast-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}}
</style>
<aside class="bk-billing-toast" id="bkBillingToast" aria-label="BillKendra Billing Solution">
  <a href="https://billkendra.com/" aria-label="Visit BillKendra Billing Solution">
    <span class="bk-billing-toast__mark" aria-hidden="true">BK</span>
    <span class="bk-billing-toast__copy"><strong>BillKendra</strong><small>Billing Solution · GST · Stock · Reports</small></span>
  </a>
  <button class="bk-billing-toast__close" type="button" aria-label="Close BillKendra message" title="Close">×</button>
</aside>
<script>
(function(){
  var toast=document.getElementById('bkBillingToast');
  if(!toast)return;
  var close=toast.querySelector('.bk-billing-toast__close');
  if(close)close.addEventListener('click',function(){toast.remove();});
})();
</script>

</body></html>