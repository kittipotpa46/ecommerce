<?php
// ตัวจัดการการกระทำฝั่งหลังบ้านทั้งหมดของคำสั่งซื้อ (POST เท่านั้น)
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$me = require_role(...STAFF_ROLES); $pdo = db();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('admin/orders.php');
csrf_verify();
$back = $_POST['back'] ?? 'admin/orders.php';
if (!preg_match('#^admin/[a-z_]+\.php(\?[A-Za-z0-9_=&%\-]*)?$#', $back)) $back = 'admin/orders.php';

$orderId = (int)($_POST['order_id'] ?? 0); $action = $_POST['action'] ?? '';
$st = $pdo->prepare("SELECT * FROM orders WHERE id=?"); $st->execute([$orderId]); $o = $st->fetch();
if (!$o) { flash('danger', 'ไม่พบคำสั่งซื้อ'); redirect('admin/orders.php'); }
if (!can_manage_order($me, $o)) { http_response_code(403); exit('403 — คำสั่งซื้อนี้ไม่ได้ถูกมอบหมายให้คุณ'); }

try {
    switch ($action) {
        case 'set_status':
            $new = $_POST['status'] ?? '';
            if (!in_array($new, order_next_statuses($o, $me['role']), true)) throw new RuntimeException('ไม่สามารถเปลี่ยนเป็นสถานะนี้ได้');
            change_order_status($pdo, $orderId, $new, trim($_POST['note'] ?? '') ?: null, $me);
            flash('success', 'เปลี่ยนสถานะเป็น “' . order_status_map()[$new][0] . '” แล้ว');
            break;
        case 'pay_approve':
        case 'pay_reject':
            $pid = (int)($_POST['payment_id'] ?? 0);
            $chk = $pdo->prepare("SELECT 1 FROM payments WHERE id=? AND order_id=?"); $chk->execute([$pid, $orderId]);
            if (!$chk->fetch()) throw new RuntimeException('ไม่พบรายการชำระเงิน');
            verify_payment($pdo, $pid, $action === 'pay_approve', $_POST['reason'] ?? null, $me);
            flash('success', $action === 'pay_approve' ? 'ยืนยันการชำระเงินแล้ว' : 'ปฏิเสธหลักฐานการชำระเงินแล้ว');
            break;
        case 'shipping_save':
            $carrier = trim($_POST['carrier'] ?? ''); $track = trim($_POST['tracking_no'] ?? '');
            if (mb_strlen($carrier) > 100 || mb_strlen($track) > 100) throw new RuntimeException('ข้อมูลยาวเกินไป');
            $pdo->prepare("UPDATE shipping SET carrier=?, tracking_no=? WHERE order_id=?")->execute([$carrier ?: null, $track ?: null, $orderId]);
            flash('success', 'บันทึกข้อมูลการจัดส่งแล้ว');
            break;
        case 'assign':
            if (!in_array($me['role'], ['super_admin', 'admin'], true)) throw new RuntimeException('เฉพาะผู้ดูแลระบบเท่านั้นที่มอบหมายงานได้');
            $sid = (int)($_POST['staff_id'] ?? 0) ?: null;
            if ($sid) { $c = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='staff' AND status='active'"); $c->execute([$sid]); if (!$c->fetch()) throw new RuntimeException('เจ้าหน้าที่ไม่ถูกต้อง'); }
            $pdo->prepare("UPDATE orders SET assigned_staff_id=? WHERE id=?")->execute([$sid, $orderId]);
            if ($sid) $pdo->prepare("INSERT INTO notifications (user_id, title, message, link) VALUES (?,?,?,?)")->execute([$sid, 'มีงานใหม่ที่ได้รับมอบหมาย', $o['order_no'], 'admin/order_detail.php?id=' . $orderId]);
            flash('success', $sid ? 'มอบหมายงานแล้ว' : 'ยกเลิกการมอบหมายแล้ว');
            break;
        default: throw new RuntimeException('คำสั่งไม่ถูกต้อง');
    }
} catch (RuntimeException $ex) { flash('danger', $ex->getMessage()); }
redirect($back);
