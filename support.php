<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();
require_once __DIR__.'/includes/subscriptions.php';
require_once __DIR__.'/includes/support.php';
require_once __DIR__.'/includes/manual-content.php';

$db=bk_db();
bk_subscription_schema($db);
bk_support_schema($db);
$uid=(int)$user['id'];
$sub=bk_subscription_current($db,$uid);
$planCode=strtolower((string)($sub['plan_code']??'free'));
$planName=(string)($sub['plan_name']??'Free');
$priority=bk_support_priority($planCode);
$priorityCode=(string)$priority['code'];
$notice='';$error='';
$cleanText=static fn($value): string=>bk_e($value);
$priorityText=bk_support_priority_label((string)$priority['code']);
$aiConfigured=(defined('BK_OPENAI_API_KEY')&&trim((string)BK_OPENAI_API_KEY)!=='')||trim((string)(getenv('OPENAI_API_KEY')?:($_SERVER['OPENAI_API_KEY']??$_ENV['OPENAI_API_KEY']??'')))!=='';

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!bk_verify_csrf())$error='Session expired. Refresh the page and try again.';
    else{
        $action=(string)($_POST['action']??'');
        if($action==='submit_support'||$action==='submit_feedback'){
            $type=$action==='submit_feedback'?'feedback':'support';
            $subject=trim((string)($_POST['subject']??''));
            $message=trim((string)($_POST['message']??''));
            $category=trim((string)($_POST['category']??'general'));
            $rating=$type==='feedback'?max(1,min(5,(int)($_POST['rating']??5))):0;
            $allowedSupport=['general','billing','technical','purchase','inventory','sales','reports','account','other'];
            $allowedFeedback=['suggestion','bug_report','compliment','other'];
            $allowed=$type==='feedback'?$allowedFeedback:$allowedSupport;
            $uploadCheck=$type==='support'?bk_support_validate_uploads($_FILES['attachments']??[]):['items'=>[],'error'=>null];
            if(!in_array($category,$allowed,true))$error='Please choose a valid category.';
            elseif($uploadCheck['error'])$error=(string)$uploadCheck['error'];
            elseif($subject===''||mb_strlen($subject)>180)$error='Please enter a subject (maximum 180 characters).';
            elseif($message===''||mb_strlen($message)>5000)$error='Please enter details (maximum 5,000 characters).';
            else{
                $rate=$db->prepare("SELECT COUNT(*) AS n FROM bk_support_tickets WHERE user_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 DAY)");
                $rateCount=0;
                if($rate){$rate->bind_param('i',$uid);$rate->execute();$rateCount=(int)($rate->get_result()->fetch_assoc()['n']??0);$rate->close();}
                if($rateCount>=15)$error='You have reached the daily request limit. Please continue in one of your existing tickets.';
                else{
                    $ratingValue=$rating>0?$rating:null;
                    $ticket=$db->prepare("INSERT INTO bk_support_tickets (user_id,request_type,category,subject,plan_code,priority,status,rating) VALUES (?,?,?,?,?,?,'open',?)");
                    if(!$ticket)$error='Support is temporarily unavailable. Please retry.';
                    else{
                        $ticket->bind_param('isssssi',$uid,$type,$category,$subject,$planCode,$priorityCode,$ratingValue);
                        if($ticket->execute()){
                            $ticketId=(int)$ticket->insert_id;$ticket->close();
                            $senderName=(string)($user['name']??'Customer');
                            $msg=$db->prepare("INSERT INTO bk_support_messages (ticket_id,sender_type,sender_user_id,sender_name,message) VALUES (?,'customer',?,?,?)");
                            if($msg){$msg->bind_param('iiss',$ticketId,$uid,$senderName,$message);if($msg->execute()){$messageId=(int)$msg->insert_id;if($type==='support'){$attachmentWarning=bk_support_save_attachments($db,$ticketId,$messageId,$uid,$uploadCheck['items']);if($attachmentWarning)$_SESSION['bk_support_attachment_notice']=$attachmentWarning;}bk_support_notify_admin($db,$ticketId,$messageId);}$msg->close();}
                            $redirectTab=$type==='feedback'?'feedback':'my-requests';
                            $sentType=$type==='feedback'?'feedback':'ticket';
                            $targetPage=$type==='feedback'?'feedback.php':'my-requests.php';
                            bk_redirect('/'.$targetPage.'?sent='.$sentType);
                        }else{$ticket->close();$error='Your request could not be saved. Please try again.';}
                    }
                }
            }
        }elseif($action==='customer_reply'){
            $ticketId=(int)($_POST['ticket_id']??0);
            $message=trim((string)($_POST['message']??''));
            $uploadCheck=bk_support_validate_uploads($_FILES['attachments']??[]);
            $check=$db->prepare("SELECT id,status FROM bk_support_tickets WHERE id=? AND user_id=? LIMIT 1");
            if(!$check)$error='Could not open this support request.';
            else{
                $check->bind_param('ii',$ticketId,$uid);$check->execute();$ticketRow=$check->get_result()->fetch_assoc();$check->close();
                if(!$ticketRow)$error='Support request not found.';
                elseif(in_array((string)$ticketRow['status'],['resolved','closed'],true))$error='This request is closed. Please create a new request for another issue.';
                elseif($message===''||mb_strlen($message)>5000)$error='Reply must be between 1 and 5,000 characters.';
                elseif($uploadCheck['error'])$error=(string)$uploadCheck['error'];
                else{
                    $senderName=(string)($user['name']??'Customer');
                    $msg=$db->prepare("INSERT INTO bk_support_messages (ticket_id,sender_type,sender_user_id,sender_name,message) VALUES (?,'customer',?,?,?)");
                    if($msg){$msg->bind_param('iiss',$ticketId,$uid,$senderName,$message);if($msg->execute()){$messageId=(int)$msg->insert_id;$attachmentWarning=bk_support_save_attachments($db,$ticketId,$messageId,$uid,$uploadCheck['items']);if($attachmentWarning)$_SESSION['bk_support_attachment_notice']=$attachmentWarning;bk_support_notify_admin($db,$ticketId,$messageId);}$msg->close();}
                    $up=$db->prepare("UPDATE bk_support_tickets SET status='open',updated_at=NOW() WHERE id=? AND user_id=?");
                    if($up){$up->bind_param('ii',$ticketId,$uid);$up->execute();$up->close();}
                    bk_redirect('/my-requests.php?replied=1');
                }
            }
        }
    }
}
if(isset($_GET['sent'])){
    $notice=($_GET['sent']==='feedback')?'Thank you. Your feedback has been received.':'Your support request has been received. You can track replies below.';
}
if(isset($_GET['replied']))$notice='Your reply was added to the support conversation.';
if(!empty($_SESSION['bk_support_attachment_notice'])){$notice=trim($notice.' '.(string)$_SESSION['bk_support_attachment_notice']);unset($_SESSION['bk_support_attachment_notice']);}
$activeTab=(string)($_POST['tab']??$_GET['tab']??'assistant');
$validTabs=['assistant','manual','new-ticket','my-requests','feedback'];
if(!in_array($activeTab,$validTabs,true))$activeTab='assistant';
if($activeTab==='my-requests')bk_support_mark_read($db,$uid);
$bkSupportUnreadCount=bk_support_unread_count($db,$uid);

$tickets=[];
$list=$db->prepare("SELECT id,request_type,category,subject,priority,status,rating,created_at,updated_at FROM bk_support_tickets WHERE user_id=? ORDER BY updated_at DESC,id DESC LIMIT 30");
if($list){$list->bind_param('i',$uid);$list->execute();$rr=$list->get_result();while($row=$rr->fetch_assoc())$tickets[]=$row;$list->close();}
$statusLabel=static fn($status)=>match((string)$status){'in_progress'=>'In progress','waiting_user'=>'Waiting for you','resolved'=>'Resolved','closed'=>'Closed',default=>'Open'};
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php';?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Help & Support | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link rel="stylesheet" href="/assets/css/responsive.css?v=3"><style>
*{box-sizing:border-box}body{margin:0;background:var(--bk-page,#f3f6f3);color:var(--bk-text,#26372d);font:13px system-ui,Arial}.page{max-width:1450px;margin:auto;padding:22px 16px 45px}.head{display:flex;align-items:flex-start;justify-content:space-between;gap:15px;flex-wrap:wrap;margin-bottom:16px}.head h1{font-size:25px;margin:0 0 5px}.muted{color:#78867d}.layout{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(330px,.9fr);gap:14px;align-items:start}.card{background:var(--bk-surface,#fff);border:1px solid #dfe7e1;border-radius:10px;padding:17px;margin-bottom:14px;min-width:0}.card h2{font-size:15px;margin:0 0 10px}.plan-strip{display:flex;align-items:center;gap:10px;background:#f2f7f2;border:1px solid #e1ebe2;padding:11px 13px;border-radius:8px;margin-bottom:14px}.plan-strip strong{font-size:13px}.pill{display:inline-block;border-radius:30px;padding:5px 9px;font-size:10px;font-weight:800;background:#edf3ee;color:#526357}.pill.priority{background:#fff4d8;color:#8c5b0d}.pill.high{background:#fcebea;color:#9b3a32}.pill.ok{background:#e8f5e9;color:#247045}.tab-count{display:inline-flex;align-items:center;justify-content:center;min-width:17px;height:17px;border-radius:20px;background:#c33e35;color:#fff;font-size:10px;padding:0 5px}.field{display:grid;gap:5px;margin:10px 0}.field label{font-size:11px;font-weight:750;color:#526157}.field input,.field select,.field textarea{width:100%;border:1px solid #dbe5dc;border-radius:6px;background:#fff;color:#24372b;font:inherit;padding:10px}.field textarea{min-height:110px;resize:vertical}.btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:6px;background:#176b4b;color:#fff;text-decoration:none;font:700 12px system-ui;padding:10px 14px;cursor:pointer}.btn.light{background:#edf4ee;color:#286442;border:1px solid #dbe8dc}.notice,.error{padding:11px 13px;border-radius:7px;margin-bottom:13px}.notice{background:#eaf5eb;color:#23633f}.error{background:#fff0ef;color:#9b3831}.chatbox{height:360px;overflow:auto;border:1px solid #e4ebe4;border-radius:8px;padding:11px;background:#fbfcfb;display:flex;flex-direction:column;gap:10px}.bubble{max-width:94%;padding:10px 12px;border-radius:9px;line-height:1.55;white-space:pre-wrap;overflow-wrap:anywhere}.bubble.bot{background:#eef5ef;border:1px solid #dfebdf;align-self:flex-start}.bubble.user{background:#1b694b;color:#fff;align-self:flex-end}.bubble a{color:#146443;font-weight:750}.chat-form{display:flex;gap:8px;margin-top:9px}.chat-form input{flex:1;min-width:0;padding:11px;border:1px solid #dce5dd;border-radius:6px}.quick{display:flex;gap:6px;flex-wrap:wrap;margin:9px 0}.quick button{border:1px solid #dce6dd;background:#fff;color:#42634d;border-radius:20px;padding:7px 9px;font-size:10px;cursor:pointer}.ticket{border-top:1px solid #edf1ed;padding:13px 0}.ticket:first-child{border-top:0}.ticket-head{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.ticket-title{font-weight:800}.ticket-meta{font-size:10px;color:#7a877e;margin-top:4px}.messages{display:grid;gap:7px;margin:10px 0}.attachment-link{margin-top:7px;font-size:11px;overflow-wrap:anywhere}.attachment-link a{color:#176b4b;font-weight:750}.message{padding:9px 11px;border-radius:7px;background:#f5f7f5;white-space:pre-wrap;overflow-wrap:anywhere}.message.admin{background:#edf5ef;border-left:3px solid #3d865d}.message small{display:block;color:#7b887f;margin-bottom:4px;font-size:10px}.safety{font-size:10px;line-height:1.5;color:#748178;margin-top:9px}.rating{max-width:130px}
.support-tabs{display:flex;gap:7px;overflow-x:auto;padding:4px 2px 10px;margin:0 0 12px;scrollbar-width:thin}
<?php if(defined('BK_SUPPORT_STANDALONE_PAGE')): ?>.support-tabs{display:none}.support-panels>.tab-pane:not(.active){display:none!important}.support-panels>.tab-pane.active{display:block!important}<?php endif; ?>
.support-tab{display:inline-flex;align-items:center;justify-content:center;gap:7px;flex:0 0 auto;border:1px solid #dce6dd;background:var(--bk-surface,#fff);color:#52665a;border-radius:7px;padding:11px 14px;font:750 12px system-ui;cursor:pointer;white-space:nowrap}
.support-tab.active{background:#176b4b;border-color:#176b4b;color:#fff;box-shadow:0 2px 5px #176b4b20}
.tab-pane{display:none}.tab-pane.active{display:block}
.tab-pane>.card{margin-bottom:0}
.manual-index{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 15px}
.manual-index a{font-size:11px;text-decoration:none;color:#276547;background:#eef5ef;border:1px solid #dfeae0;border-radius:5px;padding:6px 9px}
.manual-article{border:1px solid #e5ece5;border-radius:8px;padding:14px;margin:10px 0;scroll-margin-top:12px}
.manual-article h3{font-size:14px;margin:0 0 6px}
.manual-article p{margin:4px 0 10px;color:#748178}
.manual-article ol{margin:0;padding-left:21px}
.manual-article li{padding:0 0 7px 3px;line-height:1.55}
.manual-empty{display:none;padding:20px;text-align:center;color:#7b887e}
@media(max-width:900px){.layout{grid-template-columns:1fr}.head h1{font-size:21px}}@media(max-width:520px){.page{padding:14px 10px 35px}.card{padding:13px}.chatbox{height:310px}.chat-form{flex-wrap:wrap}.chat-form .btn{width:100%}}
</style></head><body><?php require __DIR__.'/includes/main-nav.php';?><main class="page">
<div class="head"><div><h1><i class="bi bi-headset"></i> <?=defined('BK_SUPPORT_STANDALONE_PAGE')?match($activeTab){'assistant'=>'Help Assistant','new-ticket'=>'New Ticket','my-requests'=>'My Requests','feedback'=>'Feedback',default=>'Help &amp; Support'}:'Help &amp; Support'?></h1><div class="muted"><?=defined('BK_SUPPORT_STANDALONE_PAGE')?'BillKendra support page':'Ask the Help Assistant, read the manual, send feedback or contact the support team.'?></div></div><a class="btn light" href="/user-manual.php" style="color:#fff;background:#176b4b;border-color:#176b4b"><i class="bi bi-book"></i>&nbsp; Open User Manual</a></div>
<?php if($notice):?><div class="notice"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="error"><?=bk_e($error)?></div><?php endif;?>
<div class="plan-strip"><i class="bi bi-shield-check" style="font-size:19px;color:#28734b"></i><div><strong><?=bk_e($planName)?> plan · <?=bk_e($priorityText)?> support</strong><div class="muted">Support tickets and feedback are available on every plan. Our support team will send the first reply within 24–48 hours. Requests are prioritised according to your current plan.</div></div><span class="pill <?=$priority['code']==='high'?'high':($priority['code']==='priority'?'priority':'')?>"><?=bk_e($priorityText)?></span></div>
<nav class="support-tabs" role="tablist" aria-label="Help and support sections">
<button type="button" class="support-tab" data-tab="assistant" role="tab" aria-controls="panel-assistant"> <i class="bi bi-chat-dots"></i> Help Assistant</button>
<button type="button" class="support-tab" data-tab="manual" role="tab" aria-controls="panel-manual"><i class="bi bi-book"></i> User Manual</button>
<button type="button" class="support-tab" data-tab="new-ticket" role="tab" aria-controls="panel-new-ticket"><i class="bi bi-plus-circle"></i> New Ticket</button>
<button type="button" class="support-tab" data-tab="my-requests" role="tab" aria-controls="panel-my-requests"><i class="bi bi-inbox"></i> My Requests <?php if($bkSupportUnreadCount>0):?><span class="tab-count" id="supportUnreadBadge"><?=$bkSupportUnreadCount?></span><?php endif;?></button>
<button type="button" class="support-tab" data-tab="feedback" role="tab" aria-controls="panel-feedback"><i class="bi bi-chat-heart"></i> Feedback</button>
</nav>
<div class="support-panels">
<div class="tab-pane" id="panel-assistant" data-pane="assistant" role="tabpanel"><section class="card"><h2><i class="bi bi-chat-square-text"></i> BillKendra Help Assistant</h2><p class="muted" style="margin:0 0 10px"><?= $aiConfigured?'AI answer mode is configured. Answers are grounded in the current BillKendra manual.':'Manual-based help is active. It searches the current User Manual; an AI API key can be configured privately by the account owner for conversational answers.' ?></p>
<div class="quick"><button type="button" data-question="How do I add a purchase invoice?">Add purchase</button><button type="button" data-question="How do I import products from Excel or CSV?">Excel / CSV import</button><button type="button" data-question="Why is my barcode not finding the product?">Barcode issue</button><button type="button" data-question="How do I print my bill?">Print bill</button></div>
<div class="chatbox" id="assistantChat" aria-live="polite"><div class="bubble bot">Namaste! BillKendra ke baare mein apna sawal poochhiye. Main User Manual se relevant steps dhoondhkar bataunga. Agar manual mein jawab nahi mila, to Support Ticket bhejne ka option hai.</div></div>
<form class="chat-form" id="assistantForm"><input id="assistantQuestion" maxlength="600" autocomplete="off" placeholder="Apna sawal likhein… e.g. purchase import kaise karun?" required><button class="btn" type="submit"><i class="bi bi-send"></i>&nbsp; Ask</button></form>
<div class="safety">Assistant ko password, OTP, API key, card/UPI details ya private account information mat bhejein. Chat is help-only; it cannot directly change your bills or account.</div>
</section></div>
<div class="tab-pane" id="panel-manual" data-pane="manual" role="tabpanel"><section class="card manual-card">
<h2><i class="bi bi-book"></i> BillKendra User Manual</h2>
<p class="muted">Search a topic or choose a section below. The manual is the same guide used by the Help Assistant.</p>
<div class="field"><label for="supportManualSearch">Search manual</label><input id="supportManualSearch" type="search" placeholder="Search purchase, billing, barcode, reports…"></div>
<div class="manual-index"><?php foreach($sections as $section):?><a href="#manual-<?=bk_e($section['id'])?>"><?=bk_e($section['title'])?></a><?php endforeach;?></div>
<div id="supportManualContent">
<?php foreach($sections as $section):?><article class="manual-article" id="manual-<?=bk_e($section['id'])?>" data-search="<?=bk_e(strtolower($section['title'].' '.$section['intro'].' '.implode(' ',$section['steps'])))?>">
<h3><?=bk_e($section['title'])?></h3><p><?=bk_e($section['intro'])?></p><ol><?php foreach($section['steps'] as $step):?><li><?=bk_e($step)?></li><?php endforeach;?></ol>
<?php if($section['id']==='getting-started'):?><div class="tip">Recommended order: Business Setup → Branch → Supplier and Customer Masters → Purchase → Inventory → POS Billing → Reports.</div><?php elseif($section['id']==='printing'):?><div class="tip">Tip: A4 Half Paper is an A5 portrait preset. For thermal printers, select the matching 80mm or 58mm preset and also verify the printer driver settings.</div><?php endif;?></article><?php endforeach;?>
<div class="manual-empty" id="supportManualEmpty">No matching manual topics found.</div>
</div><a class="btn light" href="/user-manual.php" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i>&nbsp; Open full manual page</a>
</section></div>
<div class="tab-pane" id="panel-new-ticket" data-pane="new-ticket" role="tabpanel"><section class="card"><h2><i class="bi bi-life-preserver"></i> Create a support ticket</h2><p class="muted">For account, billing, stock, purchase, sales or technical issues. Replies appear in My Requests.</p>
<form method="post" enctype="multipart/form-data" id="supportTicketForm"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="submit_support"><input type="hidden" name="tab" value="new-ticket">
<div class="field"><label>Issue category</label><select name="category" id="ticketCategory" required><option value="general">General question</option><option value="billing">Plan or billing</option><option value="technical">Technical problem</option><option value="purchase">Purchase / import</option><option value="inventory">Products / inventory</option><option value="sales">POS / sales invoice</option><option value="reports">Reports</option><option value="account">Login / account</option><option value="other">Other</option></select></div>
<div class="field"><label>Subject</label><input id="ticketSubject" name="subject" maxlength="180" required placeholder="e.g. Product import is not completing"></div>
<div class="field"><label>Describe the issue</label><textarea id="ticketMessage" name="message" maxlength="5000" required placeholder="What were you doing, what happened, and what did you expect?"></textarea></div>
<div class="field"><label>Attach screenshots or files (optional)</label><input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.csv"><small class="muted">Up to 3 files · 5 MB each · JPG, PNG, WEBP, PDF, TXT or CSV.</small></div>
<button class="btn" type="submit">Send support request</button></form>
</section></div>
<div class="tab-pane" id="panel-my-requests" data-pane="my-requests" role="tabpanel"><section class="card" id="my-requests"><h2><i class="bi bi-inbox"></i> My Requests &amp; Feedback</h2>
<?php if(!$tickets):?><p class="muted">No requests yet. Your support conversations will appear here.</p><?php else:foreach($tickets as $t):?>
<div class="ticket"><div class="ticket-head"><div><div class="ticket-title">#<?= (int)$t['id']?> · <?=bk_e($t['subject'])?></div><div class="ticket-meta"><?= $t['request_type']==='feedback'?'Feedback':'Support request' ?> · <?=bk_e(ucwords(str_replace('_',' ',$t['category'])))?> · <?=bk_e(date('d M Y, h:i A',strtotime($t['created_at'])))?></div></div><div><span class="pill <?=in_array($t['status'],['resolved','closed'],true)?'ok':''?>"><?=bk_e($statusLabel($t['status']))?></span> <span class="pill"><?=bk_e(bk_support_priority_label($t['priority']))?></span></div></div>
<div class="messages">
<?php $m=$db->prepare("SELECT id,sender_type,sender_name,message,created_at FROM bk_support_messages WHERE ticket_id=? ORDER BY id ASC");if($m):$tid=(int)$t['id'];$m->bind_param('i',$tid);$m->execute();$mm=$m->get_result();while($msg=$mm->fetch_assoc()):?><div class="message <?=$msg['sender_type']==='admin'?'admin':''?>"><small><?=bk_e($msg['sender_type']==='admin'?'BillKendra Support':$msg['sender_name'])?> · <?=bk_e(date('d M Y, h:i A',strtotime($msg['created_at'])))?></small><?=nl2br(bk_e($msg['message']))?><?php $attachmentQuery=$db->prepare("SELECT id,original_name,size_bytes FROM bk_support_attachments WHERE message_id=? ORDER BY id ASC");if($attachmentQuery){$messageId=(int)$msg['id'];$attachmentQuery->bind_param('i',$messageId);$attachmentQuery->execute();$attachmentRows=$attachmentQuery->get_result();while($attachment=$attachmentRows->fetch_assoc()):?><div class="attachment-link"><i class="bi bi-paperclip"></i> <a href="/support-attachment.php?id=<?=(int)$attachment['id']?>"><?=bk_e($attachment['original_name'])?></a> <small>(<?=number_format(((int)$attachment['size_bytes'])/1024,0)?> KB)</small></div><?php endwhile;$attachmentQuery->close();}?></div><?php endwhile;$m->close();endif;?>
</div>
<?php if(!in_array($t['status'],['resolved','closed'],true)):?><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="customer_reply"><input type="hidden" name="tab" value="my-requests"><input type="hidden" name="ticket_id" value="<?=(int)$t['id']?>"><div class="field"><label>Add a reply</label><textarea name="message" maxlength="5000" rows="2" required placeholder="Continue this conversation…"></textarea></div><div class="field"><label>Attach files (optional)</label><input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.csv"><small class="muted">Up to 3 files · 5 MB each.</small></div><button class="btn light" type="submit">Send reply</button></form><?php endif;?>
</div>
<?php endforeach;endif;?>
</section><section class="card"><h2><i class="bi bi-info-circle"></i> What each plan receives</h2><div class="ticket"><strong>Free</strong><div class="muted">User Manual, Help Assistant, support tickets and standard queue.</div></div><div class="ticket"><strong>Pro</strong><div class="muted">Everything in Free, with priority ticket queue.</div></div><div class="ticket"><strong>Business</strong><div class="muted">Everything in Pro, with highest-priority ticket queue.</div></div><p class="safety">The first reply will be sent within 24–48 hours for all plans. Your plan determines the priority in the support queue.</p></section></div>
<div class="tab-pane" id="panel-feedback" data-pane="feedback" role="tabpanel"><section class="card"><h2><i class="bi bi-chat-heart"></i> Share feedback</h2><p class="muted">Suggest an improvement, report a bug or tell us what is working well.</p>
<form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="submit_feedback"><input type="hidden" name="tab" value="feedback">
<div class="field"><label>Feedback type</label><select name="category" required><option value="suggestion">Feature suggestion</option><option value="bug_report">Report a bug</option><option value="compliment">What you like</option><option value="other">Other feedback</option></select></div>
<div class="field"><label>Rating</label><select class="rating" name="rating"><option value="5">★★★★★ · Excellent</option><option value="4">★★★★ · Good</option><option value="3">★★★ · Average</option><option value="2">★★ · Needs improvement</option><option value="1">★ · Poor</option></select></div>
<div class="field"><label>Subject</label><input name="subject" maxlength="180" required placeholder="Give your feedback a title"></div>
<div class="field"><label>Your feedback</label><textarea name="message" maxlength="5000" required placeholder="Tell us what you think…"></textarea></div>
<button class="btn light" type="submit">Send feedback</button></form></section></div>
</div></main>
<script>
(function(){
 const chat=document.getElementById('assistantChat'),form=document.getElementById('assistantForm'),input=document.getElementById('assistantQuestion');
 if(!chat||!form||!input)return;
 const csrf=<?=json_encode(bk_csrf_token())?>;
 function addBubble(text,kind){const el=document.createElement('div');el.className='bubble '+kind;el.textContent=text;chat.appendChild(el);chat.scrollTop=chat.scrollHeight;return el;}
 function addSources(node,sources){if(!Array.isArray(sources)||!sources.length)return;const wrap=document.createElement('div');wrap.className='safety';wrap.textContent='Manual reference: ';sources.forEach(function(source,index){if(index)wrap.append(' · ');const link=document.createElement('a');link.href='/user-manual.php#'+encodeURIComponent(source.id);link.textContent=source.title;wrap.appendChild(link);});node.appendChild(wrap);}
 function openTicketFromAssistant(question,answer){
   const subject=document.getElementById('ticketSubject');
   const message=document.getElementById('ticketMessage');
   const category=document.getElementById('ticketCategory');
   if(subject)subject.value=('Help needed: '+question).slice(0,180);
   if(message)message.value='My question: '+question+'\n\nHelp Assistant response:\n'+String(answer||'No answer was returned.');
   if(category){
     const q=question.toLowerCase();
     category.value=(/purchase|supplier|import|खरीद/.test(q))?'purchase':(/barcode|product|stock|inventory/.test(q))?'inventory':(/plan|billing|payment|subscription/.test(q))?'billing':(/sales|bill|invoice|print/.test(q))?'sales':(/login|account|password/.test(q))?'account':(/report/.test(q))?'reports':'technical';
   }
   selectTab('new-ticket',true);
   const formBox=document.getElementById('panel-new-ticket');
   if(formBox)formBox.scrollIntoView({behavior:'smooth',block:'start'});
 }
 async function ask(question){question=String(question||'').trim();if(!question)return;addBubble(question,'user');input.value='';input.disabled=true;const pending=addBubble('Searching the BillKendra User Manual…','bot');try{const response=await fetch('/support-assistant.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({question:question,csrf:csrf})});const data=await response.json();pending.remove();if(!response.ok||!data.ok)throw new Error(data.error||'Could not get an answer.');const answer=addBubble(data.answer,'bot');addSources(answer,data.sources);const createTicket=document.createElement('button');createTicket.type='button';createTicket.className='btn light';createTicket.style.marginTop='8px';createTicket.textContent='Still need help? Create a support ticket';createTicket.addEventListener('click',function(){openTicketFromAssistant(question,data.answer);});answer.appendChild(createTicket);const mode=document.createElement('div');mode.className='safety';mode.textContent=data.mode==='ai'?'AI-assisted answer based on the User Manual.':(data.ai_configured?'AI service was unavailable, so this answer was taken from the User Manual.':'Manual-based answer. An optional AI service can be configured privately by the account owner.');answer.appendChild(mode);}catch(error){pending.textContent=(error&&error.message?error.message:'Help assistant is unavailable.');const createTicket=document.createElement('button');createTicket.type='button';createTicket.className='btn light';createTicket.style.marginTop='8px';createTicket.textContent='Create a support ticket with my question';createTicket.addEventListener('click',function(){openTicketFromAssistant(question,error&&error.message?error.message:'Help Assistant was unavailable.');});pending.appendChild(createTicket);}finally{input.disabled=false;input.focus();}}
 form.addEventListener('submit',function(e){e.preventDefault();ask(input.value);});
 document.querySelectorAll('[data-question]').forEach(function(button){button.addEventListener('click',function(){ask(button.dataset.question);});});

 const initialTab=<?=json_encode($activeTab)?>;
 const tabButtons=[...document.querySelectorAll('.support-tab')];
 const panes=[...document.querySelectorAll('.tab-pane')];
 function selectTab(name,updateAddress){
   if(!panes.some(function(pane){return pane.dataset.pane===name;}))name='assistant';
   tabButtons.forEach(function(button){const active=button.dataset.tab===name;button.classList.toggle('active',active);button.setAttribute('aria-selected',active?'true':'false');button.tabIndex=active?0:-1;});
   panes.forEach(function(pane){const active=pane.dataset.pane===name;pane.classList.toggle('active',active);pane.hidden=!active;});
   if(updateAddress){const url=new URL(window.location.href);url.searchParams.set('tab',name);history.replaceState(null,'',url.toString());}
   if(name==='my-requests'){
     fetch('/support-mark-read.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body:'csrf_token='+encodeURIComponent(csrf)})
       .then(function(response){return response.json();})
       .then(function(data){if(data&&data.ok){document.querySelectorAll('#supportUnreadBadge,.bk-support-unread').forEach(function(node){node.remove();});}})
       .catch(function(){});
   }
 }
 tabButtons.forEach(function(button){button.addEventListener('click',function(){selectTab(button.dataset.tab,true);});});
 selectTab(initialTab,false);

 const manualSearch=document.getElementById('supportManualSearch');
 const manualSections=[...document.querySelectorAll('.manual-article')];
 const manualEmpty=document.getElementById('supportManualEmpty');
 if(manualSearch){manualSearch.addEventListener('input',function(){const q=manualSearch.value.trim().toLowerCase();let count=0;manualSections.forEach(function(section){const show=!q||section.dataset.search.includes(q);section.hidden=!show;if(show)count++;});if(manualEmpty)manualEmpty.style.display=count?'none':'block';});}
})();
</script><script src="/assets/js/mobile-nav.js?v=1" defer></script><script src="/assets/js/mobile-cards.js?v=1" defer></script></body></html>
