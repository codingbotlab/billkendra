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
$mysqli->query("CREATE TABLE IF NOT EXISTS companies (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  company_name VARCHAR(180) NOT NULL,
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
  KEY idx_companies_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$userId = (int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Backfill the first Company for older accounts created before the Company module existed.
    $exists = $mysqli->prepare('SELECT id FROM companies WHERE user_id=? ORDER BY id LIMIT 1');
    $exists->bind_param('i', $userId);
    $exists->execute();
    if (!$exists->get_result()->fetch_assoc()) {
        $companyName = trim((string)($_SESSION['business_name'] ?? 'My Business'));
        $contact = trim((string)($_SESSION['user_name'] ?? ''));
        $phone = $gstin = $address = $city = $state = $email = '';
        try {
            $profile = $mysqli->prepare('SELECT u.business_name,u.email,bp.phone,bp.gstin,bp.address,bp.city,bp.state FROM users u LEFT JOIN business_profiles bp ON bp.user_id=u.id WHERE u.id=? LIMIT 1');
            $profile->bind_param('i', $userId);
            $profile->execute();
            $data = $profile->get_result()->fetch_assoc();
            if ($data) {
                $companyName = trim((string)$data['business_name']) ?: $companyName;
                $email = (string)$data['email'];
                $phone = (string)($data['phone'] ?? '');
                $gstin = (string)($data['gstin'] ?? '');
                $address = (string)($data['address'] ?? '');
                $city = (string)($data['city'] ?? '');
                $state = (string)($data['state'] ?? '');
            }
        } catch (Throwable $ignored) {}
        if ($companyName !== '') {
            $create = $mysqli->prepare('INSERT INTO companies(user_id,company_name,contact_person,mobile,email,gstin,address,city,state) VALUES(?,?,?,?,?,?,?,?,?)');
            $create->bind_param('issssssss', $userId, $companyName, $contact, $phone, $email, $gstin, $address, $city, $state);
            $create->execute();
        }
    }
    $stmt = $mysqli->prepare('SELECT id, company_name AS name, contact_person AS contact, mobile AS phone, email, gstin, address, city, state FROM companies WHERE user_id=? ORDER BY id DESC');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = [];
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $rows[] = $row;
    echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'companies'=>$rows], JSON_UNESCAPED_UNICODE);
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
    $id = (int)($payload['id'] ?? 0);
    $check = $mysqli->prepare('SELECT (SELECT COUNT(*) FROM suppliers WHERE company_id=? AND user_id=?) + (SELECT COUNT(*) FROM purchases WHERE company_id=? AND user_id=?) + (SELECT COUNT(*) FROM products WHERE company_id=? AND user_id=?) + (SELECT COUNT(*) FROM customers WHERE company_id=? AND user_id=?) + (SELECT COUNT(*) FROM invoices WHERE company_id=? AND user_id=?) + (SELECT COUNT(*) FROM expenses WHERE company_id=? AND user_id=?) + (SELECT COUNT(*) FROM parked_bills WHERE company_id=? AND user_id=?) + (SELECT COUNT(*) FROM sales_returns WHERE company_id=? AND user_id=?) + (SELECT COUNT(*) FROM invoice_payments WHERE company_id=? AND user_id=?) + (SELECT COUNT(*) FROM supplier_payments WHERE company_id=? AND user_id=?) AS linked');
    $check->bind_param('iiiiiiiiiiiiiiiiiiii', $id, $userId, $id, $userId, $id, $userId, $id, $userId, $id, $userId, $id, $userId, $id, $userId, $id, $userId, $id, $userId, $id, $userId);
    $check->execute();
    if ((int)$check->get_result()->fetch_assoc()['linked'] > 0) { http_response_code(409); echo json_encode(['ok'=>false,'message'=>'Is company mein records maujood hain. Pehle records ko manage karein; data safety ke liye company delete nahi ki ja sakti.']); exit; }
    $stmt = $mysqli->prepare('DELETE FROM companies WHERE id=? AND user_id=?');
    $stmt->bind_param('ii', $id, $userId);
    $stmt->execute();
    echo json_encode(['ok'=>true]);
    exit;
}
$id = (int)($payload['id'] ?? 0);
$name = trim((string)($payload['name'] ?? ''));
if ($name === '') {
    http_response_code(422);
    echo json_encode(['ok'=>false,'message'=>'Company name is required.']);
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
    $stmt = $mysqli->prepare('UPDATE companies SET company_name=?, contact_person=?, mobile=?, email=?, gstin=?, address=?, city=?, state=? WHERE id=? AND user_id=?');
    $stmt->bind_param('ssssssssii', $name, $contact, $phone, $email, $gstin, $address, $city, $state, $id, $userId);
} else {
    $stmt = $mysqli->prepare('INSERT INTO companies (user_id, company_name, contact_person, mobile, email, gstin, address, city, state) VALUES (?,?,?,?,?,?,?,?,?)');
    $stmt->bind_param('issssssss', $userId, $name, $contact, $phone, $email, $gstin, $address, $city, $state);
}
$stmt->execute();
echo json_encode(['ok'=>true,'id'=>$id ?: (int)$mysqli->insert_id]);
