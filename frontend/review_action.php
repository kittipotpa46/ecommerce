<?php
// ลูกค้ารีวิวสินค้า: เฉพาะคำสั่งซื้อที่ "จัดส่งสำเร็จ" และเป็นสินค้าที่ซื้อจริง รีวิวได้ 1 ครั้งต่อสินค้าต่อคำสั่งซื้อ
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login(); $pdo = db();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('frontend/orders.php');
csrf_verify();
$no = $_POST['order_no'] ?? ''; $pid = (int)($_POST['product_id'] ?? 0); $rating = (int)($_POST['rating'] ?? 0); $comment = mb_substr(trim($_POST['comment'] ?? ''), 0, 1000);
$back = 'frontend/order_detail.php?no=' . urlencode($no);
$st = $pdo->prepare("SELECT id, status FROM orders WHERE order_no=? AND user_id=?"); $st->execute([$no, $user['id']]); $o = $st->fetch();
try {
    if (!$o) throw new RuntimeException('ไม่พบคำสั่งซื้อ');
    if ($o['status'] !== 'delivered') throw new RuntimeException('รีวิวได้หลังจากได้รับสินค้าแล้วเท่านั้น');
    $has = $pdo->prepare("SELECT 1 FROM order_items WHERE order_id=? AND product_id=?"); $has->execute([$o['id'], $pid]);
    if (!$has->fetch()) throw new RuntimeException('ไม่พบสินค้านี้ในคำสั่งซื้อ');
    if ($rating < 1 || $rating > 5) throw new RuntimeException('กรุณาให้คะแนน 1–5 ดาว');
    $dup = $pdo->prepare("SELECT 1 FROM product_reviews WHERE order_id=? AND product_id=? AND user_id=?"); $dup->execute([$o['id'], $pid, $user['id']]);
    if ($dup->fetch()) throw new RuntimeException('คุณรีวิวสินค้านี้ในคำสั่งซื้อนี้แล้ว');
    $img = save_image($_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'reviews');
    $pdo->prepare("INSERT INTO product_reviews (product_id, user_id, order_id, rating, comment, image) VALUES (?,?,?,?,?,?)")->execute([$pid, $user['id'], $o['id'], $rating, $comment ?: null, $img]);
    flash('success', 'ขอบคุณสำหรับรีวิว');
} catch (RuntimeException $ex) { flash('danger', $ex->getMessage()); }
redirect($back);
