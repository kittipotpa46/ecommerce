<?php
// การกระทำของลูกค้า: ยกเลิกคำสั่งซื้อ / ยืนยันรับสินค้า / แนบสลิป
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$user = require_login(); $pdo = db();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('frontend/orders.php');
csrf_verify();
$no = $_POST['order_no'] ?? '';
$st = $pdo->prepare("SELECT * FROM orders WHERE order_no=? AND user_id=?"); $st->execute([$no, $user['id']]); $o = $st->fetch();
if (!$o) { flash('danger', 'ไม่พบคำสั่งซื้อ'); redirect('frontend/orders.php'); }
$back = 'frontend/order_detail.php?no=' . urlencode($no);
$action = $_POST['action'] ?? '';
try {
    if ($action === 'cancel') {
        $allowed = array_map('trim', explode(',', get_setting('cancel_allowed_status', 'pending_payment,pending_verify')));
        if (!in_array($o['status'], $allowed, true)) throw new RuntimeException('คำสั่งซื้อนี้ไม่สามารถยกเลิกได้แล้ว');
        change_order_status($pdo, (int)$o['id'], 'cancelled', 'ลูกค้ายกเลิกคำสั่งซื้อ' . (trim($_POST['reason'] ?? '') ? ': ' . mb_substr(trim($_POST['reason']), 0, 150) : ''), $user);
        flash('success', 'ยกเลิกคำสั่งซื้อแล้ว และคืนสต็อกเรียบร้อย');
    } elseif ($action === 'received') {
        if ($o['status'] !== 'shipped') throw new RuntimeException('ยังไม่สามารถยืนยันรับสินค้าได้');
        change_order_status($pdo, (int)$o['id'], 'delivered', 'ลูกค้ายืนยันการได้รับสินค้า', $user);
        flash('success', 'ขอบคุณที่ใช้บริการ ยืนยันการรับสินค้าเรียบร้อยแล้ว');
    } elseif ($action === 'upload_slip') {
        if ($o['payment_method'] === 'cod' || $o['status'] !== 'pending_payment') throw new RuntimeException('คำสั่งซื้อนี้ไม่สามารถแนบหลักฐานการชำระเงินได้');
        $ts = strtotime(str_replace('T', ' ', (string)($_POST['paid_at'] ?? '')));
        if (!$ts || $ts > time() + 3600) throw new RuntimeException('กรุณาระบุวันและเวลาที่โอนให้ถูกต้อง');
        if (($_FILES['slip']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new RuntimeException('กรุณาเลือกรูปสลิป');
        $path = save_image($_FILES['slip'], 'slips');
        $old = $pdo->prepare("SELECT slip_image FROM payments WHERE order_id=?"); $old->execute([$o['id']]); $oldSlip = $old->fetchColumn();
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE payments SET slip_image=?, paid_at=?, status='verifying', reject_reason=NULL WHERE order_id=?")->execute([$path, date('Y-m-d H:i:s', $ts), $o['id']]);
            change_order_status($pdo, (int)$o['id'], 'pending_verify', 'แนบหลักฐานการชำระเงิน', $user);
            notify_admins($pdo, 'มีหลักฐานการชำระเงินใหม่', $o['order_no'] . ' ยอด ' . money($o['total']), 'admin/order_detail.php?id=' . $o['id']);
            $pdo->commit();
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); remove_upload($path); throw $ex; }
        remove_upload($oldSlip ?: null);
        flash('success', 'ส่งหลักฐานการชำระเงินแล้ว รอเจ้าหน้าที่ตรวจสอบ');
    }
} catch (RuntimeException $ex) { flash('danger', $ex->getMessage()); }
redirect($back);
