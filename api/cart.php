<?php
// API ตะกร้าสินค้า (โมดูล 4: เฉพาะ add — โมดูล 5 จะเพิ่ม update/remove)
require_once __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
function out(array $d, int $code = 200) { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['ok' => false, 'message' => 'Method not allowed'], 405);
csrf_verify();
$u = current_user();
if (!$u) out(['ok' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนเพิ่มสินค้าลงตะกร้า', 'redirect' => url('frontend/login.php')], 401);

$action = $_POST['action'] ?? '';
if ($action === 'add') {
    $pid = (int)($_POST['product_id'] ?? 0); $vid = (int)($_POST['variant_id'] ?? 0) ?: null; $qty = (int)($_POST['qty'] ?? 1);
    if ($qty < 1 || $qty > 99) out(['ok' => false, 'message' => 'จำนวนสินค้าไม่ถูกต้อง'], 422);
    $pdo = db();
    $p = $pdo->prepare("SELECT id, name, stock FROM products WHERE id=? AND status='active'"); $p->execute([$pid]); $prod = $p->fetch();
    if (!$prod) out(['ok' => false, 'message' => 'ไม่พบสินค้า หรือสินค้าปิดการขาย'], 404);

    $vc = $pdo->prepare("SELECT COUNT(*) FROM product_variants WHERE product_id=?"); $vc->execute([$pid]);
    if ((int)$vc->fetchColumn() > 0) {
        if (!$vid) out(['ok' => false, 'message' => 'กรุณาเลือกตัวเลือกสินค้า'], 422);
        $v = $pdo->prepare("SELECT stock FROM product_variants WHERE id=? AND product_id=?"); $v->execute([$vid, $pid]); $var = $v->fetch();
        if (!$var) out(['ok' => false, 'message' => 'ตัวเลือกสินค้าไม่ถูกต้อง'], 422);
        $avail = (int)$var['stock'];
    } else {
        if ($vid) out(['ok' => false, 'message' => 'ตัวเลือกสินค้าไม่ถูกต้อง'], 422);
        $avail = (int)$prod['stock'];
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT IGNORE INTO carts (user_id) VALUES (?)")->execute([$u['id']]);
        $c = $pdo->prepare("SELECT id FROM carts WHERE user_id=? FOR UPDATE"); $c->execute([$u['id']]); $cartId = (int)$c->fetchColumn();
        $ex = $pdo->prepare("SELECT id, quantity FROM cart_items WHERE cart_id=? AND product_id=? AND variant_id <=> ?");
        $ex->execute([$cartId, $pid, $vid]); $item = $ex->fetch();
        $have = $item ? (int)$item['quantity'] : 0;
        if ($have + $qty > $avail) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => "สต็อกไม่เพียงพอ (คงเหลือ $avail ชิ้น, อยู่ในตะกร้าแล้ว $have ชิ้น)"], 409);
        }
        if ($item) $pdo->prepare("UPDATE cart_items SET quantity=quantity+? WHERE id=?")->execute([$qty, $item['id']]);
        else $pdo->prepare("INSERT INTO cart_items (cart_id, product_id, variant_id, quantity) VALUES (?,?,?,?)")->execute([$cartId, $pid, $vid, $qty]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(['ok' => false, 'message' => APP_DEBUG ? $ex->getMessage() : 'เกิดข้อผิดพลาด กรุณาลองใหม่'], 500);
    }
    out(['ok' => true, 'message' => 'เพิ่ม “' . $prod['name'] . '” ลงตะกร้าแล้ว', 'cart_count' => cart_count(), 'redirect' => url('frontend/cart.php')]);
}
if ($action === 'update' || $action === 'remove') {
    $pdo = db(); $itemId = (int)($_POST['item_id'] ?? 0);
    $st = $pdo->prepare("SELECT ci.id, ci.product_id, ci.variant_id FROM cart_items ci JOIN carts c ON c.id=ci.cart_id WHERE ci.id=? AND c.user_id=?");
    $st->execute([$itemId, $u['id']]); $item = $st->fetch();
    if (!$item) out(['ok' => false, 'message' => 'ไม่พบรายการในตะกร้า'], 404);
    if ($action === 'remove') {
        $pdo->prepare("DELETE FROM cart_items WHERE id=?")->execute([$itemId]);
        out(['ok' => true, 'message' => 'ลบสินค้าออกจากตะกร้าแล้ว', 'cart_count' => cart_count()]);
    }
    $qty = (int)($_POST['qty'] ?? 0);
    if ($qty < 1 || $qty > 99) out(['ok' => false, 'message' => 'จำนวนสินค้าไม่ถูกต้อง'], 422);
    if ($item['variant_id']) { $a = $pdo->prepare("SELECT stock FROM product_variants WHERE id=?"); $a->execute([$item['variant_id']]); }
    else { $a = $pdo->prepare("SELECT stock FROM products WHERE id=?"); $a->execute([$item['product_id']]); }
    $avail = (int)$a->fetchColumn();
    if ($qty > $avail) out(['ok' => false, 'message' => "สต็อกไม่เพียงพอ (คงเหลือ $avail ชิ้น)"], 409);
    $pdo->prepare("UPDATE cart_items SET quantity=? WHERE id=?")->execute([$qty, $itemId]);
    out(['ok' => true, 'message' => 'อัปเดตจำนวนแล้ว', 'cart_count' => cart_count()]);
}
out(['ok' => false, 'message' => 'Unknown action'], 400);
