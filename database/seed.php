<?php
// สร้างข้อมูลตัวอย่าง: เปิด http://localhost/ecommerce/database/seed.php แล้ว "ลบไฟล์นี้ทิ้งหลังใช้งาน"
require_once __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = db();
if ($pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0 && !isset($_GET['force'])) {
    exit("มีข้อมูลอยู่แล้ว (ข้ามการสร้าง). หากต้องการเพิ่มซ้ำให้ใช้ ?force=1");
}
$pdo->beginTransaction();
$accounts = [
  ['super_admin', 'Super Admin', 'superadmin@shop.test', 'Super@1234'],
  ['admin', 'Admin ร้านค้า', 'admin@shop.test', 'Admin@1234'],
  ['staff', 'Staff จัดส่ง', 'staff@shop.test', 'Staff@1234'],
  ['customer', 'สมชาย ลูกค้า', 'customer@shop.test', 'Customer@1234'],
];
$ins = $pdo->prepare("INSERT IGNORE INTO users (role, full_name, email, password_hash) VALUES (?,?,?,?)");
foreach ($accounts as [$r, $n, $e, $p]) $ins->execute([$r, $n, $e, password_hash($p, PASSWORD_DEFAULT)]);
$pdo->exec("INSERT IGNORE INTO carts (user_id) SELECT id FROM users WHERE role='customer'");

$cats = [['อุปกรณ์อิเล็กทรอนิกส์','electronics'],['แฟชั่น','fashion'],['บ้านและสวน','home-garden'],['กีฬาและสุขภาพ','sports-health']];
$ci = $pdo->prepare("INSERT IGNORE INTO categories (name, slug, sort_order) VALUES (?,?,?)");
foreach ($cats as $i => [$n, $s]) $ci->execute([$n, $s, $i]);
$catId = fn($slug) => $pdo->query("SELECT id FROM categories WHERE slug=" . $pdo->quote($slug))->fetchColumn();

$prods = [ // sku, ชื่อ, หมวด, ราคา, ราคาลด, สต็อก, แนะนำ
  ['EL-001','หูฟังบลูทูธไร้สาย','electronics',1290,990,25,1],
  ['EL-002','พาวเวอร์แบงก์ 20,000 mAh','electronics',890,null,40,1],
  ['EL-003','เมาส์ไร้สาย Ergonomic','electronics',590,490,3,0],
  ['FS-001','เสื้อยืดคอตตอน Premium','fashion',350,null,60,1],
  ['FS-002','กระเป๋าเป้ใส่โน้ตบุ๊ก','fashion',1190,890,15,0],
  ['HG-001','แก้วเก็บอุณหภูมิ 500 ml','home-garden',420,350,0,0],
  ['SP-001','เสื่อโยคะกันลื่น','sports-health',550,null,30,1],
  ['SP-002','ดัมเบลปรับน้ำหนักได้','sports-health',1890,1590,8,1],
];
$pi = $pdo->prepare("INSERT IGNORE INTO products (sku,name,description,category_id,price,sale_price,stock,min_stock,is_featured) VALUES (?,?,?,?,?,?,?,5,?)");
foreach ($prods as [$sku,$n,$c,$pr,$sale,$st,$f]) $pi->execute([$sku,$n,"รายละเอียดสินค้า $n (ข้อมูลตัวอย่าง)",$catId($c),$pr,$sale,$st,$f]);

$pdo->exec("INSERT IGNORE INTO coupons (code,description,discount_type,discount_value,min_order,max_uses,start_date,end_date)
            VALUES ('WELCOME10','ส่วนลด 10% สำหรับลูกค้าใหม่','percent',10,500,100,NOW(),DATE_ADD(NOW(),INTERVAL 1 YEAR))");
$pdo->commit();
echo "สร้างข้อมูลตัวอย่างสำเร็จ\n\nsuperadmin@shop.test / Super@1234\nadmin@shop.test / Admin@1234\nstaff@shop.test / Staff@1234\ncustomer@shop.test / Customer@1234\n\nคูปองทดสอบ: WELCOME10\n\n*** กรุณาลบไฟล์ database/seed.php หลังใช้งาน ***";
