<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/subscriptions.php';
require_once dirname(__DIR__) . '/tools/includes/pass.php';

$user = bk_require_login();
if (!bk_is_super_admin() || bk_is_staff_session()) {
    http_response_code(403);
    exit('Super Admin access required.');
}
$db = bk_db();
bk_tools_pass_schema($db);
$esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

/**
 * Build the admin catalogue from the actual Tools Center cards plus the shared
 * runner catalogue. New cards automatically appear here as Free until classified.
 */
$tools = [];
$indexPath = dirname(__DIR__) . '/tools/index.php';
$html = is_file($indexPath) ? (string)file_get_contents($indexPath) : '';
if ($html !== '' && preg_match_all('~<article[^>]*>(.*?)</article>~si', $html, $cards)) {
    foreach ($cards[1] as $card) {
        if (!preg_match('~<h2[^>]*>(.*?)</h2>~si', $card, $nameMatch)) continue;
        if (!preg_match('~<a[^>]+href=["\']([^"\']+)["\'][^>]*>~si', $card, $urlMatch)) continue;
        $name = trim(strip_tags($nameMatch[1]));
        $url = html_entity_decode($urlMatch[1], ENT_QUOTES, 'UTF-8');
        $path = (string)(parse_url($url, PHP_URL_PATH) ?? '');
        // Shared-runner tools are registered from its JSON catalogue below.
        if (str_contains($path, '/extra-tool/')) continue;
        $slug = preg_replace('/[^a-z0-9-]/', '', strtolower(basename(rtrim($path, '/'))));
        if ($slug === '' || $name === '') continue;
        $category = '';
        if (preg_match('~<span[^>]*class=["\'][^"\']*cat[^"\']*["\'][^>]*>(.*?)</span>~si', $card, $catMatch)) {
            $category = trim(strip_tags($catMatch[1]));
        }
        $tools[$slug] = ['name'=>$name, 'category'=>$category, 'url'=>$url];
    }
}
$runnerPath = dirname(__DIR__) . '/tools/extra-tool/index.php';
$runner = is_file($runnerPath) ? (string)file_get_contents($runnerPath) : '';
if (preg_match('/\$catalog\s*=\s*json_decode\(<<<\'CATALOG\'\s*(.*?)\s*CATALOG/s', $runner, $catalogMatch)) {
    $runnerCatalog = json_decode(trim($catalogMatch[1]), true);
    if (is_array($runnerCatalog)) {
        foreach ($runnerCatalog as $slug=>$meta) {
            $tools[$slug] = [
                'name'=>(string)($meta['name'] ?? $slug),
                'category'=>(string)($meta['category'] ?? ''),
                'url'=>'/tools/extra-tool/index.php?tool='.$slug
            ];
        }
    }
}
ksort($tools, SORT_NATURAL | SORT_FLAG_CASE);

// Remove two retired duplicate runner entries; their equivalent Tools Center tools remain available.
$db->query("DELETE FROM bk_tools_catalog WHERE tool_slug IN ('json-formatter-advanced','html-entity-encoder')");

// Add any newly discovered tool without overwriting an administrator's saved price/access choice.
$seed = $db->prepare("INSERT IGNORE INTO bk_tools_catalog (tool_slug,tool_name,category,tool_url,is_free,price_paise) VALUES (?,?,?,?,1,0)");
if ($seed) {
    foreach ($tools as $slug=>$tool) {
        $name=$tool['name']; $category=$tool['category']; $url=$tool['url'];
        $seed->bind_param('ssss',$slug,$name,$category,$url);
        $seed->execute();
    }
    $seed->close();
}

$error = '';
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!bk_verify_csrf()) {
        $error = 'Session expired. Refresh and try again.';
    } else {
        try {
            $bulkAll = isset($_POST['apply_all_prices']);
            $bulkPrices = [];
            if ($bulkAll) {
                foreach (['bulk_monthly','bulk_6month','bulk_yearly'] as $field) {
                    $raw = trim((string)($_POST[$field] ?? ''));
                    if ($raw === '' || !preg_match('/^\\d{1,7}(?:\\.\\d{1,2})?$/', $raw)) {
                        throw new RuntimeException('Enter valid Monthly, 6 Months and Yearly prices.');
                    }
                    $value = (int)round((float)$raw * 100);
                    if ($value > 100000000) throw new RuntimeException('Bulk price is too high.');
                    $bulkPrices[] = $value;
                }
            }
            $db->begin_transaction();
            $save = $db->prepare("UPDATE bk_tools_catalog SET is_free=?,price_paise=?,price_monthly_paise=?,price_6month_paise=?,price_yearly_paise=?,updated_by=? WHERE tool_slug=?");
            if (!$save) throw new RuntimeException('Could not prepare tool pricing update.');
            $posted = is_array($_POST['tools'] ?? null) ? $_POST['tools'] : [];
            foreach ($tools as $slug=>$tool) {
                $row = is_array($posted[$slug] ?? null) ? $posted[$slug] : [];
                $isFree = isset($row['is_free']) ? 1 : 0;
                $prices = [];
                foreach (['monthly','6month','yearly'] as $term) {
                    $raw = trim((string)($row[$term] ?? '0'));
                    if ($raw === '' || !preg_match('/^\\d{1,7}(?:\\.\\d{1,2})?$/', $raw)) {
                        throw new RuntimeException('Invalid '.$term.' price for '.$tool['name'].'.');
                    }
                    $value = (int)round((float)$raw * 100);
                    if ($value > 100000000) throw new RuntimeException('Price is too high for '.$tool['name'].'.');
                    $prices[] = $value;
                }
                $pricePaise = $prices[0];
                $monthlyPaise = $prices[0];
                $sixMonthPaise = $prices[1];
                $yearlyPaise = $prices[2];
                if ($bulkAll) {
                    $isFree = 0;
                    $pricePaise = $bulkPrices[0];
                    $monthlyPaise = $bulkPrices[0];
                    $sixMonthPaise = $bulkPrices[1];
                    $yearlyPaise = $bulkPrices[2];
                }
                $adminId = (int)$user['id'];
                $save->bind_param('iiiiiis',$isFree,$pricePaise,$monthlyPaise,$sixMonthPaise,$yearlyPaise,$adminId,$slug);
                if (!$save->execute()) throw new RuntimeException('Could not save '.$tool['name'].'.');
            }
            $save->close();
            $db->commit();
            $notice = $bulkAll ? 'All tools have been set to Paid with the entered Monthly, 6 Months and Yearly prices.' : 'Each tool Free/Paid status and Monthly, 6 Months, and Yearly prices have been saved.';
        } catch (Throwable $ex) {
            $db->rollback();
            error_log('BillKendra tool pricing save failed: '.$ex->getMessage());
            $error = $ex->getMessage();
        }
    }
}
$rows = [];
$res = $db->query("SELECT tool_slug,tool_name,category,tool_url,is_free,price_paise,price_monthly_paise,price_6month_paise,price_yearly_paise FROM bk_tools_catalog ORDER BY category,tool_name");
if ($res) while ($row=$res->fetch_assoc()) $rows[]=$row;
$freeCount=0; $paidCount=0;
foreach ($rows as $row) { if ((int)$row['is_free']===1) $freeCount++; else $paidCount++; }
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Tools Pricing & Access | BillKendra Admin</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#dceef7;color:#172b20;font:14px/1.5 system-ui,Arial}.wrap{max-width:1250px;margin:auto;padding:25px 18px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px}.brand{font-size:20px;font-weight:850;color:#173d31;text-decoration:none}.card{background:#eaf5fb;border:1px solid #9fc5da;border-radius:13px;padding:18px;margin:14px 0}.muted{color:#60766e}.stats{display:flex;gap:10px;flex-wrap:wrap}.stat{background:#f5fbff;border:1px solid #c4dce9;border-radius:9px;padding:10px 14px;font-weight:750}.tools{width:100%;border-collapse:collapse;min-width:700px}.tools th,.tools td{padding:11px 9px;border-bottom:1px solid #c8dce7;text-align:left;vertical-align:middle}.tools th{font-size:12px;color:#526b77}.tools input[type=number]{width:105px;padding:8px;border:1px solid #a9c8d9;border-radius:7px;background:#fff;font:inherit}.tools input[type=checkbox]{width:18px;height:18px;vertical-align:middle;accent-color:#176b4b}.tablewrap{overflow:auto}.btn{border:0;background:#176b4b;color:#fff;border-radius:8px;padding:11px 17px;font-weight:800;cursor:pointer}.btn.alt{background:#fff;color:#174b68;border:1px solid #9fc5da}.notice,.error{padding:12px;border-radius:8px;margin:12px 0}.notice{background:#e6f7ec;color:#17633e}.error{background:#fff0ed;color:#a1342e}.search{padding:10px;border:1px solid #a9c8d9;border-radius:8px;width:min(100%,350px);font:inherit;background:#fff}.badge{display:inline-block;padding:4px 8px;border-radius:20px;font-size:11px;font-weight:800;background:#e8f7ed;color:#17633e}.badge.paid{background:#fff2db;color:#8a5a12}.actions{display:flex;gap:9px;flex-wrap:wrap;align-items:center}
</style></head><body><main class="wrap">
<header class="top"><a class="brand" href="/admin/">← BillKendra / Super Admin</a><div class="actions"><a class="btn alt" href="/tools/" style="text-decoration:none">Open Tools Center</a><a class="btn alt" href="/logout.php" style="text-decoration:none">Logout</a></div></header>
<section class="card"><h1 style="margin:0 0 5px">Tools Pricing & Access</h1><p class="muted">Manage every tool independently. Choose Free or Paid and set its own Monthly, 6 Months and Yearly prices. New tools are automatically listed here as Free until you change them.</p>
<div class="stats"><span class="stat">Total tools: <?=count($rows)?></span><span class="stat">Free: <?=$freeCount?></span><span class="stat">Paid: <?=$paidCount?></span></div>
<?php if($notice!==''):?><div class="notice"><?=$esc($notice)?></div><?php endif;?>
<?php if($error!==''):?><div class="error"><?=$esc($error)?></div><?php endif;?>
</section>
<form method="post" class="card"><input type="hidden" name="csrf_token" value="<?=$esc(bk_csrf_token())?>">
<div class="actions" style="justify-content:space-between;margin-bottom:12px"><input class="search" id="toolFilter" type="search" placeholder="Search tool name or category"><button class="btn" type="submit">Save All Tool Settings</button></div>
<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;padding:13px;background:#f5fbff;border:1px solid #c4dce9;border-radius:9px;margin-bottom:12px">
<label>Monthly (₹)<br><input type="number" name="bulk_monthly" min="0" max="1000000" step="0.01" value="2" required></label>
<label>6 Months (₹)<br><input type="number" name="bulk_6month" min="0" max="1000000" step="0.01" value="10" required></label>
<label>Yearly (₹)<br><input type="number" name="bulk_yearly" min="0" max="1000000" step="0.01" value="20" required></label>
<button class="btn alt" type="submit" name="apply_all_prices" value="1" onclick="return confirm('Set ALL tools to Paid and apply these three prices? This will replace every tool\'s current Free/Paid setting and prices.')">Apply Prices to ALL Tools</button>
</div>
<p class="muted" style="font-size:12px">Bulk button makes every tool Paid and applies the three prices above. Use Save All Tool Settings to save individual tool settings. Free checkbox ON = free.</p>
<div class="tablewrap"><table class="tools" id="toolTable"><thead><tr><th>Tool</th><th>Category</th><th>Free?</th><th>Monthly (₹)</th><th>6 Months (₹)</th><th>Yearly (₹)</th><th>Current type</th></tr></thead><tbody>
<?php foreach($rows as $row):?><tr data-search="<?=$esc(strtolower($row['tool_name'].' '.$row['category'].' '.$row['tool_slug']))?>"><td><strong><?=$esc($row['tool_name'])?></strong><br><small class="muted"><?=$esc($row['tool_slug'])?></small></td><td><?=$esc($row['category'])?></td><td><label><input type="checkbox" name="tools[<?=$esc($row['tool_slug'])?>][is_free]" value="1" <?=$row['is_free']?'checked':''?>> Free</label></td><td><input type="number" min="0" max="1000000" step="0.01" name="tools[<?=$esc($row['tool_slug'])?>][monthly]" value="<?=number_format((int)$row['price_monthly_paise']/100,2,'.','')?>"></td><td><input type="number" min="0" max="1000000" step="0.01" name="tools[<?=$esc($row['tool_slug'])?>][6month]" value="<?=number_format((int)$row['price_6month_paise']/100,2,'.','')?>"></td><td><input type="number" min="0" max="1000000" step="0.01" name="tools[<?=$esc($row['tool_slug'])?>][yearly]" value="<?=number_format((int)$row['price_yearly_paise']/100,2,'.','')?>"></td><td><span class="badge <?=$row['is_free']?'':'paid'?>"><?=$row['is_free']?'FREE':'PAID'?></span></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="7" class="muted">No tools found in the Tools Center catalogue.</td></tr><?php endif;?>
</tbody></table></div><div style="margin-top:16px"><button class="btn" type="submit">Save All Tool Settings</button></div></form>

</main><script>
document.getElementById('toolFilter').addEventListener('input',function(){const q=this.value.toLowerCase();document.querySelectorAll('#toolTable tbody tr[data-search]').forEach(row=>{row.hidden=!row.dataset.search.includes(q);});});
</script></body></html>
