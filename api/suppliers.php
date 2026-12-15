<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!$database_available || !$mysqli) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']);
    exit;
}
require_login();
$mysqli->query("CREATE TABLE IF NOT EXISTS suppliers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  supplier_name VARCHAR(180) NOT NULL,
  contact_person VARCHAR(120) NOT NULL DEFAULT '',
  mobile VARCHAR(30) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  gstin VARCHAR(20) NOT NULL DEFAULT '',
  address TEXT NULL,
  city VARCHAR(100) NOT NULL DEFAULT '',
  state VARCHAR(100) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_suppliers_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
try{$mysqli->query("ALTER TABLE suppliers ADD COLUMN company_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER user_id");}catch(Throwable $e){}
$mysqli->query("UPDATE suppliers s JOIN (SELECT user_id,MIN(id) company_id FROM companies GROUP BY user_id) c ON c.user_id=s.user_id SET s.company_id=c.company_id WHERE s.company_id=0");
$userId = (int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $companyId=(int)($_GET['company_id']??0);
    $stmt = $mysqli->prepare('SELECT id, company_id, supplier_name AS name, contact_person AS contact, mobile AS phone, email, gstin, address, city, state FROM suppliers WHERE user_id=? AND company_id=? ORDER BY id DESC');
    $stmt->bind_param('ii', $userId, $companyId);
    $stmt->execute();
    $rows = [];
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $rows[] = $row;
    echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'suppliers'=>$rows], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);
    exit;
}
$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) $payload = [];
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
    http_response_code(419);
    echo json_encode(['ok'=>false,'message'=>'Session expired. Please refresh and try again.']);
    exit;
}
$action = (string)($payload['action'] ?? 'save');
if ($action === 'delete') {
    $id = (int)($payload['id'] ?? 0);$companyId=(int)($payload['company_id']??0);
    $linked=$mysqli->prepare('SELECT (SELECT COUNT(*) FROM purchases WHERE supplier_id=? AND user_id=? AND company_id=?) + (SELECT COUNT(*) FROM supplier_payments WHERE supplier_id=? AND user_id=? AND company_id=?) AS total');$linked->bind_param('iiiiii',$id,$userId,$companyId,$id,$userId,$companyId);$linked->execute();if((int)$linked->get_result()->fetch_assoc()['total']>0){http_response_code(409);echo json_encode(['ok'=>false,'message'=>'Is supplier ka purchase/payment history maujood hai. Pehle ledger records manage karein.']);exit;}
    $stmt = $mysqli->prepare('DELETE FROM suppliers WHERE id=? AND user_id=? AND company_id=?');
    $stmt->bind_param('iii', $id, $userId, $companyId);
    $stmt->execute();
    echo json_encode(['ok'=>true]);
    exit;
}
$id = (int)($payload['id'] ?? 0);
$companyId=(int)($payload['company_id']??0);$check=$mysqli->prepare('SELECT id FROM companies WHERE id=? AND user_id=?');$check->bind_param('ii',$companyId,$userId);$check->execute();if(!$check->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company first.']);exit;}
$name = trim((string)($payload['name'] ?? ''));
if ($name === '') {
    http_response_code(422);
    echo json_encode(['ok'=>false,'message'=>'Supplier name is required.']);
    exit;
}
$contact = trim((string)($payload['contact'] ?? ''));
$phone = trim((string)($payload['phone'] ?? ''));
$email = trim((string)($payload['email'] ?? ''));
$gstin = strtoupper(trim((string)($payload['gstin'] ?? '')));
$address = trim((string)($payload['address'] ?? ''));
$city = trim((string)($payload['city'] ?? ''));
$state = trim((string)($payload['state'] ?? ''));
if ($id > 0) {
    $current = $mysqli->prepare('SELECT company_id FROM suppliers WHERE id=? AND user_id=? LIMIT 1');
    $current->bind_param('ii', $id, $userId);
    $current->execute();
    $currentRow = $current->get_result()->fetch_assoc();
    if (!$currentRow) { http_response_code(404); echo json_encode(['ok'=>false,'message'=>'Supplier not found.']); exit; }
    $oldCompanyId = (int)$currentRow['company_id'];
    if ($oldCompanyId !== $companyId) {
        $history = $mysqli->prepare('SELECT COUNT(*) AS total FROM purchases WHERE supplier_id=? AND user_id=? AND company_id=?');
        $history->bind_param('iii', $id, $userId, $oldCompanyId);
        $history->execute();
        if ((int)$history->get_result()->fetch_assoc()['total'] > 0) {
            http_response_code(409);
            echo json_encode(['ok'=>false,'message'=>'Supplier ko doosri Company mein move nahi kar sakte kyunki purchase history linked hai.']);
            exit;
        }
    }
    $stmt = $mysqli->prepare('UPDATE suppliers SET company_id=?, supplier_name=?, contact_person=?, mobile=?, email=?, gstin=?, address=?, city=?, state=? WHERE id=? AND user_id=?');
    $stmt->bind_param('issssssssii', $companyId, $name, $contact, $phone, $email, $gstin, $address, $city, $state, $id, $userId);
} else {
    $stmt = $mysqli->prepare('INSERT INTO suppliers (user_id, company_id, supplier_name, contact_person, mobile, email, gstin, address, city, state) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $stmt->bind_param('iissssssss', $userId, $companyId, $name, $contact, $phone, $email, $gstin, $address, $city, $state);
}
$stmt->execute();
echo json_encode(['ok'=>true,'id'=>$id ?: (int)$mysqli->insert_id]);
