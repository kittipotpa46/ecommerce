<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login(); $uid = (int)$user['id']; $pdo = db();

$items = cart_detail($pdo, $uid);
$subtotal = round(array_sum(array_column($items, 'line')), 2);
$hasIssue = (bool)array_filter($items, fn($i) => $i['issue']);

$coupon = null; $discount = 0.0;
if (!empty($_SESSION['coupon_code'])) {
    $r = coupon_check($pdo, $_SESSION['coupon_code'], $subtotal, $uid);
    if ($r['ok']) { $coupon = $r['coupon']; $discount = (float)$r['discount']; }
    else { unset($_SESSION['coupon_code']); flash('warning', 'คูปองถูกยกเลิก: ' . $r['message']); }
}
$stdFee = shipping_fee('standard', $subtotal - $discount);
$freeMin = (float)get_setting('free_shipping_min', '1000');

$pageTitle = 'ตะกร้าสินค้า';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container py-4">
  <h4 class="mb-3"><i class="fa-solid fa-cart-shopping me-2 text-brand"></i>ตะกร้าสินค้า</h4>
  <?php if (!$items): ?>
    <div class="text-center text-secondary py-5 bg-white rounded shadow-sm"><i class="fa-solid fa-cart-shopping fa-3x mb-3"></i><p class="mb-3">ตะกร้าของคุณยังว่างอยู่</p><a href="<?= url('frontend/products.php') ?>" class="btn btn-primary">เลือกซื้อสินค้า</a></div>
  <?php else: ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <?php foreach ($items as $it): ?>
      <div class="card border-0 shadow-sm mb-2"><div class="card-body"><div class="row g-3 align-items-center">
        <div class="col-3 col-md-2"><img src="<?= e(img_url($it['thumb'])) ?>" class="img-fluid rounded" alt=""></div>
        <div class="col-9 col-md-4">
          <a class="fw-semibold text-decoration-none text-dark" href="<?= url('frontend/product.php?id=' . (int)$it['product_id']) ?>"><?= e($it['name']) ?></a>
          <?php if ($it['variant_id']): ?><div class="small text-secondary"><?= e($it['variant_name'] . ': ' . $it['variant_value']) ?></div><?php endif; ?>
          <div class="small"><?= money($it['unit']) ?> / ชิ้น</div>
          <?php if ($it['issue']): ?><div class="small text-danger"><i class="fa fa-triangle-exclamation me-1"></i><?= e($it['issue']) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3"><div class="input-group input-group-sm" style="max-width:130px">
          <button class="btn btn-outline-secondary btn-qty" data-item="<?= (int)$it['item_id'] ?>" data-qty="<?= (int)$it['quantity'] - 1 ?>" <?= $it['quantity'] <= 1 ? 'disabled' : '' ?>>−</button>
          <input class="form-control text-center" value="<?= (int)$it['quantity'] ?>" readonly>
          <button class="btn btn-outline-secondary btn-qty" data-item="<?= (int)$it['item_id'] ?>" data-qty="<?= (int)$it['quantity'] + 1 ?>" <?= $it['quantity'] >= $it['avail'] ? 'disabled' : '' ?>>+</button></div></div>
        <div class="col-4 col-md-2 text-end fw-bold"><?= money($it['line']) ?></div>
        <div class="col-2 col-md-1 text-end"><button class="btn btn-sm btn-outline-danger btn-remove" data-item="<?= (int)$it['item_id'] ?>" title="ลบ"><i class="fa fa-trash"></i></button></div>
      </div></div></div>
      <?php endforeach; ?>
      <a href="<?= url('frontend/products.php') ?>" class="btn btn-link ps-0"><i class="fa fa-arrow-left me-1"></i>เลือกซื้อสินค้าต่อ</a>
    </div>

    <div class="col-lg-4"><div class="card border-0 shadow-sm"><div class="card-body">
      <h6 class="fw-bold">สรุปคำสั่งซื้อ</h6>
      <div class="input-group input-group-sm mb-1">
        <input id="couponInput" class="form-control" placeholder="รหัสคูปองส่วนลด" value="<?= e($coupon['code'] ?? '') ?>" <?= $coupon ? 'readonly' : '' ?>>
        <?php if ($coupon): ?><button class="btn btn-outline-danger" id="btnCouponRemove">ยกเลิก</button><?php else: ?><button class="btn btn-outline-primary" id="btnCouponApply">ใช้คูปอง</button><?php endif; ?></div>
      <?php if ($coupon): ?><div class="small text-success mb-2"><i class="fa fa-circle-check me-1"></i>ใช้คูปอง <?= e($coupon['code']) ?> แล้ว</div><?php else: ?><div class="mb-2"></div><?php endif; ?>
      <div class="d-flex justify-content-between"><span>ราคาสินค้า</span><span><?= money($subtotal) ?></span></div>
      <?php if ($discount > 0): ?><div class="d-flex justify-content-between text-success"><span>ส่วนลด</span><span>-<?= money($discount) ?></span></div><?php endif; ?>
      <div class="d-flex justify-content-between"><span>ค่าจัดส่ง (ส่งธรรมดา)</span><span><?= $stdFee > 0 ? money($stdFee) : '<span class="text-success">ฟรี</span>' ?></span></div>
      <?php if ($freeMin > 0 && $subtotal - $discount < $freeMin): ?><div class="small text-secondary">ซื้อเพิ่มอีก <?= money($freeMin - ($subtotal - $discount)) ?> ส่งฟรี</div><?php endif; ?>
      <hr><div class="d-flex justify-content-between fs-5 fw-bold"><span>ยอดชำระสุทธิ</span><span class="text-brand"><?= money($subtotal - $discount + $stdFee) ?></span></div>
      <div class="small text-secondary mb-3">เลือกส่งด่วนได้ในขั้นตอนถัดไป</div>
      <?php if ($hasIssue): ?><div class="alert alert-warning small py-2">กรุณาแก้ไขรายการที่มีปัญหาก่อนชำระเงิน</div><button class="btn btn-secondary w-100" disabled>ดำเนินการชำระเงิน</button>
      <?php else: ?><a href="<?= url('frontend/checkout.php') ?>" class="btn btn-primary w-100">ดำเนินการชำระเงิน</a><?php endif; ?>
    </div></div></div>
  </div>
  <?php endif; ?>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const token = document.querySelector('meta[name=csrf-token]').content, api = document.body.dataset.api;
  async function call(file, data) {
    document.getElementById('pageLoading').classList.remove('d-none');
    try {
      const fd = new FormData(); Object.entries(data).forEach(([k, v]) => fd.append(k, v));
      const res = await fetch(api + file, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': token } });
      const j = await res.json();
      if (j.ok) { location.reload(); return; }
      showToast(j.message || 'เกิดข้อผิดพลาด', 'danger');
    } catch (e) { showToast('เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่', 'danger'); }
    document.getElementById('pageLoading').classList.add('d-none');
  }
  document.querySelectorAll('.btn-qty').forEach(b => b.onclick = () => call('cart.php', { action: 'update', item_id: b.dataset.item, qty: b.dataset.qty }));
  document.querySelectorAll('.btn-remove').forEach(b => b.onclick = () => { if (confirm('ลบสินค้านี้ออกจากตะกร้า?')) call('cart.php', { action: 'remove', item_id: b.dataset.item }); });
  document.getElementById('btnCouponApply')?.addEventListener('click', () => call('coupon.php', { action: 'apply', code: document.getElementById('couponInput').value }));
  document.getElementById('btnCouponRemove')?.addEventListener('click', () => call('coupon.php', { action: 'remove' }));
});
</script>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
