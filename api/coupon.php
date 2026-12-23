<?php
require_once __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
function out(array $d, int $code = 200) { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['ok' => false, 'message' => 'Method not allowed'], 405);
csrf_verify();
$u = current_user();
if (!$u) out(['ok' => false, 'message' => 'กรุณาเข้าสู่ระบบ', 'redirect' => url('frontend/login.php')], 401);

$action = $_POST['action'] ?? '';
if ($action === 'remove') { unset($_SESSION['coupon_code']); out(['ok' => true, 'message' => 'ยกเลิกคูปองแล้ว', 'discount' => 0]); }
if ($action === 'apply') {
    $pdo = db();
    $subtotal = round(array_sum(array_column(cart_detail($pdo, (int)$u['id']), 'line')), 2);
    $r = coupon_check($pdo, (string)($_POST['code'] ?? ''), $subtotal, (int)$u['id']);
    if (!$r['ok']) out(['ok' => false, 'message' => $r['message']], 422);
    $_SESSION['coupon_code'] = $r['coupon']['code'];
    out(['ok' => true, 'message' => 'ใช้คูปอง ' . $r['coupon']['code'] . ' สำเร็จ', 'code' => $r['coupon']['code'], 'discount' => $r['discount']]);
}
out(['ok' => false, 'message' => 'Unknown action'], 400);
