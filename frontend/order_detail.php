<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$user = require_login(); $pdo = db();
$st = $pdo->prepare("SELECT * FROM orders WHERE order_no=? AND user_id=?"); $st->execute([$_GET['no'] ?? '', $user['id']]); $o = $st->fetch();
if (!$o) { flash('danger', 'ไม่พบคำสั่งซื้อ'); redirect('frontend/orders.php'); }
$run = function (string $sql) use ($pdo, $o) { $s = $pdo->prepare($sql); $s->execute([$o['id']]); return $s; };
$items = $run("SELECT * FROM order_items WHERE order_id=?")->fetchAll();
$hist = $run("SELECT * FROM order_status_history WHERE order_id=? ORDER BY id DESC")->fetchAll();
$pay = $run("SELECT * FROM payments WHERE order_id=?")->fetch();
$ship = $run("SELECT * FROM shipping WHERE order_id=?")->fetch();
$reviewed = [];
if ($o['status'] === 'delivered') { $rv = $pdo->prepare("SELECT product_id FROM product_reviews WHERE order_id=? AND user_id=?"); $rv->execute([$o['id'], $user['id']]); $reviewed = array_map('intval', $rv->fetchAll(PDO::FETCH_COLUMN)); }
$allowedCancel = in_array($o['status'], array_map('trim', explode(',', get_setting('cancel_allowed_status', 'pending_payment,pending_verify'))), true);
$canPay = $o['payment_method'] !== 'cod' && $o['status'] === 'pending_payment';
$pageTitle = 'คำสั่งซื้อ ' . $o['order_no']; $accountPage = 'orders';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container py-4"><div class="row g-4">
  <div class="col-lg-3"><?php require __DIR__ . '/../includes/account_nav.php'; ?></div>
  <div class="col-lg-9">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3"><h4 class="mb-0"><?= e($o['order_no']) ?> <?= status_badge($o['status']) ?></h4><span class="text-secondary small"><?= e(date('d/m/Y H:i', strtotime($o['created_at']))) ?></span></div>

    <?php if ($canPay): ?>
    <div class="card border-0 shadow-sm mb-3 border-start border-warning border-4"><div class="card-body">
      <h6 class="fw-bold">ชำระเงิน — ยอด <span class="text-brand"><?= money($o['total']) ?></span></h6>
      <?php if ($pay && $pay['status'] === 'rejected' && $pay['reject_reason']): ?><div class="alert alert-danger py-2 small">หลักฐานก่อนหน้าถูกปฏิเสธ: <?= e($pay['reject_reason']) ?> — กรุณาแนบใหม่อีกครั้ง</div><?php endif; ?>
      <div class="row g-3"><div class="col-md-5">
        <?php if ($o['payment_method'] === 'promptpay'): echo render_promptpay_qr((float)$o['total']); else: ?><div class="p-3 bg-light rounded small"><i class="fa-solid fa-building-columns me-1"></i><?= e(get_setting('bank_account')) ?></div><?php endif; ?></div>
      <div class="col-md-7"><form method="post" action="<?= url('frontend/order_action.php') ?>" enctype="multipart/form-data" data-once>
        <?= csrf_field() ?><input type="hidden" name="action" value="upload_slip"><input type="hidden" name="order_no" value="<?= e($o['order_no']) ?>">
        <label class="form-label small mb-0">วัน-เวลาที่โอน</label><input type="datetime-local" name="paid_at" class="form-control form-control-sm mb-2" value="<?= date('Y-m-d\TH:i') ?>" max="<?= date('Y-m-d\TH:i') ?>" required>
        <label class="form-label small mb-0">รูปสลิป (JPG/PNG/WEBP ไม่เกิน 2MB)</label><input type="file" name="slip" class="form-control form-control-sm mb-2" accept="image/jpeg,image/png,image/webp" required>
        <button class="btn btn-primary btn-sm" type="submit"><i class="fa fa-upload me-1"></i>ส่งหลักฐานการชำระเงิน</button></form></div></div>
    </div></div>
    <?php elseif ($pay && $o['payment_method'] !== 'cod'): ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body small"><strong>การชำระเงิน:</strong>
      <?= ['pending' => 'รอชำระ', 'verifying' => 'รอเจ้าหน้าที่ตรวจสอบ', 'confirmed' => 'ยืนยันแล้ว', 'rejected' => 'ถูกปฏิเสธ'][$pay['status']] ?>
      <?= $pay['paid_at'] ? ' · โอนเมื่อ ' . e(date('d/m/Y H:i', strtotime($pay['paid_at']))) : '' ?>
      <?php if ($pay['slip_image']): ?> · <a href="<?= e(img_url($pay['slip_image'])) ?>" target="_blank">ดูสลิป</a><?php endif; ?></div></div>
    <?php elseif ($o['payment_method'] === 'cod'): ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body small"><i class="fa-solid fa-hand-holding-dollar me-1"></i>เก็บเงินปลายทาง ยอด <strong><?= money($o['total']) ?></strong> <?= $pay && $pay['status'] === 'confirmed' ? '· ชำระแล้ว' : '' ?></div></div>
    <?php endif; ?>

    <div class="row g-3 mb-3">
      <div class="col-md-6"><div class="card border-0 shadow-sm h-100"><div class="card-body"><h6 class="fw-bold">ที่อยู่จัดส่ง</h6><div><?= e($o['recipient_name']) ?> · <?= e($o['recipient_phone']) ?></div><div class="small text-secondary"><?= e($o['shipping_address']) ?></div></div></div></div>
      <div class="col-md-6"><div class="card border-0 shadow-sm h-100"><div class="card-body"><h6 class="fw-bold">การจัดส่ง</h6>
        <div class="small">บริการ/ขนส่ง: <?= e($ship['carrier'] ?? '-') ?></div><div class="small">เลขพัสดุ: <strong><?= e($ship['tracking_no'] ?: '— ยังไม่มี —') ?></strong></div>
        <?php if (!empty($ship['shipped_at'])): ?><div class="small">จัดส่งเมื่อ <?= e(date('d/m/Y H:i', strtotime($ship['shipped_at']))) ?></div><?php endif; ?></div></div></div>
    </div>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body"><h6 class="fw-bold">รายการสินค้า</h6>
      <?php foreach ($items as $i): ?><div class="d-flex justify-content-between small mb-1"><span><?= e($i['product_name']) ?><?= $i['variant_label'] ? ' (' . e($i['variant_label']) . ')' : '' ?> × <?= (int)$i['quantity'] ?></span><span><?= money($i['line_total']) ?></span></div><?php endforeach; ?>
      <hr class="my-2"><div class="d-flex justify-content-between small"><span>ราคาสินค้า</span><span><?= money($o['subtotal']) ?></span></div>
      <?php if ((float)$o['discount'] > 0): ?><div class="d-flex justify-content-between small text-success"><span>ส่วนลด</span><span>-<?= money($o['discount']) ?></span></div><?php endif; ?>
      <div class="d-flex justify-content-between small"><span>ค่าจัดส่ง</span><span><?= (float)$o['shipping_fee'] > 0 ? money($o['shipping_fee']) : 'ฟรี' ?></span></div>
      <div class="d-flex justify-content-between fw-bold fs-5"><span>ยอดชำระสุทธิ</span><span class="text-brand"><?= money($o['total']) ?></span></div></div></div>

    <?php if ($o['status'] === 'delivered'): $seen = []; ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body"><h6 class="fw-bold"><i class="fa-regular fa-star me-1"></i>รีวิวสินค้า</h6>
      <?php foreach ($items as $i): if (isset($seen[$i['product_id']])) continue; $seen[$i['product_id']] = 1; ?>
        <div class="border-top py-2"><div class="d-flex justify-content-between align-items-center"><span><?= e($i['product_name']) ?></span>
          <?php if (in_array((int)$i['product_id'], $reviewed, true)): ?><span class="badge bg-success">รีวิวแล้ว</span><?php endif; ?></div>
          <?php if (!in_array((int)$i['product_id'], $reviewed, true)): ?><details class="mt-1"><summary class="btn btn-sm btn-outline-primary">เขียนรีวิว</summary>
            <form method="post" action="<?= url('frontend/review_action.php') ?>" enctype="multipart/form-data" class="mt-2" data-once><?= csrf_field() ?><input type="hidden" name="order_no" value="<?= e($o['order_no']) ?>"><input type="hidden" name="product_id" value="<?= (int)$i['product_id'] ?>">
              <select name="rating" class="form-select form-select-sm mb-2" style="max-width:220px" required><option value="">ให้คะแนน...</option><option value="5">★★★★★ ดีเยี่ยม</option><option value="4">★★★★☆ ดี</option><option value="3">★★★☆☆ ปานกลาง</option><option value="2">★★☆☆☆ ต่ำกว่าคาด</option><option value="1">★☆☆☆☆ ไม่พอใจ</option></select>
              <textarea name="comment" rows="2" class="form-control form-control-sm mb-2" maxlength="1000" placeholder="เล่าประสบการณ์การใช้งานสินค้า"></textarea>
              <input type="file" name="image" class="form-control form-control-sm mb-2" accept="image/jpeg,image/png,image/webp"><button class="btn btn-primary btn-sm">ส่งรีวิว</button></form></details><?php endif; ?></div>
      <?php endforeach; ?></div></div>
    <?php endif; ?>

    <div class="d-flex gap-2 mb-3">
      <?php if ($o['status'] === 'shipped'): ?><form method="post" action="<?= url('frontend/order_action.php') ?>" onsubmit="return confirm('ยืนยันว่าคุณได้รับสินค้าแล้ว?')"><?= csrf_field() ?><input type="hidden" name="action" value="received"><input type="hidden" name="order_no" value="<?= e($o['order_no']) ?>"><button class="btn btn-success"><i class="fa fa-box-open me-1"></i>ยืนยันได้รับสินค้า</button></form><?php endif; ?>
      <?php if ($allowedCancel): ?><form method="post" action="<?= url('frontend/order_action.php') ?>" onsubmit="return confirm('ยืนยันการยกเลิกคำสั่งซื้อนี้?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="order_no" value="<?= e($o['order_no']) ?>"><button class="btn btn-outline-danger">ยกเลิกคำสั่งซื้อ</button></form><?php endif; ?></div>

    <div class="card border-0 shadow-sm"><div class="card-body"><h6 class="fw-bold">ประวัติสถานะ</h6><ul class="list-unstyled mb-0">
      <?php foreach ($hist as $h): ?><li class="mb-2"><?= status_badge($h['status']) ?> <span class="small text-secondary ms-1"><?= e(date('d/m/Y H:i', strtotime($h['created_at']))) ?></span><?= $h['note'] ? '<div class="small ms-1">' . e($h['note']) . '</div>' : '' ?></li><?php endforeach; ?></ul></div></div>
  </div>
</div></div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
