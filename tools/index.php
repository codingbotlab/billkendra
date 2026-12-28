<?php
declare(strict_types=1);

/**
 * BillKendra Tools Center
 * Standalone tools area. This page intentionally does not load the billing app
 * bootstrap or modify its database/session.
 */
$tools = [
    ['name' => 'GST Calculator', 'category' => 'Calculators', 'description' => 'Calculate GST-inclusive and GST-exclusive amounts with CGST, SGST and IGST breakup.', 'icon' => 'percent', 'status' => 'Use now', 'url' => '/tools/gst-calculator/'],
    ['name' => 'Discount Calculator', 'category' => 'Calculators', 'description' => 'Work out percentage or fixed discounts, final prices and total savings.', 'icon' => 'tag', 'status' => 'Use now', 'url' => '/tools/discount-calculator/'],
    ['name' => 'Profit & Margin Calculator', 'category' => 'Business', 'description' => 'Calculate profit or loss, profit margin, markup and totals by quantity.', 'icon' => 'chart', 'status' => 'Use now', 'url' => '/tools/profit-margin-calculator/'],
    ['name' => 'QR Generator', 'category' => 'Business', 'description' => 'Create and download QR codes for website links, text and contact details.', 'icon' => 'qr', 'status' => 'Use now', 'url' => '/tools/qr-generator/'],
    ['name' => 'Barcode Generator', 'category' => 'Business', 'description' => 'Create printable Code 128 barcodes for product labels and internal records.', 'icon' => 'barcode', 'status' => 'Use now', 'url' => '/tools/barcode-generator/'],
    ['name' => 'PDF Tools', 'category' => 'Files', 'description' => 'Merge PDFs, extract selected pages and optimize PDF files in your browser.', 'icon' => 'file', 'status' => 'Use now', 'url' => '/tools/pdf-tools/'],
    ['name' => 'Image Tools', 'category' => 'Files', 'description' => 'Resize, crop and compress images directly in your browser.', 'icon' => 'image', 'status' => 'Use now', 'url' => '/tools/image-tools/'],
    ['name' => 'Word Counter', 'category' => 'Text', 'description' => 'Count words, characters, sentences and paragraphs with reading-time estimates.', 'icon' => 'text', 'status' => 'Use now', 'url' => '/tools/word-counter/'],
    ['name' => 'Text Case Converter', 'category' => 'Text', 'description' => 'Convert text to uppercase, lowercase, title case and sentence case.', 'icon' => 'text', 'status' => 'Use now', 'url' => '/tools/text-case-converter/'],
    ['name' => 'Duplicate Line Remover', 'category' => 'Text', 'description' => 'Remove repeated lines from lists while preserving the original order.', 'icon' => 'text', 'status' => 'Use now', 'url' => '/tools/duplicate-line-remover/'],
    ['name' => 'Text Diff Checker', 'category' => 'Text', 'description' => 'Compare two text versions and find added, removed and unchanged lines.', 'icon' => 'text', 'status' => 'Use now', 'url' => '/tools/text-diff-checker/'],
    ['name' => 'URL Slug Generator', 'category' => 'Text', 'description' => 'Create clean URL slugs from page titles and phrases.', 'icon' => 'text', 'status' => 'Use now', 'url' => '/tools/url-slug-generator/'],
    ['name' => 'Age & Date Calculator', 'category' => 'Date & Time', 'description' => 'Calculate age, date differences, and add or subtract days from a date.', 'icon' => 'calendar', 'status' => 'Use now', 'url' => '/tools/age-date-calculator/'],
    ['name' => 'Time Duration Calculator', 'category' => 'Date & Time', 'description' => 'Calculate elapsed days, hours and minutes between two date-time values.', 'icon' => 'calendar', 'status' => 'Use now', 'url' => '/tools/time-duration-calculator/'],
    ['name' => 'Date Countdown', 'category' => 'Date & Time', 'description' => 'Count days remaining until a target date or days elapsed since it.', 'icon' => 'calendar', 'status' => 'Use now', 'url' => '/tools/date-countdown/'],
    ['name' => 'Working Days Calculator', 'category' => 'Date & Time', 'description' => 'Count working days between dates, excluding weekends and listed holidays.', 'icon' => 'calendar', 'status' => 'Use now', 'url' => '/tools/working-days-calculator/'],
    ['name' => 'Unix Timestamp Converter', 'category' => 'Date & Time', 'description' => 'Convert Unix timestamps to dates and local dates to timestamps.', 'icon' => 'calendar', 'status' => 'Use now', 'url' => '/tools/unix-timestamp-converter/'],
    ['name' => 'Unit Converter', 'category' => 'Calculators', 'description' => 'Convert length, weight, temperature, area, volume and speed units instantly.', 'icon' => 'chart', 'status' => 'Use now', 'url' => '/tools/unit-converter/'],
    ['name' => 'EMI Calculator', 'category' => 'Calculators', 'description' => 'Estimate monthly loan EMI, total interest and total repayment from amount, rate and tenure.', 'icon' => 'chart', 'status' => 'Use now', 'url' => '/tools/emi-calculator/'],
    ['name' => 'Percentage Calculator', 'category' => 'Calculators', 'description' => 'Calculate a percentage of a number, percentage ratios, and percentage increase or decrease.', 'icon' => 'percent', 'status' => 'Use now', 'url' => '/tools/percentage-calculator/'],
    ['name' => 'JSON Formatter', 'category' => 'Developer', 'description' => 'Format, minify and validate JSON with instant syntax checks.', 'icon' => 'code', 'status' => 'Use now', 'url' => '/tools/json-formatter/'],
    ['name' => 'Base64 Encoder & Decoder', 'category' => 'Developer', 'description' => 'Encode text to Base64 or decode Base64 into readable UTF-8 text.', 'icon' => 'code', 'status' => 'Use now', 'url' => '/tools/base64-converter/'],
    ['name' => 'URL Encoder & Decoder', 'category' => 'Developer', 'description' => 'Percent-encode text for URLs or decode encoded URL components.', 'icon' => 'code', 'status' => 'Use now', 'url' => '/tools/url-encoder-decoder/'],
    ['name' => 'UUID Generator', 'category' => 'Developer', 'description' => 'Generate random version 4 UUIDs for development and testing.', 'icon' => 'code', 'status' => 'Use now', 'url' => '/tools/uuid-generator/'],
    ['name' => 'HTML Entity Encoder & Decoder', 'category' => 'Developer', 'description' => 'Encode special HTML characters and decode HTML entities.', 'icon' => 'code', 'status' => 'Use now', 'url' => '/tools/html-entity-converter/'],
];
$categories = ['All tools', 'Calculators', 'Business', 'Files', 'Text', 'Date & Time', 'Developer'];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#f7f8fc">
<title>Tools Center | BillKendra</title>
<style>
:root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#172033;background:#f7f8fc}
*{box-sizing:border-box}body{margin:0}.wrap{max-width:1180px;margin:auto;padding:30px 22px 60px}
.top{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:42px}
.brand{font-size:19px;font-weight:800;letter-spacing:-.5px}.brand span{color:#5368df}
.back{color:#46536b;text-decoration:none;font-size:14px;font-weight:600}
.hero{display:flex;justify-content:space-between;align-items:end;gap:24px;margin-bottom:26px}
.eyebrow{color:#5868d8;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:1.5px}
h1{font-size:clamp(32px,5vw,48px);letter-spacing:-1.8px;margin:9px 0 8px}
.sub{color:#667085;margin:0;line-height:1.6}.count{background:#edf0ff;color:#4c5ed0;padding:9px 13px;border-radius:30px;font-size:13px;font-weight:700;white-space:nowrap}
.searchbox{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid #e5e8f0;border-radius:13px;padding:0 15px;max-width:520px;margin:25px 0 20px;box-shadow:0 4px 16px #18264a08}
.searchbox span{color:#8992a5;font-size:20px}.searchbox input{border:0;outline:0;width:100%;padding:15px 0;font:inherit;background:transparent}
.filters{display:flex;gap:8px;overflow:auto;padding:2px 0 16px}.filter{border:1px solid #e3e7ef;background:#fff;color:#586174;border-radius:30px;padding:9px 14px;font:600 13px inherit;white-space:nowrap;cursor:pointer}.filter.active{background:#202b49;color:#fff;border-color:#202b49}.filter-count{display:inline-grid;place-items:center;min-width:19px;height:19px;margin-left:6px;padding:0 5px;border-radius:20px;background:#eef0f5;color:#657087;font-size:11px;font-weight:800}.filter.active .filter-count{background:#fff;color:#202b49}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px}
.card{background:#fff;border:1px solid #e8eaf1;border-radius:16px;padding:19px;min-height:178px;display:flex;flex-direction:column;transition:.18s}
.card:hover{transform:translateY(-2px);box-shadow:0 10px 28px #17264a0d;border-color:#d8ddf4}
.card[hidden]{display:none!important}
.icon{width:43px;height:43px;border-radius:12px;background:#f0f2ff;color:#5365d5;display:grid;place-items:center;font-size:20px;font-weight:800;margin-bottom:15px}
.card h2{font-size:16px;margin:0 0 6px}.card p{font-size:13px;line-height:1.5;color:#737d90;margin:0 0 17px;flex:1}
.meta{display:flex;justify-content:space-between;align-items:center;gap:8px}.cat{font-size:11px;color:#8a93a4;font-weight:700}.status{font-size:10px;color:#68738a;background:#f2f4f8;border-radius:20px;padding:5px 8px;font-weight:700}
.empty{display:none;color:#778196;padding:35px;text-align:center;grid-column:1/-1}
.footer{border-top:1px solid #e8eaf1;margin-top:42px;padding-top:20px;color:#8992a3;font-size:12px;display:flex;justify-content:space-between;gap:12px}
@media(max-width:800px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.hero{align-items:start;flex-direction:column}.top{margin-bottom:30px}}
@media(max-width:520px){.wrap{padding:20px 15px 40px}.grid{grid-template-columns:1fr}.card{min-height:150px}.count{align-self:flex-start}.footer{flex-direction:column}}
</style>
</head>
<body>
<div class="wrap">
  <header class="top"><div class="brand">Bill<span>Kendra</span> <span style="color:#9aa2b2;font-weight:600">/ Tools</span></div><a class="back" href="../">← Back to BillKendra</a></header>
  <main>
    <section class="hero">
      <div><div class="eyebrow">Your everyday workspace</div><h1>Tools Center</h1><p class="sub">Simple, useful tools for business, office and everyday work — all in one place.</p></div>
      <div class="count"><?= count(array_filter($tools, static fn($tool) => !empty($tool['url']))) ?> live · <?= count($tools) ?> tools</div>
    </section>
    <label class="searchbox"><span>⌕</span><input id="toolSearch" type="search" placeholder="Search tools..." aria-label="Search tools"></label>
    <nav class="filters" aria-label="Tool categories">
      <?php foreach ($categories as $i => $category): ?>
        <button class="filter<?= $i === 0 ? ' active' : '' ?>" type="button" data-category="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?><span class="filter-count" aria-label="tool count"><?= $category === 'All tools' ? count($tools) : count(array_filter($tools, static fn($tool) => $tool['category'] === $category)) ?></span></button>
      <?php endforeach; ?>
    </nav>
    <section class="grid" id="toolGrid">
      <?php foreach ($tools as $tool): ?>
        <article class="card" data-name="<?= htmlspecialchars(strtolower($tool['name'].' '.$tool['description']), ENT_QUOTES, 'UTF-8') ?>" data-category="<?= htmlspecialchars($tool['category'], ENT_QUOTES, 'UTF-8') ?>">
          <div class="icon" aria-hidden="true"><?= htmlspecialchars(match($tool['icon']) {'percent'=>'%','tag'=>'◇','chart'=>'↗','file'=>'▤','image'=>'▧','qr'=>'▦','barcode'=>'▥','text'=>'T','calendar'=>'▣','code'=>'{}',default=>'•'}, ENT_QUOTES, 'UTF-8') ?></div>
          <h2><?= htmlspecialchars($tool['name'], ENT_QUOTES, 'UTF-8') ?></h2>
          <p><?= htmlspecialchars($tool['description'], ENT_QUOTES, 'UTF-8') ?></p>
          <div class="meta"><span class="cat"><?= htmlspecialchars($tool['category'], ENT_QUOTES, 'UTF-8') ?></span><?php if (!empty($tool['url'])): ?><a class="status" style="background:#e9f8f1;color:#087443;text-decoration:none" href="<?= htmlspecialchars($tool['url'], ENT_QUOTES, 'UTF-8') ?>">Open tool ↗</a><?php else: ?><span class="status"><?= htmlspecialchars($tool['status'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?></div>
        </article>
      <?php endforeach; ?>
      <div class="empty" id="emptyState">No tools found. Try another search.</div>
    </section>
  </main>
  <footer class="footer"><span>© <?= date('Y') ?> BillKendra Tools Center</span><span>More tools will be added gradually.</span></footer>
</div>
<script>
(() => {
  const search = document.getElementById('toolSearch');
  const buttons = [...document.querySelectorAll('.filter')];
  const cards = [...document.querySelectorAll('.card')];
  const empty = document.getElementById('emptyState');
  let category = 'All tools';
  function update() {
    const query = search.value.trim().toLowerCase();
    let visible = 0;
    cards.forEach(card => {
      const match = (category === 'All tools' || card.dataset.category === category) && card.dataset.name.includes(query);
      card.hidden = !match;
      if (match) visible++;
    });
    empty.style.display = visible ? 'none' : 'block';
  }
  search.addEventListener('input', update);
  buttons.forEach(button => button.addEventListener('click', () => {
    category = button.dataset.category;
    buttons.forEach(item => item.classList.toggle('active', item === button));
    update();
  }));
})();
</script>
</body>
</html>
