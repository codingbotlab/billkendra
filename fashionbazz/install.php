<?php
require_once __DIR__.'/includes/bootstrap.php';
$db=fb_db();
$schema=[
"CREATE TABLE IF NOT EXISTS fb_admins (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,password_hash VARCHAR(255) NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS fb_products (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(190) NOT NULL,sku VARCHAR(80) DEFAULT NULL,category VARCHAR(100) DEFAULT NULL,description TEXT,price DECIMAL(10,2) NOT NULL DEFAULT 0,mrp DECIMAL(10,2) NOT NULL DEFAULT 0,cost_price DECIMAL(10,2) NOT NULL DEFAULT 0,stock INT NOT NULL DEFAULT 0,sizes VARCHAR(255) DEFAULT NULL,colors VARCHAR(255) DEFAULT NULL,image_url VARCHAR(500) DEFAULT NULL,status ENUM('active','inactive') NOT NULL DEFAULT 'active',created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS fb_orders (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,order_no VARCHAR(40) NOT NULL UNIQUE,customer_name VARCHAR(150) NOT NULL,phone VARCHAR(25) NOT NULL,email VARCHAR(190) DEFAULT NULL,address TEXT NOT NULL,city VARCHAR(100) NOT NULL,state VARCHAR(100) NOT NULL,pincode VARCHAR(10) NOT NULL,subtotal DECIMAL(10,2) NOT NULL,shipping_charge DECIMAL(10,2) NOT NULL DEFAULT 0,total DECIMAL(10,2) NOT NULL,payment_method ENUM('online','cod') NOT NULL DEFAULT 'cod',payment_status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',order_status ENUM('new','confirmed','packing','shipped','delivered','cancelled','returned') NOT NULL DEFAULT 'new',courier VARCHAR(80) DEFAULT NULL,awb VARCHAR(100) DEFAULT NULL,shipping_label TEXT,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(order_status),INDEX(payment_status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS fb_order_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,order_id BIGINT UNSIGNED NOT NULL,product_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(190) NOT NULL,sku VARCHAR(80) DEFAULT NULL,size VARCHAR(40) DEFAULT NULL,color VARCHAR(40) DEFAULT NULL,qty INT NOT NULL,unit_price DECIMAL(10,2) NOT NULL,cost_price DECIMAL(10,2) NOT NULL,FOREIGN KEY(order_id) REFERENCES fb_orders(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS fb_settings (setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS fb_pod_settings (setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS fb_pod_products (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,provider VARCHAR(30) NOT NULL DEFAULT 'printify',provider_product_id VARCHAR(100) DEFAULT NULL,provider_variant_id VARCHAR(100) DEFAULT NULL,title VARCHAR(190) NOT NULL,description TEXT,category VARCHAR(100) DEFAULT NULL,image_url VARCHAR(500) DEFAULT NULL,retail_price DECIMAL(10,2) NOT NULL DEFAULT 0,base_cost DECIMAL(10,2) DEFAULT NULL,currency CHAR(3) NOT NULL DEFAULT 'USD',status ENUM('draft','active','inactive') NOT NULL DEFAULT 'draft',created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(status),INDEX(provider_product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
"CREATE TABLE IF NOT EXISTS fb_pod_orders (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,order_no VARCHAR(40) NOT NULL UNIQUE,customer_name VARCHAR(150) NOT NULL,email VARCHAR(190) NOT NULL,phone VARCHAR(40) NOT NULL,address TEXT NOT NULL,city VARCHAR(100) NOT NULL,region VARCHAR(100) NOT NULL,postal_code VARCHAR(30) NOT NULL,country VARCHAR(100) NOT NULL,currency CHAR(3) NOT NULL DEFAULT 'USD',product_subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,items_json LONGTEXT NOT NULL,status VARCHAR(40) NOT NULL DEFAULT 'quote_pending',payment_status VARCHAR(40) NOT NULL DEFAULT 'not_started',created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(status),INDEX(payment_status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach($schema as $sql){if(!$db->query($sql)){http_response_code(500);exit('Database setup error: '.fb_e($db->error));}}
$brandColumn=$db->query("SHOW COLUMNS FROM fb_products LIKE 'brand'");
$productMigrations=[
 'stock_type'=>"ALTER TABLE fb_products ADD COLUMN stock_type ENUM('new','new_surplus','mangal_bazaar') NOT NULL DEFAULT 'new_surplus' AFTER brand",
 'product_condition'=>"ALTER TABLE fb_products ADD COLUMN product_condition ENUM('unused','used','defective') NOT NULL DEFAULT 'unused' AFTER stock_type",
 'purchase_record'=>"ALTER TABLE fb_products ADD COLUMN purchase_record ENUM('available','not_available') NOT NULL DEFAULT 'not_available' AFTER product_condition"
];
foreach($productMigrations as $column=>$sql){$exists=$db->query("SHOW COLUMNS FROM fb_products LIKE '".$db->real_escape_string($column)."'");if($exists&&$exists->num_rows===0&&!$db->query($sql)){http_response_code(500);exit('Product schema update failed: '.fb_e($db->error));}}
$db->query("ALTER TABLE fb_products MODIFY cost_price DECIMAL(10,2) NULL DEFAULT NULL");
if($brandColumn && $brandColumn->num_rows===0 && !$db->query("ALTER TABLE fb_products ADD COLUMN brand VARCHAR(120) DEFAULT NULL AFTER category")){
 http_response_code(500);exit('Product brand field update failed: '.fb_e($db->error));
}
$orderCols=['razorpay_order_id'=>"ALTER TABLE fb_orders ADD COLUMN razorpay_order_id VARCHAR(80) DEFAULT NULL AFTER payment_status"];
foreach($orderCols as $col=>$sql){$exists=$db->query("SHOW COLUMNS FROM fb_orders LIKE '".$db->real_escape_string($col)."'");if($exists&&$exists->num_rows===0&&!$db->query($sql)){http_response_code(500);exit('Order schema update failed: '.fb_e($db->error));}}
$trackCol=$db->query("SHOW COLUMNS FROM fb_orders LIKE 'tracking_url'");
if($trackCol&&$trackCol->num_rows===0&&!$db->query("ALTER TABLE fb_orders ADD COLUMN tracking_url VARCHAR(500) DEFAULT NULL AFTER awb")){http_response_code(500);exit('Tracking schema update failed: '.fb_e($db->error));}
$col=$db->query("SHOW COLUMNS FROM fb_orders LIKE 'shiprocket_order_id'");if($col&&$col->num_rows===0&&!$db->query("ALTER TABLE fb_orders ADD COLUMN shiprocket_order_id VARCHAR(80) DEFAULT NULL")){http_response_code(500);exit('Shipping schema update failed: '.fb_e($db->error));}
$col=$db->query("SHOW COLUMNS FROM fb_orders LIKE 'shiprocket_shipment_id'");if($col&&$col->num_rows===0&&!$db->query("ALTER TABLE fb_orders ADD COLUMN shiprocket_shipment_id VARCHAR(80) DEFAULT NULL")){http_response_code(500);exit('Shipping schema update failed: '.fb_e($db->error));}
$col=$db->query("SHOW COLUMNS FROM fb_orders LIKE 'tracking_status'");if($col&&$col->num_rows===0&&!$db->query("ALTER TABLE fb_orders ADD COLUMN tracking_status VARCHAR(120) DEFAULT NULL")){http_response_code(500);exit('Shipping schema update failed: '.fb_e($db->error));}

// POD import metadata migrations (safe to run more than once).
$podMigrations = [
 'provider_shop_id' => "ALTER TABLE fb_pod_products ADD COLUMN provider_shop_id VARCHAR(40) DEFAULT NULL AFTER provider",
 'provider_price' => "ALTER TABLE fb_pod_products ADD COLUMN provider_price INT DEFAULT NULL AFTER base_cost",
 'variants_json' => "ALTER TABLE fb_pod_products ADD COLUMN variants_json LONGTEXT DEFAULT NULL AFTER provider_variant_id",
 'provider_data' => "ALTER TABLE fb_pod_products ADD COLUMN provider_data LONGTEXT DEFAULT NULL AFTER variants_json"
];
foreach ($podMigrations as $column => $sql) {
 $exists = $db->query("SHOW COLUMNS FROM fb_pod_products LIKE '".$db->real_escape_string($column)."'");
 if ($exists && $exists->num_rows === 0 && !$db->query($sql)) {
  http_response_code(500); exit('POD schema update failed: '.fb_e($db->error));
 }
}

$count=(int)$db->query('SELECT COUNT(*) c FROM fb_admins')->fetch_assoc()['c'];
$msg='';
if($_SERVER['REQUEST_METHOD']==='POST' && $count===0){
 if(!fb_check_csrf()) $msg='Security token expired. Refresh and try again.';
 else {
  $name=trim((string)($_POST['name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$pass=(string)($_POST['password']??'');
  if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<10) $msg='Name, valid email and password (minimum 10 characters) are required.';
  else {$hash=password_hash($pass,PASSWORD_DEFAULT);$s=$db->prepare('INSERT INTO fb_admins(name,email,password_hash) VALUES(?,?,?)');$s->bind_param('sss',$name,$email,$hash);if($s->execute()){$msg='Admin created. Open the Admin Panel and sign in.';$count=1;}else $msg='Could not create admin: '.fb_e($s->error);}
 }
}
?><!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fashion Baaz Setup</title><style>body{font:16px system-ui;background:#f5f3ef;margin:0;padding:24px;color:#24211e}.card{max-width:480px;margin:8vh auto;background:white;padding:28px;border-radius:18px;box-shadow:0 12px 40px #0001}input,button{box-sizing:border-box;width:100%;padding:13px;margin:7px 0;border:1px solid #ddd;border-radius:9px;font:inherit}button{background:#24211e;color:white;border:0;cursor:pointer}.note{color:#666;font-size:14px}</style><div class="card"><h1>Fashion Baaz</h1><p>Initial store setup</p><?php if($msg):?><p><?=fb_e($msg)?></p><?php endif;?><?php if($count===0):?><form method="post"><input type="hidden" name="csrf" value="<?=fb_e(fb_csrf())?>"><label>Admin name</label><input name="name" required><label>Admin email</label><input type="email" name="email" required><label>Password (minimum 10 characters)</label><input type="password" name="password" minlength="10" required><button>Create Store Admin</button></form><?php else:?><p>Store tables are ready and the admin account has been created.</p><a href="<?=fb_base('admin/')?>">Open Admin Panel</a><?php endif;?><p class="note">After setup, remove or rename install.php for security.</p></div></html>