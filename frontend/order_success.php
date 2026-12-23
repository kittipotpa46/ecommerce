<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$user = require_login(); $pdo = db();
$st = $pdo->prepare("SELECT * FROM orders WHERE order_no=? AND user_id=?"); $st->execute([$_GET['no'] ?? '', $user['id']]); $o = $st->fetch();
if (!$o) { flash('danger', 'ไม่พบคำสั่งซื้อ'); redirect('frontend/index.php'); }
$it = $pdo->prepare("SELECT * FROM order_items WHERE order_id=?"); $it->execute([$o['id']]); $items = $it->fetchAll();
$pageTitle = 'สั่งซื้อสำเร็จ';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container py-4" style="max-width:760px">
  <div class="text-center mb-4"><i class="fa-solid fa-circle-check fa-4x text-success mb-2"></i><h3 class="fw-bold">สั่งซื้อสำเร็จ</h3><p class="text-secondary mb-0">เลขที่คำสั่งซื้อ <strong class="text-dark"><?= e($o['order_no']) ?></strong></p></div>

  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <?php if ($o['payment_method'] === 'bank_transfer'): ?>
      <h6 class="fw-bold"><i class="fa-solid fa-building-columns me-2"></i>โอนเงินผ่านธนาคาร</h6><p class="mb-1">ยอดที่ต้องโอน <strong class="text-brand"><?= money($o['total']) ?></strong></p><p class="mb-0"><?= e(get_setting('bank_account')) ?></p>
      <div class="mt-2"><a class="btn btn-sm btn-primary" href="<?= url('frontend/order_detail.php?no=' . urlencode($o['order_no'])) ?>">แจ้งโอนเงิน / แนบสลิป</a></div>
    <?php elseif ($o['payment_method'] === 'promptpay'): ?>
      <h6 class="fw-bold"><i class="fa-solid fa-qrcode me-2"></i>PromptPay</h6><p class="mb-1">ยอดที่ต้องโอน <strong class="text-brand"><?= money($o['total']) ?></strong></p><div class="my-3"><?= render_promptpay_qr((float)$o['total']) ?></div>
      <div class="text-center"><a class="btn btn-sm btn-primary" href="<?= url('frontend/order_detail.php?no=' . urlencode($o['order_no'])) ?>">แจ้งโอนเงิน / แนบสลิป</a></div>
    <?php else: ?>
      <h6 class="fw-bold"><i class="fa-solid fa-hand-holding-dollar me-2"></i>เก็บเงินปลายทาง</h6><p class="mb-0">เตรียมเงินสด <strong class="text-brand"><?= money($o['total']) ?></strong> ไว้ชำระกับพนักงานจัดส่ง ร้านค้าจะตรวจสอบและยืนยันคำสั่งซื้อให้ในเร็วๆ นี้</p>
    <?php endif; ?></div></div>

  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h6 class="fw-bold">ที่อยู่จัดส่ง</h6><div><?= e($o['recipient_name']) ?> · <?= e($o['recipient_phone']) ?></div><div class="text-secondary small mb-3"><?= e($o['shipping_address']) ?></div>
    <h6 class="fw-bold">รายการสินค้า</h6>
    <?php foreach ($items as $i): ?><div class="d-flex justify-content-between small mb-1"><span><?= e($i['product_name']) ?><?= $i['variant_label'] ? ' (' . e($i['variant_label']) . ')' : '' ?> × <?= (int)$i['quantity'] ?></span><span><?= money($i['line_total']) ?></span></div><?php endforeach; ?>
    <hr class="my-2"><div class="d-flex justify-content-between small"><span>ราคาสินค้า</span><span><?= money($o['subtotal']) ?></span></div>
    <?php if ((float)$o['discount'] > 0): ?><div class="d-flex justify-content-between small text-success"><span>ส่วนลด</span><span>-<?= money($o['discount']) ?></span></div><?php endif; ?>
    <div class="d-flex justify-content-between small"><span>ค่าจัดส่ง</span><span><?= (float)$o['shipping_fee'] > 0 ? money($o['shipping_fee']) : 'ฟรี' ?></span></div>
    <div class="d-flex justify-content-between fw-bold fs-5"><span>ยอดชำระสุทธิ</span><span class="text-brand"><?= money($o['total']) ?></span></div>
  </div></div>
  <div class="text-center"><a href="<?= url('frontend/order_detail.php?no=' . urlencode($o['order_no'])) ?>" class="btn btn-primary">ดูรายละเอียด/ติดตามคำสั่งซื้อ</a> <a href="<?= url('frontend/index.php') ?>" class="btn btn-outline-secondary">กลับหน้าแรก</a></div>
</div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
