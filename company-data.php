<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = bk_require_login();
$uid = (int)$user['id'];
$db = bk_db();

$businesses = [];
$q = $db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name,id');
$q->bind_param('i', $uid);
$q->execute();
$rs = $q->get_result();
while ($row = $rs->fetch_assoc()) $businesses[] = $row;
$q->close();

$businessMap = [];
foreach ($businesses as $business) $businessMap[(int)$business['id']] = (string)$business['business_name'];
$businessId = (int)($_POST['business_id'] ?? $_GET['business_id'] ?? ($_SESSION['bk_business_id'] ?? ($businesses[0]['id'] ?? 0)));
if (!isset($businessMap[$businessId])) $businessId = (int)($businesses[0]['id'] ?? 0);

$error = '';
$notice = '';
$restoreSummary = '';

function bkcd_bind(mysqli_stmt $stmt, array &$values): void {
    $types = str_repeat('s', count($values));
    $args = [$types];
    foreach ($values as &$value) $args[] = &$value;
    unset($value);
    if (!call_user_func_array([$stmt, 'bind_param'], $args)) {
        throw new RuntimeException('Could not bind backup data query.');
    }
}

function bkcd_table_map(mysqli $db): array {
    $map = [];
    $sql = "SELECT c.TABLE_NAME,c.COLUMN_NAME
            FROM information_schema.COLUMNS c
            INNER JOIN information_schema.TABLES t
              ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
            WHERE c.TABLE_SCHEMA=DATABASE() AND t.TABLE_TYPE='BASE TABLE'";
    $result = $db->query($sql);
    if (!$result) throw new RuntimeException('Could not inspect database structure.');
    while ($row = $result->fetch_assoc()) {
        $table = (string)$row['TABLE_NAME'];
        $column = (string)$row['COLUMN_NAME'];
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) continue;
        $map[$table][$column] = true;
    }
    $result->free();
    return $map;
}

function bkcd_safe_row(array $row, array $columns): array {
    $safe = [];
    foreach ($row as $column => $value) {
        $column = (string)$column;
        if (!isset($columns[$column])) continue;
        if (is_array($value) || is_object($value) || is_resource($value)) {
            throw new RuntimeException('Backup contains an unsupported field value.');
        }
        $safe[$column] = $value;
    }
    return $safe;
}

function bkcd_insert_ignore(mysqli $db, string $table, array $row, array $columns): int {
    if (!$row || !preg_match('/^[A-Za-z0-9_]+$/', $table)) return 0;
    $row = bkcd_safe_row($row, $columns);
    if (!$row) return 0;
    $names = array_keys($row);
    $quote = chr(96);
    $quoted = array_map(static fn($name) => $quote.$name.$quote, $names);
    $sql = 'INSERT IGNORE INTO '.$quote.$table.$quote.' ('.implode(',', $quoted).') VALUES ('.implode(',', array_fill(0, count($names), '?')).')';
    $stmt = $db->prepare($sql);
    if (!$stmt) throw new RuntimeException('Could not prepare restore for '.$table.'.');
    $values = array_values($row);
    bkcd_bind($stmt, $values);
    if (!$stmt->execute()) {
        $message = $stmt->error ?: 'Database rejected a restored row.';
        $stmt->close();
        throw new RuntimeException($message);
    }
    $affected = $stmt->affected_rows;
    $stmt->close();
    return max(0, (int)$affected);
}

function bkcd_branch_ids(mysqli $db, int $uid, int $businessId): array {
    $ids = [];
    $stmt = $db->prepare('SELECT id FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY id');
    if (!$stmt) throw new RuntimeException('Could not read company branches.');
    $stmt->bind_param('ii', $uid, $businessId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $ids[] = (int)$row['id'];
    $stmt->close();
    return $ids;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!bk_verify_csrf()) {
        http_response_code(419);
        exit('Session expired. Refresh and try again.');
    }
    $action = (string)($_POST['action'] ?? '');
    $businessId = (int)($_POST['business_id'] ?? 0);
    if (!isset($businessMap[$businessId])) {
        $error = 'Select a company that belongs to your account.';
    } else {
        try {
            $stmt = $db->prepare('SELECT id,business_name FROM bk_businesses WHERE id=? AND user_id=? LIMIT 1');
            $stmt->bind_param('ii', $businessId, $uid);
            $stmt->execute();
            $business = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$business) throw new RuntimeException('Company not found or access denied.');

            $branchIds = bkcd_branch_ids($db, $uid, $businessId);
            $tableMap = bkcd_table_map($db);
            $relevantTables = [];
            foreach ($tableMap as $table => $columns) {
                if (in_array($table, ['bk_businesses','bk_branches'], true)
                    || isset($columns['business_id']) || isset($columns['branch_id'])) {
                    $relevantTables[$table] = $columns;
                }
            }

            if ($action === 'backup') {
                $tables = [];
                foreach ($relevantTables as $table => $columns) {
                    $quote = chr(96);
                    if ($table === 'bk_businesses') {
                        $sql = 'SELECT * FROM '.$quote.'bk_businesses'.$quote.' WHERE id=? AND user_id=?';
                        $values = [$businessId, $uid];
                    } elseif ($table === 'bk_branches') {
                        $sql = 'SELECT * FROM '.$quote.'bk_branches'.$quote.' WHERE business_id=? AND user_id=? ORDER BY id';
                        $values = [$businessId, $uid];
                    } elseif (isset($columns['business_id'])) {
                        $sql = 'SELECT * FROM '.$quote.$table.$quote.' WHERE business_id=?';
                        $values = [$businessId];
                        if (isset($columns['user_id'])) {
                            $sql .= ' AND user_id=?';
                            $values[] = $uid;
                        }
                    } elseif (isset($columns['branch_id']) && $branchIds) {
                        $sql = 'SELECT * FROM '.$quote.$table.$quote.' WHERE branch_id IN ('.implode(',', array_fill(0, count($branchIds), '?')).')';
                        $values = $branchIds;
                        if (isset($columns['user_id'])) {
                            $sql .= ' AND user_id=?';
                            $values[] = $uid;
                        }
                    } else {
                        continue;
                    }
                    $stmt = $db->prepare($sql);
                    if (!$stmt) throw new RuntimeException('Could not prepare backup for '.$table.'.');
                    bkcd_bind($stmt, $values);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $tables[$table] = [];
                    while ($row = $result->fetch_assoc()) $tables[$table][] = $row;
                    $stmt->close();
                }

                $backup = [
                    'format' => 'BillKendra-Company-Backup',
                    'schema_version' => 1,
                    'exported_at' => date('c'),
                    'exported_by_user_id' => $uid,
                    'business' => [
                        'id' => $businessId,
                        'name' => (string)$business['business_name']
                    ],
                    'tables' => $tables
                ];
                $json = json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                if (!is_string($json)) throw new RuntimeException('Backup could not be encoded.');
                $safeName = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$business['business_name']);
                $filename = 'BillKendra-'.$safeName.'-backup-'.date('Ymd-His').'.json';
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="'.$filename.'"');
                header('Content-Length: '.strlen($json));
                header('Cache-Control: no-store, no-cache, must-revalidate');
                echo $json;
                exit;
            }

            if ($action === 'restore') {
                if (!isset($_FILES['backup_file']) || !is_array($_FILES['backup_file'])) {
                    throw new RuntimeException('Choose a BillKendra backup JSON file.');
                }
                $file = $_FILES['backup_file'];
                if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('Backup upload failed. Please select the file again.');
                }
                if ((int)($file['size'] ?? 0) < 2 || (int)($file['size'] ?? 0) > 26214400) {
                    throw new RuntimeException('Backup file must be smaller than 25 MB.');
                }
                $raw = file_get_contents((string)$file['tmp_name']);
                if (!is_string($raw)) throw new RuntimeException('Could not read the uploaded backup.');
                $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($payload)
                    || ($payload['format'] ?? '') !== 'BillKendra-Company-Backup'
                    || (int)($payload['schema_version'] ?? 0) !== 1
                    || (int)($payload['exported_by_user_id'] ?? 0) !== $uid
                    || (int)($payload['business']['id'] ?? 0) !== $businessId
                    || !is_array($payload['tables'] ?? null)) {
                    throw new RuntimeException('This backup does not match the selected company and signed-in account.');
                }

                $tableMap = bkcd_table_map($db);
                $allowedTables = [];
                foreach ($tableMap as $table => $columns) {
                    if (in_array($table, ['bk_businesses','bk_branches'], true)
                        || isset($columns['business_id']) || isset($columns['branch_id'])) {
                        $allowedTables[$table] = $columns;
                    }
                }

                $businessBranchRows = $payload['tables']['bk_branches'] ?? [];
                if (!is_array($businessBranchRows)) throw new RuntimeException('Backup branch data is invalid.');

                $restored = 0;
                $skipped = 0;
                $db->begin_transaction();
                $db->query('SET FOREIGN_KEY_CHECKS=0');
                try {
                    foreach ($businessBranchRows as $branchRow) {
                        if (!is_array($branchRow)) { $skipped++; continue; }
                        if ((int)($branchRow['business_id'] ?? 0) !== $businessId
                            || (int)($branchRow['user_id'] ?? 0) !== $uid
                            || (int)($branchRow['id'] ?? 0) < 1) {
                            $skipped++;
                            continue;
                        }
                        $check = $db->prepare('SELECT business_id,user_id FROM bk_branches WHERE id=? LIMIT 1');
                        if (!$check) throw new RuntimeException('Could not validate restored branch.');
                        $branchKey = (int)$branchRow['id'];
                        $check->bind_param('i', $branchKey);
                        $check->execute();
                        $existing = $check->get_result()->fetch_assoc();
                        $check->close();
                        if ($existing && ((int)$existing['business_id'] !== $businessId || (int)$existing['user_id'] !== $uid)) {
                            throw new RuntimeException('A branch ID in this backup is already used by another company. Restore was stopped.');
                        }
                        if (isset($allowedTables['bk_branches'])) {
                            $addedBranch = bkcd_insert_ignore($db, 'bk_branches', $branchRow, $allowedTables['bk_branches']);
                            if ($addedBranch > 0) $restored += $addedBranch; else $skipped++;
                        }
                    }

                    $branchIdsNow = bkcd_branch_ids($db, $uid, $businessId);
                    $branchLookup = array_fill_keys($branchIdsNow, true);
                    foreach ($payload['tables'] as $table => $rows) {
                        $table = (string)$table;
                        if ($table === 'bk_businesses' || $table === 'bk_branches') continue;
                        if (!isset($allowedTables[$table]) || !is_array($rows)) {
                            $skipped += is_array($rows) ? count($rows) : 1;
                            continue;
                        }
                        $columns = $allowedTables[$table];
                        $hasBusiness = isset($columns['business_id']);
                        $hasBranch = isset($columns['branch_id']);
                        if (!$hasBusiness && !$hasBranch) {
                            $skipped += count($rows);
                            continue;
                        }
                        $indexResult = $db->query('SHOW INDEX FROM '.chr(96).$table.chr(96));
                        $hasUniqueIndex = false;
                        if ($indexResult) {
                            while ($index = $indexResult->fetch_assoc()) {
                                if ((int)$index['Non_unique'] === 0) { $hasUniqueIndex = true; break; }
                            }
                            $indexResult->free();
                        }
                        if (!$hasUniqueIndex) {
                            $skipped += count($rows);
                            continue;
                        }
                        foreach ($rows as $row) {
                            if (!is_array($row)) { $skipped++; continue; }
                            if ($hasBusiness && (int)($row['business_id'] ?? 0) !== $businessId) { $skipped++; continue; }
                            if (isset($columns['user_id']) && (int)($row['user_id'] ?? 0) !== $uid) { $skipped++; continue; }
                            if ($hasBranch && !isset($branchLookup[(int)($row['branch_id'] ?? 0)])) { $skipped++; continue; }
                            $safeRow = bkcd_safe_row($row, $columns);
                            $addedRow = bkcd_insert_ignore($db, $table, $safeRow, $columns);
                            if ($addedRow > 0) $restored += $addedRow; else $skipped++;
                        }
                    }
                    $db->query('SET FOREIGN_KEY_CHECKS=1');
                    $db->commit();
                } catch (Throwable $restoreError) {
                    $db->query('SET FOREIGN_KEY_CHECKS=1');
                    $db->rollback();
                    throw $restoreError;
                }
                $restoreSummary = 'Restore merge completed. '.$restored.' new records added; '.$skipped.' records skipped. Existing records were not overwritten or deleted.';
                $notice = 'Company backup restored.';
            } else {
                throw new RuntimeException('Choose Backup Data or Restore Data.');
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$mode = (string)($_GET['action'] ?? ($_POST['action'] ?? 'backup'));
if (!in_array($mode, ['backup','restore'], true)) $mode = 'backup';
$branchCount = 0;
if ($businessId > 0) {
    $stmt = $db->prepare('SELECT COUNT(*) AS n FROM bk_branches WHERE user_id=? AND business_id=?');
    $stmt->bind_param('ii', $uid, $businessId);
    $stmt->execute();
    $branchCount = (int)($stmt->get_result()->fetch_assoc()['n'] ?? 0);
    $stmt->close();
}
?><!doctype html>
<html lang="en">
<head>
<?php require_once __DIR__.'/includes/theme-runtime.php'; ?>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Company Data | BillKendra</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;background:#888!important;color:#102e49;font:12px Tahoma,"Segoe UI",Arial,sans-serif}
.bk-data-window{position:fixed;z-index:800;left:4px;top:94px;width:590px;height:520px;min-width:540px;min-height:430px;max-width:calc(100vw - 10px);max-height:calc(100dvh - 100px);display:flex;flex-direction:column;background:#c4dcf8;border:1px solid #638eb9;border-radius:5px;box-shadow:0 5px 18px #203b5550;overflow:auto;resize:both}
.bk-data-caption{height:40px;min-height:40px;padding:0 8px 0 12px;display:flex;align-items:center;justify-content:space-between;background:linear-gradient(#91cef7,#1769b8);border-bottom:1px solid #14599c;color:#fff;font-size:18px;cursor:move;user-select:none;touch-action:none}
.bk-data-window-tools{display:flex;gap:4px}
.bk-data-window-tools button,.bk-data-window-tools a{width:23px;height:22px;padding:0;display:grid;place-items:center;border:1px solid #b5d8f3;border-radius:3px;background:linear-gradient(#fff,#d5e9f9);color:#164b7b;font:13px Tahoma,Arial;text-decoration:none;cursor:pointer}
.bk-data-content{flex:1;min-height:0;overflow:auto;padding:12px;background:#c4dcf8}
.bk-data-tabs{display:flex;gap:4px;margin-bottom:10px}
.bk-data-tab{min-width:130px;padding:8px 12px;border:1px solid #8daecb;background:linear-gradient(#eff7ff,#c8def4);color:#173e63;font-weight:700;text-align:center;text-decoration:none}
.bk-data-tab.active{background:#fff;border-bottom-color:#fff}
.bk-data-panel{padding:12px;background:#d7e8f9;border:1px solid #92b5d5}
.bk-data-panel h2{margin:0 0 8px;font-size:16px;color:#173e63}
.bk-data-panel p{margin:0 0 12px;line-height:1.5;color:#29465e}
.bk-data-field{display:grid;grid-template-columns:125px minmax(0,1fr);align-items:center;gap:8px;margin:9px 0}
.bk-data-field label{font-weight:700}
.bk-data-field select,.bk-data-field input[type=file]{width:100%;min-width:0;min-height:32px;padding:5px 7px;border:1px solid #8fb2d1;background:#fff;color:#111;font:12px Tahoma,Arial}
.bk-data-button{min-width:125px;min-height:42px;padding:7px 12px;display:inline-flex;align-items:center;justify-content:center;gap:7px;border:1px solid #82a9cb;border-radius:3px;background:linear-gradient(#fff,#c6def5);color:#153d62;font:700 12px Tahoma,Arial;cursor:pointer}
.bk-data-button:hover{background:#eaf5ff}
.bk-data-alert{margin:0 0 10px;padding:8px 10px;background:#fff1ed;border:1px solid #e0b1a6;color:#8a2f25}
.bk-data-alert.ok{background:#eff9ee;border-color:#a8d3a1;color:#276b2e}
.bk-data-note{margin-top:10px;padding:8px 10px;background:#edf6ff;border:1px solid #a8c4de;color:#2c4d69;line-height:1.45}
.bk-data-window.maximized{left:4px!important;top:94px!important;width:calc(100vw - 8px)!important;height:calc(100dvh - 100px)!important;max-width:none!important;max-height:none!important;resize:none}
.bk-data-window.minimized{height:40px!important;min-height:40px!important;resize:none;overflow:hidden}
.bk-data-window.minimized .bk-data-content,.bk-data-window.minimized .bk-data-footer{display:none}
.bk-data-restore{display:none;position:fixed;left:8px;bottom:8px;z-index:9000;padding:9px 14px;border:1px solid #6e9bc3;border-radius:4px;background:#c4dcf8;color:#173f68;font:700 12px Tahoma,Arial;cursor:pointer}
.bk-data-window.minimized~.bk-data-restore{display:block}
.bk-data-footer{min-height:22px;padding:3px 7px;background:linear-gradient(#4e9bd8,#1766b2);color:#fff;font-size:10px}
@media(max-width:760px){
 .bk-data-window{left:0;top:94px;width:100vw;height:calc(100dvh - 94px);min-width:0;min-height:0;max-width:100vw;max-height:none;border:0;border-radius:0;resize:none}
 .bk-data-field{grid-template-columns:1fr;gap:5px}
 .bk-data-tabs{flex-wrap:wrap}.bk-data-tab{flex:1}
 .bk-data-button{width:100%}
}
/* Company Data topbar: visible above side launcher and data window. */
body{padding-top:48px!important}
.top{position:fixed!important;top:0!important;left:264px!important;right:0!important;z-index:20000!important;height:48px;min-height:48px;display:flex;align-items:center;padding:0 18px;background:#cfe7f4;border-bottom:1px solid #9fc5da;font:12px Tahoma,"Segoe UI",Arial,sans-serif}
.top .logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.top .logo b{color:#176b4b}
.top .right{margin-left:auto}.top .right a{color:#17384a;text-decoration:none;font-weight:700}
@media(max-width:820px){.top{left:0!important;right:0!important;height:48px;min-height:48px;padding:0 12px}}
</style>
</head>
<body>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<form id="bkDataWindow" class="bk-data-window" method="post" enctype="multipart/form-data">
 <div class="bk-data-caption" id="bkDataCaption">
  <span>Company Data - <?= $mode==='restore'?'Restore Data':'Backup Data' ?></span>
  <div class="bk-data-window-tools">
   <button type="button" id="bkDataMin" aria-label="Minimize">−</button>
   <button type="button" id="bkDataMax" aria-label="Maximize">□</button>
   <a href="/workspace.php" aria-label="Close">×</a>
  </div>
 </div>
 <div class="bk-data-content">
  <div class="bk-data-tabs">
   <a class="bk-data-tab <?=$mode==='backup'?'active':''?>" href="/company-data.php?action=backup">Backup Data</a>
   <a class="bk-data-tab <?=$mode==='restore'?'active':''?>" href="/company-data.php?action=restore">Restore Data</a>
  </div>
  <?php if($error!==''):?><div class="bk-data-alert"><?=bk_e($error)?></div><?php endif;?>
  <?php if($notice!==''):?><div class="bk-data-alert ok"><?=bk_e($notice)?> <?=bk_e($restoreSummary)?></div><?php endif;?>
  <div class="bk-data-panel">
   <?php if($mode==='backup'):?>
    <h2>Backup Company Data</h2>
    <p>Download a JSON backup containing this company's business profile, branches and company-linked records.</p>
    <div class="bk-data-field"><label for="bkBackupBusiness">Company</label><select id="bkBackupBusiness" name="business_id" required><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=(int)$b['id']===$businessId?'selected':''?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div>
    <div class="bk-data-field"><label>Included data</label><span>Company profile · <?=$branchCount?> branches · linked records across company modules</span></div>
    <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
    <input type="hidden" name="action" value="backup">
    <button class="bk-data-button" type="submit"><i class="bi bi-cloud-download"></i> Download Backup</button>
    <div class="bk-data-note">Keep the downloaded JSON file in a safe place. A backup contains company and transaction information. Do not share it publicly.</div>
   <?php else:?>
    <h2>Restore Company Data</h2>
    <p>Merge a previous backup into the same company. Missing records are added; existing records are kept and are not overwritten or deleted.</p>
    <div class="bk-data-field"><label for="bkRestoreBusiness">Company</label><select id="bkRestoreBusiness" name="business_id" required><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=(int)$b['id']===$businessId?'selected':''?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div>
    <div class="bk-data-field"><label for="bkBackupFile">Backup JSON</label><input id="bkBackupFile" type="file" name="backup_file" accept=".json,application/json" required></div>
    <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
    <input type="hidden" name="action" value="restore">
    <button class="bk-data-button" type="submit" onclick="return confirm('Restore this backup into the selected company? Existing records will be kept.');"><i class="bi bi-cloud-upload"></i> Restore Backup</button>
    <div class="bk-data-note">Restore is allowed only for the same signed-in account and company ID. The restore operation does not delete existing rows. Make a fresh backup before restoring.</div>
   <?php endif;?>
  </div>
 </div>
 <div class="bk-data-footer">Status</div>
</form>
<button type="button" class="bk-data-restore" id="bkDataRestoreWindow">Restore Data Window</button>
<script>
(function(){
 const win=document.getElementById('bkDataWindow'),bar=document.getElementById('bkDataCaption');
 document.getElementById('bkDataMin').addEventListener('click',()=>win.classList.add('minimized'));
 document.getElementById('bkDataRestoreWindow').addEventListener('click',()=>win.classList.remove('minimized'));
 document.getElementById('bkDataMax').addEventListener('click',()=>win.classList.toggle('maximized'));
 let drag=null;
 bar.addEventListener('pointerdown',e=>{if(e.target.closest('a,button')||innerWidth<=760||win.classList.contains('maximized'))return;const r=win.getBoundingClientRect();drag={x:e.clientX-r.left,y:e.clientY-r.top};bar.setPointerCapture(e.pointerId);});
 bar.addEventListener('pointermove',e=>{if(!drag)return;win.style.left=Math.max(0,Math.min(innerWidth-win.offsetWidth,e.clientX-drag.x))+'px';win.style.top=Math.max(94,Math.min(innerHeight-80,e.clientY-drag.y))+'px';});
 bar.addEventListener('pointerup',()=>drag=null);bar.addEventListener('pointercancel',()=>drag=null);
 bar.addEventListener('dblclick',e=>{if(!e.target.closest('a,button'))win.classList.toggle('maximized');});
})();
</script>
<script src="/assets/js/mobile-nav.js?v=1" defer></script>
</body></html>
