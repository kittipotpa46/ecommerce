<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$me = require_role(...STAFF_ROLES); $pdo = db();
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT o.*, u.full_name AS cust_name, u.email, u.phone AS cust_phone FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?"); $st->execute([$id]); $o = $st->fetch();
if (!$o) { flash('danger', 'ไม่พบคำสั่งซื้อ'); redirect('admin/orders.php'); }
if (!can_manage_order($me, $o)) { http_response_code(403); exit('403 — คำสั่งซื้อนี้ไม่ได้ถูกมอบหมายให้คุณ'); }
$run = function (string $sql) use ($pdo, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return $s; };
$items = $run("SELECT * FROM order_items WHERE order_id=?")->fetchAll();
$hist = $run("SELECT h.*, u.full_name FROM order_status_history h LEFT JOIN users u ON u.id=h.changed_by WHERE h.order_id=? ORDER BY h.id DESC")->fetchAll();
$pay = $run("SELECT * FROM payments WHERE order_id=?")->fetch();
$ship = $run("SELECT * FROM shipping WHERE order_id=?")->fetch();
$staffList = $pdo->query("SELECT id, full_name FROM users WHERE role='staff' AND status='active' ORDER BY full_name")->fetchAll();
$next = order_next_statuses($o, $me['role']);
$isAdmin = in_array($me['role'], ['super_admin', 'admin'], true);
$carriers = array_filter(array_map('trim', explode("\n", get_setting('carriers', "Kerry Express\nFlash Express\nไปรษณีย์ไทย\nJ&T Express"))));
$back = 'admin/order_detail.php?id=' . $id;
$payLabel = ['bank_transfer' => 'โอนเงินผ่านธนาคาร', 'promptpay' => 'PromptPay', 'cod' => 'เก็บเงินปลายทาง (COD)'];
$pageTitle = 'คำสั่งซื้อ ' . $o['order_no']; $activeMenu = 'orders';
require __DIR__ . '/../includes/admin_header.php';
$hid = fn(string $action) => csrf_field() . '<input type="hidden" name="order_id" value="' . $id . '"><input type="hidden" name="back" value="' . e($back) . '"><input type="hidden" name="action" value="' . $action . '">';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div><a href="<?= url('admin/orders.php') ?>" class="small"><i class="fa fa-arrow-left"></i> กลับรายการ</a> <h4 class="d-inline ms-2"><?= e($o['order_no']) ?></h4> <?= status_badge($o['status']) ?></div>
  <div class="d-flex gap-1 flex-wrap">
    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= url('admin/print.php?type=order&id=' . $id) ?>"><i class="fa fa-print me-1"></i>ใบสั่งซื้อ</a>
    <?php if ($pay && $pay['status'] === 'confirmed'): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= url('admin/print.php?type=receipt&id=' . $id) ?>"><i class="fa fa-print me-1"></i>ใบเสร็จรับเงิน</a><?php endif; ?>
    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= url('admin/print.php?type=label&id=' . $id) ?>"><i class="fa fa-print me-1"></i>ใบปะหน้าพัสดุ</a></div></div>

<div class="row g-3">
<div class="col-lg-8">
  <div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">รายการสินค้า</div><div class="table-responsive"><table class="table mb-0 align-middle">
    <thead class="table-light"><tr><th>สินค้า</th><th class="text-end">ราคา</th><th class="text-center">จำนวน</th><th class="text-end">รวม</th></tr></thead><tbody>
    <?php foreach ($items as $i): ?><tr><td><?= e($i['product_name']) ?><?= $i['variant_label'] ? '<div class="small text-secondary">' . e($i['variant_label']) . '</div>' : '' ?></td><td class="text-end"><?= money($i['unit_price']) ?></td><td class="text-center"><?= (int)$i['quantity'] ?></td><td class="text-end"><?= money($i['line_total']) ?></td></tr><?php endforeach; ?>
    </tbody><tfoot class="small"><tr><td colspan="3" class="text-end">ราคาสินค้า</td><td class="text-end"><?= money($o['subtotal']) ?></td></tr>
      <tr><td colspan="3" class="text-end">ส่วนลด</td><td class="text-end">-<?= money($o['discount']) ?></td></tr><tr><td colspan="3" class="text-end">ค่าจัดส่ง</td><td class="text-end"><?= money($o['shipping_fee']) ?></td></tr>
      <tr class="fw-bold fs-6"><td colspan="3" class="text-end">ยอดชำระสุทธิ</td><td class="text-end"><?= money($o['total']) ?></td></tr></tfoot></table></div></div>

  <div class="row g-3 mb-3">
    <div class="col-md-6"><div class="card stat-card h-100"><div class="card-body"><h6 class="fw-bold">ลูกค้า</h6><div><?= e($o['cust_name']) ?></div><div class="small text-secondary"><?= e($o['email']) ?> · <?= e($o['cust_phone'] ?? '-') ?></div>
      <?php if ($o['note']): ?><div class="small mt-2"><strong>หมายเหตุ:</strong> <?= e($o['note']) ?></div><?php endif; ?></div></div></div>
    <div class="col-md-6"><div class="card stat-card h-100"><div class="card-body"><h6 class="fw-bold">ที่อยู่จัดส่ง</h6><div><?= e($o['recipient_name']) ?> · <?= e($o['recipient_phone']) ?></div><div class="small text-secondary"><?= e($o['shipping_address']) ?></div></div></div></div></div>

  <div class="card stat-card"><div class="card-header bg-white fw-bold">ประวัติสถานะ</div><div class="card-body"><ul class="list-unstyled mb-0">
    <?php foreach ($hist as $h): ?><li class="mb-2"><?= status_badge($h['status']) ?> <span class="small text-secondary"><?= e(date('d/m/Y H:i', strtotime($h['created_at']))) ?> · <?= e($h['full_name'] ?? 'ระบบ') ?></span><?= $h['note'] ? '<div class="small">' . e($h['note']) . '</div>' : '' ?></li><?php endforeach; ?></ul></div></div>
</div>

<div class="col-lg-4">
  <div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">การชำระเงิน</div><div class="card-body small">
    <div>วิธีชำระ: <?= e($payLabel[$o['payment_method']]) ?></div><div>ยอด: <strong><?= money($pay['amount']) ?></strong></div>
    <div>สถานะ: <strong><?= ['pending' => 'รอชำระ', 'verifying' => 'รอตรวจสอบ', 'confirmed' => 'ยืนยันแล้ว', 'rejected' => 'ถูกปฏิเสธ'][$pay['status']] ?></strong></div>
    <?php if ($pay['paid_at']): ?><div>วันที่โอน: <?= e(date('d/m/Y H:i', strtotime($pay['paid_at']))) ?></div><?php endif; ?>
    <?php if ($pay['reject_reason']): ?><div class="text-danger">เหตุผลที่ปฏิเสธ: <?= e($pay['reject_reason']) ?></div><?php endif; ?>
    <?php if ($pay['slip_image']): ?><a href="<?= e(img_url($pay['slip_image'])) ?>" target="_blank"><img src="<?= e(img_url($pay['slip_image'])) ?>" class="img-fluid rounded border my-2" style="max-height:260px" alt="slip"></a><?php endif; ?>
    <?php if ($pay['status'] === 'verifying'): ?>
      <form method="post" action="<?= url('admin/order_action.php') ?>" class="mb-2"><?= $hid('pay_approve') ?><input type="hidden" name="payment_id" value="<?= (int)$pay['id'] ?>"><button class="btn btn-success btn-sm w-100" onclick="return confirm('ยืนยันว่าได้รับเงินครบถ้วน?')"><i class="fa fa-check me-1"></i>ยืนยันการชำระเงิน</button></form>
      <form method="post" action="<?= url('admin/order_action.php') ?>"><?= $hid('pay_reject') ?><input type="hidden" name="payment_id" value="<?= (int)$pay['id'] ?>"><div class="input-group input-group-sm"><input name="reason" class="form-control" placeholder="เหตุผลที่ปฏิเสธ *" required><button class="btn btn-outline-danger">ปฏิเสธ</button></div></form>
    <?php endif; ?></div></div>

  <div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">เปลี่ยนสถานะ</div><div class="card-body">
    <?php $path = ['pending_payment', 'pending_verify', 'paid', 'preparing', 'shipped', 'delivered']; ?>
    <div class="small mb-1"><?php foreach ($path as $i => $ps): ?><span class="<?= $ps === $o['status'] ? 'fw-bold text-primary' : 'text-secondary' ?>"><?= e(order_status_map()[$ps][0]) ?></span><?= $i < count($path) - 1 ? ' › ' : '' ?><?php endforeach; ?></div>
    <div class="small text-secondary mb-2">เปลี่ยนสถานะได้ทีละขั้น — ในรายการจะแสดงเฉพาะ “สถานะถัดไป” ที่ทำได้เท่านั้น</div>
    <?php if ($next): ?><form method="post" action="<?= url('admin/order_action.php') ?>" onsubmit="return confirm('ยืนยันการเปลี่ยนสถานะ?')"><?= $hid('set_status') ?>
      <select name="status" class="form-select form-select-sm mb-2"><?php foreach ($next as $s): ?><option value="<?= $s ?>"><?= e(order_status_map()[$s][0]) ?></option><?php endforeach; ?></select>
      <input name="note" class="form-control form-control-sm mb-2" placeholder="หมายเหตุ (ถ้ามี)" maxlength="200"><button class="btn btn-primary btn-sm w-100">บันทึกสถานะ</button>
      <div class="form-text">การยกเลิก/คืนสินค้าจะคืนสต็อกอัตโนมัติ</div></form>
    <?php else: ?><div class="small text-secondary">ไม่มีสถานะถัดไปที่คุณเปลี่ยนได้</div><?php endif; ?></div></div>

  <div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">การจัดส่ง</div><div class="card-body">
    <form method="post" action="<?= url('admin/order_action.php') ?>"><?= $hid('shipping_save') ?>
      <label class="form-label small mb-0">บริษัทขนส่ง</label><input name="carrier" list="carrierList" class="form-control form-control-sm mb-2" value="<?= e($ship['carrier'] ?? '') ?>"><datalist id="carrierList"><?php foreach ($carriers as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
      <label class="form-label small mb-0">เลขพัสดุ</label><input name="tracking_no" class="form-control form-control-sm mb-2" value="<?= e($ship['tracking_no'] ?? '') ?>">
      <button class="btn btn-outline-primary btn-sm w-100">บันทึกข้อมูลจัดส่ง</button>
      <?php if (!empty($ship['shipped_at'])): ?><div class="small text-secondary mt-2">จัดส่งเมื่อ <?= e(date('d/m/Y H:i', strtotime($ship['shipped_at']))) ?></div><?php endif; ?></form></div></div>

  <?php if ($isAdmin): ?><div class="card stat-card"><div class="card-header bg-white fw-bold">มอบหมายเจ้าหน้าที่</div><div class="card-body">
    <form method="post" action="<?= url('admin/order_action.php') ?>"><?= $hid('assign') ?><select name="staff_id" class="form-select form-select-sm mb-2"><option value="0">— ไม่มอบหมาย —</option>
      <?php foreach ($staffList as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$o['assigned_staff_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select>
      <button class="btn btn-outline-primary btn-sm w-100">บันทึก</button></form></div></div><?php endif; ?>
</div></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
